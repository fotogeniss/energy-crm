<?php

/**
 * (524) ΔΕΗ: υπογραφή μόνο σε χαρτί. Ο κανόνας και τα σημεία που τον ρωτούν.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Contract;

use EnergyCRM\Domain\Contract\PaperSignature;
use PHPUnit\Framework\TestCase;

final class PaperSignatureTest extends TestCase
{
    public function testOnlyDeiSignsOnPaper(): void
    {
        self::assertTrue(PaperSignature::appliesTo('dei'));

        foreach (['', 'heron', 'volton', 'protergia', 'orizon'] as $slug) {
            self::assertFalse(PaperSignature::appliesTo($slug), $slug);
        }
    }

    public function testTheSignedFormIsAskedUntilTheApplicationIsActive(): void
    {
        self::assertTrue(PaperSignature::needsForm('dei', '', 'draft'));
        self::assertTrue(PaperSignature::needsForm('dei', '', 'finalisation'));
        self::assertFalse(PaperSignature::needsForm('dei', '', 'active'));
        self::assertFalse(PaperSignature::needsForm('dei', '', 'cancelled'));
        self::assertFalse(PaperSignature::needsForm('volton', '', 'draft'));
    }

    public function testWhatWasSignedElectronicallyIsNotAskedAgain(): void
    {
        self::assertFalse(PaperSignature::needsForm('dei', '2026-12-21 17:00:00', 'to_finalisation'));
    }

    /** Κάθε πόρτα της ηλεκτρονικής υπογραφής ρωτά τον ίδιο κανόνα. */
    public function testEveryDoorAsksTheRule(): void
    {
        foreach (
            [
                'src/Http/SignLinkController.php'       => 'PaperSignature::REFUSED',
                'src/Infrastructure/PaperworkGate.php'  => 'PaperSignature::appliesTo(',
                'src/Http/ContractsReadController.php'  => "'paper_signature'",
                'includes/class-ecrm-docs.php'          => 'PaperSignature::needsForm(',
                'includes/class-ecrm-messaging.php'     => 'PaperSignature::appliesTo(',
                'public/assets/ecrm-view-detail.js'     => '!c.paper_signature',
                'public/assets/ecrm-form.js'            => "['signed_form', 'Υπογεγραμμένη αίτηση']",
            ] as $file => $needle
        ) {
            self::assertStringContainsString($needle, self::source($file), $file);
        }

        // Υπογραφή και επιβεβαίωση ΑΦΜ από τη σελίδα του πελάτη.
        $page = self::source('public/class-ecrm-tracking.php');
        self::assertSame(2, substr_count($page, 'self::signs_on_paper( $id )'));
    }

    private static function source(string $file): string
    {
        return (string) file_get_contents(dirname(__DIR__, 4) . '/' . $file);
    }
}
