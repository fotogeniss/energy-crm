<?php

/**
 * GET  /team       direct reports, with contract counts
 * POST /team       add a member (creates the WordPress account)
 * GET  /team/{id}  one member's card: KPIs, recent contracts, downline
 * POST /team/{id}  enable, disable, or detach a member
 * GET  /network    sub-partners, who run teams of their own
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Http;

use EnergyCRM\Access\Capability;
use EnergyCRM\Access\ProviderVisibility;
use EnergyCRM\Access\Roles;
use EnergyCRM\Access\ScopeResolver;
use EnergyCRM\Access\UserScope;
use ECRM_Commissions;
use ECRM_DB;
use ECRM_Notifications;
use EnergyCRM\Domain\Commission\CommissionAmount;
use EnergyCRM\Domain\Contract\ContractStatus;
use EnergyCRM\Domain\Profile\CompanyEditor;
use EnergyCRM\Domain\Security\PasswordPolicy;
use EnergyCRM\Infrastructure\ProfilePhoto;
use EnergyCRM\Infrastructure\TeamInvite;
use EnergyCRM\Infrastructure\UserProfile;
use EnergyCRM\Persistence\CommissionRepository;
use EnergyCRM\Persistence\ContractRepository;
use EnergyCRM\Persistence\LeadRepository;
use EnergyCRM\Persistence\PartnerCardRepository;
use EnergyCRM\Persistence\TaskRepository;
use EnergyCRM\Persistence\TeamRepository;
use EnergyCRM\Providers\Domain\ProviderAccess;
use EnergyCRM\Providers\Persistence\ProviderGrantRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;

final class TeamController implements Controller
{
    public function __construct(
        private readonly ScopeResolver $scopes,
        private readonly TeamRepository $team,
        private readonly ContractRepository $contracts,
        private readonly LeadRepository $leads,
        private readonly TaskRepository $tasks,
        private readonly PartnerCardRepository $card,
        private readonly CommissionRepository $commissions,
        private readonly TeamInvite $invite,
        private readonly ProviderVisibility $providerAccess,
        private readonly ProviderGrantRepository $grants,
    ) {
    }

    public function routes(): void
    {
        $manager = Guards::needs(Capability::MANAGE_TEAM);

        register_rest_route(Router::NAMESPACE, '/team', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'index'],
                'permission_callback' => Guards::crmUser(),
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'create'],
                'permission_callback' => $manager,
                'args'                => [
                    'name' => [
                        'type'              => 'string',
                        'required'          => true,
                        'minLength'         => 1,
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    'email' => [
                        'type'              => 'string',
                        'required'          => true,
                        'format'            => 'email',
                        'sanitize_callback' => 'sanitize_email',
                    ],
                    'role' => [
                        'type'    => 'string',
                        'default' => Roles::SELLER,
                        // (496) Supervisor: μόνο ο διαχειριστής, από τις «Ομάδες».
                        'enum'    => [Roles::SELLER, Roles::PARTNER, Roles::SUPERVISOR],
                    ],
                    // Ποιους παρόχους θα βλέπει (278). Προαιρετικό: χωρίς
                    // αυτό παίρνει όσους βλέπει αυτός που τον φτιάχνει -- ίδια
                    // προεπιλογή με τη φόρμα, όπου είναι όλοι τσεκαρισμένοι.
                    'provider_ids' => [
                        'type'  => 'array',
                        'items' => ['type' => 'integer'],
                    ],
                    // (458) Επωνυμία: τη γράφει μόνο ο διαχειριστής (CompanyEditor).
                    'company' => [
                        'type'              => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                    // (474) «Κάτω από»: μόνο ο διαχειριστής, ένας ενεργός
                    // Συνεργάτης. 0 = στην ομάδα αυτού που τον φτιάχνει.
                    'manager_id' => [
                        'type'    => 'integer',
                        'default' => 0,
                    ],
                    // (480) Προαιρετικός κωδικός από αυτόν που φτιάχνει το
                    // μέλος: τότε δεν φεύγει email πρόσκλησης. Χωρίς sanitize·
                    // ένας κωδικός ελέγχεται όπως είναι (PasswordPolicy).
                    'password' => [
                        'type'    => 'string',
                        'default' => '',
                    ],
                ],
            ],
        ]);

        // (458) Η επωνυμία ενός μέλους από την καρτέλα του: μόνο ο διαχειριστής.
        // Ο ίδιος την αλλάζει από το προφίλ του (POST /me/profile).
        register_rest_route(Router::NAMESPACE, '/team/(?P<id>\d+)/company', [
            'methods'             => 'POST',
            'callback'            => [$this, 'company'],
            'permission_callback' => static fn (): bool => current_user_can('manage_options'),
            'args'                => [
                'id'      => ['type' => 'integer', 'required' => true],
                'company' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);

        // Δύο μέθοδοι στην ίδια διαδρομή, με ΔΙΑΦΟΡΕΤΙΚΟ φύλακα ο καθένας —
        // και αυτός είναι όλος ο λόγος που η δήλωση άλλαξε σχήμα. Το POST
        // αλλάζει την ομάδα και θέλει MANAGE_TEAM. Το GET μόνο διαβάζει, και
        // ένας πωλητής πρέπει να μπορεί να δει την καρτέλα του: αν φορούσε τον
        // ίδιο φύλακα, η οθόνη θα ήταν κλειστή σε όλους εκτός από τον μάνατζερ.
        // Ποιον ΣΥΓΚΕΚΡΙΜΕΝΑ επιτρέπεται να δει το κρίνει η show(), με το scope.
        register_rest_route(Router::NAMESPACE, '/team/(?P<id>\d+)', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'show'],
                'permission_callback' => Guards::crmUser(),
                'args'                => [
                    'id' => ['type' => 'integer', 'required' => true],
                ],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'update'],
                'permission_callback' => $manager,
                'args'                => [
                    'id' => ['type' => 'integer', 'required' => true],
                    'op' => ['type' => 'string', 'required' => true, 'enum' => ['toggle', 'remove', 'promote']],
                ],
            ],
        ]);

        register_rest_route(Router::NAMESPACE, '/network', [
            'methods'             => 'GET',
            'callback'            => [$this, 'network'],
            'permission_callback' => Guards::crmUser(),
        ]);

        // Ίδια δεδομένα με το «Της ομάδας σου» section του email digest (197)
        // -- τώρα και μέσα στο CRM, όχι μόνο σε email που μπορεί να χαθεί σε
        // ένα inbox. MANAGE_TEAM, ίδιο δικαίωμα με το POST /team από πάνω: αν
        // δεν διαχειρίζεσαι ομάδα, δεν υπάρχει «της ομάδας σου» να δεις.
        register_rest_route(Router::NAMESPACE, '/team/escalations', [
            'methods'             => 'GET',
            'callback'            => [$this, 'escalations'],
            'permission_callback' => $manager,
        ]);
    }

    public function index(): WP_REST_Response
    {
        $actor   = $this->scopes->forCurrentUser()->actorId();
        $members = $this->team->directReportsOf($actor);
        $roles   = Roles::matrix();

        // Sub-partners run teams of their own and belong under /network.
        $staff = array_values(array_filter(
            $members,
            static fn (WP_User $u): bool => ! in_array(Roles::PARTNER, (array) $u->roles, true)
        ));

        $staffIds  = array_map(static fn (WP_User $u): int => (int) $u->ID, $staff);
        $counts    = $this->team->contractCounts($staffIds);
        $companies = UserProfile::companies($staffIds);

        $out = array_map(
            function (WP_User $user) use ($roles, $counts, $companies): array {
                $role = $this->crmRoleOf($user);

                return [
                    'id'         => (int) $user->ID,
                    'name'       => $user->display_name,
                    'company'    => $companies[(int) $user->ID] ?? '',
                    'email'      => $user->user_email,
                    'role'       => $role,
                    'role_label' => $roles[$role]['label'] ?? '—',
                    'active'     => ! $this->team->isDisabled((int) $user->ID),
                    'contracts'  => $counts[(int) $user->ID] ?? 0,
                    // (382) Η φωτογραφία προφίλ, ή '' (τότε τα αρχικά).
                    'photo_url'  => ProfilePhoto::url((int) $user->ID),
                ];
            },
            $staff
        );

        return new WP_REST_Response([
            'ok'         => true,
            'members'    => $out,
            'can_manage' => current_user_can(Capability::MANAGE_TEAM),
            'can_company' => current_user_can('manage_options'),
            // (474) «Κάτω από» στη φόρμα νέου πωλητή: μόνο ο διαχειριστής.
            'managers'   => current_user_can('manage_options') ? $this->team->activeWithRole(Roles::PARTNER) : [],
            'roles'      => array_map(static fn (array $r): string => $r['label'], $roles),
        ], 200);
    }

    /**
     * Οι αδρανείς συμβάσεις της ομάδας -- ίδιο υπολογισμό με το «Της ομάδας
     * σου» section του email digest (`ECRM_Notifications::escalations()`),
     * φιλτραρισμένο στον τρέχοντα προϊστάμενο. Flat λίστα -- η ομαδοποίηση
     * ανά συνεργάτη γίνεται στο frontend, όχι εδώ, ίδιο μοτίβο με το
     * needsAttention()/attention_extra του dashboard.
     */
    public function escalations(): WP_REST_Response
    {
        $actor = $this->scopes->forCurrentUser()->actorId();
        $rows  = class_exists(ECRM_Notifications::class) ? ECRM_Notifications::escalations() : [];

        return new WP_REST_Response([
            'ok'   => true,
            'days' => class_exists(ECRM_Notifications::class) ? ECRM_Notifications::escalation_days() : 0,
            'rows' => $rows[$actor] ?? [],
        ], 200);
    }

    /**
     * Η καρτέλα ενός μέλους: τέσσερις δείκτες, οι τελευταίες συμβάσεις, η ομάδα του.
     *
     * ## Ποιος επιτρέπεται να τη δει
     *
     * `$scope->includes($member)` — δηλαδή ο ίδιος ο άνθρωπος, όποιος τον έχει
     * στο υποδέντρο του, και ο διαχειριστής. ΟΧΙ `reportsDirectlyTo()`, που
     * χρησιμοποιεί η update(): εκείνη αλλάζει την ομάδα και είναι σωστό να
     * φτάνει ένα επίπεδο, ενώ εδώ διαβάζουμε. Το ίδιο το αρχείο το γράφει στην
     * update(): «visibility runs deeper than authority».
     *
     * Επιστρέφεται 404 και όχι 403 όταν ο άλλος είναι εκτός εμβέλειας. Ένα 403
     * θα επιβεβαίωνε ότι το μέλος υπάρχει — δηλαδή θα άφηνε να μετρηθεί το
     * μέγεθος της εταιρείας δοκιμάζοντας αριθμούς.
     *
     * ## Γιατί κάθε δείκτης κουβαλά τον παρονομαστή του
     *
     * Βλ. PartnerCardRepository: «78%» χωρίς το «21 από 27» δεν είναι μέτρηση.
     */
    public function show(WP_REST_Request $request): WP_REST_Response
    {
        $scope  = $this->scopes->forCurrentUser();
        $member = (int) $request['id'];

        if (! $scope->includes($member)) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Δεν βρέθηκε.'], 404);
        }

        $user = get_userdata($member);

        if (! $user) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Δεν βρέθηκε.'], 404);
        }

        // Οι ημερομηνίες βγαίνουν ΕΔΩ και περνούν στο repository, ώστε εκείνο
        // να μένει χωρίς ρολόι και να μπορεί να δοκιμαστεί. Ώρα site, όπως
        // γράφει και το created_at — βλ. TeamActivityRepository.
        //
        // ΜΕ ΑΡΙΘΜΗΤΙΚΗ, ΟΧΙ ΜΕ strtotime/gmdate. Το `current_time()` δίνει ώρα
        // site· το `gmdate()` μορφοποιεί σε UTC. Ανακατεμένα, ο «προηγούμενος
        // μήνας» μετατοπίζεται όσο η ζώνη του site — και την πρώτη ή την
        // τελευταία μέρα του μήνα αλλάζει μήνα ολόκληρο, σιωπηλά. Είναι η ίδια
        // παγίδα με το signed_at της (72), από την ανάποδη. Δύο ακέραιοι δεν
        // έχουν ζώνη ώρας.
        $year  = (int) current_time('Y');
        $month = (int) current_time('n');

        $prevYear  = 1 === $month ? $year - 1 : $year;
        $prevMonth = 1 === $month ? 12 : $month - 1;

        $monthStart = sprintf('%04d-%02d-01 00:00:00', $year, $month);
        $prevStart  = sprintf('%04d-%02d-01 00:00:00', $prevYear, $prevMonth);

        $counts  = $this->card->monthlyCounts($scope, $member, $monthStart, $prevStart);
        $success = $this->card->successCounts(
            $scope,
            $member,
            ECRM_DB::payable_statuses(),
            self::terminalStatuses()
        );
        $sign = $this->card->daysToSign($scope, $member);

        $roles = Roles::matrix();
        $role  = $this->crmRoleOf($user);

        // (318) Το Back office βλέπει κάθε καρτέλα (VIEW_ALL) αλλά κανένα
        // ποσό: χωρίς VIEW_COMMISSIONS τα δύο πεδία έρχονται null και η
        // οθόνη κρύβει το πλακίδιο και την κάρτα «Προμήθεια · ανά σύμβαση».
        $money = current_user_can(Capability::VIEW_COMMISSIONS);

        $managerId = $this->team->managerOf($member);
        $canMove   = current_user_can('manage_options') && ! user_can($member, 'manage_options') && $role !== '';
        $canAddBelow = current_user_can('manage_options') && $role === Roles::PARTNER;

        return new WP_REST_Response([
            'ok'     => true,
            'member' => [
                'id'         => $member,
                'name'       => $user->display_name,
                'company'    => UserProfile::company($member),
                'email'      => $user->user_email,
                'role'       => $role,
                'role_label' => $roles[$role]['label'] ?? '—',
                'active'     => ! $this->team->isDisabled($member),
                'is_self'    => $member === $scope->actorId(),
                // (458) Από την καρτέλα, μόνο ο διαχειριστής· ο ίδιος από το προφίλ.
                'can_company' => current_user_can('manage_options'),
                // (474) Σε ποιον ανήκει, και (μόνο ο διαχειριστής) σε ποιους
                // μπορεί να μετακινηθεί. Ο ίδιος ο διαχειριστής δεν μετακινείται.
                'manager_id'   => $managerId,
                'manager_name' => $this->nameOf($managerId),
                'managers'     => $canMove ? $this->team->activeWithRole(Roles::PARTNER) : [],
                'can_move'     => $canMove,
                // (476) «Κάτω δίκτυο» συνεργάτη: προσθήκη υπάρχοντος ή νέου
                // πωλητή από κάτω του. Μόνο ο διαχειριστής.
                'can_add_below' => $canAddBelow,
                'joined'     => $user->user_registered,
                'photo_url'  => ProfilePhoto::url($member),
            ],
            'kpi' => [
                'month'      => $counts,
                'success'    => $success,
                'sign'       => $sign,
                'commission' => $money ? $this->commissionTotals($scope, $member) : null,
            ],
            'recent'          => $this->recent($scope, $member),
            'commission_rows' => $money ? $this->commissionRows($scope, $member) : null,
            'downline'        => $this->downline($member),
            'available_sellers' => $canAddBelow ? $this->sellersNotUnder($member) : [],
            'statuses'        => ContractStatus::labels(),
        ], 200);
    }

    /**
     * Ό,τι έχει κερδίσει ο συνεργάτης, με το ίδιο ερώτημα και τον ίδιο
     * υπολογισμό που βλέπει και η οθόνη «Προμήθειες».
     *
     * Δεν αθροίζεται εδώ τίποτα με το χέρι: τα ποσά βγαίνουν από το
     * ECRM_Commissions, που κατέχει τους κανόνες, μέσω του CommissionAmount.
     * Αν κάποτε αλλάξει ο κανόνας, οι δύο οθόνες αλλάζουν μαζί ή καμία — και
     * αυτό είναι το ζητούμενο όταν μιλάμε για λεφτά.
     *
     * @return array{total: float, unpaid: float, count: int}
     */
    private function commissionTotals(UserScope $scope, int $member): array
    {
        $total  = 0.0;
        $unpaid = 0.0;
        $count  = 0;

        foreach ($this->commissions->payable($scope, ECRM_DB::payable_statuses(), 2000, $member) as $row) {
            $amount = CommissionAmount::of($row, [ECRM_Commissions::class, 'amount_for']);
            $total += $amount;
            $count++;

            if (($row['payout_status'] ?? '') !== 'paid') {
                $unpaid += $amount;
            }
        }

        return [
            'total'  => round($total, 2),
            'unpaid' => round($unpaid, 2),
            'count'  => $count,
        ];
    }

    /**
     * Οι πιο πρόσφατες γραμμές πίσω από το `commissionTotals()` παραπάνω —
     * build queue 07, `docs/UI-COMMISSIONS-ROWS.html` (§1.8, εγκρίθηκε 25/08).
     *
     * Ίδιο σχήμα γραμμής με το `CommissionsController::index()`
     * (`code`/`customer`/`provider`/`amount`/`paid`) επίτηδες — δεύτερη
     * εκδοχή του ίδιου «πόσο βγάζει μια σύμβαση» θα αποκλίνει αργά ή γρήγορα.
     *
     * Όριο 10 εδώ, ΟΧΙ στο `commissionTotals()`: το σύνολο πρέπει να μένει
     * σωστό πάνω στο πλήρες σύνολο (όριο 2000, όπως ήδη κάνει το
     * `commissionTotals()`) — μόνο η ΛΙΣΤΑ που φαίνεται περιορίζεται.
     *
     * @return list<array{code: string, customer: string, provider: string, amount: float, paid: bool}>
     */
    private function commissionRows(UserScope $scope, int $member): array
    {
        $out = [];

        foreach ($this->commissions->payable($scope, ECRM_DB::payable_statuses(), 10, $member) as $row) {
            $amount   = CommissionAmount::of($row, [ECRM_Commissions::class, 'amount_for']);
            $customer = $row['company_name']
                ?: trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));

            $out[] = [
                'code'     => (string) $row['code'],
                'customer' => $customer !== '' ? $customer : '—',
                'provider' => $row['provider_name'] ?: '—',
                'logo'     => (string) ($row['provider_logo'] ?? ''),
                'amount'   => round($amount, 2),
                'paid'     => ($row['payout_status'] ?? '') === 'paid',
            ];
        }

        return $out;
    }

    /**
     * Οι τελευταίες συμβάσεις, με το όνομα πελάτη ήδη συντεθειμένο.
     *
     * @return list<array<string, mixed>>
     */
    private function recent(UserScope $scope, int $member): array
    {
        $out = [];

        foreach ($this->card->recentContracts($scope, $member) as $row) {
            $name = (string) ($row['company_name'] ?? '');

            if ($name === '') {
                $name = trim(((string) ($row['first_name'] ?? '')) . ' ' . ((string) ($row['last_name'] ?? '')));
            }

            $out[] = [
                'id'       => (int) $row['id'],
                'code'     => (string) ($row['code'] ?? ''),
                'customer' => $name !== '' ? $name : '—',
                'provider' => (string) ($row['provider_name'] ?? '') ?: '—',
                'logo'     => (string) ($row['provider_logo'] ?? ''),
                'status'   => (string) $row['status'],
                'updated'  => (string) $row['updated_at'],
            ];
        }

        return $out;
    }

    /**
     * Η ομάδα του ίδιου του μέλους, ένα επίπεδο κάτω.
     *
     * @return list<array<string, mixed>>
     */
    private function downline(int $member): array
    {
        $children = $this->team->directReportsOf($member);
        $ids      = array_map(static fn (WP_User $u): int => (int) $u->ID, $children);
        $counts    = $this->team->contractCounts($ids);
        $companies = UserProfile::companies($ids);

        return array_map(
            fn (WP_User $u): array => [
                'id'         => (int) $u->ID,
                'name'       => $u->display_name,
                'company'    => $companies[(int) $u->ID] ?? '',
                'contracts'  => $counts[(int) $u->ID] ?? 0,
                // (477) Ο ρόλος δίπλα στο όνομα, στο «Κάτω δίκτυο».
                // (491) Ο πωλητής εδώ λέγεται «Υποσυνεργάτης».
                'role_label' => Roles::labelInDownline($this->crmRoleOf($u)),
            ],
            $children
        );
    }

    /**
     * Οι καταστάσεις που μετράνε ως «έκλεισε και δεν πληρώνει».
     *
     * Βγαίνουν από το ίδιο το ContractStatus::isTerminal() και δεν γράφονται
     * ως λίστα εδώ: μια δέκατη τρίτη κατάσταση αύριο πρέπει να μπει σε ΕΝΑ
     * σημείο, όχι σε δύο που θα αποκλίνουν σιωπηλά.
     *
     * @return list<string>
     */
    private static function terminalStatuses(): array
    {
        $out = [];

        foreach (ContractStatus::cases() as $status) {
            if ($status->isTerminal()) {
                $out[] = $status->value;
            }
        }

        return $out;
    }

    /**
     * Ο κωδικός δεν φεύγει ποτέ πια σε καθαρό κείμενο — ούτε στην απάντηση
     * του API, ούτε σε email. Παράγεται τυχαίος, αγνώστος και στον ίδιο τον
     * manager, και το νέο μέλος παίρνει σύνδεσμο ορισμού κωδικού μέσω
     * TeamInvite (ίδιο μονοπάτι με το «ξέχασα τον κωδικό» του ίδιου του
     * WordPress — 24ωρη λήξη από τον πυρήνα, καμία δική μας σελίδα).
     *
     * Το `invited` στην απάντηση λέει αν στάλθηκε το email — ΟΧΙ αν
     * παραλήφθηκε. Αν είναι false (π.χ. δεν έχει ρυθμιστεί ακόμα SMTP στην
     * παραγωγή), ο λογαριασμός υπάρχει κανονικά, απλά ο manager πρέπει να
     * δώσει το σύνδεσμο με άλλο τρόπο μέχρι να λυθεί το SMTP.
     */
    public function create(WP_REST_Request $request): WP_REST_Response
    {
        $email = (string) $request['email'];

        // (496) Νέος Supervisor (από τις «Ομάδες»): μόνο ο διαχειριστής.
        $supervisor = (string) $request['role'] === Roles::SUPERVISOR;

        if ($supervisor && ! current_user_can('manage_options')) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Supervisor φτιάχνει μόνο ο διαχειριστής.'], 403);
        }

        if (email_exists($email)) {
            return new WP_REST_Response(
                ['ok' => false, 'error' => 'Υπάρχει ήδη χρήστης με αυτό το email.'],
                409
            );
        }

        // Πριν φτιαχτεί ο λογαριασμός: μια άρνηση εδώ δεν πρέπει να αφήνει πίσω
        // της χρήστη χωρίς παρόχους.
        $scope     = $this->scopes->forCurrentUser();
        $manager   = $this->managerFor((int) $request['manager_id'], $scope->actorId());

        if ($manager instanceof WP_REST_Response) {
            return $manager;
        }

        $editable  = $this->providerAccess->editableBy($scope);
        $requested = $request->has_param('provider_ids')
            ? array_map('intval', (array) $request['provider_ids'])
            : $editable;

        if (! ProviderAccess::only($editable)->covers($requested)) {
            return new WP_REST_Response(
                ['ok' => false, 'error' => 'Δεν μπορείς να δώσεις πάροχο που δεν έχεις ο ίδιος.'],
                422
            );
        }

        // «Τουλάχιστον ένας» -- εκτός αν δεν έχει κανέναν ούτε αυτός που τον
        // φτιάχνει (π.χ. καινούργια εγκατάσταση χωρίς παρόχους): τότε δεν έχει
        // τι να διαλέξει, και το να μην μπορεί να προσθέσει άνθρωπο δεν βοηθά.
        if ($editable !== [] && ProviderAccess::only($requested)->ids() === []) {
            return new WP_REST_Response(
                ['ok' => false, 'error' => 'Διάλεξε τουλάχιστον έναν πάροχο.'],
                422
            );
        }

        // (480) Ο κωδικός που έδωσε, ή τυχαίος όπως πριν. Ελέγχεται ΠΡΙΝ
        // φτιαχτεί ο λογαριασμός (K10): άρνηση = κανένας λογαριασμός.
        $chosen = (string) $request['password'];

        if ($chosen !== '') {
            $problem = PasswordPolicy::problem($chosen, [$email, (string) $request['name']]);

            if ($problem !== null) {
                return new WP_REST_Response(['ok' => false, 'error' => $problem], 422);
            }
        }

        $password = $chosen !== '' ? $chosen : wp_generate_password(20, true);

        $username = sanitize_user(
            current(explode('@', $email)) . '_' . wp_rand(100, 999),
            true
        );

        $userId = wp_insert_user([
            'user_login'   => $username,
            'user_email'   => $email,
            'user_pass'    => $password,
            'display_name' => (string) $request['name'],
            'role'         => (string) $request['role'],
        ]);

        if ($userId instanceof WP_Error) {
            return new WP_REST_Response(['ok' => false, 'error' => $userId->get_error_message()], 400);
        }

        $this->team->attach($userId, $manager);

        // (496) Ο Supervisor δεν πουλά: τι βλέπει το ορίζουν η ομάδα του και η
        // λίστα «Πάροχοι που βλέπει» (468), όχι λίστα πώλησης.
        if (! $supervisor) {
            $this->grants->set($userId, $requested);
        }

        // (458) Επωνυμία μόνο από διαχειριστή· από άλλον αγνοείται σιωπηλά
        // (η φόρμα του δεν έχει καν το πεδίο).
        $company = trim((string) ($request['company'] ?? ''));

        if ($company !== '' && CompanyEditor::may($scope->actorId(), $userId, current_user_can('manage_options'))) {
            UserProfile::save($userId, ['company' => $company]);
        }

        // (480) Με δικό του κωδικό, ο λογαριασμός είναι έτοιμος: ο κωδικός
        // δίνεται στο μέλος από αυτόν που τον έφτιαξε, χωρίς email.
        $invited = $chosen === '' && $this->invite->send($userId, (string) $request['name']);

        return new WP_REST_Response([
            'ok'       => true,
            'id'       => $userId,
            'username' => $username,
            'invited'  => $invited,
            'password_set' => $chosen !== '',
        ], 200);
    }

    /**
     * (474) Σε ποιον μπαίνει ο νέος πωλητής. Χωρίς επιλογή, στην ομάδα αυτού
     * που τον φτιάχνει (όπως πάντα). Άλλον προϊστάμενο διαλέγει μόνο ο
     * διαχειριστής, και μόνο έναν ενεργό Συνεργάτη.
     */
    private function managerFor(int $requested, int $actor): int|WP_REST_Response
    {
        if ($requested <= 0 || $requested === $actor) {
            return $actor;
        }

        if (! current_user_can('manage_options')) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Μόνο ο διαχειριστής διαλέγει Συνεργάτη.'], 403);
        }

        if (! in_array($requested, array_column($this->team->activeWithRole(Roles::PARTNER), 'id'), true)) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Μπαίνει μόνο κάτω από ενεργό Συνεργάτη.'], 422);
        }

        return $requested;
    }

    public function update(WP_REST_Request $request): WP_REST_Response
    {
        $actor  = $this->scopes->forCurrentUser()->actorId();
        $member = (int) $request['id'];

        // Direct reports only: a manager administers their own team, not the
        // whole downline. Visibility runs deeper than authority here.
        if (! $this->team->reportsDirectlyTo($member, $actor)) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Δεν ανήκει στην ομάδα σου.'], 403);
        }

        // (414) Διαχειριστής που βρέθηκε κάτω από συνεργάτη δεν απενεργοποιείται,
        // δεν αφαιρείται και δεν «προάγεται» από εκείνον: το set_role() της
        // προαγωγής θα του αφαιρούσε τον ρόλο διαχειριστή.
        if (user_can($member, 'manage_options')) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Ο διαχειριστής δεν αλλάζει από την Ομάδα.'], 403);
        }

        if ($request['op'] === 'promote') {
            return $this->promote($member);
        }

        if ($request['op'] === 'remove') {
            // Πρώτα φεύγει η δουλειά του, μετά ο ίδιος. Ανάποδη σειρά και το
            // `detach()` θα τον είχε ήδη βγάλει από το scope, οπότε η μεταφορά
            // δεν θα έβρισκε τίποτα να μετακινήσει.
            //
            // Συμβάσεις, leads, ανοιχτές εργασίες, παιδιά -- όλα πάνε στον από
            // πάνω του, που είναι αυτός που κάνει την ενέργεια: ίδια λίστα με το
            // DepartingUser::handOverEverything() (src/Access), που καλύπτει την
            // ΑΛΛΗ διαδρομή προς έξοδο -- Χρήστες → Διαγραφή στο ίδιο το
            // WordPress. Μέχρι 06/09 αυτό εδώ, το επίσημο κουμπί «Αφαίρεση» της
            // οθόνης Ομάδας, μετέφερε μόνο συμβάσεις και παιδιά -- τα leads κι οι
            // ανοιχτές εργασίες έμεναν πάνω σε λογαριασμό πλέον χωρίς
            // προϊστάμενο, δηλαδή αόρατα σε όλους εκτός διαχειριστή: ΑΚΡΙΒΩΣ το
            // «leads που κανείς δεν θα ξανατηλεφωνήσει» εύρημα 5 της
            // DepartingUser, μέσα από την υποτιθέμενα σωστή διαδρομή.
            $scope     = $this->scopes->forCurrentUser();
            $contracts = $this->contracts->handOver($member, $actor, $scope);
            $leads     = $this->leads->handOver($member, $actor, $scope);
            $tasks     = $this->tasks->handOverOpen($member, $actor);
            $members   = $this->team->reparentChildren($member, $actor);

            $this->team->detach($member);

            return new WP_REST_Response([
                'ok'        => true,
                'removed'   => true,
                'contracts' => $contracts,
                'leads'     => $leads,
                'tasks'     => $tasks,
                'members'   => $members,
            ], 200);
        }

        $wasDisabled = $this->team->isDisabled($member);
        $this->team->setDisabled($member, ! $wasDisabled);

        // (442) Απόφαση ιδιοκτήτη 21/11: με την απενεργοποίηση, οι ανοιχτές
        // εργασίες και τα ανοιχτά leads πάνε σε αυτόν που τον απενεργοποίησε.
        // Οι αιτήσεις μένουν στον ίδιο (η προμήθεια είναι δική του). Στην
        // επανενεργοποίηση δεν γυρίζουν πίσω: τα έχει πια κάποιος άλλος.
        $moved = ['tasks' => 0, 'leads' => 0];

        if (! $wasDisabled) {
            $moved['tasks'] = $this->tasks->handOverOpen($member, $actor);
            $moved['leads'] = $this->leads->handOverOpen($member, $actor);
        }

        return new WP_REST_Response(['ok' => true, 'active' => $wasDisabled] + $moved, 200);
    }

    /**
     * Πωλητής -> Συνεργάτης. Ό,τι μπορούσε να κάνει πριν, το μπορεί ακόμα — ο
     * Συνεργάτης έχει υπερσύνολο δικαιωμάτων του Πωλητή σε όλο το
     * `Roles::matrix()` — και επιπλέον αποκτά `MANAGE_TEAM`, δηλαδή τη δική
     * του downline (`docs/UI-TEAM-MERGE-PROMOTE.html`, §1.8, εγκρίθηκε
     * 25/08).
     *
     * ## Η θέση στο δέντρο δεν κουνιέται
     *
     * `set_role()` αλλάζει μόνο `wp_user.roles` — δεν αγγίζει καθόλου το
     * `NetworkRepository` (ξεχωριστό, materialized path). Το μέλος παραμένει
     * ακριβώς εκεί που ήταν στο δίκτυο, στη downline του manager που το
     * προήγαγε, ό,τι κι αν χτίσει από κάτω του μετά. Αυτό ήταν ρητό ερώτημα
     * του ιδιοκτήτη πριν το mockup, όχι υπόθεση εργασίας.
     *
     * Μετά την προαγωγή το μέλος εξαφανίζεται από αυτή τη λίστα και
     * εμφανίζεται στο `/network` — όχι με νέα λογική εδώ, απλώς επειδή το
     * `index()` ήδη φιλτράρει έξω όποιον έχει `Roles::PARTNER` («Sub-partners
     * run teams of their own and belong under /network»), και το `network()`
     * ήδη φιλτράρει μέσα ακριβώς αυτό.
     */
    private function promote(int $member): WP_REST_Response
    {
        $user = get_userdata($member);

        if (! $user) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Δεν βρέθηκε.'], 404);
        }

        if ($this->crmRoleOf($user) === Roles::PARTNER) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Είναι ήδη Συνεργάτης.'], 409);
        }

        $user->set_role(Roles::PARTNER);

        return new WP_REST_Response(['ok' => true, 'promoted' => true], 200);
    }

    /**
     * (458) Η επωνυμία ενός μέλους, από τον διαχειριστή. Κενό = σβήνεται.
     */
    public function company(WP_REST_Request $request): WP_REST_Response
    {
        $member = (int) $request['id'];
        $actor  = get_current_user_id();

        if (! get_userdata($member) || ! CompanyEditor::may($actor, $member, current_user_can('manage_options'))) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Δεν βρέθηκε.'], 404);
        }

        $profile = UserProfile::save($member, ['company' => (string) $request['company']]);

        return new WP_REST_Response(['ok' => true, 'company' => (string) $profile['company']], 200);
    }

    public function network(): WP_REST_Response
    {
        $actor    = $this->scopes->forCurrentUser()->actorId();
        $partners = array_values(array_filter(
            $this->team->directReportsOf($actor),
            static fn (WP_User $u): bool => in_array(Roles::PARTNER, (array) $u->roles, true)
        ));

        $partnerIds = array_map(static fn (WP_User $u): int => (int) $u->ID, $partners);
        $counts     = $this->team->contractCounts($partnerIds);
        $companies  = UserProfile::companies($partnerIds);

        return new WP_REST_Response([
            'ok'          => true,
            'can_company' => current_user_can('manage_options'),
            // (476) «Κάτω από» στο «Νέος υποσυνεργάτης»: μόνο ο διαχειριστής.
            'managers'    => current_user_can('manage_options') ? $this->team->activeWithRole(Roles::PARTNER) : [],
            'partners'    => array_map(
                fn (WP_User $user): array => [
                    'id'        => (int) $user->ID,
                    'name'      => $user->display_name,
                    'company'   => $companies[(int) $user->ID] ?? '',
                    'email'     => $user->user_email,
                    'contracts' => $counts[(int) $user->ID] ?? 0,
                    'team_size' => $this->team->directReportCount((int) $user->ID),
                ],
                $partners
            ),
        ], 200);
    }

    /**
     * (476) Οι πωλητές που δεν είναι ήδη κάτω από αυτόν, με τον σημερινό τους
     * Συνεργάτη, για το «Προσθήκη πωλητή». (478) Όλοι, και οι ανενεργοί με
     * σήμανση: ο ιδιοκτήτης έψαχνε πωλητή που δεν έβγαινε (10/12).
     *
     * @return list<array{id: int, name: string, active: bool, manager_name: string}>
     */
    private function sellersNotUnder(int $partner): array
    {
        $out = [];

        foreach ($this->team->allWithRole(Roles::SELLER) as $seller) {
            $manager = $this->team->managerOf($seller['id']);

            if ($manager === $partner || user_can($seller['id'], 'manage_options')) {
                continue;
            }

            $out[] = $seller + ['manager_name' => $this->nameOf($manager)];
        }

        return $out;
    }

    private function nameOf(int $userId): string
    {
        $user = $userId > 0 ? get_userdata($userId) : false;

        return $user instanceof WP_User ? (string) $user->display_name : '';
    }

    /** The first CRM role on a user, ignoring WordPress's own. */
    private function crmRoleOf(WP_User $user): string
    {
        foreach ((array) $user->roles as $role) {
            if (isset(Roles::matrix()[$role])) {
                return (string) $role;
            }
        }

        return '';
    }
}
