<?php

/**
 * (471) Οι τιμές του οικιακού Volton Blue Flat 24M, από τους Ειδικούς Όρους
 * «Volton Blue Flat 24M v2» (12.2026|01): πάγιο 13,90 €, 0,159 €/kWh με
 * έκπτωση συνέπειας. Η 0069 το έβαλε χωρίς τιμές· εδώ γράφονται μόνο αν
 * είναι ακόμη κενές, ώστε μια αλλαγή από το wp-admin να μην πατηθεί.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Persistence\Schema\Migrations;

use EnergyCRM\Domain\Forms\VoltonPlans;
use EnergyCRM\Persistence\Schema\Migration;
use EnergyCRM\Persistence\Schema\SchemaInspector;
use EnergyCRM\Persistence\Tables;

final class PriceVoltonBlueFlat24mHome implements Migration
{
    public const CODE = 'volton_blue_flat_24m';

    public function id(): string
    {
        return '0070_price_volton_blue_flat_24m_home';
    }

    public function description(): string
    {
        return 'Volton: τιμές οικιακού Blue Flat 24M από τους Ειδικούς Όρους 12.2026|01';
    }

    public function apply(SchemaInspector $schema): void
    {
        global $wpdb;

        $providers = Tables::name(Tables::PROVIDERS);
        $programs  = Tables::name(Tables::PROGRAMS);

        if (
            ! $schema->hasTable($providers)
            || ! $schema->hasTable($programs)
            || ! $schema->hasColumn($programs, 'code')
        ) {
            return;
        }

        $providerId = (int) $wpdb->get_var(
            $wpdb->prepare('SELECT id FROM %i WHERE slug = %s', $providers, 'volton')
        );
        $plan = VoltonPlans::all()[self::CODE] ?? null;

        if ($providerId <= 0 || $plan === null) {
            return;
        }

        $wpdb->query($wpdb->prepare(
            'UPDATE %i SET fixed_charge = %f WHERE provider_id = %d AND code = %s AND fixed_charge IS NULL',
            $programs,
            (float) $plan['fixedCharge'],
            $providerId,
            self::CODE
        ));
        $wpdb->query($wpdb->prepare(
            'UPDATE %i SET price_kwh = %f WHERE provider_id = %d AND code = %s AND price_kwh IS NULL',
            $programs,
            (float) $plan['priceKwh'],
            $providerId,
            self::CODE
        ));
    }
}
