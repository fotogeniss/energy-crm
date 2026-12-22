<?php

/**
 * POST /extract — read a customer's documents and return the fields found.
 *
 * The uploads never touch disk: they are read from the temporary files PHP
 * already holds, sent to the model, and forgotten. Nothing is stored until the
 * agent saves the contract, which is what makes an abandoned extraction leave
 * no identity documents behind.
 *
 * ## Τέσσερις τρόποι, μία διαδρομή
 *
 * - **ανεβασμένα αρχεία** (`files[]`) — η αρχική περίπτωση, ο οδηγός φόρμας.
 * - **`contract_id`** — έγγραφα ήδη κρεμασμένα σε αίτηση (27/08).
 * - **`lead_id`** — έγγραφα που έστειλε ο ΠΕΛΑΤΗΣ από τον σύνδεσμό του,
 *   **πριν υπάρξει αίτηση** (28/08). Χωρίς αυτό, η ανάγνωση ήταν αναγκαστικά
 *   μετά τη δημιουργία της σύμβασης, οπότε ο πωλητής έλεγε «ναι» χωρίς να
 *   ξέρει τι θα βρεθεί. Δες `docs/UI-INTAKE-HANDOFF.html`.
 * - **`data` + `contract_id` + `apply`** — ΓΡΑΨΙΜΟ ΧΩΡΙΣ ΝΕΑ ΑΝΑΓΝΩΣΗ (28/08).
 *   Η ροή του lead διαβάζει τα έγγραφα ΠΡΙΝ υπάρξει σύμβαση (βλ. `lead_id`
 *   παραπάνω) για να δείξει την οθόνη επιβεβαίωσης· μόλις ο πωλητής πατήσει
 *   «Ναι, συνέχισε» τα ίδια έγγραφα κρεμιούνται ήδη στη νέα αίτηση
 *   (`ECRM_Files::attach_lead_to_contract()`) και το JSON που ΗΔΗ έχει ο
 *   browser περνά εδώ ως `data` για να γραφτεί. Ο εξαγωγέας ΔΕΝ ξανακαλείται
 *   -- δεν υπάρχει cache στο `ECRM_Extractor` (ελέγχθηκε), άρα μια δεύτερη
 *   κλήση θα πλήρωνε το ίδιο μοντέλο δεύτερη φορά για τα ίδια αρχεία, σε ΚΑΘΕ
 *   αίτηση, για πάντα. Δες `docs/CHANGELOG.md` (171).
 *
 * Τα `contract_id` και `lead_id` είναι **αμοιβαία αποκλειόμενα** και το
 * `apply` (χωρίς `data`) αφορά **μόνο** το πρώτο: με lead δεν υπάρχει ακόμα
 * τίποτα να γραφτεί, και αυτό είναι το ζητούμενο, όχι περιορισμός. Το `data`
 * αγνοεί εντελώς `lead_id` και ανεβασμένα αρχεία -- βλ. `applyOnlyFromData()`.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Http;

use ECRM_Docs;
use ECRM_Extractor;
use ECRM_RateLimit;
use ECRM_Validate;
use EnergyCRM\Access\ScopeResolver;
use EnergyCRM\Domain\Contract\ExtraFields;
use EnergyCRM\Domain\Contract\SignedFieldsLock;
use EnergyCRM\Infrastructure\ExtractionGate;
use EnergyCRM\Infrastructure\PrintedFields;
use EnergyCRM\Infrastructure\UploadCheck;
use EnergyCRM\Persistence\ContractRepository;
use EnergyCRM\Persistence\CustomerRepository;
use EnergyCRM\Persistence\FileRepository;
use EnergyCRM\Persistence\LeadRepository;
use WP_REST_Request;
use WP_REST_Response;

final class ExtractionController implements Controller
{
    public function __construct(
        private readonly ExtractionGate $gate,
        private readonly ScopeResolver $scopes,
        private readonly ContractRepository $contracts,
        private readonly FileRepository $files,
        private readonly CustomerRepository $customers,
        private readonly LeadRepository $leads,
        private readonly ?PrintedFields $printed = null,
    ) {
    }

    /**
     * Πεδία της εξαγωγής που ζουν στη ΣΥΜΒΑΣΗ και όχι στον πελάτη.
     *
     * Ό,τι άλλο επιστρέφει ο εξαγωγέας αφορά το πρόσωπο. Ο διαχωρισμός είναι
     * ρητός εδώ ώστε να μη χρειάζεται να τον ξαναβρεί κανείς διαβάζοντας δύο
     * σχήματα πινάκων.
     *
     * @var list<string>
     */
    private const CONTRACT_FIELDS = ['supply_number', 'meter_number', 'invoice_code'];

    /**
     * Πεδία της εξαγωγής που ζουν ΜΕΣΑ στο `extra_json`, όχι σε στήλη.
     *
     * Η κινητή τηλεφωνία δεν έχει δικές της στήλες: ό,τι ζητά το έντυπο του
     * παρόχου και δεν είναι στήλη καταλήγει στον σάκο `extra_json`
     * (`data-extra="1"` στη φόρμα, `ExtraFields::toJson()` στην αποθήκευση).
     * Ο εξαγωγέας δεν ξέρει τίποτα από αυτό -- διαβάζει και επιστρέφει
     * επίπεδα κλειδιά. Ο διαχωρισμός γίνεται ΕΔΩ, στο ίδιο σημείο που
     * ξεχωρίζει ήδη τη σύμβαση από τον πελάτη.
     *
     * @var list<string>
     */
    private const EXTRA_FIELDS = ['sim_number', 'mobile_msisdn', 'kad', 'gemi'];

    /**
     * Τα είδη που διαβάζονται πρώτα, όταν τα έγγραφα είναι πάνω από
     * MAX_DOCUMENTS. Κατά τα άλλα διαβάζεται ΚΑΘΕ έγγραφο που ανέβασε
     * άνθρωπος (29/09, ζήτημα του πελάτη: «να διαβάζει οποιοδήποτε έγγραφο
     * έχει πληροφορίες») -- ΓΕΜΗ, Ε9, εξουσιοδότηση, αποδεικτικό κατοικίας.
     * Μέχρι τότε διάβαζε μόνο ταυτότητα/λογαριασμό/SIM, και τα στοιχεία μιας
     * εταιρείας από το καταστατικό της γράφονταν με το χέρι.
     *
     * @var list<string>
     */
    private const READ_FIRST = ['id_card', 'provider_bill', 'telecom_bill', 'sim_card'];

    private const ALLOWED_MIMES = [
        'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf',
    ];

    /** An application needs an ID and a bill; ten is generous. */
    private const MAX_DOCUMENTS = 10;

    public function routes(): void
    {
        register_rest_route(Router::NAMESPACE, '/extract', [
            'methods'             => 'POST',
            'callback'            => [$this, 'extract'],
            'permission_callback' => Guards::crmUser(),
        ]);

        // Τα αποθηκευμένα έγγραφα, για να τα κόψει ο browser πριν τα στείλει
        // πίσω στο /extract. Ο server δεν έχει βιβλιοθήκη που να κόβει PDF·
        // ο browser έχει (pdf-lib). Χωρίς αυτό, ένας λογαριασμός 28 σελίδων
        // που έστειλε ο πελάτης πήγαινε ολόκληρος στο AI, μαζί με τους
        // αριθμούς τρίτων του αναλυτικού κλήσεων. Δες CHANGELOG (297).
        register_rest_route(Router::NAMESPACE, '/extract/sources', [
            'methods'             => 'GET',
            'callback'            => [$this, 'sources'],
            'permission_callback' => Guards::crmUser(),
        ]);

        register_rest_route(Router::NAMESPACE, '/extract/sources/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [$this, 'source'],
            'permission_callback' => Guards::crmUser(),
            'args'                => ['id' => ['type' => 'integer', 'required' => true]],
        ]);
    }

    /**
     * Κάθε είδος του καταλόγου -- όσα ανεβάζει άνθρωπος.
     *
     * Ο κατάλογος δεν περιέχει τα είδη που φτιάχνει το ίδιο το σύστημα
     * (αίτηση, φύλλα, υπογραφές -- `SystemKind`), οπότε αυτά μένουν εκτός χωρίς
     * δεύτερη λίστα να συντηρείται.
     *
     * @return list<string>
     */
    private static function extractableKinds(): array
    {
        return array_values(array_map('strval', array_keys(ECRM_Docs::kinds())));
    }

    /**
     * Ταυτότητα και λογαριασμοί πρώτα, τα υπόλοιπα με τη σειρά που ανέβηκαν.
     *
     * @param list<array<string, mixed>> $documents
     *
     * @return list<array<string, mixed>>
     */
    private static function mostUsefulFirst(array $documents): array
    {
        $rank = static fn(array $doc): int => in_array($doc['kind'] ?? '', self::READ_FIRST, true) ? 0 : 1;

        usort($documents, static fn(array $a, array $b): int => $rank($a) <=> $rank($b));

        return $documents;
    }

    /**
     * Ποια αποθηκευμένα έγγραφα θα διάβαζε το /extract για αυτή την αίτηση ή lead.
     *
     * Ίδιος κατάλογος, ίδια φίλτρα, ίδιος έλεγχος εμβέλειας με το /extract --
     * δεν αποκαλύπτει τίποτα που ο χρήστης δεν μπορεί ήδη να στείλει στο AI.
     * Χωρίς διαδρομές δίσκου στην απάντηση.
     */
    public function sources(WP_REST_Request $request): WP_REST_Response
    {
        $documents = $this->scopedDocuments($request);

        if ($documents === null) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Δώσε είτε contract_id είτε lead_id.'], 400);
        }

        $list = array_map(
            static fn(array $doc): array => ['id' => $doc['id'], 'kind' => $doc['kind'], 'mime' => $doc['mime']],
            $documents
        );

        return new WP_REST_Response(['ok' => true, 'sources' => array_values($list)], 200);
    }

    /**
     * Τα bytes ενός εγγράφου από τον κατάλογο του sources().
     *
     * Όχι μέσω του /file/{id}: εκείνο κρίνει την πρόσβαση από τον συνεργάτη
     * της σύμβασης, και τα έγγραφα ενός lead δεν έχουν ακόμα σύμβαση. Εδώ
     * σερβίρεται ΜΟΝΟ id που υπάρχει στον ίδιο κατάλογο που θα διάβαζε το
     * /extract για την ίδια αίτηση ή lead.
     */
    public function source(WP_REST_Request $request): WP_REST_Response
    {
        $wanted    = (int) $request['id'];
        $documents = $this->scopedDocuments($request) ?? [];

        foreach ($documents as $doc) {
            if ($doc['id'] !== $wanted) {
                continue;
            }

            $size = filesize($doc['path']);

            if ($size === false) {
                break;
            }

            // Ίδιο μοτίβο με το ECRM_Files::serve(): readfile χωρίς να φορτωθεί
            // όλο το αρχείο στη μνήμη.
            nocache_headers();
            header('Content-Type: ' . $doc['mime']);
            header('Content-Length: ' . $size);
            header('X-Content-Type-Options: nosniff');
            readfile($doc['path']);
            exit;
        }

        return new WP_REST_Response(['ok' => false, 'error' => 'Δεν βρέθηκε.'], 404);
    }

    /**
     * Ο κατάλογος του /extract για contract_id ή lead_id, ή null όταν η
     * αίτηση δεν λέει ποιο από τα δύο.
     *
     * @return list<array{id: int, path: string, mime: string, kind: string}>|null
     */
    private function scopedDocuments(WP_REST_Request $request): ?array
    {
        $contractId = (int) $request->get_param('contract_id');
        $leadId     = (int) $request->get_param('lead_id');

        if (($contractId > 0) === ($leadId > 0)) {
            return null;
        }

        return $leadId > 0 ? $this->leadDocuments($leadId) : $this->storedDocuments($contractId);
    }

    public function extract(WP_REST_Request $request): WP_REST_Response
    {
        // Each call costs money and takes seconds; a stuck client should not be
        // able to run up a bill.
        if (! ECRM_RateLimit::allow('extract', 60, 300)) {
            return ECRM_RateLimit::too_many();
        }

        $uploads = $request->get_file_params()['files'] ?? null;
        $rawData = $request->get_param('data');

        /*
         * Τέταρτη είσοδος: όχι έγγραφα -- ΔΕΔΟΜΕΝΑ ήδη διαβασμένα.
         *
         * Ξεχωριστό μονοπάτι, πριν καν φτάσουμε στο ζήτημα "ποια έγγραφα";
         * γιατί εδώ δεν διαβάζεται κανένα. Βλ. docblock κορυφής αρχείου και
         * CHANGELOG (171) για το γιατί υπάρχει.
         */
        if (empty($uploads) && $rawData !== null && $rawData !== '') {
            return $this->applyOnlyFromData($request);
        }

        /*
         * Δεύτερη είσοδος: έγγραφα που είναι ΗΔΗ αποθηκευμένα.
         *
         * Ως τις 27/08 δεχόταν μόνο αρχεία που μόλις ανέβηκαν, και το σχόλιο
         * στην κορυφή του αρχείου εξηγεί γιατί ήταν σωστό: τα έγγραφα δεν
         * άγγιζαν ποτέ τον δίσκο. Ο «σύνδεσμός μου» άλλαξε την πραγματικότητα
         * -- εκεί ο ΠΕΛΑΤΗΣ στέλνει τα χαρτιά του και αποθηκεύονται πριν καν
         * υπάρξει αίτηση. Χωρίς αυτή τη διαδρομή, ο πωλητής έβλεπε άδεια πεδία
         * πάνω από γεμάτο φάκελο και θα έπρεπε να τα ξανανεβάσει με το χέρι.
         *
         * Η ασφάλεια δεν χαλαρώνει: το contract_id ελέγχεται με την εμβέλεια
         * του χρήστη, και οι διαδρομές περνούν από τον έλεγχο περιορισμού του
         * FileRepository πριν διαβαστεί ένα byte.
         */
        if (empty($uploads)) {
            $contractId = (int) $request->get_param('contract_id');
            $leadId     = (int) $request->get_param('lead_id');

            /*
             * Δύο πηγές, ΠΟΤΕ μαζί. Το `lead_id` υπάρχει για την οθόνη που
             * ρωτά «να συνεχίσουμε;» ΠΡΙΝ δημιουργηθεί αίτηση: τα έγγραφα του
             * πελάτη είναι ήδη στον δίσκο με `lead_id`, και μέχρι σήμερα ο
             * εξαγωγέας δεν είχε τρόπο να τα δει χωρίς σύμβαση.
             *
             * Αν σταλούν και τα δύο, η αίτηση απορρίπτεται αντί να διαλέξει
             * το ένα σιωπηλά: δύο αναγνωριστικά σημαίνει ότι ο καλών δεν ξέρει
             * τι ζητά, και μια σιωπηλή προτεραιότητα εδώ θα ήταν ακριβώς το
             * είδος κανόνα που κανείς δεν θυμάται όταν σπάσει.
             */
            if ($contractId > 0 && $leadId > 0) {
                return new WP_REST_Response(
                    ['ok' => false, 'error' => 'Δώσε είτε contract_id είτε lead_id, όχι και τα δύο.'],
                    400
                );
            }

            if ($contractId <= 0 && $leadId <= 0) {
                return new WP_REST_Response(['ok' => false, 'error' => 'Δεν ανέβηκαν αρχεία.'], 400);
            }

            $documents = $leadId > 0
                ? $this->leadDocuments($leadId)
                : $this->storedDocuments($contractId);

            if ($documents === []) {
                return new WP_REST_Response(
                    [
                        'ok'    => false,
                        'error' => $leadId > 0
                            ? 'Δεν βρέθηκαν έγγραφα πελάτη σε αυτό το lead.'
                            : 'Δεν βρέθηκαν έγγραφα πελάτη σε αυτή την αίτηση.',
                    ],
                    404
                );
            }
        } else {
            $kinds     = (array) $request->get_param('kinds');
            $documents = [];
            $tooLarge  = false;

            foreach (self::normalise($uploads) as $index => $upload) {
                if (in_array($upload['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                    // (523) Να λέει το μέγεθος, όχι «μη υποστηριζόμενα αρχεία».
                    $tooLarge = true;
                    continue;
                }

                if (($upload['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                    continue;
                }

                $mime = self::mimeOf($upload);

                if ($mime === null) {
                    continue;
                }

                $documents[] = [
                    'path' => $upload['tmp_name'],
                    'mime' => $mime,
                    'kind' => sanitize_text_field((string) ($kinds[$index] ?? 'other')),
                ];
            }

            if ($documents === []) {
                return new WP_REST_Response(
                    [
                        'ok'    => false,
                        'error' => $tooLarge
                            ? sprintf('Το αρχείο ξεπερνά τα %dMB.', UploadCheck::limitMb((int) wp_max_upload_size()))
                            : 'Μη υποστηριζόμενα αρχεία (μόνο PDF/JPG/PNG).',
                    ],
                    400
                );
            }
        }

        // Everything above is cheap. Past this line a worker is held for as
        // long as the model takes, so the site's capacity is what decides
        // whether this request runs now or the browser tries again.
        if (! $this->gate->enter()) {
            $response = new WP_REST_Response([
                'ok'          => false,
                'queued'      => true,
                'retry_after' => $this->gate->retryAfter(),
                'error'       => 'Γίνονται ήδη αρκετές εξαγωγές. Θα ξαναδοκιμάσει αυτόματα.',
            ], 503);

            $response->header('Retry-After', (string) $this->gate->retryAfter());

            return $response;
        }

        try {
            $result = ECRM_Extractor::extract(array_slice(self::mostUsefulFirst($documents), 0, self::MAX_DOCUMENTS));
        } finally {
            // In a finally so a thrown extractor does not hold the slot until
            // the connection closes.
            $this->gate->leave();
        }

        /*
         * Το `apply` γράφει σε ΑΙΤΗΣΗ. Με `lead_id` δεν υπάρχει αίτηση ακόμα --
         * αυτό είναι ολόκληρο το νόημα της διαδρομής -- οπότε το γράψιμο
         * παραλείπεται ρητά αντί να πέσει στο `applyToRecords(0, …)`.
         *
         * Εκείνο θα επέστρεφε ούτως ή άλλως κενό (`find(0)` δίνει null), άρα
         * δεν είναι διόρθωση σφάλματος. Είναι ο ίδιος ο κανόνας γραμμένος: η
         * ασφάλεια που προκύπτει κατά τύχη από μια άλλη συνάρτηση παύει να
         * ισχύει τη μέρα που αλλάξει εκείνη.
         */
        $applyTo = (int) $request->get_param('contract_id');

        if (($result['ok'] ?? false) && $request->get_param('apply') && $applyTo > 0) {
            $result['applied'] = $this->applyToRecords(
                $applyTo,
                (array) ($result['data'] ?? [])
            );
        }

        return new WP_REST_Response($result, $result['ok'] ? 200 : 502);
    }

    /**
     * Γράφει ό,τι διάβασε το AI στον πελάτη και στη σύμβαση.
     *
     * Υπάρχει επειδή η εξαγωγή γέμιζε **πεδία φόρμας**: ζούσε στον browser
     * μέχρι να πατήσει κάποιος Αποθήκευση, οπότε η καρτέλα της αίτησης έμενε
     * άδεια. Για τον πωλητή που μόλις μετέτρεψε υποψήφιο, το να πρέπει να
     * ανοίξει τον οδηγό και να αποθηκεύσει για να δει στοιχεία που το σύστημα
     * ήδη γνωρίζει, ήταν ακριβώς ο χαμένος χρόνος που ο «σύνδεσμός μου»
     * υποτίθεται ότι εξοικονομεί.
     *
     * **Ποτέ δεν πατάει τιμή που υπάρχει.** Μόνο κενά γεμίζουν -- ίδια
     * σημασιολογία με το `keepExisting` της αυτόματης διαδρομής στη φόρμα.
     * Ό,τι έγραψε άνθρωπος νικάει ό,τι διάβασε μοντέλο, χωρίς εξαίρεση.
     *
     * Η εμβέλεια ελέγχεται σε κάθε γράψιμο ξεχωριστά, μέσα από τα ίδια
     * `update()` που χρησιμοποιεί όλη η εφαρμογή.
     *
     * @param array<string, mixed> $data
     *
     * @return list<string> Τα πεδία που όντως γράφτηκαν.
     */
    private function applyToRecords(int $contractId, array $data): array
    {
        $scope    = $this->scopes->forCurrentUser();
        $contract = $this->contracts->find($contractId, $scope);

        if ($contract === null) {
            return [];
        }

        $customerId    = (int) ($contract['customer_id'] ?? 0);
        $customer      = $customerId > 0 ? $this->customers->find($customerId, $scope) : null;
        $customerPatch = [];
        $contractPatch = [];

        /*
         * Ο σάκος `extra_json` διαβάζεται ΜΙΑ φορά, ολόκληρος, και γράφεται
         * ΜΙΑ φορά, ολόκληρος. Δεν υπάρχει «ενημέρωσε ένα κλειδί» σε στήλη
         * JSON: κάθε γράψιμο αντικαθιστά το κείμενο. Άρα ό,τι υπάρχει ήδη
         * μέσα πρέπει να επιβιώσει -- ένα `sim_number` που γράφτηκε πάνω σε
         * σάκο που δεν διαβάστηκε πρώτα θα έσβηνε σιωπηλά τις απαντήσεις του
         * εντύπου του παρόχου, χωρίς κανένα σφάλμα πουθενά.
         */
        $extra      = self::decodeExtra($contract['extra_json'] ?? null);
        $extraDirty = false;

        // (428) Ούτε κενό δεν γεμίζει πια σε ό,τι τυπώνεται σε υπογεγραμμένη
        // αίτηση (K3, απόφαση ιδιοκτήτη 19/11): θα εμφανιζόταν δίπλα στην
        // υπογραφή του πελάτη χωρίς να το έχει υπογράψει. Εκτός διαχειριστή.
        $locked = [];

        if ($this->printed !== null && ! current_user_can('manage_options')) {
            $locked = $this->printed->onSignedContractsOf($customerId);

            if (SignedFieldsLock::isSigned($contract)) {
                $own    = $this->printed->ofContract($contractId);
                $locked = array_merge($locked, $own['columns'], $own['extras']);
            }
        }

        foreach ($data as $field => $value) {
            // (460) Μόνο απλές τιμές. Το `data` της applyOnlyFromData() έρχεται
            // από τον browser· ένας πίνακας εδώ γραφόταν ως «Array» στο
            // extra_json ή χαλούσε το UPDATE του πελάτη.
            if (! is_scalar($value) && $value !== null) {
                continue;
            }

            $value = is_string($value) ? trim($value) : $value;

            if ($value === null || $value === '' || $field === 'customer_type') {
                continue;
            }

            // (460) Ίδιος έλεγχος με την κανονική αποθήκευση (ContractSaveController):
            // ένα email που διάβασε λάθος το AI («nikos@gmail,com») έμπαινε στον
            // πελάτη, και μετά ο σύνδεσμος υπογραφής δεν έφευγε ποτέ, σιωπηλά.
            if ('email' === $field && ! is_email((string) $value)) {
                continue;
            }

            if (in_array((string) $field, $locked, true)) {
                continue;
            }

            if (in_array($field, self::EXTRA_FIELDS, true)) {
                // Ίδιος κανόνας με παντού αλλού: μόνο κενά γεμίζουν. Ό,τι
                // πληκτρολόγησε άνθρωπος στο έντυπο νικά ό,τι διάβασε μοντέλο.
                if ((string) ($extra[$field] ?? '') === '') {
                    $extra[$field] = (string) $value;
                    $extraDirty    = true;
                }

                continue;
            }

            if (in_array($field, self::CONTRACT_FIELDS, true)) {
                if ((string) ($contract[$field] ?? '') === '') {
                    $contractPatch[$field] = $value;
                }

                continue;
            }

            // AUDIT 30/08: το AFM που διάβασε το AI έγραφε κατευθείαν εδώ χωρίς
            // κανέναν έλεγχο, ενώ η κανονική αποθήκευση (ContractSaveController)
            // ήδη απορρίπτει ολόκληρο το save σε μη έγκυρο ΑΦΜ. Ένα λάθος ψηφίο
            // από θολή φωτογραφία έμπαινε στη βάση πριν καν ανοίξει κανείς τη
            // φόρμα. Εδώ ΔΕΝ μπλοκάρεται όλη η εφαρμογή (θα εμπόδιζε π.χ. το
            // supply_number να γεμίσει λόγω κακού ΑΦΜ) -- απλά δεν γράφεται το
            // ΙΔΙΟ το πεδίο που απέτυχε τον έλεγχο. Ίδιος έλεγχος
            // (ECRM_Validate::afm()), ίδιος κανόνας, στενή εφαρμογή.
            if ('afm' === $field && ! ECRM_Validate::afm((string) $value)) {
                continue;
            }

            // (447) Ένας πελάτης ανά ΑΦΜ (K11). Το ΑΦΜ που διάβασε το AI
            // γέμιζε το κενό του πελάτη ακόμη κι αν ανήκε ήδη σε άλλον πελάτη,
            // και έμεναν δύο με το ίδιο ΑΦΜ, όπως ως το 444 από την καρτέλα.
            // Τότε δεν γράφεται· ο πωλητής το βλέπει στη φόρμα, που δένει στον
            // σωστό πελάτη (443).
            if ('afm' === $field) {
                $value = ECRM_Validate::digits((string) $value);
                $owner = $this->customers->findIdByAfm($scope, $value);

                if ($owner > 0 && $owner !== $customerId) {
                    continue;
                }
            }

            if ($customer !== null && (string) ($customer[$field] ?? '') === '') {
                $customerPatch[$field] = $value;
            }
        }

        // Μόνο αν όντως άλλαξε κάτι. Ένα γράψιμο που ξαναπερνά τον ίδιο σάκο
        // από το `ExtraFields::toJson()` θα άλλαζε τη σειρά των κλειδιών και
        // θα γέμιζε το ιστορικό με «άλλαξε» χωρίς να έχει αλλάξει τίποτα.
        if ($extraDirty) {
            $contractPatch['extra_json'] = ExtraFields::toJson($extra);
        }

        // Το ίδιο το JSON κρατιέται πάντα, ακόμα κι αν κανένα πεδίο δεν ήταν
        // κενό: είναι το ίχνος ελέγχου του τι διάβασε το μοντέλο και πότε.
        $contractPatch['extracted_json'] = (string) wp_json_encode($data);

        $applied = [];

        if ($customerPatch !== [] && $this->customers->update($customerId, $scope, $customerPatch)) {
            $applied = array_keys($customerPatch);
        }

        if ($this->contracts->update($contractId, $scope, $contractPatch)) {
            $applied = array_merge($applied, array_keys($contractPatch));
        }

        /*
         * Το `extra_json` δεν είναι πεδίο που αναγνωρίζει ο πωλητής -- είναι
         * το δοχείο. Στη λίστα των γραμμένων μπαίνουν τα ΚΛΕΙΔΙΑ που όντως
         * γέμισαν, ώστε το «συμπληρώθηκαν N πεδία» να μετράει το ίδιο πράγμα
         * που βλέπει στην οθόνη.
         */
        if ($extraDirty && in_array('extra_json', $applied, true)) {
            $applied = array_merge(
                array_diff($applied, ['extra_json']),
                array_values(array_intersect(self::EXTRA_FIELDS, array_keys($extra)))
            );
        }

        return array_values(array_diff($applied, ['extracted_json']));
    }

    /**
     * Ο σάκος `extra_json` ως πίνακας -- ποτέ null, ποτέ φωλιασμένος.
     *
     * Η στήλη είναι `NULL` σε κάθε σύμβαση που δεν έχει περάσει ποτέ από
     * έντυπο παρόχου, και το περιεχόμενό της γράφτηκε από άλλη διαδρομή σε
     * άλλη μέρα. Τίποτα από τα δύο δεν εγγυάται έγκυρο JSON τη στιγμή που το
     * διαβάζουμε, οπότε ό,τι δεν αποκωδικοποιείται σε πίνακα αντιμετωπίζεται
     * ως άδειος σάκος.
     *
     * @return array<string, string>
     */
    private static function decodeExtra(mixed $raw): array
    {
        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return [];
        }

        $out = [];

        foreach ($decoded as $key => $value) {
            // Ο σάκος είναι επίπεδος εξ ορισμού (`ExtraFields::toJson()`
            // ισοπεδώνει τα πάντα σε συμβολοσειρές). Ό,τι δεν είναι, δεν
            // μπήκε από εδώ και δεν το ερμηνεύουμε.
            if (is_scalar($value)) {
                $out[(string) $key] = (string) $value;
            }
        }

        return $out;
    }

    /**
     * Γράφει `data` σε μια αίτηση, χωρίς να καλέσει ξανά τον εξαγωγέα.
     *
     * Υπάρχει επειδή η ροή lead->αίτηση διαβάζει τα έγγραφα ΠΡΙΝ υπάρξει
     * σύμβαση (βλ. `leadDocuments()`) για να δείξει στον πωλητή τι βρέθηκε.
     * Χωρίς αυτή τη διαδρομή, η επιβεβαίωση θα σήμαινε μια ΔΕΥΤΕΡΗ πραγματική
     * κλήση στο μοντέλο για τα ίδια ακριβώς αρχεία -- ο `ECRM_Extractor` δεν
     * έχει cache -- διπλασιάζοντας το κόστος και τον χρόνο αναμονής σε ΚΑΘΕ
     * αίτηση. Το `data` είναι το JSON που ο browser έχει ήδη από την πρώτη
     * (και μοναδική) ανάγνωση. Δες CHANGELOG (171).
     *
     * Τα κλειδιά περνούν από `ECRM_Extractor::fields()` πριν φτάσουν στο
     * γράψιμο -- ο browser δεν επιλέγει σε ποια στήλη γράφει, ο ίδιος
     * κατάλογος πεδίων που θα επέστρεφε μια πραγματική εξαγωγή.
     */
    private function applyOnlyFromData(WP_REST_Request $request): WP_REST_Response
    {
        $contractId = (int) $request->get_param('contract_id');
        $leadId     = (int) $request->get_param('lead_id');

        if ($leadId > 0) {
            return new WP_REST_Response(
                ['ok' => false, 'error' => 'Το data εφαρμόζεται μόνο σε contract_id, όχι σε lead_id.'],
                400
            );
        }

        if ($contractId <= 0) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Χρειάζεται contract_id.'], 400);
        }

        if (! $request->get_param('apply')) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Χρειάζεται apply=1.'], 400);
        }

        $rawData = $request->get_param('data');
        $decoded = is_string($rawData) ? json_decode($rawData, true) : $rawData;

        if (! is_array($decoded)) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Μη έγκυρα δεδομένα.'], 400);
        }

        // Η ίδια απάντηση σε άγνωστη ΚΑΙ εκτός-εμβέλειας αίτηση -- δεν
        // επιβεβαιώνεται καν ότι υπάρχει, ίδια σιωπή με storedDocuments().
        if ($this->contracts->find($contractId, $this->scopes->forCurrentUser()) === null) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Δεν βρέθηκε.'], 404);
        }

        $allowedFields = array_flip(ECRM_Extractor::fields());
        $filtered      = array_intersect_key($decoded, $allowedFields);

        $applied = $this->applyToRecords($contractId, $filtered);

        return new WP_REST_Response(['ok' => true, 'applied' => $applied, 'extracted' => false], 200);
    }

    /**
     * Έγγραφα ήδη αποθηκευμένα σε μια αίτηση που ο χρήστης έχει δικαίωμα να δει.
     *
     * Η εμβέλεια ελέγχεται ΕΔΩ και όχι στο UI: το contract_id έρχεται από τον
     * browser και δεν αποδεικνύει τίποτα. Αίτηση εκτός εμβέλειας απαντά όπως
     * και ανύπαρκτη -- δεν επιβεβαιώνεται καν ότι υπάρχει.
     *
     * @return list<array{id: int, path: string, mime: string, kind: string}>
     */
    private function storedDocuments(int $contractId): array
    {
        if ($this->contracts->find($contractId, $this->scopes->forCurrentUser()) === null) {
            return [];
        }

        return $this->files->extractableForContract(
            $contractId,
            self::extractableKinds(),
            self::ALLOWED_MIMES
        );
    }

    /**
     * Έγγραφα που ο πελάτης έστειλε σε ένα lead, πριν υπάρξει αίτηση.
     *
     * Ίδιος έλεγχος εμβέλειας με την `storedDocuments()`, ίδια σιωπή: lead
     * εκτός εμβέλειας απαντά όπως και ανύπαρκτο. Το `lead_id` έρχεται από τον
     * browser και δεν αποδεικνύει τίποτα -- ο μόνος κριτής είναι το
     * `LeadRepository::find()` με το `UserScope` του συνδεδεμένου.
     *
     * @return list<array{id: int, path: string, mime: string, kind: string}>
     */
    private function leadDocuments(int $leadId): array
    {
        if ($this->leads->find($leadId, $this->scopes->forCurrentUser()) === null) {
            return [];
        }

        return $this->files->extractableForLead(
            $leadId,
            self::extractableKinds(),
            self::ALLOWED_MIMES
        );
    }

    /**
     * The declared type when we accept it, otherwise what the extension says.
     *
     * Browsers report inconsistent types for the same file, so a rejected
     * declaration is worth a second look before the document is discarded.
     *
     * @param array<string, mixed> $upload
     */
    private static function mimeOf(array $upload): ?string
    {
        $declared = (string) ($upload['type'] ?? '');

        if (in_array($declared, self::ALLOWED_MIMES, true)) {
            return $declared;
        }

        $guessed = wp_check_filetype((string) ($upload['name'] ?? ''))['type'] ?? '';

        return in_array($guessed, self::ALLOWED_MIMES, true) ? $guessed : null;
    }

    /**
     * @param array<string, mixed> $uploads
     *
     * @return list<array<string, mixed>>
     */
    private static function normalise(array $uploads): array
    {
        if (! is_array($uploads['name'] ?? null)) {
            return [$uploads];
        }

        $out = [];

        foreach (array_keys($uploads['name']) as $index) {
            $out[] = [
                'name'     => $uploads['name'][$index] ?? '',
                'type'     => $uploads['type'][$index] ?? '',
                'tmp_name' => $uploads['tmp_name'][$index] ?? '',
                'error'    => $uploads['error'][$index] ?? UPLOAD_ERR_OK,
            ];
        }

        return $out;
    }
}
