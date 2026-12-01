<?php

/**
 * (431) Εγγύηση ρεύματος Protergia, πίνακες «Εγγυήσεις ΗΕ» (σελ. 7 και 8).
 * (465) Ποσά της Version 17, γραμμή-γραμμή από το PDF της Protergia.
 *
 * @kanonas K7
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Guarantee;

use EnergyCRM\Domain\Guarantee\PowerGuarantee;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PowerGuaranteeTest extends TestCase
{
    /** @return iterable<string, array{float, string, string, float}> */
    public static function amounts(): iterable
    {
        // Οικιακά, ίδιος χρήστης, χωρίς διακανονισμό (σελ. 7).
        yield 'οικιακό 8 ίδιος'         => [8.0, 'home', 'change_provider', 92.0];
        yield 'οικιακό 25 ίδιος'        => [25.0, 'home', 'change_provider', 92.0];
        yield 'οικιακό 35 ίδιος'        => [35.0, 'home', 'change_provider', 250.0];
        yield 'οικιακό 55 ίδιος'        => [55.0, 'home', 'change_provider', 600.0];
        yield 'οικιακό 85 ίδιος'        => [85.0, 'home', 'change_provider', 1500.0];
        yield 'οικιακό 135 ίδιος'       => [135.0, 'home', 'change_provider', 2500.0];
        yield 'οικιακό 250 ίδιος'       => [250.0, 'home', 'change_provider', 2000.0];
        // Οικιακά, νέος χρήστης.
        yield 'οικιακό 25 νέος'         => [25.0, 'home', 'succession', 92.0];
        yield 'οικιακό 35 νέος'         => [35.0, 'home', 'new_connection', 275.0];
        yield 'οικιακό 55 νέος'         => [55.0, 'home', 'reconnection', 660.0];
        yield 'οικιακό 85 νέος'         => [85.0, 'home', 'succession', 1650.0];
        yield 'οικιακό 135 νέος'        => [135.0, 'home', 'succession', 2750.0];
        yield 'οικιακό 250 νέος'        => [250.0, 'home', 'succession', 2200.0];
        yield 'κοινόχρηστο 25 kVA'      => [25.0, 'communal', 'change_provider', 92.0];
        // Κοινόχρηστο από 35 kVA: ο πίνακας των επαγγελματικών (σελ. 8).
        yield 'κοινόχρηστο 35 kVA'      => [35.0, 'communal', 'change_provider', 700.0];
        // Επαγγελματικά, ίδιος χρήστης, χωρίς διακανονισμό.
        yield 'επαγγ. 8 ίδιος'          => [8.0, 'business', 'change_provider', 150.0];
        yield 'επαγγ. 15 ίδιος'         => [15.0, 'business', 'change_provider', 150.0];
        yield 'επαγγ. 25 ίδιος'         => [25.0, 'business', 'change_provider', 200.0];
        yield 'επαγγ. 55 ίδιος'         => [55.0, 'business', 'change_provider', 1000.0];
        yield 'επαγγ. 85 ίδιος'         => [85.0, 'business', 'change_provider', 1800.0];
        yield 'επαγγ. 135 ίδιος'        => [135.0, 'business', 'change_provider', 2600.0];
        yield 'επαγγ. 250 ίδιος'        => [250.0, 'business', 'change_provider', 4600.0];
        // Επαγγελματικά, νέος χρήστης.
        yield 'επαγγ. 8 νέος'           => [8.0, 'business', 'succession', 150.0];
        yield 'επαγγ. 12 νέος'          => [12.0, 'business', 'reconnection', 240.0];
        yield 'επαγγ. 25 νέος'          => [25.0, 'business', 'new_connection', 370.0];
        yield 'επαγγ. 35 νέος'          => [35.0, 'business', 'succession', 850.0];
        yield 'επαγγ. 55 νέος'          => [55.0, 'business', 'succession', 1200.0];
        yield 'επαγγ. 85 νέος'          => [85.0, 'business', 'succession', 1850.0];
        yield 'επαγγ. 135 νέος'         => [135.0, 'business', 'succession', 2900.0];
        yield 'επαγγ. 300 νέος'         => [300.0, 'business', 'succession', 5350.0];
    }

    #[DataProvider('amounts')]
    public function testTheTable(float $kva, string $category, string $activation, float $expected): void
    {
        $out = PowerGuarantee::suggest($kva, $category, 'manual', $activation);

        self::assertNotNull($out);
        self::assertSame($expected, $out['amount']);
    }

    public function testStandingOrderIsZero(): void
    {
        $out = PowerGuarantee::suggest(25.0, 'business', 'standing_order', 'succession');

        self::assertSame(0.0, $out['amount'] ?? null);
    }

    public function testKotOnlyForTheSameHomeUser(): void
    {
        $amount = static fn (float $kva, string $cat, string $act, string $special): ?float
            => PowerGuarantee::suggest($kva, $cat, '', $act, $special)['amount'] ?? null;

        self::assertSame(40.0, $amount(8.0, 'home', 'change_provider', 'ΚΟΤ Β'));
        self::assertSame(40.0, $amount(8.0, 'home', 'change_provider', 'Ευάλωτος Πελάτης'));
        self::assertSame(92.0, $amount(8.0, 'home', 'succession', 'ΚΟΤ Α'));
        self::assertSame(200.0, $amount(25.0, 'business', 'change_provider', 'ΚΟΤ Α'));
    }

    public function testTheSameBusinessUserIsToldTheOtherAmounts(): void
    {
        $out = PowerGuarantee::suggest(25.0, 'business', '', 'change_provider');

        self::assertNotNull($out);
        // (465) Με διακανονισμό 440 €, νέος χρήστης 370 €, ΚΥ: προκαταβολή.
        self::assertStringContainsString('διακανονισμό πάνω από 400 €: 440 €', $out['reason']);
        self::assertStringContainsString('αλλάζει χρήστης: 370 €', $out['reason']);
        self::assertStringContainsString('Καθολική Υπηρεσία', $out['reason']);
        self::assertStringNotContainsString('προηγούμενου προμηθευτή', $out['reason']);
    }

    /** (465) Η αιτία λέει το ποσό με διακανονισμό, γιατί το CRM δεν ξέρει αν υπάρχει. */
    public function testTheSameHomeUserIsToldTheSettlementAmount(): void
    {
        $out = PowerGuarantee::suggest(35.0, 'home', 'manual', 'change_provider');

        self::assertNotNull($out);
        self::assertSame(250.0, $out['amount']);
        self::assertStringContainsString('διακανονισμό 400–1.000 €: 290 €', $out['reason']);
        self::assertStringContainsString('προκαταβολή 110 €', $out['reason']);
        self::assertStringContainsString(
            '1.750 €',
            PowerGuarantee::suggest(85.0, 'home', '', 'change_provider')['reason'] ?? ''
        );
    }

    public function testNoSuggestionWhereTheTableDoesNotApply(): void
    {
        self::assertNull(PowerGuarantee::suggest(8.0, 'home', '', 'renewal'));
        self::assertNull(PowerGuarantee::suggest(8.0, 'home', '', 'program_change'));
        self::assertNull(PowerGuarantee::suggest(8.0, 'mobile', '', 'change_provider'));
    }

    public function testWithoutPowerTheRulesDecide(): void
    {
        self::assertNull(PowerGuarantee::suggest(0.0, 'home', '', 'change_provider'));
    }
}
