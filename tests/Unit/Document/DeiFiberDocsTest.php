<?php

/**
 * (489) ΔΕΗ Fiber επαγγελματικό: καταστατικό/ΓΕΜΗ και έναρξη ως υπενθύμιση
 * (Back Office 14/12/2026· ιδιοκτήτης: «όλα, σε όλους», «υπενθύμιση»).
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Document;

use EnergyCRM\Domain\Document\DeiFiberDocs;
use PHPUnit\Framework\TestCase;

final class DeiFiberDocsTest extends TestCase
{
    public function testHomeFiberAsksNothingExtra(): void
    {
        self::assertSame([], DeiFiberDocs::lines('internet', 'home', 'individual'));
    }

    public function testBusinessFiberRemindsStatuteAndStart(): void
    {
        $lines = DeiFiberDocs::lines('internet', 'business', 'individual');

        self::assertSame([['gemi'], ['kad']], array_column($lines, 'kinds'));
    }

    public function testACompanyCustomerCountsAsBusinessEvenWithoutTheCategory(): void
    {
        self::assertCount(2, DeiFiberDocs::lines('internet', 'home', 'company'));
    }

    public function testSoleTradersAreAskedTheSame(): void
    {
        // «Όλα, σε όλους»: καμία εξαίρεση για ατομική επιχείρηση.
        self::assertSame(
            DeiFiberDocs::lines('internet', 'business', 'company'),
            DeiFiberDocs::lines('internet', 'business', 'individual')
        );
    }

    public function testOnlyInternet(): void
    {
        foreach (['power', 'gas', 'mobile', ''] as $energy) {
            self::assertSame([], DeiFiberDocs::lines($energy, 'business', 'company'), $energy);
        }
    }

    public function testAReminderGoesAwayOnceItsDocumentIsUploaded(): void
    {
        self::assertCount(2, DeiFiberDocs::reminders('internet', 'business', '', ['id_card']));
        self::assertSame(
            ['Επαγγελματικό: έναρξη εργασιών'],
            DeiFiberDocs::reminders('internet', 'business', '', ['id_card', 'gemi'])
        );
        self::assertSame([], DeiFiberDocs::reminders('internet', 'business', '', ['gemi', 'kad']));
    }

    public function testRemindersNeverEnterTheRequiredList(): void
    {
        $docs = (string) file_get_contents(dirname(__DIR__, 3) . '/includes/class-ecrm-docs.php');

        self::assertStringContainsString("\$out['reminders'] = \$fiber;", $docs);
        self::assertStringNotContainsString('$missing[] = $fiber', $docs);
    }
}
