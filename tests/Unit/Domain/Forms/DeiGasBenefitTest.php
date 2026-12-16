<?php

/**
 * (501) ΔΕΗ GasBenefit: τρία κυμαινόμενα φυσικού αερίου (TTF), 24 μήνες, με
 * την ίδια αίτηση αερίου και τους δικούς τους Ειδικούς Όρους.
 *
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Forms;

use EnergyCRM\Domain\Forms\DeiCatalogue;
use EnergyCRM\Domain\Forms\FormTemplates;
use EnergyCRM\Domain\Pricing\DeiPrices2026;
use EnergyCRM\Domain\Pricing\ProgramPricing;
use EnergyCRM\Persistence\Schema\Migrations\AddDeiGasBenefit;
use PHPUnit\Framework\TestCase;

final class DeiGasBenefitTest extends TestCase
{
    private const FORMS = __DIR__ . '/../../../../assets/forms';

    public function testTheyPrintTheGasApplicationAndTheirOwnTerms(): void
    {
        foreach (AddDeiGasBenefit::NEW as $code) {
            self::assertTrue(DeiCatalogue::isGas($code), $code);
            self::assertSame(
                [DeiCatalogue::APP_GAS, 'dei_eo_' . substr($code, 4)],
                DeiCatalogue::paperwork($code, 0.0, '2026-12-16 10:00:00'),
                $code
            );

            $key = DeiCatalogue::termsSheet($code);
            $map = json_decode((string) file_get_contents(FormTemplates::mapPath(self::FORMS, $key)), true);
            self::assertIsArray($map, $key);
            self::assertCount(1, FormTemplates::pages(self::FORMS, $key, $map), $key);
            self::assertCount(1, $map['sigs'], $key);
        }
    }

    public function testGuaranteesAndCategoriesAreThoseOfTheTerms(): void
    {
        $plans = DeiCatalogue::all();

        self::assertSame(
            'Μηδέν ευρώ (0,00 €) - προωθητική ενέργεια',
            DeiCatalogue::gasGuarantee('dei_myhome_gasbenefit')
        );
        self::assertSame('Τριακόσια ευρώ (300,00 €)', DeiCatalogue::gasGuarantee('dei_mybuilding_gasbenefit'));
        self::assertSame('Τριακόσια ευρώ (300,00 €)', DeiCatalogue::gasGuarantee('dei_mybusiness_gasbenefit'));
        self::assertSame('home', $plans['dei_myhome_gasbenefit']['category']);
        self::assertSame('communal', $plans['dei_mybuilding_gasbenefit']['category']);
        self::assertSame('business', $plans['dei_mybusiness_gasbenefit']['category']);
        self::assertSame('variable', $plans['dei_mybusiness_gasbenefit']['priceType']);
    }

    /** Ο τύπος πάνω στο TTF δεν γίνεται φτιαχτή τιμή €/kWh. */
    public function testTheTtfFormulaIsANoteNotAPrice(): void
    {
        $prices = DeiPrices2026::all();

        foreach (AddDeiGasBenefit::NEW as $code) {
            self::assertNull($prices[$code]['price_kwh'], $code);
            self::assertStringContainsString('TTF', (string) $prices[$code]['pricing']['note'], $code);
            self::assertSame('none', ProgramPricing::rule($prices[$code] + ['pricing' => null])['kind'], $code);
        }

        self::assertSame(5.0, $prices['dei_myhome_gasbenefit']['fixed_charge']);
        self::assertNull($prices['dei_mybuilding_gasbenefit']['fixed_charge']);
        self::assertSame(5.0, $prices['dei_mybusiness_gasbenefit']['fixed_charge']);
    }
}
