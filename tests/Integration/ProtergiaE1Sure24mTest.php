<?php

/**
 * (526) Το «Επαγγελματικό 1 Value Sure 24M» μπαίνει μία φορά, με την τιμή και
 * τη ρήτρα του εντύπου, και δεν σκεπάζει ό,τι έγραψε ο διαχειριστής.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use ECRM_FormFill;
use EnergyCRM\Domain\Forms\ProtergiaPromo;
use EnergyCRM\Persistence\Schema\Migrations\AddProtergiaE1Sure24m;
use EnergyCRM\Persistence\Schema\SchemaInspector;
use EnergyCRM\Persistence\Tables;

final class ProtergiaE1Sure24mTest extends IntegrationTestCase
{
    public function testItIsAddedOnceWithThePrintedPrice(): void
    {
        global $wpdb;

        $programs = Tables::name(Tables::PROGRAMS);
        $wpdb->delete($programs, ['code' => AddProtergiaE1Sure24m::CODE]);

        (new AddProtergiaE1Sure24m())->apply(new SchemaInspector());
        (new AddProtergiaE1Sure24m())->apply(new SchemaInspector());

        $rows = $this->rows();
        self::assertCount(1, $rows);
        self::assertSame('business', $rows[0]['category']);
        self::assertSame('fixed', $rows[0]['price_type']);
        self::assertSame(1, (int) $rows[0]['active']);
        self::assertEqualsWithDelta(0.179, (float) $rows[0]['price_kwh'], 0.00001);
        self::assertEqualsWithDelta(15.90, (float) $rows[0]['fixed_charge'], 0.001);
        self::assertCount(24, (array) json_decode((string) $rows[0]['exit_fees'], true));

        $wpdb->update($programs, ['price_kwh' => 0.2, 'active' => 0], ['id' => $rows[0]['id']]);
        (new AddProtergiaE1Sure24m())->apply(new SchemaInspector());

        $again = $this->rows()[0];
        self::assertEqualsWithDelta(0.2, (float) $again['price_kwh'], 0.00001);
        self::assertSame(0, (int) $again['active']);
    }

    public function testTheApplicationPrintsItsOwnSheetWithTheXmasDeal(): void
    {
        $keys = ECRM_FormFill::template_keys([
            'provider_name'   => 'PROTERGIA',
            'energy_type'     => 'power',
            'customer_type'   => 'company',
            'program_code'    => AddProtergiaE1Sure24m::CODE,
            'activation_type' => 'provider_change',
            'signed_at'       => '2026-12-23 12:00:00',
        ]);

        self::assertSame([AddProtergiaE1Sure24m::CODE, ProtergiaPromo::XMAS_2026], $keys);
    }

    public function testTheRepresentativesIdIsTheirsAndASoleTraderSignsWithTheirOwn(): void
    {
        $id = static fn (string $type, string $rep): string => (string) ECRM_FormFill::values([
            'customer_type' => $type,
            'adt'           => 'ΠΕΛ1',
            'extra_json'    => (string) json_encode(['rep_id' => $rep]),
        ])['adt_ekprosopou'];

        self::assertSame('ΕΚΠ1', $id('company', 'ΕΚΠ1'));
        self::assertSame('', $id('company', ''));
        self::assertSame('ΕΚΠ1', $id('sole_prop', 'ΕΚΠ1'));
        self::assertSame('ΠΕΛ1', $id('sole_prop', ''));
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        global $wpdb;

        /** @var list<array<string, mixed>> $rows */
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE code = %s',
                Tables::name(Tables::PROGRAMS),
                AddProtergiaE1Sure24m::CODE
            ),
            ARRAY_A
        );

        return $rows;
    }
}
