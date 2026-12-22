<?php

/**
 * GET /contracts       the list, with per-status counts for the tabs
 * GET /contracts/{id}  one contract with its events, files and checklist
 *
 * Reads only. The writes live in ContractSaveController, ContractStatusController
 * and ContractsBulkController. The split was originally so that this controller
 * could land while the writes were still in ECRM_REST; it is worth keeping now
 * for its own sake, because a mistake on this side cannot corrupt anything.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Http;

use ECRM_DB;
use ECRM_Docs;
use ECRM_Files;
use ECRM_Messaging;
use ECRM_Tracking;
use EnergyCRM\Access\Capability;
use EnergyCRM\Access\ScopeResolver;
use EnergyCRM\Access\UserScope;
use EnergyCRM\Domain\Contract\CloseReason;
use EnergyCRM\Domain\Contract\ContractStatus;
use EnergyCRM\Domain\Contract\PaperSignature;
use EnergyCRM\Domain\Contract\PendingRemarks;
use EnergyCRM\Domain\Contract\SignatureRoles;
use EnergyCRM\Domain\Contract\StuckRule;
use EnergyCRM\Domain\Document\SystemKind;
use EnergyCRM\Infrastructure\SignatureState;
use EnergyCRM\Infrastructure\UserProfile;
use EnergyCRM\Persistence\ContractDetails;
use EnergyCRM\Persistence\ContractQueries;
use EnergyCRM\Persistence\EventRepository;
use EnergyCRM\Persistence\FileRepository;
use EnergyCRM\Persistence\StatusDwellRepository;
use EnergyCRM\Services;
use WP_REST_Request;
use WP_REST_Response;

final class ContractsReadController implements Controller
{
    /** Καταστάσεις που δεν περιμένουν τίποτα — δεν «κάθονται», τελείωσαν. */
    private const SETTLED_STATUSES = [
        'active',
        // (517) Μετά το Ενεργός: ούτε αυτό περιμένει κάτι.
        'closed',
        'cancelled',
    ];

    public function __construct(
        private readonly ScopeResolver $scopes,
        private readonly ContractQueries $queries,
        private readonly ContractDetails $details,
        private readonly EventRepository $events,
        private readonly FileRepository $files,
        private readonly StatusDwellRepository $dwellRepository,
        private readonly SignatureState $signatures,
        private readonly ?ContractListFiltersController $filters = null,
    ) {
    }

    public function routes(): void
    {
        register_rest_route(Router::NAMESPACE, '/contracts', [
            'methods'             => 'GET',
            'callback'            => [$this, 'index'],
            'permission_callback' => Guards::crmUser(),
            'args'                => [
                'scope'  => ['type' => 'string', 'default' => 'own', 'enum' => ['own', 'team']],
                'status' => [
                    'type'    => 'string',
                    'default' => '',
                    'enum'    => ['', ...array_keys(ECRM_DB::statuses())],
                ],
                'q' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                // (342) Λόγος απόρριψης/ακύρωσης, από την κάρτα των Στατιστικών.
                'reason' => ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_key'],
                // (503) Φίλτρα: ομάδα, συνεργάτης (με το δίκτυό του), πωλητής,
                // πάροχος, διάστημα δημιουργίας. Μόνο στενεύουν (ContractListFiltersController).
                'group'    => ['type' => 'integer', 'default' => 0],
                'partner'  => ['type' => 'integer', 'default' => 0],
                'seller'   => ['type' => 'integer', 'default' => 0],
                'provider' => ['type' => 'integer', 'default' => 0],
                'from'     => ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field'],
                'to'       => ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field'],
            ],
        ]);

        register_rest_route(Router::NAMESPACE, '/contracts/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [$this, 'show'],
            'permission_callback' => Guards::crmUser(),
            'args'                => ['id' => ['type' => 'integer', 'required' => true]],
        ]);
    }

    public function index(WP_REST_Request $request): WP_REST_Response
    {
        $scope = $this->scopes->forCurrentUser();

        if ($request['scope'] !== 'team') {
            $scope = $scope->toSelfOnly();
        }

        if ($this->filters !== null) {
            $scope = $scope->withListFilter($this->filters->fromRequest($request));
        }

        $rows = $this->queries->search(
            $scope,
            (string) $request['status'],
            trim((string) $request['q']),
            200,
            (string) $request['reason']
        );

        return new WP_REST_Response([
            'ok'       => true,
            'rows'     => $this->withBackOfficeRemark(
                $this->withSignatureWait($this->withAllowedNext($this->withOwnerNames($rows)))
            ),
            'counts'   => $this->counts($scope),
            'statuses' => ECRM_DB::statuses(),
        ], 200);
    }

    /**
     * (517) Η τρέχουσα «Παρατήρηση Back office» κάθε γραμμής, για τη λίστα.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function withBackOfficeRemark(array $rows): array
    {
        $latest = Services::pendingRemarks()->latestBackOffice(
            array_map(static fn (array $r): int => (int) ($r['id'] ?? 0), $rows)
        );

        foreach ($rows as $i => $row) {
            $rows[$i]['bo_remark'] = $latest[(int) ($row['id'] ?? 0)]['text'] ?? null;
        }

        return $rows;
    }

    public function show(WP_REST_Request $request): WP_REST_Response
    {
        $id  = (int) $request['id'];
        $row = $this->details->findDetailed($id, $this->scopes->forCurrentUser());

        if ($row === null) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Δεν βρέθηκε η σύμβαση.'], 404);
        }

        // (318) Το Back office βλέπει τη σύμβαση, όχι την πληρωμή της: σε
        // ποια εκκαθάριση μπήκε και με τι ποσό είναι στοιχεία προμήθειας.
        if (! current_user_can(Capability::VIEW_COMMISSIONS)) {
            unset($row['payout_id'], $row['payout_amount']);
        }

        // (348) Οι διαγραμμένες παρατηρήσεις και οι γραμμές διαγραφής δεν φαίνονται.
        $removedRemarks = Services::pendingRemarks()->removedIds($id);
        $row['events']  = $this->withActorNames(array_values(array_filter(
            $this->events->forContract($id),
            static fn (array $e): bool => (string) ($e['type'] ?? '') !== PendingRemarks::EVENT_REMOVED
                && ! (PendingRemarks::isRemark((string) ($e['type'] ?? ''))
                    && in_array((int) ($e['id'] ?? 0), $removedRemarks, true))
        )));
        // Η αίτηση (και τα φύλλα της, και το υπογεγραμμένο αντίγραφο) ΔΕΝ είναι
        // έγγραφο της λίστας: έχει δικό της κουμπί «PDF έντυπο», που δίνει την
        // τελευταία εκδοχή. Οι υπογραφές μένουν, με σταθερή ετικέτα αντί για
        // επιλογή είδους. Δες SystemKind.
        $row['files']  = array_values(array_map(
            static function (array $file): array {
                $file['url']          = ECRM_Files::url((int) $file['id']);
                $file['is_image']     = str_starts_with((string) $file['mime'], 'image/');
                $file['system_label'] = SystemKind::label((string) $file['doc_kind']);

                // Storage layout is ours, not the client's business.
                unset($file['path'], $file['attachment_id']);

                return $file;
            },
            array_filter(
                $this->files->forContract($id),
                static fn (array $file): bool => ! SystemKind::isApplication((string) $file['doc_kind'])
            )
        ));

        $row['extra'] = empty($row['extra_json'])
            ? []
            : (array) json_decode((string) $row['extra_json'], true);

        $row['track_url']     = ECRM_Tracking::url($id);
        $row['doc_checklist'] = ECRM_Docs::checklist(
            $id,
            (string) ($row['activation_type'] ?? ''),
            (string) ($row['energy_type'] ?? '')
        );
        // (524) ΔΕΗ: η οθόνη δεν δείχνει «Στείλε για υπογραφή».
        $row['paper_signature'] = PaperSignature::appliesTo((string) ($row['provider_slug'] ?? ''));
        $row['doc_kinds']     = ECRM_Docs::kinds();
        $row['doc_expirable'] = ECRM_Docs::expirable_kinds();
        $row['doc_expired']   = ECRM_Docs::expired_docs($id);
        $row['signatures']    = $this->signatures->forContract($id, $row);

        // Στάδιο 4 (05/09/2026): ο ΚΥΡΙΟΣ πελάτης της σύμβασης δεν είναι πάντα
        // ο πελάτης κινητής -- σε COMBO από αίτηση Volton είναι ο πελάτης
        // ενέργειας (SignatureRoles::primaryRoleFor()). Το `comms` (πάντα
        // παρόν, ρόλος MOBILE) και το `comms_energy` (μόνο όταν χρειάζεται
        // δεύτερη υπογραφή, ρόλος ENERGY) έμεναν πριν καρφωμένα στο "ο κύριος
        // είναι πάντα ο MOBILE" -- σωστό μόνο για Orizon-origin.
        $primaryRole = SignatureRoles::primaryRoleFor(
            (string) ($row['energy_type'] ?? ''),
            $row['signatures']['required']
        );

        $row['comms'] = SignatureRoles::MOBILE === $primaryRole
            ? self::comms($row)
            : self::commsForSecondary(SignatureRoles::MOBILE, $row);

        if (in_array(SignatureRoles::ENERGY, $row['signatures']['required'], true)) {
            $row['comms_energy'] = SignatureRoles::ENERGY === $primaryRole
                ? self::comms($row)
                : self::commsForSecondary(SignatureRoles::ENERGY, $row);
        }

        // Το λέει ο SERVER, όχι ο browser. Ο διάλογος θα μπορούσε να το βγάλει
        // μόνος του από την ηλικία του γεγονότος — αλλά θα σύγκρινε ώρα βάσης
        // με ώρα συσκευής, και τότε η οθόνη θα έλεγε «έληξε» ενώ ο server θα
        // δεχόταν ακόμη υπογραφή. Μία αλήθεια, ένα σημείο.
        $row['sign_expired']  = ECRM_Tracking::sign_expired($id);

        // Ο αριθμός ταξιδεύει, δεν αντιγράφεται. Πρώτη γραφή τον είχε γραμμένο
        // «48» μέσα σε ελληνική πρόταση στο ecrm-view-detail.js — δηλαδή ακριβώς
        // η διασπορά που απαγορεύει το testTheWindowIsOneNumberInOnePlace, από
        // τον ίδιο που έγραψε το test. Ένα σημείο: ECRM_Tracking.
        $row['sign_window_hours'] = ECRM_Tracking::SIGN_WINDOW_HOURS;
        $row['stuck']         = $this->stuck($row);

        // (348) «Παρατηρήσεις Agent» σε κάθε αίτηση· «Παρατηρήσεις Protergia»
        // μόνο σε «Εκκρεμότητα» (PendingRemarks).
        $remarks        = Services::pendingRemarks()->current($id);
        $showsProvider  = PendingRemarks::showsProvider((string) ($row['status'] ?? ''));
        $row['remarks'] = [
            'agent'         => $remarks['agent'],
            'provider'      => $showsProvider ? $remarks['provider'] : null,
            'show_provider' => $showsProvider,
            'can_provider'  => $showsProvider && PendingRemarksController::canWriteProvider(),
            // (517) «Παρατηρήσεις Back office»: σε κάθε αίτηση, γράφει μόνο ο Back office.
            'backoffice'     => $remarks['backoffice'],
            'can_backoffice' => PendingRemarksController::canWriteProvider(),
            // Ποιος βλέπει κάδο: αυτός που την έγραψε, ή Back office / admin σε όλες.
            'me'            => $this->scopes->forCurrentUser()->actorId(),
            'can_delete_any' => PendingRemarksController::canWriteProvider(),
            'max'           => PendingRemarks::MAX_LENGTH,
        ];

        // What the status panel is allowed to offer, per the same graph the
        // server enforces (ContractStatus::allowedNext()) — the screen used to
        // render all twelve statuses as clickable regardless of the contract's
        // current one, so an agent saw legal and illegal moves side by side
        // and only found out which was which from a 409 toast. An unreadable
        // status falls back to every slug rather than none, so a row this
        // never happens to hits the old (permissive) behaviour, not a
        // frozen one.
        return new WP_REST_Response([
            'ok'               => true,
            'contract'         => $row,
            'statuses'         => ECRM_DB::statuses(),
            'activation_types' => ECRM_DB::activation_types(),
            // 05/10/2026: μόνο οι καταστάσεις της λίστας της αίτησης (ρεύμα,
            // αέριο ή κινητή), ίδιο φίλτρο με τον ContractLifecycle.
            'allowed_next'     => StatusOverride::nextSlugsFor($row),
        ], 200);
    }

    /**
     * «Γιατί κάθεται;» — και `null` όταν δεν κάθεται.
     *
     * ## Ο κανόνας είναι η σιωπή
     *
     * Επιστρέφει κάτι **μόνο** όταν η σύμβαση είναι πραγματικά εκτός του
     * συνηθισμένου. Μια κάρτα στο rail μιλάει χωρίς να ρωτηθεί, σε κάθε αίτηση
     * που ανοίγει ο συνεργάτης· αν στις οκτώ στις δέκα δεν έχει κάτι ουσιώδες,
     * μαθαίνει να μην κοιτάει εκείνο το σημείο — και τότε χάνεται και τις δύο
     * φορές που είχε δίκιο. Δεν υπάρχει «όλα καλά», δεν υπάρχει κενό κουτί:
     * υπάρχει κάρτα ή δεν υπάρχει.
     *
     * ## Κανένα γλωσσικό μοντέλο
     *
     * Το kit ζητούσε «κάρτα ΑΙ βοήθειας». Η ερώτηση απαντιέται ολόκληρη με
     * αριθμητική πάνω σε γεγονότα που ήδη γράφονται — και το μέτρημα είναι
     * ακαριαίο, δωρεάν, ντετερμινιστικό και δεν μπορεί να εφεύρει νούμερο για
     * τα λεφτά κάποιου. Η κρίση, όταν τη θέλει ο συνεργάτης, είναι δουλειά της
     * Λίτσας, που υπάρχει ήδη και ρωτιέται. Δες docs/UI-STUCK-CARD.html.
     *
     * @param array<string, mixed> $row
     *
     * @return array{days: int, typical: int, sample: int}|null
     */
    private function stuck(array $row): ?array
    {
        $status = (string) ($row['status'] ?? '');
        $id     = (int) ($row['id'] ?? 0);

        // Οι τερματικές δεν «κάθονται» — τελείωσαν. Το να πει η κάρτα ότι μια
        // ενεργή σύμβαση «κάθεται 400 μέρες» θα ήταν αληθές και ανόητο.
        if (in_array($status, self::SETTLED_STATUSES, true)) {
            return null;
        }

        $dwell = $this->dwellRepository;
        $days  = $dwell->daysInStatus($id, $status);

        if (null === $days) {
            return null;
        }

        // Ανά πάροχο όταν υπάρχει δείγμα, αλλιώς συνολικά: οι πάροχοι δεν έχουν
        // τους ίδιους ρυθμούς, και το να συγκρίνεις μια Protergia με τον μέσο
        // όρο όλων είναι σύγκριση με κάτι που δεν υπάρχει.
        $providerId = (int) ($row['provider_id'] ?? 0);
        $typical    = $dwell->typicalDays($status, $providerId ?: null)
            ?? $dwell->typicalDays($status, null);

        if (null === $typical) {
            return null;
        }

        // Διπλάσιο από το συνηθισμένο (Domain\Contract\StuckRule, ίδιος κανόνας
        // με τη λίστα «Κολλημένες αιτήσεις»). Χωρίς όριο ασφαλείας: η κάρτα
        // σιωπά όταν δεν υπάρχει σύγκριση.
        $verdict = StuckRule::judge($days, $typical, null);

        return $verdict === null ? null : [
            'days'    => $verdict['days'],
            'typical' => (int) $verdict['typical'],
            'sample'  => $verdict['sample'],
        ];
    }

    /**
     * Ποια κανάλια μπορούν να δουλέψουν για ΑΥΤΟΝ τον πελάτη, και γιατί όχι.
     *
     * ## Γιατί το λέει ο server
     *
     * Το αν έχει ρυθμιστεί πάροχος μηνυμάτων είναι κατάσταση του server. Ο
     * browser δεν έχει τρόπο να τη μαντέψει, και ένας διάλογος που προσφέρει
     * Viber χωρίς πάροχο υπόσχεται κάτι που θα αποτύχει σιωπηλά — ακριβώς το
     * πράγμα που το B4 ήρθε να κλείσει.
     *
     * ## Τι ΔΕΝ φεύγει
     *
     * Κανένα διαπιστευτήριο, κανένα endpoint, κανένα token. Μόνο «μπορεί /
     * δεν μπορεί, και γιατί». Ο αριθμός και το email δεν επαναλαμβάνονται
     * εδώ: είναι ήδη στη γραμμή, και η οθόνη τα δείχνει από εκεί — δύο
     * αντίγραφα του ίδιου προσωπικού δεδομένου είναι δύο σημεία να διαρρεύσει.
     *
     * @param array<string, mixed> $row
     *
     * @return array{sms: array{ok: bool, why?: string}, email: array{ok: bool, why?: string}, link: array{ok: bool}}
     */
    private static function comms(array $row): array
    {
        $hasProvider = class_exists(ECRM_Messaging::class) && ECRM_Messaging::enabled();

        // Κινητό πρώτα, σταθερό μετά — ίδια σειρά με το contract_context() του
        // ECRM_Messaging, ώστε η οθόνη να μη λέει «μπορεί» για αριθμό που ο
        // αποστολέας θα απέρριπτε. Η normalize_phone() γυρίζει '' όταν δεν
        // στέλνεται.
        $number = ECRM_Messaging::normalize_phone(
            (string) ($row['mobile'] ?? '') ?: (string) ($row['phone'] ?? '')
        );

        $sms = ['ok' => $hasProvider && $number !== ''];

        if (! $hasProvider) {
            $sms['why'] = 'no_provider';
        } elseif ($number === '') {
            $sms['why'] = 'no_mobile';
        }

        $email = ['ok' => is_email((string) ($row['email'] ?? '')) !== false];

        if (! $email['ok']) {
            $email['why'] = 'no_email';
        }

        return [
            'sms'   => $sms,
            'email' => $email,
            // Ο σύνδεσμος δουλεύει πάντα: ΕΙΝΑΙ το tracking URL, δεν εξαρτάται
            // από τίποτα εξωτερικό. Μπαίνει ρητά ώστε ο διάλογος να διαβάζει
            // έναν πίνακα και όχι έναν πίνακα συν μια εξαίρεση.
            'link'  => ['ok' => true],
        ];
    }

    /**
     * Ίδιο σχήμα με το `comms()`, για τον ΔΕΥΤΕΡΕΥΟΝΤΑ ρόλο -- αρχικά μόνο
     * για τον πελάτη ενέργειας (3β-Γ, 04/09/2026), γενικεύτηκε στο Στάδιο 4
     * (05/09/2026) για να καλύψει και τον πελάτη κινητής, όταν η αίτηση
     * ξεκινά από Volton και ο κύριος πελάτης είναι πλέον ο πελάτης ενέργειας
     * -- βλ. SignatureRoles::primaryRoleFor(). Πηγή: η στήλη επαφής ΤΟΥ ΑΛΛΟΥ
     * -- `combo_energy_mobile/email` (224) ή `combo_mobile_mobile/email`
     * (Στάδιο 4) -- ποτέ τα `mobile`/`email` του κύριου πελάτη, που είναι
     * άλλος άνθρωπος.
     *
     * Το SMS/Viber είναι ΠΑΝΤΑ κλειστό εδώ, ανεξάρτητα από πάροχο ή αριθμό —
     * `SignLinkController::deliver()` το αρνείται ήδη ρητά για κάθε ρόλο που
     * δεν είναι ο κύριος (`sms_energy_unsupported` -- όνομα κωδικού από πριν
     * το Στάδιο 4, το κρατά το `ecrm-view-detail.js` ως γενικό «δεν
     * υποστηρίζεται εδώ»· βλ. σχόλιο στο deliver()) γιατί το
     * `ECRM_Messaging::send_for_status()` διαβάζει μόνο το κινητό του κύριου
     * πελάτη. Ο διάλογος πρέπει να το ΛΕΕΙ πριν πατηθεί το κουμπί, όχι να
     * αφήσει τον πωλητή να ανακαλύψει αποτυχία μετά την αποστολή.
     *
     * @param array<string, mixed> $row
     *
     * @return array{sms: array{ok: bool, why?: string}, email: array{ok: bool, why?: string}, link: array{ok: bool}}
     */
    private static function commsForSecondary(string $role, array $row): array
    {
        $column = $role === SignatureRoles::ENERGY ? 'combo_energy_email' : 'combo_mobile_email';
        $email  = ['ok' => is_email((string) ($row[$column] ?? '')) !== false];

        if (! $email['ok']) {
            $email['why'] = 'no_email';
        }

        return [
            'sms'   => ['ok' => false, 'why' => 'sms_energy_unsupported'],
            'email' => $email,
            'link'  => ['ok' => true],
        ];
    }

    /**
     * Owner names for the whole page in one query — a lookup per row would
     * reintroduce the N+1 removed in step 3.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function withOwnerNames(array $rows): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn (array $r): int => (int) ($r['partner_user_id'] ?? 0), $rows)
        )));

        $names = [];

        foreach ($ids === [] ? [] : get_users(['include' => $ids, 'fields' => ['ID', 'display_name']]) as $user) {
            $names[(int) $user->ID] = $user->display_name;
        }

        // (458) Και η επωνυμία του, όπου έχει.
        $companies = UserProfile::companies($ids);

        foreach ($rows as $index => $row) {
            $owner = (int) ($row['partner_user_id'] ?? 0);

            $rows[$index]['partner_name']    = $names[$owner] ?? '—';
            $rows[$index]['partner_company'] = $companies[$owner] ?? '';
        }

        return $rows;
    }

    /**
     * (384) Η κατάσταση αλλάζει και από τη λίστα (docs/UI-STATUS-INLINE.html):
     * κάθε γραμμή φέρει τις επιτρεπτές επόμενες, ίδιος υπολογισμός με την
     * καρτέλα. Χωρίς δικαίωμα αλλαγής: κενή λίστα, το σήμα μένει απλό. Πριν
     * από το `withSignatureWait()`, που πετά το `extra_json`.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function withAllowedNext(array $rows): array
    {
        $may = current_user_can(Capability::CHANGE_STATUS);

        foreach ($rows as $index => $row) {
            $rows[$index]['allowed_next'] = $may ? StatusOverride::nextSlugsFor($row) : [];
        }

        return $rows;
    }

    /**
     * Ποιες γραμμές της λίστας περιμένουν ακόμα δεύτερη υπογραφή -- 3β-Γ,
     * 04/09/2026.
     *
     * Ένα ερώτημα συνολικά (`SignatureState::forMany()`), όχι ένα ανά γραμμή:
     * ίδιος λόγος με το `withOwnerNames()` παραπάνω. Το πεδίο `signatures`
     * μπαίνει ΜΟΝΟ όταν η αίτηση χρειάζεται πράγματι δύο ρόλους -- η
     * συντριπτική πλειοψηφία των συμβάσεων δεν αλλάζει καθόλου το payload
     * της, ίδιο σκεπτικό με το `stuck()`: η κάρτα/σήμανση μιλάει μόνο όταν
     * έχει κάτι να πει.
     *
     * Το `extra_json` έφτασε ως εδώ ΜΟΝΟ για να το διαβάσει το
     * `SignatureState` -- ποτέ δεν φεύγει προς τον browser. Θα ήταν 200
     * γραμμές ωμού (ενδεχομένως κρυπτογραφημένου) περιεχομένου σε μια λίστα,
     * χειρότερο από το `show()` που εκθέτει τη στήλη μίας μόνο σύμβασης.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function withSignatureWait(array $rows): array
    {
        $state = $this->signatures->forMany($rows);

        foreach ($rows as $index => $row) {
            $id = (int) ($row['id'] ?? 0);

            if (isset($state[$id]) && count($state[$id]['required']) > 1) {
                $rows[$index]['signatures'] = $state[$id];
            }

            unset($rows[$index]['extra_json']);
        }

        return $rows;
    }

    /**
     * The event timeline's "who" — build queue 05, 25/08. Same shape as
     * withOwnerNames() above, resolved separately because these ids come
     * from `events.user_id`, not `contracts.partner_user_id`: 0 means the
     * system did it (e.g. an automated status move), not "unknown".
     *
     * @param list<array<string, mixed>> $events
     *
     * @return list<array<string, mixed>>
     */
    private function withActorNames(array $events): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn (array $e): int => (int) ($e['user_id'] ?? 0), $events)
        )));

        $names = [];

        foreach ($ids === [] ? [] : get_users(['include' => $ids, 'fields' => ['ID', 'display_name']]) as $user) {
            $names[(int) $user->ID] = $user->display_name;
        }

        foreach ($events as $index => $event) {
            $uid = (int) ($event['user_id'] ?? 0);
            $events[$index]['actor'] = $uid > 0 ? ($names[$uid] ?? '—') : 'Σύστημα';
            // (342) Ο λόγος απόρριψης/ακύρωσης ως ετικέτα, όπου υπάρχει.
            $reason = (string) ($event['reason'] ?? '');
            $events[$index]['reason_label'] = $reason !== '' ? CloseReason::label($reason) : '';
        }

        return $events;
    }

    /**
     * @return array<string, int>
     */
    private function counts(UserScope $scope): array
    {
        $counts = ['all' => 0];

        foreach (array_keys(ECRM_DB::statuses()) as $status) {
            $counts[$status] = 0;
        }

        foreach ($this->queries->countsByStatus($scope) as $status => $total) {
            $counts[$status] = $total;
            $counts['all']  += $total;
        }

        return $counts;
    }
}
