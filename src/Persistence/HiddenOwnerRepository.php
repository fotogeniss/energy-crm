<?php

/**
 * (468) Ποιων συνεργατών/πωλητών τις αιτήσεις ΔΕΝ βλέπει ένας Back office ή
 * Supervisor. Μία λίστα ανά θεατή, στο user meta του, όπως οι πάροχοι
 * (`ProviderGrantRepository`). Κρύβεται μόνο ο ίδιος, όχι η ομάδα του
 * (απόφαση ιδιοκτήτη 02/12/2026). Την αλλάζει μόνο ο διαχειριστής.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Persistence;

final class HiddenOwnerRepository
{
    public const META = 'ecrm_hidden_owners';

    /** @return list<int> */
    public function of(int $viewerId): array
    {
        if ($viewerId <= 0) {
            return [];
        }

        return self::parse((string) get_user_meta($viewerId, self::META, true));
    }

    /** @param list<int> $ownerIds */
    public function set(int $viewerId, array $ownerIds): void
    {
        if ($viewerId <= 0) {
            return;
        }

        $ids = array_values(array_filter(
            self::parse(implode(',', array_map('strval', $ownerIds))),
            static fn (int $id): bool => $id !== $viewerId
        ));

        if ($ids === []) {
            delete_user_meta($viewerId, self::META);

            return;
        }

        update_user_meta($viewerId, self::META, implode(',', $ids));
    }

    /**
     * Πόσες αιτήσεις έχει ο καθένας -- για την κάρτα του διαχειριστή.
     *
     * @param list<int> $ids
     *
     * @return array<int, int>
     */
    public function contractCounts(array $ids): array
    {
        global $wpdb;

        if ($ids === []) {
            return [];
        }

        $in = implode(',', array_fill(0, count($ids), '%d'));

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery
        /** @var list<array{partner_user_id: string, total: string}> $rows */
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT partner_user_id, COUNT(*) AS total FROM %i
                 WHERE partner_user_id IN ({$in}) GROUP BY partner_user_id",
                [Tables::name(Tables::CONTRACTS), ...$ids]
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery

        $out = [];

        foreach ($rows as $row) {
            $out[(int) $row['partner_user_id']] = (int) $row['total'];
        }

        return $out;
    }

    /** @return list<int> */
    public static function parse(string $stored): array
    {
        $ids = [];

        foreach (explode(',', $stored) as $part) {
            $id = (int) trim($part);

            if ($id > 0 && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        sort($ids);

        return $ids;
    }
}
