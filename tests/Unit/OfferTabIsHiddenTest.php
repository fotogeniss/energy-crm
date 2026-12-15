<?php

/**
 * (494) Η «Προσφορά» κρύβεται για όλους, χωρίς να σβηστεί (ιδιοκτήτης
 * 15/12/2026: «θα τη χρειαστούμε αργότερα»).
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class OfferTabIsHiddenTest extends TestCase
{
    private static function read(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testTheTabIsOff(): void
    {
        $php = self::read('public/class-ecrm-app.php');

        self::assertStringContainsString('public const OFFER_TAB = false;', $php);
        // Το μενού και η σελίδα μόνο πίσω από τον διακόπτη.
        self::assertSame(1, substr_count($php, "'view' => 'calc'"));
        $menu = "/if \\( self::OFFER_TAB \\) \\{\\s*\\\$navMore\\[\\] = \\[ 'view' => 'calc'/";
        $page = '/if \( self::OFFER_TAB \) : \?>\s*<section class="ecrm-view" data-view="calc">/';
        self::assertMatchesRegularExpression($menu, $php);
        self::assertMatchesRegularExpression($page, $php);
    }

    public function testTheCodeIsKeptForLater(): void
    {
        self::assertFileExists(dirname(__DIR__, 2) . '/public/assets/ecrm-view-calc.js');
        self::assertStringContainsString(
            "if (view === 'calc' && !app.querySelector('.ecrm-view[data-view=\"calc\"]')) view = 'dashboard';",
            self::read('public/assets/ecrm-app.js')
        );
    }
}
