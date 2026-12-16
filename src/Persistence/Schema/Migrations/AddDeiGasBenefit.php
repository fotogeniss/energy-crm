<?php

/**
 * (501) ΔΕΗ: τα τρία GasBenefit (myHome, myBuilding, myBusiness), κυμαινόμενα
 * φυσικού αερίου πάνω στο TTF, από τους Ειδικούς Όρους που έστειλε το Back
 * office 16/12/2026.
 *
 * Μόνο προσθήκη: δεν κλείνει τίποτα άλλο (τα GasControl μένουν). Η επανεκτέλεση
 * προσπερνά ό,τι υπάρχει ήδη με τον ίδιο κωδικό, και η τιμή γράφεται μόνο όπου
 * δεν την έχει αγγίξει χειριστής (`price_updated` κενό).
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Persistence\Schema\Migrations;

use EnergyCRM\Domain\Forms\DeiCatalogue;
use EnergyCRM\Domain\Pricing\DeiPrices2026;
use EnergyCRM\Persistence\Schema\Migration;
use EnergyCRM\Persistence\Schema\SchemaInspector;
use EnergyCRM\Persistence\Tables;

final class AddDeiGasBenefit implements Migration
{
    public const NEW = ['dei_myhome_gasbenefit', 'dei_mybuilding_gasbenefit', 'dei_mybusiness_gasbenefit'];

    /** Η μέρα των Ειδικών Όρων. */
    private const AS_OF = '2026-12-16';

    public function id(): string
    {
        return '0073_add_dei_gas_benefit';
    }

    public function description(): string
    {
        return 'ΔΕΗ: myHome, myBuilding και myBusiness GasBenefit (501)';
    }

    public function apply(SchemaInspector $schema): void
    {
        global $wpdb;

        $providers = Tables::name(Tables::PROVIDERS);
        $programs  = Tables::name(Tables::PROGRAMS);

        if (! $schema->hasTable($providers) || ! $schema->hasTable($programs)) {
            return;
        }

        foreach (['code', 'active', 'price_kwh', 'fixed_charge', 'pricing', 'price_updated'] as $column) {
            if (! $schema->hasColumn($programs, $column)) {
                return;
            }
        }

        $providerId = (int) $wpdb->get_var(
            $wpdb->prepare('SELECT id FROM %i WHERE slug = %s', $providers, DeiCatalogue::SLUG)
        );

        if ($providerId <= 0) {
            return;
        }

        $plans  = DeiCatalogue::all();
        $prices = DeiPrices2026::all();

        foreach (self::NEW as $code) {
            $exists = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(*) FROM %i WHERE provider_id = %d AND code = %s',
                    $programs,
                    $providerId,
                    $code
                )
            );

            if ($exists === 0) {
                $wpdb->insert($programs, [
                    'provider_id' => $providerId,
                    'name'        => $plans[$code]['label'],
                    'code'        => $code,
                    'energy_type' => DeiCatalogue::energy($code),
                    'category'    => $plans[$code]['category'],
                    'price_type'  => $plans[$code]['priceType'],
                    'active'      => 1,
                    'sort_order'  => $plans[$code]['sort'],
                ]);
            }

            $wpdb->update(
                $programs,
                [
                    'price_kwh'     => $prices[$code]['price_kwh'],
                    'fixed_charge'  => $prices[$code]['fixed_charge'],
                    'pricing'       => (string) json_encode($prices[$code]['pricing'], JSON_UNESCAPED_UNICODE),
                    'price_updated' => self::AS_OF,
                ],
                ['provider_id' => $providerId, 'code' => $code, 'price_updated' => null]
            );
        }
    }
}
