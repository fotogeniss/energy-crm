<?php

/**
 * (499) Δίνει στον ΗΡΩΝ τα είκοσι έξι προγράμματα (ρεύμα και αέριο) των εντύπων του, και
 * αποσύρει το γενικό «Σταθερό Οικιακό» που στεκόταν στη θέση τους.
 *
 * Ίδιοι κανόνες με το `SeedVoltonPlans`: αποσύρεται μόνο το ανέγγιχτο starter
 * (χωρίς `code`, με το αρχικό του όνομα), με `active = 0` και ποτέ DELETE, και η
 * επανεκτέλεση προσπερνά κάθε ζεύγος provider/code που υπάρχει ήδη.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Persistence\Schema\Migrations;

use EnergyCRM\Domain\Forms\HeronPlans;
use EnergyCRM\Persistence\Schema\Migration;
use EnergyCRM\Persistence\Schema\SchemaInspector;
use EnergyCRM\Persistence\Tables;

final class SeedHeronPlans implements Migration
{
    private const RETIRED_STARTER = 'Σταθερό Οικιακό';

    public function id(): string
    {
        return '0072_heron_catalogue';
    }

    public function description(): string
    {
        return 'ΗΡΩΝ: τα 26 προγράμματα (BASIC, BLUE, HAPPY HOUR, YELLOW, GAS)'
            . ' με code, στη θέση του γενικού (499)';
    }

    public function apply(SchemaInspector $schema): void
    {
        global $wpdb;

        $providers = Tables::name(Tables::PROVIDERS);
        $programs  = Tables::name(Tables::PROGRAMS);

        if (! $schema->hasTable($providers) || ! $schema->hasTable($programs)) {
            return;
        }

        if (! $schema->hasColumn($programs, 'code')) {
            return;
        }

        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
        $providerId = (int) $wpdb->get_var(
            $wpdb->prepare("SELECT id FROM %i WHERE slug = %s", [$providers, HeronPlans::SLUG])
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

        if ($providerId <= 0) {
            return;
        }

        $this->addPlans($programs, $providerId);
        $this->retireStarter($programs, $providerId);
    }

    private function addPlans(string $programs, int $providerId): void
    {
        global $wpdb;

        $sort = 0;

        foreach (HeronPlans::all() as $code => $plan) {
            $sort++;

            // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
            $exists = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(*) FROM %i WHERE provider_id = %d AND code = %s',
                    [$programs, $providerId, $code]
                )
            );
            // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders

            if ($exists > 0) {
                continue;
            }

            $wpdb->insert($programs, [
                'provider_id'  => $providerId,
                'name'         => $plan['label'],
                'code'         => $code,
                'energy_type'  => $plan['energyType'],
                'category'     => $plan['category'],
                'price_type'   => $plan['priceType'],
                'fixed_charge' => $plan['fixedCharge'],
                'price_kwh'    => $plan['priceKwh'],
                'active'       => 1,
                'sort_order'   => $sort,
            ]);
        }
    }

    private function retireStarter(string $programs, int $providerId): void
    {
        global $wpdb;

        $wpdb->update(
            $programs,
            ['active' => 0],
            [
                'provider_id' => $providerId,
                'name'        => self::RETIRED_STARTER,
                'energy_type' => 'power',
                'code'        => null,
            ]
        );
    }
}
