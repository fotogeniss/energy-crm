<?php

/**
 * (515) Protergia Xmas Energy Deal: στα τρία τιμολόγια της προσφοράς, όχι σε
 * διαδοχή, για αιτήσεις που υπογράφονται 01-31.12.2026, το έντυπο της
 * προωθητικής τυπώνεται μαζί με την αίτηση.
 *
 * @kanonas K1
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Forms;

use EnergyCRM\Domain\Forms\ProtergiaBizCatalogue;
use EnergyCRM\Domain\Forms\ProtergiaCatalogue;
use EnergyCRM\Domain\Forms\ProtergiaPromo;
use PHPUnit\Framework\TestCase;

final class ProtergiaPromoTest extends TestCase
{
    private static function forms(): string
    {
        return dirname(__DIR__, 4) . '/assets/forms/protergia/';
    }

    public function testTheFourTariffsGetTheSheetInDecember(): void
    {
        self::assertCount(4, ProtergiaPromo::XMAS_PROGRAMS);
        self::assertContains('protergia_epag1_sure_24m', ProtergiaPromo::XMAS_PROGRAMS);

        foreach (ProtergiaPromo::XMAS_PROGRAMS as $program) {
            self::assertSame(
                ProtergiaPromo::XMAS_2026,
                ProtergiaPromo::sheetFor($program, 'change_provider', '2026-12-17 10:00:00'),
                $program
            );
            // Ζωντανά τιμολόγια του καταλόγου, όχι αποσυρμένα.
            self::assertTrue(
                array_key_exists($program, ProtergiaCatalogue::added()) || ProtergiaBizCatalogue::exists($program),
                $program
            );
            self::assertFalse(ProtergiaCatalogue::isRetired($program), $program);
            self::assertFalse(ProtergiaBizCatalogue::isRetired($program), $program);
        }
    }

    public function testNotForOtherTariffsSuccessionsOrOutsideTheWindow(): void
    {
        $dec = '2026-12-17 10:00:00';
        $s5  = 'protergia_value_sure5_12m';

        self::assertSame('', ProtergiaPromo::sheetFor('protergia_value_standard2', 'change_provider', $dec));
        self::assertSame('', ProtergiaPromo::sheetFor($s5, 'succession', $dec));
        self::assertSame('', ProtergiaPromo::sheetFor($s5, 'change_provider', '2026-11-30 23:59:59'));
        self::assertSame('', ProtergiaPromo::sheetFor($s5, 'change_provider', '2027-01-01 00:00:00'));
        self::assertSame('', ProtergiaPromo::sheetFor('protergia_value_sure5_12m', 'change_provider', ''));
        self::assertSame(
            ProtergiaPromo::XMAS_2026,
            ProtergiaPromo::sheetFor('protergia_value_balance2_12m', 'new_connection', '2026-12-31 23:59:59')
        );
    }

    public function testTheSheetIsThereWithNameDateAndSignature(): void
    {
        $key = ProtergiaPromo::XMAS_2026;

        self::assertFileExists(self::forms() . $key . '-1.jpg');
        self::assertFileExists(self::forms() . $key . '-2.jpg');

        $map = json_decode((string) file_get_contents(self::forms() . $key . '.json'), true);

        self::assertIsArray($map);
        self::assertSame(2, $map['fields']['onomateponymo_pelati']['page']);
        self::assertSame(2, $map['fields']['onomateponymo_ekprosopou']['page']);
        self::assertSame(2, $map['fields']['imerominia_aitisis']['page']);
        self::assertSame(2, $map['sigs'][0]['page']);
    }

    public function testThePrintAddsItAfterTheApplication(): void
    {
        $fill = (string) file_get_contents(dirname(__DIR__, 4) . '/includes/class-ecrm-formfill.php');

        self::assertStringContainsString('\EnergyCRM\Domain\Forms\ProtergiaPromo::sheetFor(', $fill);
        self::assertStringContainsString('return [ $key, $promo ];', $fill);
    }
}
