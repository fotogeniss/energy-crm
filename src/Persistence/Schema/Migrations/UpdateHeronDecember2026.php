<?php

/**
 * (516) ΗΡΩΝ, Back office 18/12/2026: οι BASIC με την τελική χρέωση, και το
 * BLUE ZONE MORE BUSINESS και για κοινόχρηστο Γ21.
 *
 * Οι τιμές γράφονται μόνο όπου είναι ακόμα του seed (`price_updated` κενό):
 * τιμή που διόρθωσε χειριστής δεν πατιέται. Το κοινόχρηστο μπαίνει μόνο αν
 * λείπει. Κανένα DELETE.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Persistence\Schema\Migrations;

use EnergyCRM\Domain\Forms\HeronPlans;
use EnergyCRM\Persistence\Schema\Migration;
use EnergyCRM\Persistence\Schema\SchemaInspector;
use EnergyCRM\Persistence\Tables;

final class UpdateHeronDecember2026 implements Migration
{
    /** Τα προγράμματα με νέα τιμή. */
    public const REPRICED = ['heron_basic_home', 'heron_basic_business_s', 'heron_basic_business_l'];

    public const COMMUNAL = 'heron_blue_zone_more_communal';

    private const AS_OF = '2026-12-18';

    public function id(): string
    {
        return '0075_update_heron_december_2026';
    }

    public function description(): string
    {
        return 'ΗΡΩΝ: τελική χρέωση στα BASIC, BLUE ZONE MORE και για κοινόχρηστο (516)';
    }

    public function apply(SchemaInspector $schema): void
    {
        global $wpdb;

        $providers = Tables::name(Tables::PROVIDERS);
        $programs  = Tables::name(Tables::PROGRAMS);

        if (! $schema->hasTable($providers) || ! $schema->hasTable($programs)) {
            return;
        }

        foreach (['code', 'price_kwh', 'price_updated'] as $column) {
            if (! $schema->hasColumn($programs, $column)) {
                return;
            }
        }

        $providerId = (int) $wpdb->get_var(
            $wpdb->prepare('SELECT id FROM %i WHERE slug = %s', $providers, HeronPlans::SLUG)
        );

        if ($providerId <= 0) {
            return;
        }

        $plans = HeronPlans::all();

        foreach (self::REPRICED as $code) {
            $wpdb->update(
                $programs,
                ['price_kwh' => $plans[$code]['priceKwh'], 'price_updated' => self::AS_OF],
                ['provider_id' => $providerId, 'code' => $code, 'price_updated' => null]
            );
        }

        $exists = (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE provider_id = %d AND code = %s',
                $programs,
                $providerId,
                self::COMMUNAL
            )
        );

        if ($exists > 0) {
            return;
        }

        $plan = $plans[self::COMMUNAL];

        $wpdb->insert($programs, [
            'provider_id'   => $providerId,
            'name'          => $plan['label'],
            'code'          => self::COMMUNAL,
            'energy_type'   => $plan['energyType'],
            'category'      => $plan['category'],
            'price_type'    => $plan['priceType'],
            'fixed_charge'  => $plan['fixedCharge'],
            'price_kwh'     => $plan['priceKwh'],
            'price_updated' => self::AS_OF,
            'active'        => 1,
            'sort_order'    => count($plans),
        ]);
    }
}
