<?php

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Customer;

use EnergyCRM\Domain\Customer\SupplyLabels;
use PHPUnit\Framework\TestCase;

/**
 * (475) Στη λίστα πελατών φαίνεται ο πάροχος κάθε παροχής.
 */
final class SupplyLabelsTest extends TestCase
{
    public function testEachSupplyKeepsItsProvider(): void
    {
        self::assertSame(
            [['kind' => 'power', 'provider' => 'Volton'], ['kind' => 'gas', 'provider' => 'ΔΕΗ']],
            SupplyLabels::parse('power:Volton|gas:ΔΕΗ|power:Volton')
        );
    }

    /** (481) ΔΕΗ Fiber: «ΔΕΗ · Internet». */
    public function testInternetShowsItsProviderToo(): void
    {
        self::assertSame(
            [['kind' => 'power', 'provider' => 'ΔΕΗ'], ['kind' => 'internet', 'provider' => 'ΔΕΗ']],
            SupplyLabels::parse('power:ΔΕΗ|internet:ΔΕΗ')
        );
    }

    public function testNothingUsableGivesAnEmptyList(): void
    {
        self::assertSame([], SupplyLabels::parse(null));
        self::assertSame([], SupplyLabels::parse(''));
        self::assertSame([], SupplyLabels::parse('power:|mobile:Cosmote|χωρίς'));
    }
}
