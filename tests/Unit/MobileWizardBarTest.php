<?php

/**
 * (488) Κάτω μπάρα κινητού στη νέα εμφάνιση.
 *
 * Μέσα στη «Νέα αίτηση» η μπάρα πλοήγησης φεύγει και στη θέση της μπαίνει η
 * λωρίδα «‹ · Βήμα Ν από 4 · Επόμενο ›». Η λωρίδα δεν έχει δικούς της κανόνες:
 * πατάει τα ΙΔΙΑ κουμπιά του υποσέλιδου (Συνέχεια / Οριστικοποίηση / Αποθήκευση
 * Αλλαγών), ώστε κάθε έλεγχος που φυλάει εκείνα να φυλάει και αυτήν. Αν κάποιος
 * αύριο της δώσει δικό της handler που καλεί κατευθείαν το save, αυτό το test
 * πρέπει να σπάσει.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class MobileWizardBarTest extends TestCase
{
    private static function read(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testTheBarOnlyPressesTheFooterButtons(): void
    {
        $js = self::read('public/assets/ecrm-form.js');
        $start = strpos($js, 'function wbarTarget()');
        $end = strpos($js, 'function setStage(');
        self::assertNotFalse($start);
        self::assertNotFalse($end);
        $body = substr($js, (int) $start, (int) $end - (int) $start);

        self::assertStringContainsString("'[data-wnext]', '[data-finalize]', '[data-save-changes]'", $body);
        self::assertStringContainsString('t.click()', $body);
        self::assertStringNotContainsString('submit(', $body, 'Η λωρίδα δεν αποθηκεύει μόνη της.');
        self::assertStringNotContainsString('fetch(', $body);
        self::assertStringContainsString('paintWbar();', $js, 'Η λωρίδα ζωγραφίζεται μαζί με το υποσέλιδο.');
    }

    public function testTheBarExistsOnlyInTheNewLook(): void
    {
        $php = self::read('public/class-ecrm-app.php');
        $at = strpos($php, 'data-sig-wbar');
        self::assertNotFalse($at);
        $ifAt = strrpos(substr($php, 0, (int) $at), "if ( 'signature' === \$ui ) :");
        $endifAt = strrpos(substr($php, 0, (int) $at), 'endif;');
        self::assertNotFalse($ifAt, 'Η λωρίδα τυπώνεται μόνο στη νέα εμφάνιση.');
        self::assertTrue($endifAt === false || $endifAt < $ifAt);
    }

    public function testInsideTheApplicationTheNavGivesWayToTheBar(): void
    {
        $css = self::read('public/assets/ecrm-signature.css');
        $inApp = '.ecrm-app[data-ui="signature"][data-view="new-contract"] .ecrm-botnav { display: none; }';
        $offMobile = '.ecrm-app[data-ui="signature"] .sig-wbar { display: none; }';
        self::assertStringContainsString($inApp, $css);
        self::assertStringContainsString($offMobile, $css, 'Εκτός κινητού η λωρίδα δεν φαίνεται.');
    }
}
