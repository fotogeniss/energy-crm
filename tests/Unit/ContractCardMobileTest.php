<?php

/**
 * (500) Καρτέλα αίτησης στο κινητό (νέα εμφάνιση): μία κάρτα με όνομα,
 * κατάσταση, σταθμούς-κουκκίδες και κουμπιά-πλακίδια· τα κενά στοιχεία σε μία
 * γραμμή «Λείπουν: … Συμπλήρωσε».
 *
 * Φυλάει ότι: το «Συμπλήρωσε» ανοίγει την ΙΔΙΑ επεξεργασία με το κουμπί
 * «Επεξεργασία» (κανένας δικός του δρόμος αποθήκευσης), ότι στον υπολογιστή τα
 * νέα κομμάτια μένουν κρυμμένα, και ότι αίτηση χωρίς όνομα δεν δείχνει «—».
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ContractCardMobileTest extends TestCase
{
    private static function read(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testFillMissingOpensTheSameEdit(): void
    {
        $js = self::read('public/assets/ecrm-view-detail.js');

        self::assertStringContainsString('data-miss-edit', $js);
        self::assertMatchesRegularExpression(
            "/querySelectorAll\\('\\[data-miss-edit\\]'\\)[\\s\\S]{0,160}openEdit\\(c\\)/",
            $js,
            'Το «Συμπλήρωσε» πρέπει να ανοίγει το openEdit(c), όπως το «Επεξεργασία».'
        );
    }

    public function testAnEmptyNameIsSaidInWords(): void
    {
        $js = self::read('public/assets/ecrm-view-detail.js');

        self::assertStringContainsString("'Χωρίς όνομα πελάτη'", $js);
        self::assertStringContainsString("var hasName = name !== '—';", $js);
    }

    public function testDesktopKeepsItsLook(): void
    {
        $css = self::read('public/assets/ecrm-signature.css');
        $start = strpos($css, '(500) Καρτέλα αίτησης στο κινητό');
        $media = strpos($css, '@media (max-width: 760px)', (int) $start);
        self::assertNotFalse($start);
        self::assertNotFalse($media);
        $desktop = substr($css, (int) $start, (int) $media - (int) $start);

        self::assertStringContainsString('.sig-dh__id { display: contents; }', $desktop);
        $hiddenOnDesktop = [
            '.sig-dh__pill', '.sig-dh__plan', '.sig-dh__meta', '.sig-dh__ml', '.sig-miss { display: none; }',
        ];
        foreach ($hiddenOnDesktop as $hidden) {
            self::assertStringContainsString($hidden, $desktop, $hidden . ' κρυμμένο στον υπολογιστή.');
        }
    }

    public function testTheCustomerCardIsNotTouched(): void
    {
        $css = self::read('public/assets/ecrm-signature.css');

        self::assertStringNotContainsString('.sig-detail .sig-fact.is-empty { display: none; }', $css);
        self::assertStringContainsString('.sig-detail:not(.sig-cust) .sig-fact.is-empty { display: none; }', $css);
    }
}
