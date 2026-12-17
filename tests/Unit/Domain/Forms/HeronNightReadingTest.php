<?php

/**
 * (513) ΗΡΩΝ: «Αρχική Μέτρηση Νυχτερινή». Ο συνεργάτης έγραφε μόνο μία
 * ένδειξη· η αίτηση έχει δύο κουτιά, ημερήσια και νυχτερινή, και τώρα
 * συμπληρώνονται και τα δύο.
 *
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Forms;

use EnergyCRM\Domain\Forms\ProviderFormFields;
use PHPUnit\Framework\TestCase;

final class HeronNightReadingTest extends TestCase
{
    private static function forms(): string
    {
        return dirname(__DIR__, 4) . '/assets/forms/';
    }

    public function testEveryHeronPowerSheetHasTheNightBoxNextToTheDayOne(): void
    {
        $sheets = glob(self::forms() . 'heron/heron_*.json') ?: [];
        $power  = 0;

        foreach ($sheets as $path) {
            if (str_contains(basename($path), '_gas_')) {
                continue;
            }

            $power++;
            $map   = json_decode((string) file_get_contents($path), true);
            $day   = $map['fields']['teleftaia_endeixi_metriti'][0] ?? null;
            $night = $map['fields']['endeixi_nyxterini'][0] ?? null;

            self::assertIsArray($day, basename($path));
            self::assertIsArray($night, basename($path) . ': λείπει το κουτί της νυχτερινής.');
            self::assertSame($day['y'], $night['y'], basename($path) . ': ίδια γραμμή με την ημερήσια.');
            self::assertGreaterThan($day['x'] + 40, $night['x'], basename($path) . ': στο δεξί κουτί.');
        }

        self::assertSame(21, $power);
    }

    public function testTheFormAsksForItAndThePrintFillsIt(): void
    {
        $inputs = ProviderFormFields::forTemplate('heron_basic_home', self::forms());

        self::assertArrayHasKey('day_indication', $inputs);
        self::assertArrayHasKey('night_indication', $inputs);
        self::assertStringContainsString(
            "'endeixi_nyxterini'         => \$xg( 'night_indication' ),",
            (string) file_get_contents(dirname(__DIR__, 4) . '/includes/class-ecrm-formfill.php')
        );
        self::assertFalse(ProviderFormFields::isPersonalInput('night_indication'));
    }
}
