<?php

/**
 * (527) Πάνω μπάρα στο κινητό: ο βοηθός στο κέντρο, και το δεξί κομμάτι
 * ξεκινά ακριβώς εκεί που τελειώνει αυτός. Τα δύο νούμερα πάνε μαζί: αν
 * αλλάξει το μέγεθος του κουμπιού χωρίς τα υπόλοιπα, χάνεται η στοίχιση.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class TopbarMobileTest extends TestCase
{
    public function testTheAssistantIsCentredAndTheRightSideStartsAtItsEdge(): void
    {
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/ecrm-signature.css');

        self::assertSame(1, preg_match('/\.ecrm-topai \{\s*flex: 0 0 (\d+)px; width: (\d+)px/', $css, $size));
        self::assertSame($size[1], $size[2]);

        $half = (int) $size[1] / 2;

        self::assertStringContainsString(
            "position: absolute; left: 50%; top: 50%; margin: -{$half}px 0 0 -{$half}px;",
            $css
        );
        self::assertStringContainsString(
            "flex: 0 0 calc(50% - {$half}px); gap: 0; justify-content: space-between;",
            $css
        );
    }
}
