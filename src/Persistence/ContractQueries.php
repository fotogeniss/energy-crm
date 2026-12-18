<?php

/**
 * The list queries behind the screens: search, counts, renewals, duplicates.
 *
 * Lifted out of ContractRepository, which had grown to 930 lines against a
 * limit of ~200. The cut runs between *finding many* and *changing one*: these
 * five produce rows for a screen and never write. That is a different job from
 * create/update/delete, and it is the job that grows every time a filter is
 * added to the UI.
 *
 * Everything here is scoped through ScopeClause except possibleDuplicates(),
 * which is unscoped on purpose — see its own note. That is the whole exception
 * list for this file, deliberately short.
 *
 * On the phpcs exemptions: table names are bound with %i and every value is a
 * bound parameter. What phpcs cannot verify is the `IN (%d,%d,…)` fragment,
 * whose length varies with team size. It is produced by UserScope::placeholders(),
 * which emits nothing but "%d" — no request data reaches it. The exemptions
 * name whole categories rather than sub-sniffs, because which sub-sniff fires
 * depends on whether the fragment arrives by interpolation or concatenation,
 * and naming it wrong leaves the statement silently unexempted. Each block
 * wraps exactly one statement.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Persistence;

use EnergyCRM\Access\UserScope;
use EnergyCRM\Domain\Contract\SupplyNumber;
use EnergyCRM\Domain\Customer\PhoneNumber;

final class ContractQueries
{
    /**
     * (418) Πόσες μέρες μετά τη λήξη μένει μια αίτηση στις «Λήξεις».
     *
     * Χωρίς κάτω όριο, και με `ORDER BY end_date ASC LIMIT 300`, οι παλιές
     * ληγμένες μαζεύονταν μπροστά και με τον καιρό έσπρωχναν έξω από τη λίστα
     * ακριβώς αυτές που λήγουν τώρα.
     */
    public const EXPIRED_DAYS = 90;

    /**
     * (418) «Δεν έχει ήδη ανανεωθεί»: καμία μεταγενέστερη αίτηση ανανέωσης του
     * ίδιου πελάτη, ίδιου είδους, που να μην ακυρώθηκε. Χωρίς αυτό, η
     * ανανεωμένη έμενε στις Λήξεις και έβγαζε και κλήση ανανέωσης.
     */
    public static function notRenewed(string $alias): string
    {
        // (442) Και ίδια παροχή, όπως το `openRenewal()` (417). Πελάτης με
        // δύο παροχές ρεύματος (σπίτι, μαγαζί): η ανανέωση της μίας έκρυβε
        // και την άλλη από τις Λήξεις, και η άλλη δεν έπαιρνε κλήση ανανέωσης.
        return 'NOT EXISTS ( SELECT 1 FROM ' . Tables::name(Tables::CONTRACTS) . ' r'
            . " WHERE r.customer_id = {$alias}.customer_id AND r.energy_type = {$alias}.energy_type"
            . ' AND ' . SupplyNumber::sql('COALESCE(r.supply_number, \'\')')
            . ' = ' . SupplyNumber::sql("COALESCE({$alias}.supply_number, '')")
            . " AND r.activation_type = 'renewal' AND r.id > {$alias}.id AND r.status <> 'cancelled' )";
    }

    private string $table;

    /** Customer columns arrive here through joins, so they need translating. */
    private CustomerFields $fields;

    public function __construct(?string $table = null, ?CustomerFields $fields = null)
    {
        $this->table  = $table ?? Tables::name(Tables::CONTRACTS);
        $this->fields = $fields ?? CustomerFields::default();
    }

    /**
     * The contracts list, with the joined names the UI shows.
     *
     * (512) `status_since`: πότε μπήκε στην τρέχουσα κατάσταση (το τελευταίο
     * γεγονός εισόδου, όπως το StatusDwellRepository· όχι το updated_at, που
     * αλλάζει και με μια σημείωση). null αν δεν υπάρχει γεγονός.
     *
     * (517) `activated_at`: η πρώτη φορά που έγινε «Ενεργός» (μένει και στο Closed).
     *
     * @return list<array<string, mixed>>
     */
    public function search(
        UserScope $scope,
        string $status = '',
        string $term = '',
        int $limit = 200,
        string $reason = ''
    ): array {
        global $wpdb;

        [$clause, $scopeParams] = ScopeClause::forScope($scope, 'c');

        $params     = [
            Tables::name(Tables::EVENTS),
            // (517) activated_at: η πρώτη φορά που έγινε Ενεργός.
            Tables::name(Tables::EVENTS),
            $this->table,
            Tables::name(Tables::CUSTOMERS),
            Tables::name(Tables::PROVIDERS),
            Tables::name(Tables::PROGRAMS),
            ...$scopeParams,
        ];
        $conditions = ['1 = 1' . $clause];

        if ($status !== '') {
            $conditions[] = 'c.status = %s';
            $params[]     = $status;
        }

        // (342) Από τα «Γιατί χάνουμε αιτήσεις»: όσες πήραν αυτόν τον λόγο
        // απόρριψης/ακύρωσης τις τελευταίες 90 μέρες (ίδιο παράθυρο με την κάρτα).
        if ($reason !== '') {
            $conditions[] = 'EXISTS ( SELECT 1 FROM %i ev WHERE ev.contract_id = c.id AND ev.reason = %s'
                . ' AND ev.created_at >= NOW() - INTERVAL 90 DAY )';
            $params       = [...$params, Tables::name(Tables::EVENTS), $reason];
        }

        if ($term !== '') {
            $like = '%' . $wpdb->esc_like($term) . '%';

            // See CustomerRepository::search() — the ΑΦΜ is matched both as a
            // column and as its hash, because it may be stored either way.
            // (421) Ο αριθμός παροχής χωρίς κενά/παύλες και στις δύο πλευρές
            // (SupplyNumber, K11), το κινητό, και το ΑΦΜ σε ψηφία.
            $conditions[] = '( cu.first_name LIKE %s OR cu.last_name LIKE %s OR cu.company_name LIKE %s'
                . ' OR cu.afm LIKE %s OR ' . PhoneNumber::sql('cu.mobile') . ' LIKE %s OR '
                . SupplyNumber::sql("COALESCE(c.supply_number, '')")
                . ' LIKE %s OR c.code LIKE %s OR c.provider_ref LIKE %s'
                . ' OR cu.' . CustomerFields::INDEX_COLUMN . ' = %s )';
            $params       = [
                ...$params,
                $like,
                $like,
                $like,
                $like,
                CustomerFields::phoneLike($term),
                $this->supplyLike($term),
                $like,
                $like,
                $this->fields->afmSearchIndex($term),
            ];
        }

        $where = implode(' AND ', $conditions);

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
        /** @var list<array<string, mixed>> $rows */
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.id, c.code, c.status, c.energy_type, c.category, c.invoice_code,
                        c.supply_number, c.created_at, c.updated_at, c.partner_user_id,
                        c.signed_at, c.extra_json,
                        p.name AS provider_name, p.slug AS provider_slug,
                        p.logo_url AS provider_logo, g.name AS program_name,
                        cu.first_name, cu.last_name, cu.company_name, cu.afm, cu.phone,
                        ( SELECT MAX(e.created_at) FROM %i e
                           WHERE e.contract_id = c.id AND e.to_status = c.status ) AS status_since,
                        ( SELECT MIN(a.created_at) FROM %i a
                           WHERE a.contract_id = c.id AND a.to_status = 'active' ) AS activated_at
                 FROM %i c
                 LEFT JOIN %i cu ON cu.id = c.customer_id
                 LEFT JOIN %i p  ON p.id  = c.provider_id
                 LEFT JOIN %i g  ON g.id  = c.program_id
                 WHERE {$where}
                 ORDER BY c.updated_at DESC
                 LIMIT " . max(1, $limit),
                $params
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        return $this->fields->fromStorageAll($rows);
    }

    /**
     * Οι συμβάσεις ενός συγκεκριμένου πελάτη, με τα ίδια joined ονόματα με
     * το search() -- για την καρτέλα πελάτη (247). Ιδιο σχήμα γραμμής,
     * ένα ακόμα WHERE: δεν είναι δεύτερος υπολογισμός του "πώς δείχνουμε
     * μια σύμβαση", είναι το ίδιο ερώτημα φιλτραρισμένο σε έναν πελάτη.
     *
     * end_date/term_months μπαίνουν εδώ (το search() δεν τα έχει) γιατί η
     * καρτέλα τα χρειάζεται και για τον πίνακα συμβάσεων και για το μπλοκ
     * "Λήξεις" -- ένα ερώτημα, όχι δύο, ώστε να μη διαφωνήσουν ποτέ.
     *
     * @return list<array<string, mixed>>
     */
    public function forCustomer(UserScope $scope, int $customerId, int $limit = 100): array
    {
        global $wpdb;

        if ($customerId <= 0) {
            return [];
        }

        [$clause, $scopeParams] = ScopeClause::forScope($scope, 'c');

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
        /** @var list<array<string, mixed>> $rows */
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.id, c.code, c.status, c.energy_type, c.category, c.invoice_code,
                        c.supply_number, c.end_date, c.term_months, c.created_at, c.updated_at,
                        c.signed_at, c.partner_user_id,
                        DATEDIFF(c.end_date, NOW()) AS days_left,
                        p.name AS provider_name, p.slug AS provider_slug, p.logo_url AS provider_logo,
                        g.name AS program_name
                 FROM %i c
                 LEFT JOIN %i p ON p.id = c.provider_id
                 LEFT JOIN %i g ON g.id = c.program_id
                 WHERE c.customer_id = %d{$clause}
                 ORDER BY c.updated_at DESC
                 LIMIT " . max(1, $limit),
                [
                    $this->table,
                    Tables::name(Tables::PROVIDERS),
                    Tables::name(Tables::PROGRAMS),
                    $customerId,
                    ...$scopeParams,
                ]
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        return $rows;
    }

    /**
     * (326) Η δίδυμη αίτηση: ίδιος πελάτης, ίδιος πάροχος, το άλλο είδος
     * ενέργειας, όχι ακυρωμένη. Για να μη φτιάξει ο πωλητής δεύτερη κατά
     * λάθος -- η καρτέλα δείχνει σύνδεσμο αντί για κουμπί.
     *
     * @return array{id: int, code: string, status: string, program_name: string}|null
     */
    public function companion(
        UserScope $scope,
        int $customerId,
        int $providerId,
        string $energy,
        int $excludeId
    ): ?array {
        global $wpdb;

        if ($customerId <= 0 || $providerId <= 0 || $energy === '') {
            return null;
        }

        [$clause, $scopeParams] = ScopeClause::forScope($scope, 'c');

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
        /** @var array<string, mixed>|null $row */
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT c.id, c.code, c.status, g.name AS program_name
                 FROM %i c
                 LEFT JOIN %i g ON g.id = c.program_id
                 WHERE c.customer_id = %d AND c.provider_id = %d AND c.energy_type = %s
                   AND c.status <> 'cancelled' AND c.id <> %d{$clause}
                 ORDER BY c.id DESC
                 LIMIT 1",
                [
                    $this->table,
                    Tables::name(Tables::PROGRAMS),
                    $customerId,
                    $providerId,
                    $energy,
                    $excludeId,
                    ...$scopeParams,
                ]
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        if (! $row) {
            return null;
        }

        return [
            'id'           => (int) $row['id'],
            'code'         => (string) ($row['code'] ?? ''),
            'status'       => (string) ($row['status'] ?? ''),
            'program_name' => (string) ($row['program_name'] ?? ''),
        ];
    }

    /**
     * Συμβάσεις που έχουν τουλάχιστον ένα ανεβασμένο έγγραφο -- για την οθόνη
     * «Έγγραφα» (243), που δείχνει ΤΙ έχει ανέβει και τι έχει διαβαστεί, όχι
     * μόνο τι λείπει (αυτό το κάνει ήδη το ECRM_Notifications::missing_docs_for()).
     *
     * Κανένα φίλτρο κατάστασης σκόπιμα: ο ιδιοκτήτης ζήτησε ρητά έλεγχο "σε
     * ό,τι αίτηση υπάρχει" -- μια ολοκληρωμένη σύμβαση κρατά τα χαρτιά της
     * και αξίζει τον ίδιο έλεγχο με μια ξεχασμένη routed. Τα φίλτρα-chips της
     * ίδιας οθόνης καλύπτουν "μόνο ελλιπή"/"μόνο εκκρεμή AI" πάνω σε αυτή τη
     * λίστα -- εδώ φεύγει μόνο ό,τι δεν έχει ΚΑΝΕΝΑ αρχείο.
     *
     * @return list<array<string, mixed>>
     */
    public function withDocuments(UserScope $scope, int $limit = 200): array
    {
        global $wpdb;

        [$clause, $scopeParams] = ScopeClause::forScope($scope, 'c');

        $params = [
            $this->table,
            Tables::name(Tables::CUSTOMERS),
            ...$scopeParams,
            Tables::name(Tables::FILES),
        ];

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
        /** @var list<array<string, mixed>> $rows */
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.id, c.code, c.status, c.activation_type, c.energy_type, c.extra_json, c.updated_at,
                        cu.first_name, cu.last_name, cu.company_name
                 FROM %i c
                 LEFT JOIN %i cu ON cu.id = c.customer_id
                 WHERE 1 = 1{$clause}
                   AND EXISTS (SELECT 1 FROM %i f WHERE f.contract_id = c.id)
                 ORDER BY c.updated_at DESC
                 LIMIT " . max(1, $limit),
                $params
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        return $rows;
    }

    /**
     * (421) Το LIKE του αριθμού παροχής, στη μορφή του `SupplyNumber::key()`.
     * Όρος που μένει κενός (π.χ. μόνο «-») ψάχνει ό,τι γράφτηκε, αλλιώς το
     * «%%» θα ταίριαζε με όλες τις αιτήσεις.
     */
    private function supplyLike(string $term): string
    {
        global $wpdb;

        $key = SupplyNumber::key($term);

        return '%' . $wpdb->esc_like($key !== '' ? $key : $term) . '%';
    }

    /**
     * The top bar's global search: a few best matches across code, supply
     * number, customer name, ΑΦΜ and mobile.
     *
     * @return list<array<string, mixed>>
     */
    public function quickSearch(UserScope $scope, string $term, int $limit = 15): array
    {
        global $wpdb;

        if ($term === '') {
            return [];
        }

        [$clause, $scopeParams] = ScopeClause::forScope($scope, 'c');
        $like                   = '%' . $wpdb->esc_like($term) . '%';

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
        /** @var list<array<string, mixed>> $rows */
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.id, c.code, c.status, c.supply_number,
                        cu.first_name, cu.last_name, cu.company_name, cu.afm,
                        p.name AS provider_name
                 FROM %i c
                 LEFT JOIN %i cu ON cu.id = c.customer_id
                 LEFT JOIN %i p  ON p.id  = c.provider_id
                 WHERE ( c.code LIKE %s OR " . SupplyNumber::sql("COALESCE(c.supply_number, '')") . " LIKE %s
                         OR c.provider_ref LIKE %s
                         OR cu.first_name LIKE %s OR cu.last_name LIKE %s
                         OR cu.company_name LIKE %s OR cu.afm LIKE %s
                         OR " . PhoneNumber::sql('cu.mobile') . " LIKE %s
                         OR cu." . CustomerFields::INDEX_COLUMN . " = %s ){$clause}
                 ORDER BY c.updated_at DESC
                 LIMIT " . max(1, $limit),
                [
                    $this->table,
                    Tables::name(Tables::CUSTOMERS),
                    Tables::name(Tables::PROVIDERS),
                    // (421, 422) Παροχή χωρίς κενά/παύλες, κινητό σε ψηφία, ΑΦΜ σε ψηφία (K11).
                    $like, $this->supplyLike($term), $like, $like, $like, $like, $like,
                    CustomerFields::phoneLike($term),
                    $this->fields->afmSearchIndex($term),
                    ...$scopeParams,
                ]
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        return $this->fields->fromStorageAll($rows);
    }

    /**
     * How many contracts sit in each status, for the filter tabs.
     *
     * A status with no rows is absent from the result rather than present as
     * zero: it is a GROUP BY, and there is no row to group. Callers coalesce.
     *
     * @return array<string, int>
     */
    public function countsByStatus(UserScope $scope): array
    {
        global $wpdb;

        [$clause, $params] = ScopeClause::forScope($scope);

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
        /** @var list<array<string, mixed>> $rows */
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT status, COUNT(*) AS total FROM %i WHERE 1 = 1{$clause} GROUP BY status",
                [$this->table, ...$params]
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        $counts = [];

        foreach ($rows as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * Contracts whose term ends within the given window.
     *
     * Drafts and cancellations are excluded: neither is up for renewal.
     *
     * @return list<array<string, mixed>>
     */
    public function expiring(UserScope $scope, int $withinDays): array
    {
        global $wpdb;

        $customers = Tables::name(Tables::CUSTOMERS);
        $providers = Tables::name(Tables::PROVIDERS);

        [$clause, $params] = ScopeClause::forScope($scope, 'c');

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
        /** @var list<array<string, mixed>> $rows */
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.id, c.code, c.status, c.end_date, c.term_months, c.partner_user_id,
                        c.provider_id, c.program_id, c.energy_type, c.category, c.extra_json,
                        DATEDIFF(c.end_date, NOW()) AS days_left,
                        p.name AS provider_name, p.logo_url AS provider_logo,
                        cu.first_name, cu.last_name, cu.company_name, cu.phone
                 FROM %i c
                 LEFT JOIN %i cu ON cu.id = c.customer_id
                 LEFT JOIN %i p  ON p.id  = c.provider_id
                 WHERE c.end_date IS NOT NULL
                   AND c.status NOT IN ('cancelled', 'draft')
                   AND DATEDIFF(c.end_date, NOW()) <= %d
                   AND DATEDIFF(c.end_date, NOW()) >= %d
                   AND " . self::notRenewed('c') . "{$clause}
                 ORDER BY c.end_date ASC
                 LIMIT 300",
                [$this->table, $customers, $providers, $withinDays, -self::EXPIRED_DAYS, ...$params]
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        return $rows;
    }

    /**
     * Αιτήσεις για τον AlfrAId, χωρίς κανένα προσωπικό στοιχείο.
     *
     * Δεν γίνεται join με τους πελάτες: ό,τι δεν διαβάζεται δεν μπορεί να
     * διαρρεύσει στο API. Το `extra_json` έρχεται μόνο για να κριθεί ποια
     * λίστα καταστάσεων ισχύει (`StatusTrack`) και πετιέται πριν φτιαχτεί το
     * κείμενο (`ContractBrief`), γιατί περιέχει στοιχεία του δεύτερου
     * προσώπου στα COMBO.
     *
     * Με κωδικούς: μόνο αυτές οι αιτήσεις. Χωρίς: οι ανοιχτές (όχι Ενεργός,
     * Ακυρώθηκε ή Πρόχειρο), όσο περισσότερο ακίνητη τόσο πιο πάνω.
     *
     * @param list<string> $codes
     *
     * @return list<array<string, mixed>>
     */
    public function forAssistant(UserScope $scope, array $codes = [], int $limit = 15): array
    {
        global $wpdb;

        [$clause, $scopeParams] = ScopeClause::forScope($scope, 'c');

        $params = [$this->table, Tables::name(Tables::PROVIDERS), Tables::name(Tables::PROGRAMS)];

        if ($codes !== []) {
            $where  = 'c.code IN (' . implode(',', array_fill(0, count($codes), '%s')) . ')';
            $params = [...$params, ...$codes];
            $order  = 'c.code ASC';
        } else {
            $where = "c.status NOT IN ('active', 'closed', 'cancelled', 'draft')";
            $order = 'c.updated_at ASC';
        }

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
        /** @var list<array<string, mixed>> $rows */
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.id, c.code, c.status, c.energy_type, c.activation_type, c.extra_json,
                        c.created_at, c.signed_at IS NOT NULL AS signed,
                        DATEDIFF(NOW(), c.updated_at) AS idle_days,
                        p.name AS provider_name, g.name AS program_name
                 FROM %i c
                 LEFT JOIN %i p ON p.id = c.provider_id
                 LEFT JOIN %i g ON g.id = c.program_id
                 WHERE {$where}{$clause}
                 ORDER BY {$order}
                 LIMIT " . max(1, $limit),
                [...$params, ...$scopeParams]
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        return $rows;
    }

    /**
     * (417) Πρόχειρο ανανέωσης που υπάρχει ήδη για την ίδια παροχή του ίδιου
     * πελάτη, μέσα στο scope. Δύο κλικ στο «Ανανέωση» έφτιαχναν δύο πρόχειρα.
     *
     * @return array{id: int, code: string}|null
     */
    public function openRenewal(UserScope $scope, int $customerId, string $energyType, string $supply): ?array
    {
        global $wpdb;

        if ($customerId <= 0) {
            return null;
        }

        [$clause, $scopeParams] = ScopeClause::forScope($scope, 'c');

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
        /** @var array<string, mixed>|null $row */
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT c.id, c.code FROM %i c
                 WHERE c.customer_id = %d AND c.status = 'draft' AND c.activation_type = 'renewal'
                   AND c.energy_type = %s AND " . SupplyNumber::sql("COALESCE(c.supply_number, '')") . " = %s{$clause}
                 ORDER BY c.id DESC LIMIT 1",
                [$this->table, $customerId, $energyType, SupplyNumber::key($supply), ...$scopeParams]
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        return $row ? ['id' => (int) $row['id'], 'code' => (string) ($row['code'] ?? '')] : null;
    }

    /**
     * (415) Έχει ο πελάτης έστω μία αίτηση που υπέγραψε; Τότε το ΑΦΜ του
     * κλειδώνει (`SignedFieldsLock`). Χωρίς scope: το ερώτημα είναι για τον
     * πελάτη, όχι για το τι βλέπει ο καλών, και απαντά μόνο ναι/όχι.
     */
    /**
     * (428) Οι υπογεγραμμένες αιτήσεις του πελάτη: τα στοιχεία του που
     * τυπώνονται σε αυτές δεν αλλάζουν πια (K3).
     *
     * @return list<int>
     */
    public function signedContractIdsOf(int $customerId): array
    {
        global $wpdb;

        if ($customerId <= 0) {
            return [];
        }

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT id FROM %i WHERE customer_id = %d AND signed_at IS NOT NULL",
                [$this->table, $customerId]
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        return array_values(array_map('intval', (array) $ids));
    }

    public function customerHasSigned(int $customerId): bool
    {
        global $wpdb;

        if ($customerId <= 0) {
            return false;
        }

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
        $found = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT 1 FROM %i WHERE customer_id = %d AND signed_at IS NOT NULL LIMIT 1",
                [$this->table, $customerId]
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        return $found !== null;
    }

    /**
     * Contracts already on file for a ΑΦΜ or supply number — across the whole
     * company, on purpose.
     *
     * The one query here that ignores scope, and it has to. A second
     * application for a supply another partner already signed is exactly the
     * collision worth warning about, and scoping the search would hide it. The
     * caller masks what it returns: outside the actor's scope, only the fact of
     * a clash is disclosed, never the customer or the colleague.
     *
     * @return list<array<string, mixed>>
     */
    public function possibleDuplicates(string $afm, string $supply, int $excludeId = 0): array
    {
        global $wpdb;

        $match  = [];
        $params = [
            $this->table,
            Tables::name(Tables::CUSTOMERS),
            Tables::name(Tables::PROVIDERS),
        ];

        if (strlen($afm) >= 9) {
            // The hash rather than the column: randomised encryption means the
            // same ΑΦΜ never equals itself, and a duplicate check that quietly
            // stops matching reads as "no duplicate exists".
            $match[]  = 'cu.' . CustomerFields::INDEX_COLUMN . ' = %s';
            $params[] = $this->fields->index($afm);
        }

        if ($supply !== '') {
            // (417) Χωρίς κενά/παύλες και στις δύο πλευρές (SupplyNumber).
            $match[]  = SupplyNumber::sql('c.supply_number') . ' = %s';
            $params[] = SupplyNumber::key($supply);
        }

        if ($match === []) {
            return [];
        }

        $where = '( ' . implode(' OR ', $match) . ' )';

        if ($excludeId > 0) {
            $where   .= ' AND c.id <> %d';
            $params[] = $excludeId;
        }

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
        /** @var list<array<string, mixed>> $rows */
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT c.id, c.code, c.status, c.supply_number, c.partner_user_id,
                        cu.first_name, cu.last_name, cu.company_name, cu.afm,
                        p.name AS provider_name
                 FROM %i c
                 LEFT JOIN %i cu ON cu.id = c.customer_id
                 LEFT JOIN %i p  ON p.id  = c.provider_id
                 WHERE {$where}
                 ORDER BY c.updated_at DESC
                 LIMIT 8",
                $params
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        return $this->fields->fromStorageAll($rows);
    }
}
