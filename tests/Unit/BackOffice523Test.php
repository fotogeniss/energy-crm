<?php

/**
 * (523) Back office και Γεωργία, 21-22/12/2026: Green Pass Pro στα
 * επαγγελματικά ΔΕΗ, εγγύηση «ΜΗΔΕΝ» με γράμματα, στοιχεία εταιρείας στο δικό
 * τους τμήμα, το σωστό όριο μεγέθους αρχείου, τύπος πελάτη από το AI.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use EnergyCRM\Domain\Forms\DeiCatalogue;
use EnergyCRM\Domain\Forms\FormTemplates;
use EnergyCRM\Domain\Forms\GreekAmount;
use EnergyCRM\Infrastructure\UploadCheck;
use PHPUnit\Framework\TestCase;

final class BackOffice523Test extends TestCase
{
    public function testGreenPassProInEveryBusinessPowerPlan(): void
    {
        foreach (['dei_mybusiness_enter', 'dei_g21', 'dei_g22', 'dei_g23'] as $code) {
            foreach ([8.0, 60.0] as $kva) {
                $sheets = DeiCatalogue::paperwork($code, $kva);

                self::assertSame(DeiCatalogue::GREEN_PASS_PRO, $sheets[1], $code);
                self::assertNotContains(DeiCatalogue::GREEN_PASS, $sheets, $code);
            }
        }

        foreach (['dei_myhome_enter', 'dei_mybusiness_gasbenefit'] as $code) {
            self::assertNotContains(DeiCatalogue::GREEN_PASS_PRO, DeiCatalogue::paperwork($code, 8.0), $code);
        }

        self::assertContains(DeiCatalogue::GREEN_PASS_PRO, DeiCatalogue::templates());
    }

    /** @kanonas K1 */
    public function testWhatWasSignedBeforeIsPrintedWithoutIt(): void
    {
        self::assertNotContains(
            DeiCatalogue::GREEN_PASS_PRO,
            DeiCatalogue::paperwork('dei_mybusiness_enter', 8.0, '2026-12-21 23:59:59')
        );
        self::assertContains(
            DeiCatalogue::GREEN_PASS_PRO,
            DeiCatalogue::paperwork('dei_mybusiness_enter', 8.0, '2026-12-22 18:00:00')
        );
    }

    public function testTheSheetHasTwoPagesAndIsSignedOnTheSecond(): void
    {
        $dir = dirname(__DIR__, 2) . '/assets/forms/';
        $map = json_decode((string) file_get_contents($dir . 'dei/dei_greenpass_pro.json'), true);

        self::assertIsArray($map);
        self::assertCount(2, FormTemplates::pages($dir, DeiCatalogue::GREEN_PASS_PRO, $map));
        self::assertSame([2], array_column($map['sigs'], 'page'));
        self::assertSame('company', $map['fields']['onomateponymo_ekprosopou']['when']);
    }

    public function testZeroWrittenInWordsIsAnAmount(): void
    {
        foreach (['ΜΗΔΕΝ', 'μηδέν', 'Μηδέν ευρώ', 'μηδενική', '0'] as $typed) {
            self::assertSame(0, GreekAmount::cents($typed), $typed);
        }

        self::assertSame('0,00', GreekAmount::figure('ΜΗΔΕΝ'));
        self::assertSame('Μηδέν', GreekAmount::words('ΜΗΔΕΝ', false));
        self::assertNull(GreekAmount::cents('δεν ξέρω'));
        self::assertSame(10000, GreekAmount::cents('100'));
    }

    public function testTheMessageSaysTheRealLimit(): void
    {
        self::assertSame(2, UploadCheck::limitMb(2 * 1024 * 1024));
        self::assertSame(12, UploadCheck::limitMb(16 * 1024 * 1024));
        self::assertSame(12, UploadCheck::limitMb(0));
    }

    public function testG21IsOfferedForCommonSpacesToo(): void
    {
        self::assertSame(['dei_g21' => ['communal']], DeiCatalogue::alsoIn());
        self::assertStringContainsString("'program_also'", self::source('src/Http/CatalogueController.php'));
        self::assertStringContainsString('programAlso[pr.code]', self::source('public/assets/ecrm-form.js'));
    }

    /** Το AI απαντά «Ιδιώτης» όταν αμφιβάλλει: δεν σβήνει την «Εταιρεία» του συνεργάτη. */
    public function testTheReadingNeverTurnsACompanyIntoAPrivatePerson(): void
    {
        $js = self::source('public/assets/ecrm-form.js');

        self::assertStringContainsString('setReadCustomerType(d.data[k])', $js);
        self::assertStringContainsString(
            "if (val === 'individual' && state.customer_type && state.customer_type !== 'individual') return;",
            $js
        );
        self::assertStringContainsString('data-company-hint', self::source('public/class-ecrm-shortcodes.php'));
    }

    private static function source(string $file): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    }
}
