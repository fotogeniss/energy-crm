<?php

/**
 * (499) Αίτηση ρεύματος ΗΡΩΝ: τυπώνει το έντυπο του προγράμματος, και τίποτα
 * για πρόγραμμα εκτός καταλόγου.
 *
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use ECRM_FormFill;

final class HeronPrintTest extends IntegrationTestCase
{
    public function testTheProgramDecidesTheSheet(): void
    {
        self::assertSame(
            ['heron_blue_zone_business'],
            ECRM_FormFill::template_keys([
                'provider_name' => 'ΗΡΩΝ',
                'energy_type'   => 'power',
                'customer_type' => 'individual',
                'program_code'  => 'heron_blue_zone_business',
            ])
        );
    }

    public function testGasPrintsTheGasForm(): void
    {
        self::assertSame(
            ['heron_gas_max_home'],
            ECRM_FormFill::template_keys([
                'provider_name' => 'ΗΡΩΝ',
                'energy_type'   => 'gas',
                'program_code'  => 'heron_gas_max_home',
            ])
        );
    }

    public function testAProgramOutsideTheCatalogueDoesNotPrint(): void
    {
        self::assertSame(
            [],
            ECRM_FormFill::template_keys(['provider_name' => 'ΗΡΩΝ', 'energy_type' => 'power', 'program_code' => ''])
        );
    }

    public function testTheTwoPaperBillBoxesAreSeparate(): void
    {
        $post = ECRM_FormFill::values(['extra_json' => '{"bill_delivery":"post"}']);
        $both = ECRM_FormFill::values(['extra_json' => '{"bill_delivery":"both"}']);

        self::assertSame(['X', ''], [$post['heron_logariasmos_mono_entypo'], $post['heron_logariasmos_kai_entypo']]);
        self::assertSame(['', 'X'], [$both['heron_logariasmos_mono_entypo'], $both['heron_logariasmos_kai_entypo']]);
    }
}
