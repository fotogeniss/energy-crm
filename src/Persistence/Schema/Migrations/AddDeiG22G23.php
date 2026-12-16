<?php

/**
 * (502) ΔΕΗ: τα Γ22 και Γ23 Επαγγελματικά, και το Γ1/Γ1Ν ξανά στα
 * προγράμματα που πουλάμε (Back office 16/12/2026, με τα πακέτα τους).
 *
 * Το Γ22 και το Γ23 μπαίνουν με κωδικό και τιμή. Το Γ1 ξανανοίγει (η 0063 το
 * είχε κλείσει) και παίρνει τη Βασική Τιμή των νέων Όρων, μόνο αν η τιμή του
 * είναι ακόμα αυτή που έγραψε το seed (`price_updated` το πολύ η 0062/0063) --
 * τιμή που διόρθωσε χειριστής δεν πατιέται.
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

final class AddDeiG22G23 implements Migration
{
    public const NEW = ['dei_g22', 'dei_g23'];

    /** Η μέρα των Ειδικών Όρων. */
    private const AS_OF = '2026-12-16';

    public function id(): string
    {
        return '0074_add_dei_g22_g23';
    }

    public function description(): string
    {
        return 'ΔΕΗ: Γ22 και Γ23 Επαγγελματικά, Γ1/Γ1Ν ξανά ενεργό (502)';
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

        // Γ1/Γ1Ν: ξανά ενεργό, με τη Βασική Τιμή των νέων Όρων όπου η τιμή
        // είναι ακόμα του seed.
        // phpcs:disable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
        $wpdb->query(
            $wpdb->prepare(
                'UPDATE %i SET active = 1 WHERE provider_id = %d AND code = %s',
                [$programs, $providerId, 'dei_g1']
            )
        );
        $wpdb->query(
            $wpdb->prepare(
                'UPDATE %i SET price_kwh = NULL, fixed_charge = %f, pricing = %s, price_updated = %s
                 WHERE provider_id = %d AND code = %s AND (price_updated IS NULL OR price_updated <= %s)',
                [
                    $programs,
                    (float) $prices['dei_g1']['fixed_charge'],
                    (string) json_encode($prices['dei_g1']['pricing'], JSON_UNESCAPED_UNICODE),
                    self::AS_OF,
                    $providerId,
                    'dei_g1',
                    DeiCatalogue::AS_OF_NOVEMBER,
                ]
            )
        );
        // phpcs:enable WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders
    }
}
