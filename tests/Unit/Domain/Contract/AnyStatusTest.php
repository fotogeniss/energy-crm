<?php

/**
 * (469) Διαχειριστής, Back office, Supervisor: η οθόνη προσφέρει κάθε
 * κατάσταση της λίστας της αίτησης, όχι μόνο τις επόμενες.
 *
 * @kanonas K4
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Contract;

use EnergyCRM\Domain\Contract\ContractStatus;
use PHPUnit\Framework\TestCase;

final class AnyStatusTest extends TestCase
{
    public function testEveryStatusOfTheTrackButTheCurrentOne(): void
    {
        $any = ContractStatus::anyNextSlugsFor(['status' => 'draft', 'energy_type' => 'power']);

        self::assertContains('active', $any);
        self::assertContains('cancelled', $any);
        self::assertNotContains('draft', $any);
        self::assertNotContains('awaiting_sim', $any, 'Κατάσταση κινητής σε αίτηση ρεύματος.');
        self::assertGreaterThan(
            count(ContractStatus::nextSlugsFor(['status' => 'draft', 'energy_type' => 'power'])),
            count($any)
        );
    }

    public function testGasHasNoThalis(): void
    {
        $any = ContractStatus::anyNextSlugsFor(['status' => 'active', 'energy_type' => 'gas']);

        self::assertNotContains('thalis_confirmed', $any);
        self::assertNotContains('active', $any);
    }
}
