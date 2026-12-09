<?php

/**
 * (456) Volton: η αίτηση τυπώνει και τους Ειδικούς Όρους του προγράμματος,
 * και η μετάβαση 0067 φέρνει τα νέα κίτρινα προγράμματα στη βάση.
 * (457) Και τα νέα μπλε (0068), μία φορά το καθένα.
 * (464) Τα οικιακά μπλε της 30/11 (0069): νέα μία φορά, τα παλιά ανενεργά.
 *
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use ECRM_FormFill;
use EnergyCRM\Persistence\Schema\Migrations\AddVoltonBlueNovember2026;
use EnergyCRM\Persistence\Schema\Migrations\AddVoltonYellowNovember2026;
use EnergyCRM\Persistence\Schema\Migrations\UpdateVoltonBlueHomeNovember2026;
use EnergyCRM\Persistence\Schema\SchemaInspector;
use EnergyCRM\Persistence\Tables;

final class VoltonPaperworkPrintTest extends IntegrationTestCase
{
    public function testTheApplicationCarriesTheProgramTermsAndThePromotion(): void
    {
        $keys = ECRM_FormFill::template_keys([
            'provider_name' => 'Volton',
            'energy_type'   => 'power',
            'program_code'  => 'volton_stay_win_g22',
        ]);

        self::assertSame(
            ['volton_he', 'volton_go', 'volton_eo_stay_win_g22', 'volton_promo_stay_win_g22'],
            $keys
        );
    }

    /** Υπογεγραμμένη πριν: το ίδιο χαρτί που υπέγραψε ο πελάτης (K1). */
    public function testAnOlderSignedContractPrintsWhatWasSigned(): void
    {
        $keys = ECRM_FormFill::template_keys([
            'provider_name' => 'Volton',
            'energy_type'   => 'power',
            'program_code'  => 'volton_stay_win',
            'signed_at'     => '2026-11-10 12:00:00',
        ]);

        self::assertSame(['volton_he_v1'], $keys);
    }

    public function testTheMigrationAddsTheNewPlansAndFillsOnlyEmptyCharges(): void
    {
        global $wpdb;

        $providers = Tables::name(Tables::PROVIDERS);
        $programs  = Tables::name(Tables::PROGRAMS);

        $provider = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE slug = %s', $providers, 'volton'));

        if ($provider <= 0) {
            $wpdb->insert($providers, ['slug' => 'volton', 'name' => 'Volton']);
            $provider = (int) $wpdb->insert_id;
        }

        $wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE provider_id = %d AND code IN '
            . "('volton_yellow_protect_oct26', 'volton_yellow_standard_g21',"
            . " 'volton_yellow_simple_g22', 'volton_yellow_simple_g23')",
            $programs,
            $provider
        ));
        $wpdb->insert($programs, [
            'provider_id' => $provider, 'name' => 'Simple Γ22', 'code' => 'volton_yellow_simple_g22',
            'energy_type' => 'power', 'category' => 'business', 'price_type' => 'variable', 'active' => 1,
        ]);
        // Ο διαχειριστής έβαλε ήδη πάγιο: δεν το πατάμε.
        $wpdb->insert($programs, [
            'provider_id' => $provider, 'name' => 'Simple Γ23', 'code' => 'volton_yellow_simple_g23',
            'energy_type' => 'power', 'category' => 'business', 'price_type' => 'variable', 'active' => 1,
            'fixed_charge' => 7.50,
        ]);

        (new AddVoltonYellowNovember2026())->apply(new SchemaInspector());
        (new AddVoltonYellowNovember2026())->apply(new SchemaInspector());

        $charge = static fn (string $code): ?string => $wpdb->get_var($wpdb->prepare(
            'SELECT fixed_charge FROM %i WHERE provider_id = %d AND code = %s',
            $programs,
            $provider,
            $code
        ));
        $count  = static fn (string $code): int => (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE provider_id = %d AND code = %s',
            $programs,
            $provider,
            $code
        ));

        self::assertSame(1, $count('volton_yellow_protect_oct26'));
        self::assertSame(1, $count('volton_yellow_standard_g21'));
        self::assertEqualsWithDelta(10.90, (float) $charge('volton_yellow_protect_oct26'), 0.001);
        self::assertEqualsWithDelta(6.90, (float) $charge('volton_yellow_simple_g22'), 0.001);
        self::assertEqualsWithDelta(7.50, (float) $charge('volton_yellow_simple_g23'), 0.001);
    }

    public function testTheBlueMigrationAddsEachNewPlanOnce(): void
    {
        global $wpdb;

        $providers = Tables::name(Tables::PROVIDERS);
        $programs  = Tables::name(Tables::PROGRAMS);

        $provider = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE slug = %s', $providers, 'volton'));

        if ($provider <= 0) {
            $wpdb->insert($providers, ['slug' => 'volton', 'name' => 'Volton']);
            $provider = (int) $wpdb->insert_id;
        }

        (new AddVoltonBlueNovember2026())->apply(new SchemaInspector());
        (new AddVoltonBlueNovember2026())->apply(new SchemaInspector());

        foreach (AddVoltonBlueNovember2026::NEW as $code) {
            self::assertSame(1, (int) $wpdb->get_var($wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE provider_id = %d AND code = %s AND active = 1',
                $programs,
                $provider,
                $code
            )), $code);
        }

        self::assertEqualsWithDelta(0.180, (float) $wpdb->get_var($wpdb->prepare(
            'SELECT price_kwh FROM %i WHERE provider_id = %d AND code = %s',
            $programs,
            $provider,
            'volton_blue_fixed_plus_18m'
        )), 0.0001);
    }

    public function testTheHomeBlueUpdateAddsRetiresAndRenames(): void
    {
        global $wpdb;

        $providers = Tables::name(Tables::PROVIDERS);
        $programs  = Tables::name(Tables::PROGRAMS);

        $provider = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE slug = %s', $providers, 'volton'));

        if ($provider <= 0) {
            $wpdb->insert($providers, ['slug' => 'volton', 'name' => 'Volton']);
            $provider = (int) $wpdb->insert_id;
        }

        foreach ([...UpdateVoltonBlueHomeNovember2026::RETIRED, UpdateVoltonBlueHomeNovember2026::SMART] as $code) {
            $wpdb->delete($programs, ['provider_id' => $provider, 'code' => $code]);
            $wpdb->insert($programs, [
                'provider_id' => $provider,
                'name'        => 'Παλιό ' . $code,
                'code'        => $code,
                'energy_type' => 'power',
                'category'    => 'home',
                'price_type'  => 'fixed',
                'active'      => 1,
            ]);
        }

        (new UpdateVoltonBlueHomeNovember2026())->apply(new SchemaInspector());
        (new UpdateVoltonBlueHomeNovember2026())->apply(new SchemaInspector());

        $row = static fn (string $code): ?array => $wpdb->get_row($wpdb->prepare(
            'SELECT COUNT(*) AS n, MAX(active) AS active, MAX(name) AS name, MAX(fixed_charge) AS charge,'
            . ' MAX(price_kwh) AS kwh FROM %i WHERE provider_id = %d AND code = %s',
            $programs,
            $provider,
            $code
        ), ARRAY_A);

        foreach (UpdateVoltonBlueHomeNovember2026::NEW as $code) {
            self::assertSame('1', (string) $row($code)['n'], $code);
            self::assertSame('1', (string) $row($code)['active'], $code);
        }

        foreach (UpdateVoltonBlueHomeNovember2026::RETIRED as $code) {
            self::assertSame('0', (string) $row($code)['active'], $code . ' έμεινε ενεργό.');
        }

        self::assertSame(UpdateVoltonBlueHomeNovember2026::SMART_NAME, $row('volton_blue_smart')['name']);
        self::assertSame('1', (string) $row('volton_blue_smart')['active']);
        self::assertEqualsWithDelta(116.00, (float) $row('volton_blue_smart_xl')['charge'], 0.001);
        // (471) Οι τιμές ήρθαν με τους Ειδικούς Όρους: η 0069 τις παίρνει από τον κατάλογο.
        self::assertEqualsWithDelta(13.90, (float) $row('volton_blue_flat_24m')['charge'], 0.001);
    }
}
