<?php

/**
 * (329) Ο πίνακας εγγυήσεων ΦΑ της Protergia.
 * (465) Ποσά της Version 17.
 *
 * @kanonas K7
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Guarantee;

use EnergyCRM\Domain\Forms\ProtergiaGasSheets;
use EnergyCRM\Domain\Guarantee\GasMeterGuarantee;
use PHPUnit\Framework\TestCase;

final class GasMeterGuaranteeTest extends TestCase
{
    public function testTheAmountComesFromMeterAndCategory(): void
    {
        $amount = static fn (string $meter, string $category): ?float
            => GasMeterGuarantee::suggest($meter, $category, 'manual', 'change_provider')['amount'] ?? null;

        // [Οικιακά, Κοινόχρηστα, Εμπορικά], γραμμή-γραμμή από τη v17.
        $table = [
            'G2,5' => [60, 60, 125], 'G4' => [60, 60, 125], 'G6' => [150, 150, 320],
            'G10' => [250, 250, 550], 'G16' => [450, 450, 700], 'G25' => [600, 600, 1000],
            'G40' => [1000, 1000, 1500], 'G65' => [1000, 1000, 2500],
            'G100' => [1000, 1000, 5200], 'G160' => [1000, 1000, 5200],
        ];

        foreach ($table as $meter => [$home, $communal, $business]) {
            self::assertSame((float) $home, $amount($meter, 'home'), $meter . ' οικιακό');
            self::assertSame((float) $communal, $amount($meter, 'communal'), $meter . ' κοινόχρηστο');
            self::assertSame((float) $business, $amount($meter, 'business'), $meter . ' εμπορικό');
        }
    }

    public function testStandingOrderMeansZero(): void
    {
        $out = GasMeterGuarantee::suggest('G25', 'business', 'standing_order', '');

        self::assertSame(0.0, $out['amount']);
        self::assertStringContainsString('πάγια εντολή', $out['reason']);
    }

    /** (465) Η v17 δεν λέει πια «εγγύηση προηγούμενου προμηθευτή». */
    public function testTheActivationDoesNotChangeTheAmount(): void
    {
        $change = GasMeterGuarantee::suggest('G4', 'home', 'manual', 'change_provider');
        $new    = GasMeterGuarantee::suggest('G4', 'home', 'manual', 'new_connection');

        self::assertSame(60.0, $change['amount'] ?? null);
        self::assertSame($new, $change);
        self::assertStringNotContainsString('ίδιος χρήστης', $change['reason'] ?? '');
    }

    public function testUnknownMeterOrCategoryLeavesItToTheRules(): void
    {
        self::assertNull(GasMeterGuarantee::suggest('', 'home', '', ''));
        self::assertNull(GasMeterGuarantee::suggest('G7', 'home', '', ''));
        self::assertNull(GasMeterGuarantee::suggest('G4', 'other', '', ''));
    }

    public function testEveryMeterTheFormOffersIsInTheTable(): void
    {
        foreach (ProtergiaGasSheets::METER_TYPES as $meter) {
            self::assertSame($meter, GasMeterGuarantee::meter($meter));
        }

        self::assertSame('G2,5', GasMeterGuarantee::meter('g 2.5'));
    }
}
