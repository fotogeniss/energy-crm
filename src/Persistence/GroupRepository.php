<?php

/**
 * (495) Οι ομάδες Supervisor, σε ένα option (λίγες ομάδες, τις αλλάζει μόνο
 * ο διαχειριστής). Τι σημαίνουν το αποφασίζει το `Domain\Team\Groups`.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Persistence;

use EnergyCRM\Domain\Team\Groups;

/**
 * @phpstan-import-type Group from Groups
 */
final class GroupRepository
{
    public const OPTION = 'ecrm_supervisor_groups';

    /** @var list<Group>|null */
    private ?array $memo = null;

    /** @return list<Group> */
    public function all(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        $raw = json_decode((string) get_option(self::OPTION, '[]'), true);

        return $this->memo = Groups::normalize($raw);
    }

    /** @param list<Group> $groups */
    public function replace(array $groups): void
    {
        $clean = Groups::normalize($groups);
        update_option(self::OPTION, (string) wp_json_encode($clean), true);
        $this->memo = $clean;
    }

    /**
     * Αιτήσεις του μήνα και ενεργές, ανά μέλος -- για τις κάρτες της οθόνης.
     *
     * @param list<int> $ids
     * @return array<int, array{month: int, active: int}>
     */
    public function stats(array $ids, string $monthStart): array
    {
        global $wpdb;

        if ($ids === []) {
            return [];
        }

        $in = implode(',', array_fill(0, count($ids), '%d'));

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery
        /** @var list<array{partner_user_id: string, month: string, active: string}> $rows */
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT partner_user_id,
                        SUM( created_at >= %s AND status <> 'cancelled' ) AS month,
                        SUM( status = 'active' ) AS active
                 FROM %i WHERE partner_user_id IN ({$in}) GROUP BY partner_user_id",
                [$monthStart, Tables::name(Tables::CONTRACTS), ...$ids]
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery

        $out = [];

        foreach ((array) $rows as $row) {
            $out[(int) $row['partner_user_id']] = ['month' => (int) $row['month'], 'active' => (int) $row['active']];
        }

        return $out;
    }
}
