<?php

/**
 * (461) Ανανέωση, αλλαγή προγράμματος ή αλλαγή παρόχου.
 *
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Contract;

use EnergyCRM\Domain\Contract\RenewalKind;
use PHPUnit\Framework\TestCase;

final class RenewalKindTest extends TestCase
{
    public function testTheKindFollowsTheOffer(): void
    {
        self::assertSame('renewal', RenewalKind::of(1, 10, 0, 0), 'χωρίς προσφορά');
        self::assertSame('renewal', RenewalKind::of(1, 10, 1, 10), 'ίδιο πρόγραμμα');
        self::assertSame('program_change', RenewalKind::of(1, 10, 1, 11));
        self::assertSame('change_provider', RenewalKind::of(1, 10, 2, 20));
    }

    public function testOnlyAChangeOfProviderDropsTheGuarantee(): void
    {
        self::assertTrue(RenewalKind::keepsGuarantee('renewal'));
        self::assertTrue(RenewalKind::keepsGuarantee('program_change'));
        self::assertFalse(RenewalKind::keepsGuarantee('change_provider'));
    }
}
