<?php

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Contract;

use EnergyCRM\Domain\Contract\EventTitle;
use PHPUnit\Framework\TestCase;

/**
 * (475) Η «Δραστηριότητα» δεν δείχνει ποτέ τον τύπο της βάσης («status_change»).
 */
final class EventTitleTest extends TestCase
{
    public function testAStatusChangeSaysTheNewStatusInGreek(): void
    {
        $title = EventTitle::of('status_change', 'presale', '');

        self::assertStringStartsWith('Κατάσταση: ', $title);
        self::assertStringNotContainsString('status_change', $title);
        self::assertStringNotContainsString('presale', $title);
        self::assertSame($title . ' · Με ελλείψεις', EventTitle::of('status_change', 'presale', 'Με ελλείψεις'));
    }

    public function testOtherEventsKeepTheirMessageOrGetAGreekTitle(): void
    {
        self::assertSame('Αποθήκευση αίτησης', EventTitle::of('saved', '', 'Αποθήκευση αίτησης'));
        self::assertSame('Νέα αίτηση', EventTitle::of('created', '', ''));
        self::assertSame('Ενέργεια στην αίτηση', EventTitle::of('something_new', '', ' '));
    }
}
