<?php

/**
 * (502) ΔΕΗ Γ22 / Γ23 και Γ1/Γ1Ν στο πακέτο «Αίτηση/Σύμβαση»: η ισχύς
 * (kVA) διαλέγει σύμβαση μικρού ή μεγάλου πελάτη, οι Όροι υπογράφονται, και
 * ό,τι Γ1 υπογράφηκε πριν ξανατυπώνεται στα παλιά του χαρτιά.
 *
 * @kanonas K1
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Forms;

use EnergyCRM\Domain\Forms\DeiCatalogue;
use EnergyCRM\Domain\Forms\FormTemplates;
use EnergyCRM\Domain\Pricing\DeiPrices2026;
use PHPUnit\Framework\TestCase;

final class DeiG22G23Test extends TestCase
{
    private const FORMS = __DIR__ . '/../../../../assets/forms';

    public function testG22AndG23PrintTheNewContractNotTheOldApplication(): void
    {
        foreach (['dei_g22', 'dei_g23'] as $code) {
            self::assertSame(
                [DeiCatalogue::CONTRACT_SMALL, 'dei_eo_' . substr($code, 4)],
                DeiCatalogue::paperwork($code, 25.0, '2026-12-16 10:00:00'),
                $code
            );
            self::assertNotContains(DeiCatalogue::APP_SMALL, DeiCatalogue::paperwork($code, 25.0), $code);
        }
    }

    public function testFromThirtyFiveKvaTheLargeCustomerContract(): void
    {
        self::assertSame(DeiCatalogue::CONTRACT_SMALL, DeiCatalogue::application('dei_g22', 34.9));
        self::assertSame(DeiCatalogue::CONTRACT_LARGE, DeiCatalogue::application('dei_g22', 35.0));
        self::assertSame(DeiCatalogue::CONTRACT_LARGE, DeiCatalogue::application('dei_g23', 60.0));
        self::assertSame(DeiCatalogue::CONTRACT_LARGE, DeiCatalogue::application('dei_g1', 35.0));
        self::assertSame(35.0, DeiCatalogue::kva('35 kVA'));
    }

    public function testG1HasNoGreenPassAndSignsItsNewTerms(): void
    {
        self::assertSame(
            [DeiCatalogue::CONTRACT_SMALL, 'dei_eo_g1'],
            DeiCatalogue::paperwork('dei_g1', 8.0, '2026-12-16 10:00:00')
        );

        foreach (['dei_eo_g1', 'dei_eo_g22', 'dei_eo_g23'] as $key) {
            $map = json_decode((string) file_get_contents(FormTemplates::mapPath(self::FORMS, $key)), true);
            self::assertIsArray($map, $key);
            self::assertSame([2], array_column($map['sigs'], 'page'), $key);
            self::assertCount(2, FormTemplates::pages(self::FORMS, $key, $map), $key);
        }
    }

    /** @kanonas K1 */
    public function testWhatWasSignedOnTheOldG1KeepsItsPapers(): void
    {
        self::assertFalse(DeiCatalogue::isPackaged('dei_g1', '2026-12-10 12:00:00'));
        self::assertSame(DeiCatalogue::TERMS_G1_V1, DeiCatalogue::termsSheet('dei_g1', '2026-12-10 12:00:00'));
        self::assertSame(
            [DeiCatalogue::APP_SMALL, DeiCatalogue::TERMS_G1_V1, DeiCatalogue::TERMS_SMALL],
            DeiCatalogue::paperwork('dei_g1', 8.0, '2026-12-10 12:00:00')
        );
    }

    public function testPricesAreTheBasePricesOfTheTerms(): void
    {
        $prices = DeiPrices2026::all();

        self::assertSame([0.157, 5.0], [$prices['dei_g22']['price_kwh'], $prices['dei_g22']['fixed_charge']]);
        self::assertSame([0.209, 5.0], [$prices['dei_g23']['price_kwh'], $prices['dei_g23']['fixed_charge']]);
        self::assertSame([[200, 0.145], [null, 0.172]], $prices['dei_g1']['pricing']['tiers']);
        self::assertSame('business', DeiCatalogue::all()['dei_g22']['category']);
    }
}
