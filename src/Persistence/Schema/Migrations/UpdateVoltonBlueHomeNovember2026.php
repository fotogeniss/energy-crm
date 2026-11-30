<?php

/**
 * (464) Τα οικιακά μπλε της Volton όπως τα έδωσε η ίδια, 30/11/2026:
 * Blue Flat 24M, Blue Fixed Plus 18M, Blue Flat 12M, Blue Smart 18M και
 * Smart M / Large / XLarge.
 *
 * - Μπαίνουν όσα λείπουν: το οικιακό Blue Flat 24M (χωρίς τιμές ακόμη) και τα
 *   πακέτα Smart M / Large / XLarge.
 * - Το υπάρχον Blue Smart γίνεται «Blue Smart 18M (29 € / 150 kWh)»: είναι το
 *   ίδιο πρόγραμμα, οι αιτήσεις του δεν αλλάζουν.
 * - Blue Flat 18M, Blue Flat και Blue Student απενεργοποιούνται, δεν
 *   σβήνονται (ίδιο σχήμα με το 0061): φεύγουν από τη «Νέα αίτηση», οι
 *   αιτήσεις που τα έχουν τα κρατούν.
 *
 * Οι κωδικοί είναι γραμμένοι εδώ, ώστε η μετάβαση να τρέχει πάντα όπως έτρεξε.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Persistence\Schema\Migrations;

use EnergyCRM\Domain\Forms\VoltonPlans;
use EnergyCRM\Persistence\Schema\Migration;
use EnergyCRM\Persistence\Schema\SchemaInspector;
use EnergyCRM\Persistence\Tables;

final class UpdateVoltonBlueHomeNovember2026 implements Migration
{
    public const NEW = [
        'volton_blue_flat_24m',
        'volton_blue_smart_m',
        'volton_blue_smart_l',
        'volton_blue_smart_xl',
    ];

    public const RETIRED = [
        'volton_blue_flat_18m',
        'volton_blue_flat',
        'volton_blue_student',
    ];

    public const SMART      = 'volton_blue_smart';
    public const SMART_NAME = 'Volton Blue Smart 18M (29 € / 150 kWh)';

    public function id(): string
    {
        return '0069_update_volton_blue_home_november_2026';
    }

    public function description(): string
    {
        return 'Volton: οικιακά μπλε 30/11 (Flat 24M, Smart M/Large/XLarge· τέλος Flat 18M, Flat, Student)';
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
            || ! $schema->hasColumn($programs, 'active')
        ) {
            return;
        }

        $providerId = (int) $wpdb->get_var(
            $wpdb->prepare('SELECT id FROM %i WHERE slug = %s', $providers, 'volton')
        );

        if ($providerId <= 0) {
            return;
        }

        $plans = VoltonPlans::all();
        $sort  = (int) $wpdb->get_var(
            $wpdb->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM %i WHERE provider_id = %d', $programs, $providerId)
        );

        foreach (self::NEW as $code) {
            $exists = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(*) FROM %i WHERE provider_id = %d AND code = %s',
                    $programs,
                    $providerId,
                    $code
                )
            );

            if ($exists > 0 || ! isset($plans[$code])) {
                continue;
            }

            $plan = $plans[$code];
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
                'sort_order'   => ++$sort,
            ]);
        }

        $wpdb->update($programs, ['name' => self::SMART_NAME], ['provider_id' => $providerId, 'code' => self::SMART]);

        foreach (self::RETIRED as $code) {
            $wpdb->update($programs, ['active' => 0], ['provider_id' => $providerId, 'code' => $code]);
        }
    }
}
