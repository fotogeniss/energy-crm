<?php

/**
 * (458) Επωνυμία: ο ίδιος, ή ο διαχειριστής. Κανείς άλλος.
 *
 * @kanonas K8
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Profile;

use EnergyCRM\Domain\Profile\CompanyEditor;
use EnergyCRM\Domain\Profile\ProfilePrefs;
use PHPUnit\Framework\TestCase;

final class CompanyEditorTest extends TestCase
{
    public function testOnlyTheMemberHimselfOrTheAdministrator(): void
    {
        self::assertTrue(CompanyEditor::may(5, 5, false));
        self::assertTrue(CompanyEditor::may(1, 5, true));
        self::assertFalse(CompanyEditor::may(7, 5, false), 'ο προϊστάμενος δεν αρκεί');
        self::assertFalse(CompanyEditor::may(0, 0, true));
    }

    public function testTheProfileKeepsItTrimmedAndShort(): void
    {
        self::assertSame('', ProfilePrefs::defaults()['company']);

        $p = ProfilePrefs::clean(['company' => "  ΑΦΟΙ   ΜΕΡΚΟΥΡΗ\n& ΣΙΑ ΟΕ "]);
        self::assertSame('ΑΦΟΙ ΜΕΡΚΟΥΡΗ & ΣΙΑ ΟΕ', $p['company']);

        self::assertSame(120, mb_strlen(ProfilePrefs::clean(['company' => str_repeat('α', 300)])['company']));
    }
}
