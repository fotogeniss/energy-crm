<?php

/**
 * (526) «Protergia Επαγγελματικό 1 — Value Sure 24M»: νέο πρόγραμμα, δίπλα στα
 * υπάρχοντα (δεν αντικαθιστά κανένα). Έντυπο Protergia ΕΟ.1250-2_308, 11/2026.
 *
 * Αν υπάρχει ήδη (νέα εγκατάσταση, όπου το βάζει το 0044 χωρίς τιμή), παίρνει
 * μόνο τιμή και ρήτρα, κι αυτές μόνο όπου λείπουν: ό,τι έγραψε ο διαχειριστής
 * μένει.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Persistence\Schema\Migrations;

use EnergyCRM\Domain\Forms\ProtergiaBizCatalogue;
use EnergyCRM\Domain\Pricing\ProtergiaPrices2026;
use EnergyCRM\Persistence\Schema\Migration;
use EnergyCRM\Persistence\Schema\SchemaInspector;
use EnergyCRM\Persistence\Tables;

final class AddProtergiaE1Sure24m implements Migration
{
    public const CODE = 'protergia_epag1_sure_24m';

    public function id(): string
    {
        return '0076_add_protergia_e1_sure_24m';
    }

    public function description(): string
    {
        return 'Protergia Επαγγελματικό 1 Value Sure 24M: πρόγραμμα, τιμή και ρήτρα 24 μηνών (526)';
    }

    public function apply(SchemaInspector $schema): void
    {
        global $wpdb;

        $providers = Tables::name(Tables::PROVIDERS);
        $programs  = Tables::name(Tables::PROGRAMS);

        if (! $schema->hasTable($providers) || ! $schema->hasTable($programs)) {
            return;
        }

        foreach (['code', 'price_kwh', 'fixed_charge', 'pricing', 'price_updated', 'exit_fees'] as $column) {
            if (! $schema->hasColumn($programs, $column)) {
                return;
            }
        }

        $providerId = (int) $wpdb->get_var(
            $wpdb->prepare('SELECT id FROM %i WHERE slug = %s', $providers, 'protergia')
        );

        if ($providerId <= 0) {
            return;
        }

        $where = ['provider_id' => $providerId, 'code' => self::CODE];
        $plan  = ProtergiaBizCatalogue::all()[self::CODE];
        $found = (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE provider_id = %d AND code = %s',
                $programs,
                $providerId,
                self::CODE
            )
        );

        if ($found === 0) {
            $wpdb->insert($programs, $where + [
                'name'        => $plan['label'],
                'energy_type' => $plan['energy'],
                'category'    => 'business',
                'price_type'  => $plan['priceType'],
                'active'      => 1,
                'sort_order'  => $plan['sort'],
            ]);
        }

        $price = ProtergiaPrices2026::all()[self::CODE];

        $wpdb->update(
            $programs,
            [
                'price_kwh'     => $price['price_kwh'],
                'fixed_charge'  => $price['fixed_charge'],
                'pricing'       => (string) json_encode($price['pricing'], JSON_UNESCAPED_UNICODE),
                'price_updated' => ProtergiaPrices2026::AS_OF_NOV,
            ],
            $where + ['price_updated' => null]
        );

        $wpdb->update(
            $programs,
            ['exit_fees' => (string) json_encode(ProtergiaPrices2026::exitFees()[self::CODE])],
            $where + ['exit_fees' => null]
        );
    }
}
