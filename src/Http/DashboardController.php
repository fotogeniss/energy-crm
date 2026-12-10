<?php

/**
 * GET /dashboard — the landing screen: today, this month, and recent activity.
 *
 * Personal by design. Everything counts only the signed-in partner's own work,
 * which is why no UserScope appears: the team view is what analytics is for,
 * and mixing the two would make "my month" mean different things to different
 * roles.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Http;

use ECRM_Notifications;
use EnergyCRM\Access\Capability;
use EnergyCRM\Access\ScopeResolver;
use EnergyCRM\Access\UserScope;
use EnergyCRM\Domain\Contract\EventTitle;
use EnergyCRM\Domain\Partner\PerformanceTier;
use DateTimeImmutable;
use DateTimeZone;
use EnergyCRM\Persistence\DashboardRepository;
use EnergyCRM\Persistence\StoreRepository;
use EnergyCRM\Persistence\TargetRepository;
use WP_REST_Response;

final class DashboardController implements Controller
{
    public function __construct(
        private readonly ScopeResolver $scopes,
        private readonly DashboardRepository $dashboard,
        private readonly ?StoreRepository $store = null,
        private readonly ?TargetRepository $targets = null,
    ) {
    }

    public function routes(): void
    {
        register_rest_route(Router::NAMESPACE, '/dashboard', [
            'methods'             => 'GET',
            'callback'            => [$this, 'index'],
            'permission_callback' => Guards::crmUser(),
        ]);
    }

    public function index(): WP_REST_Response
    {
        $actor = $this->scopes->forCurrentUser()->actorId();

        // ΩΡΑ SITE, ΟΧΙ UTC. Μέχρι τις 21/08/2026 εδώ ήταν `gmdate()`, ενώ το
        // `created_at` γράφεται με ώρα site: τις πρώτες ώρες κάθε πρωτομηνιάς
        // (2-3 για Ελλάδα) το gmdate επέστρεφε ακόμη τον ΠΡΟΗΓΟΥΜΕΝΟ μήνα, και
        // ο μετρητής «αυτόν τον μήνα» έδειχνε το παλιό παράθυρο. Το ίδιο και
        // για τη μέρα, γύρω από τα μεσάνυχτα. Ίδια οικογένεια με την παγίδα της
        // (72) — και ο λόγος που στην (75) ο μήνας βγαίνει με ακέραιους.
        $year  = (int) current_time('Y');
        $month = (int) current_time('n');

        $today = current_time('Y-m-d');

        // Το «χθες» βγαίνει με αριθμητική ΗΜΕΡΟΜΗΝΙΑΣ, με τη ζώνη καρφωμένη σε
        // UTC και στα δύο άκρα, ώστε να ακυρώνεται. Πρώτη γραφή ήταν
        // `gmdate(..., strtotime($todayStart . ' -1 day'))` — δηλαδή ανάλυση σε
        // ζώνη διακομιστή και μορφοποίηση σε UTC, το ίδιο ακριβώς ανακάτεμα που
        // διορθώνεται τρεις γραμμές πιο πάνω. Μία μέρα πριν από μια ημερομηνία
        // είναι ημερολογιακή πράξη· δεν χρειάζεται να ξέρει ώρα.
        $yesterday = (new DateTimeImmutable($today . ' 00:00:00', new DateTimeZone('UTC')))
            ->modify('-1 day')
            ->format('Y-m-d');

        $todayStart     = $today . ' 00:00:00';
        $yesterdayStart = $yesterday . ' 00:00:00';
        $monthStart     = sprintf('%04d-%02d-01 00:00:00', $year, $month);
        // (381) Ο προηγούμενος μήνας, για τη σύγκριση των ενεργοποιήσεων.
        $prevMonthStart = $month === 1
            ? sprintf('%04d-12-01 00:00:00', $year - 1)
            : sprintf('%04d-%02d-01 00:00:00', $year, $month - 1);

        $cards = $this->dashboard->cards($actor, $todayStart, $monthStart, $yesterdayStart);

        return new WP_REST_Response([
            'user'        => wp_get_current_user()->display_name,
            'cards'       => $cards,
            'by_provider' => $this->dashboard->byProviderSince($actor, $monthStart),
            // $year, όχι gmdate('Y'): το ίδιο σφάλμα ζώνης, μία φορά τον χρόνο.
            // Τις πρώτες ώρες της πρωτοχρονιάς το γράφημα θα έδειχνε τον περσινό χρόνο.
            'monthly'     => array_values($this->dashboard->monthlyTotals($actor, $year)),
            // (381) Ο περσινός χρόνος, διακεκομμένος στο γράφημα για σύγκριση.
            'monthly_prev' => array_values($this->dashboard->monthlyTotals($actor, $year - 1)),
            // (381) «Τι πουλάμε»: τα πέντε προγράμματα με τις περισσότερες αιτήσεις του μήνα.
            'by_program'  => $this->dashboard->byProgramSince($actor, $monthStart),
            'feed'        => self::feed($this->dashboard->recentActivity($actor)),
            'level'       => PerformanceTier::forVolume($cards['month']),

            // Ο αριθμός «7 εκκρεμότητες» δεν οδηγεί πουθενά· η λίστα ναι.
            // Πέντε, οι πιο στάσιμες πρώτα — δες DashboardRepository::needsAttention().
            'attention'   => $this->withAllowedNext($this->dashboard->needsAttention($actor)),

            // «Ελλείψεις & προθεσμίες», 31/08/2026 -- ό,τι χρειάζεται δικό
            // του βήμα αλλά ΔΕΝ είναι «σύμβαση σε εξέλιξη»: λείπον/ληγμένο
            // δικαιολογητικό, lead με περασμένο ραντεβού. Χωριστό από το
            // 'attention' από πάνω επίτηδες -- εκείνο μένει actionable-only
            // στη σημερινή του λογική (ΧΩΡΙΣ routed), αυτό εδώ είναι τρεις
            // διαφορετικές πηγές μαζεμένες, το καθένα με το δικό του kind.
            'attention_extra' => [
                'missing_docs'  => class_exists(ECRM_Notifications::class)
                    ? ECRM_Notifications::missing_docs_for([$actor])
                    : [],
                'expired_docs'  => class_exists(ECRM_Notifications::class)
                    ? ECRM_Notifications::expired_docs_for([$actor])
                    : [],
                'overdue_leads' => class_exists(ECRM_Notifications::class)
                    ? ECRM_Notifications::overdue_leads_for([$actor])
                    : [],
            ],

            // Τα τέσσερα πλακίδια, 25/08/2026 — δες DashboardRepository::tiles().
            'tiles'       => $this->tilesFor($actor, $monthStart, $prevMonthStart),

            // (345) Ο στόχος αιτήσεων του μήνα, αν του έχει μπει. Ίδιο «μήνας»
            // με την καρτέλα «Κατάστημα»: αιτήσεις που στάλθηκαν, όχι πρόχειρα.
            'target'      => $this->targetFor($actor),
        ], 200);
    }

    /** @return array{target: int, done: int}|null */
    private function targetFor(int $actor): ?array
    {
        if ($this->store === null || $this->targets === null) {
            return null;
        }

        $month  = $this->store->calendar()['month'];
        $target = $this->targets->forMonth($month, [$actor])[$actor] ?? null;

        if ($target === null) {
            return null;
        }

        $done = $this->store->contractStats(UserScope::forSelf($actor))[$actor]['month'] ?? 0;

        return ['target' => $target, 'done' => $done];
    }

    /**
     * (387) Η κατάσταση αλλάζει και από το «Χρειάζονται εσένα»
     * (docs/UI-NEEDS-STATUS.html): κάθε γραμμή φέρει τις επιτρεπτές
     * επόμενες, ίδιος υπολογισμός με τη λίστα και την καρτέλα. Χωρίς
     * δικαίωμα αλλαγής: κενή λίστα. Το `extra_json` ήρθε μόνο γι' αυτό και
     * δεν φεύγει προς τον browser.
     *
     * @param  list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function withAllowedNext(array $rows): array
    {
        $may = current_user_can(Capability::CHANGE_STATUS);

        foreach ($rows as $index => $row) {
            $rows[$index]['allowed_next'] = $may ? StatusOverride::nextSlugsFor($row) : [];
            unset($rows[$index]['extra_json']);
        }

        return $rows;
    }

    /**
     * (318) Χωρίς `VIEW_COMMISSIONS` (Back office) το πλακίδιο «Κλεισμένες»
     * έρχεται χωρίς ποσό: το κλειδί λείπει, και η οθόνη δεν γράφει
     * «→ € προμήθεια». Ο αριθμός των συμβάσεων μένει.
     *
     * @return array<string, int|float>
     */
    private function tilesFor(int $actor, string $monthStart, string $prevMonthStart): array
    {
        $tiles = $this->dashboard->tiles($actor, $monthStart, $prevMonthStart);

        if (! current_user_can(Capability::VIEW_COMMISSIONS)) {
            unset($tiles['closed_month_commission']);
        }

        return $tiles;
    }

    /**
     * (475) Η «Δραστηριότητα»: ελληνικός τίτλος σε κάθε γεγονός (όχι
     * «status_change») και ο αριθμός της αίτησης, για να ανοίγει με κλικ.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private static function feed(array $rows): array
    {
        return array_map(
            static fn (array $row): array => [
                'message'     => EventTitle::of(
                    (string) ($row['type'] ?? ''),
                    (string) ($row['to_status'] ?? ''),
                    (string) ($row['message'] ?? '')
                ),
                'contract_id' => (int) ($row['contract_id'] ?? 0),
            ] + $row,
            $rows
        );
    }
}
