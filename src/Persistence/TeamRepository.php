<?php

/**
 * The people reporting directly to a partner.
 *
 * Distinct from NetworkRepository, which answers "everyone beneath me at any
 * depth" for visibility. This one is about the immediate team a manager
 * administers: one level down, editable, with contract counts.
 *
 * See ContractRepository for the note on the phpcs exemptions.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Persistence;

use WP_User;

final class TeamRepository
{
    public const PARENT_META   = 'ecrm_parent';
    public const DISABLED_META = 'ecrm_disabled';

    /**
     * Direct reports, ordered by name.
     *
     * @return list<WP_User>
     */
    public function directReportsOf(int $userId): array
    {
        /** @var list<WP_User> $users */
        $users = get_users([
            'meta_key'   => self::PARENT_META,
            // Meta values are stored as strings; WordPress compares them as
            // such, and passing an int here is a type mismatch that happens to
            // work rather than a contract.
            'meta_value' => (string) $userId,
            'orderby'    => 'display_name',
        ]);

        return $users;
    }

    /**
     * (338) id => εμφανιζόμενο όνομα, σε ένα ερώτημα.
     *
     * @param list<int> $ids
     * @return array<int, string>
     */
    public function displayNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $id > 0
        )));

        if ($ids === []) {
            return [];
        }

        /** @var list<WP_User> $users */
        $users = get_users(['include' => $ids, 'fields' => ['ID', 'display_name']]);
        $out   = [];

        foreach ($users as $user) {
            $out[(int) $user->ID] = (string) $user->display_name;
        }

        return $out;
    }

    public function reportsDirectlyTo(int $memberId, int $managerId): bool
    {
        return (int) get_user_meta($memberId, self::PARENT_META, true) === $managerId;
    }

    public function isDisabled(int $userId): bool
    {
        return (bool) get_user_meta($userId, self::DISABLED_META, true);
    }

    public function setDisabled(int $userId, bool $disabled): void
    {
        update_user_meta($userId, self::DISABLED_META, $disabled ? '1' : '');
    }

    /**
     * Detach a member from the team without deleting their account.
     *
     * Their contracts stay theirs and their history survives; they simply stop
     * appearing in the manager's team and can no longer sign in.
     */
    public function detach(int $userId): void
    {
        delete_user_meta($userId, self::PARENT_META);
        $this->setDisabled($userId, true);
    }

    /**
     * Δίνει τα παιδιά ενός μέλους στον δικό του προϊστάμενο.
     *
     * Χωρίς αυτό, η αφαίρεση ενός μεσαίου ανθρώπου έβγαζε από το δέντρο και
     * όλους από κάτω του: τα παιδιά κρατούσαν `ecrm_parent` προς αυτόν, εκείνος
     * γινόταν ρίζα, και ολόκληρο το υποδέντρο έπαυε να φαίνεται στην εταιρεία.
     * Αφαιρείς έναν και χάνεις πέντε.
     *
     * Τα materialized paths δεν ενημερώνονται εδώ: το `NetworkSync` ακούει το
     * `updated_user_meta` και τα ξαναχτίζει μόνο του. Ένα χτίσιμο εδώ θα ήταν
     * δεύτερο σημείο που πρέπει να θυμάται ο επόμενος.
     *
     * @return int Πόσα μέλη μετακινήθηκαν.
     */
    public function reparentChildren(int $fromUserId, int $toUserId): int
    {
        $moved = 0;

        foreach ($this->directReportsOf($fromUserId) as $child) {
            update_user_meta((int) $child->ID, self::PARENT_META, $toUserId);
            $moved++;
        }

        return $moved;
    }

    /**
     * (352c) Όσοι έχουν ρόλο CRM αλλά κανέναν προϊστάμενο, με σειρά ονόματος.
     * Χωρίς διαχειριστές (βλέπουν τα πάντα) και χωρίς απενεργοποιημένους: η
     * «Αφαίρεση» από ομάδα αφήνει ακριβώς αυτό το σχήμα, και δεν πρέπει να
     * ξαναβγαίνουν εδώ σαν καινούργιοι.
     *
     * @param list<string> $roles
     * @return list<WP_User>
     */
    public function orphans(array $roles): array
    {
        if ($roles === []) {
            return [];
        }

        /** @var list<WP_User> $users */
        $users = get_users([
            'role__in'   => $roles,
            'orderby'    => 'display_name',
            'meta_query' => [
                'relation' => 'OR',
                ['key' => self::PARENT_META, 'compare' => 'NOT EXISTS'],
                ['key' => self::PARENT_META, 'value' => ['', '0'], 'compare' => 'IN'],
            ],
        ]);

        return array_values(array_filter(
            $users,
            fn (WP_User $u): bool => ! user_can($u, 'manage_options') && ! $this->isDisabled((int) $u->ID)
        ));
    }

    public function hasManager(int $userId): bool
    {
        return (int) get_user_meta($userId, self::PARENT_META, true) > 0;
    }

    /**
     * (352c) Η αλυσίδα προϊσταμένων, από τον άμεσο προς τα πάνω. Σταματά σε
     * κύκλο ή στα 50 επίπεδα, ίδιο όριο με το `NetworkRepository`.
     *
     * @return list<int>
     */
    public function managersAbove(int $userId): array
    {
        $chain   = [];
        $current = $userId;

        for ($depth = 0; $depth < 50; $depth++) {
            $parent = (int) get_user_meta($current, self::PARENT_META, true);

            if ($parent <= 0 || in_array($parent, $chain, true)) {
                break;
            }

            $chain[] = $parent;
            $current = $parent;
        }

        return $chain;
    }

    /**
     * (474) Ενεργοί χρήστες ενός ρόλου, με το όνομά τους: οι Συνεργάτες του
     * «Κάτω από…» (νέος πωλητής, μετακίνηση, «Χωρίς ομάδα»).
     *
     * @return list<array{id: int, name: string}>
     */
    public function activeWithRole(string $role): array
    {
        $out = [];

        /** @var list<WP_User> $users */
        $users = get_users(['role' => $role, 'orderby' => 'display_name']);

        foreach ($users as $user) {
            if (! $this->isDisabled((int) $user->ID)) {
                $out[] = ['id' => (int) $user->ID, 'name' => (string) $user->display_name];
            }
        }

        return $out;
    }

    /**
     * (478) Όλοι οι χρήστες ενός ρόλου, ενεργοί και ανενεργοί, με το όνομά
     * τους: το «Προσθήκη πωλητή» δείχνει όλους τους πωλητές.
     *
     * @return list<array{id: int, name: string, active: bool}>
     */
    public function allWithRole(string $role): array
    {
        $out = [];

        /** @var list<WP_User> $users */
        $users = get_users(['role' => $role, 'orderby' => 'display_name']);

        foreach ($users as $user) {
            $out[] = [
                'id'     => (int) $user->ID,
                'name'   => (string) $user->display_name,
                'active' => ! $this->isDisabled((int) $user->ID),
            ];
        }

        return $out;
    }

    /** (474) Ο άμεσος προϊστάμενος, ή 0. */
    public function managerOf(int $userId): int
    {
        return max(0, (int) get_user_meta($userId, self::PARENT_META, true));
    }

    public function attach(int $userId, int $managerId): void
    {
        update_user_meta($userId, self::PARENT_META, $managerId);
    }

    public function directReportCount(int $userId): int
    {
        return count((array) get_users([
            'meta_key'   => self::PARENT_META,
            'meta_value' => (string) $userId,
            'fields'     => 'ID',
        ]));
    }

    /**
     * How many contracts each of the given users owns, in one query.
     *
     * @param list<int> $userIds
     *
     * @return array<int, int>
     */
    public function contractCounts(array $userIds): array
    {
        global $wpdb;

        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds))));

        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '%d'));

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
        /** @var list<array<string, mixed>> $rows */
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT partner_user_id, COUNT(*) AS total FROM %i
                 WHERE partner_user_id IN ({$placeholders})
                 GROUP BY partner_user_id",
                [Tables::name(Tables::CONTRACTS), ...$ids]
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        $counts = array_fill_keys($ids, 0);

        foreach ($rows as $row) {
            $counts[(int) $row['partner_user_id']] = (int) $row['total'];
        }

        return $counts;
    }
}
