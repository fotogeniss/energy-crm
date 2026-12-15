<?php

/**
 * (497) «Ομάδα τώρα»: κλικ σε μέλος ανοίγει την καρτέλα του, όπου ο
 * διαχειριστής αλλάζει τους παρόχους που βλέπει (ιδιοκτήτης 15/12/2026).
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class TeamLiveRowsOpenTheCardTest extends TestCase
{
    private static function read(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testEveryOtherMemberRowOpensTheMemberCard(): void
    {
        $js = self::read('public/assets/ecrm-view-team-live.js');

        self::assertStringContainsString("import { openPartner } from '@energy-crm/navigate';", $js);
        self::assertStringContainsString('!m.is_self && m.id ? \' data-member="', $js, 'Όχι για τον εαυτό του.');
        self::assertStringContainsString("openPartner(row.getAttribute('data-member'))", $js);
        self::assertStringContainsString('wireRows(view);', $js);
    }

    public function testTheModuleMayImportTheNavigator(): void
    {
        self::assertStringContainsString(
            "'@energy-crm/view-team-live'   => [ '@energy-crm/util', '@energy-crm/format', '@energy-crm/navigate' ],",
            self::read('public/class-ecrm-shortcodes.php')
        );
    }
}
