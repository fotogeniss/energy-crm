<?php

/**
 * The SQL fragment that restricts rows to what an actor may see.
 *
 * ## Why this is a class and not a method on each repository
 *
 * It was a private method on ContractRepository, used by ten of its queries.
 * Splitting that class up left two options: copy the method into each new
 * piece, or give it a home of its own. Copying is how the same repository
 * ended up with four hand-written versions of one join, three of which forgot
 * the line that decrypts the ΑΦΜ — see ContractRepository::detailed(). A
 * duplicated authorization clause is the same mistake wearing better clothes:
 * a second place to get it subtly wrong, and no test that notices because each
 * copy passes on its own.
 *
 * So there is one copy, here, and anything that scopes a query against
 * partner_user_id goes through it.
 *
 * It lives in Persistence rather than Access because it emits SQL, and Access
 * is not allowed to know that SQL exists.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Persistence;

use EnergyCRM\Access\UserScope;

final class ScopeClause
{
    private function __construct()
    {
    }

    /**
     * The fragment and its bound values, ready to append to a WHERE clause.
     *
     * Administrators get an empty fragment — the hierarchy decides commission,
     * not the right to look. Everyone else gets an IN list that UserScope
     * guarantees is non-empty, so the clause can never degrade into one that
     * matches every row. `$contracts = false` for tables without `provider_id`
     * (leads, payouts).
     *
     * The fragment opens with ' AND ', which means every caller has to have
     * said something first. `WHERE 1 = 1` is what most of them say, and that is
     * why: it makes the append unconditional instead of a branch each query
     * gets to write differently.
     *
     * @return array{0: string, 1: list<int>}
     */
    public static function forScope(UserScope $scope, string $alias = '', bool $contracts = true): array
    {
        $prefix = $alias === '' ? '' : $alias . '.';

        [$sql, $params] = self::visibility($scope, $prefix, $contracts);

        // (503) Τα φίλτρα της λίστας Αιτήσεων: ΜΕΤΑ το scope, μόνο στενεύουν.
        $filter = $scope->listFilter();

        if ($contracts && $filter !== null) {
            if ($filter->ownerIds !== null) {
                if ($filter->ownerIds === []) {
                    $sql .= ' AND 1 = 0';
                } else {
                    $sql   .= ' AND ' . $prefix . 'partner_user_id IN ('
                        . implode(',', array_fill(0, count($filter->ownerIds), '%d')) . ')';
                    $params = [...$params, ...$filter->ownerIds];
                }
            }

            if ($filter->providerId > 0) {
                $sql     .= ' AND ' . $prefix . 'provider_id = %d';
                $params[] = $filter->providerId;
            }

            // Η μέρα ως ακέραιος ΕΕΕΕΜΜΗΗ: οι παράμετροι μένουν ακέραιοι, και η
            // σύγκριση γίνεται πάνω στην τοπική ώρα της στήλης (K12), χωρίς
            // μετατροπή ζώνης.
            // (520) «Άλλαξαν»: η τελευταία αλλαγή (updated_at), όπως οι ομάδες «Άλλαξαν σήμερα» της λίστας.
            $col = $prefix . ($filter->byChange ? 'updated_at' : 'created_at');
            $day = '(YEAR(' . $col . ') * 10000 + MONTH(' . $col . ') * 100 + DAY(' . $col . '))';

            if ($filter->from !== '') {
                $sql     .= ' AND ' . $day . ' >= %d';
                $params[] = (int) str_replace('-', '', $filter->from);
            }

            if ($filter->to !== '') {
                $sql     .= ' AND ' . $day . ' <= %d';
                $params[] = (int) str_replace('-', '', $filter->to);
            }
        }

        return [$sql, $params];
    }

    /**
     * Ό,τι επιτρέπεται να δει (K8): ο διαχειριστής τα πάντα, οι άλλοι τους
     * χρήστες και τους παρόχους του scope τους.
     *
     * @return array{0: string, 1: list<int>}
     */
    private static function visibility(UserScope $scope, string $prefix, bool $contracts): array
    {
        if ($scope->isAdministrator()) {
            return ['', []];
        }

        $sql    = ' AND ' . $prefix . 'partner_user_id IN (' . $scope->placeholders() . ')';
        $params = $scope->userIds();

        // (468) Back office / Supervisor με επιτρεπόμενους παρόχους. Μόνο σε
        // πίνακα αιτήσεων (`$contracts`): οι υποψήφιοι και οι πληρωμές δεν
        // έχουν πάροχο. Κενή λίστα = κανένας πάροχος = καμία γραμμή.
        $providers = $scope->providerIds();

        if ($contracts && $providers !== null) {
            if ($providers === []) {
                $sql .= ' AND 1 = 0';
            } else {
                $sql   .= ' AND ' . $prefix . 'provider_id IN ('
                    . implode(',', array_fill(0, count($providers), '%d')) . ')';
                $params = [...$params, ...$providers];
            }
        }

        return [$sql, $params];
    }
}
