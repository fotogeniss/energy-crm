<?php

/**
 * (498) «Σήμερα» σήμαινε άλλο πράγμα σε δύο οθόνες: στις Συμβάσεις όσες
 * άλλαξαν σήμερα, στην «Ομάδα τώρα» όσες φτιάχτηκαν σήμερα (ιδιοκτήτης
 * 15/12/2026: «η Σταμέλου έχει 2 σήμερα στη λίστα και 0 στην Ομάδα τώρα»).
 * Τώρα το λέει η ίδια η ετικέτα.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class DayLabelsSayWhatTheyCountTest extends TestCase
{
    private static function read(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testTheContractsListSaysChanged(): void
    {
        $js = self::read('public/assets/ecrm-view-contracts.js');

        self::assertStringContainsString("var SIG_TODAY = 'Άλλαξαν σήμερα';", $js);
        self::assertStringContainsString("var SIG_YESTERDAY = 'Άλλαξαν χθες';", $js);
        self::assertStringContainsString("return 'Άλλαξαν αυτή την εβδομάδα';", $js);
    }

    public function testTeamLiveSaysNew(): void
    {
        $js = self::read('public/assets/ecrm-view-team-live.js');

        self::assertStringContainsString("' νέες σήμερα</span></div>'", $js);
        self::assertStringContainsString('<span class="is-today">νέες σήμερα</span>', $js);
    }
}
