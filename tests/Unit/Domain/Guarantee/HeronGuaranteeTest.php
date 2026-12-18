<?php

/**
 * (516) Εγγύηση ρεύματος ΗΡΩΝ (Back office 18/12/2026): 50 € οικιακό, 100 € έως
 * 25 kVA, και ο πίνακας 35–250 kVA πάνω από 25.
 *
 * @kanonas K7
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Guarantee;

use EnergyCRM\Domain\Guarantee\HeronGuarantee;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HeronGuaranteeTest extends TestCase
{
    /** @return iterable<string, array{float, string, float}> */
    public static function amounts(): iterable
    {
        yield 'οικιακό χωρίς ισχύ' => [0.0, 'home', 50.0];
        yield 'οικιακό 12 kVA' => [12.0, 'home', 50.0];
        yield 'Γ21 χωρίς ισχύ' => [0.0, 'business', 100.0];
        yield 'Γ23 8 kVA' => [8.0, 'business', 100.0];
        yield 'Γ21 25 kVA' => [25.0, 'business', 100.0];
        yield 'Γ22 35 kVA' => [35.0, 'business', 300.0];
        yield 'Γ22 40 kVA' => [40.0, 'business', 600.0];
        yield 'Γ22 55 kVA' => [55.0, 'business', 600.0];
        yield 'Γ23 85 kVA' => [85.0, 'business', 900.0];
        yield 'Γ22 135 kVA' => [135.0, 'business', 1200.0];
        yield 'Γ22 250 kVA' => [250.0, 'business', 1500.0];
        yield 'Γ22 400 kVA' => [400.0, 'business', 1500.0];
        yield 'κοινόχρηστο Γ21' => [15.0, 'communal', 100.0];
    }

    #[DataProvider('amounts')]
    public function testTheAmountWithoutABill(float $kva, string $category, float $amount): void
    {
        $out = HeronGuarantee::suggest($kva, $category, 'change_provider');

        self::assertNotNull($out);
        self::assertSame($amount, $out['amount']);
    }

    public function testTheReasonSaysWhatTheBillChanges(): void
    {
        $home = HeronGuarantee::suggest(0.0, 'home', 'change_provider');
        $biz  = HeronGuarantee::suggest(40.0, 'business', 'new_connection');

        self::assertNotNull($home);
        self::assertNotNull($biz);
        self::assertStringContainsString('πάνω από 50 € τα 50 €', $home['reason']);
        self::assertStringContainsString('40 kVA', $biz['reason']);
        self::assertStringContainsString('η ίδια (και 0 €)', $biz['reason']);
    }

    public function testRenewalAndProgramChangeKeepTheirGuarantee(): void
    {
        self::assertNull(HeronGuarantee::suggest(10.0, 'home', 'renewal'));
        self::assertNull(HeronGuarantee::suggest(10.0, 'business', 'program_change'));
        self::assertNull(HeronGuarantee::suggest(10.0, 'farm', 'change_provider'));
    }

    public function testTheControllerAsksHeronForHeronPower(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../../../src/Http/GuaranteeSuggestController.php');

        self::assertStringContainsString('HeronGuarantee::suggest(', $source);
        self::assertStringContainsString('HeronGuarantee::SOURCE', $source);
    }
}
