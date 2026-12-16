<?php

/**
 * (503) Ομάδα «δίκτυο»: ο Supervisor της βλέπει όλο το δίκτυο συνεργατών,
 * όπως είναι κάθε στιγμή, χωρίς μέλη που διαλέγονται ένα-ένα.
 *
 * @kanonas K8
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Team;

use EnergyCRM\Domain\Team\Groups;
use PHPUnit\Framework\TestCase;

final class NetworkGroupTest extends TestCase
{
    public function testANetworkGroupKeepsNoChosenMembers(): void
    {
        $groups = Groups::normalize([
            ['id' => 1, 'name' => 'Δίκτυο συνεργατών', 'supervisors' => [50], 'members' => [3, 4], 'network' => true],
        ]);

        self::assertTrue($groups[0]['network']);
        self::assertSame([], $groups[0]['members']);
        self::assertFalse(Groups::normalize([['id' => 2, 'name' => 'D2D']])[0]['network']);
    }

    public function testItsSupervisorSeesTheWholeNetworkAsItIsNow(): void
    {
        $groups = Groups::normalize([
            ['id' => 1, 'name' => 'Δίκτυο', 'supervisors' => [50], 'network' => true],
            ['id' => 2, 'name' => 'Call center', 'supervisors' => [60], 'members' => [7]],
        ]);
        $calls = 0;
        $now   = static function () use (&$calls): array {
            $calls++;

            return [10, 11, 12];
        };

        self::assertSame([50, 10, 11, 12], Groups::visibleTo($groups, 50, $now));
        self::assertSame([60, 7], Groups::visibleTo($groups, 60, $now));
        self::assertSame(1, $calls, 'Το δίκτυο διαβάζεται μόνο για την ομάδα «δίκτυο».');
    }

    public function testWithoutTheNetworkListTheGroupIsJustItsSupervisor(): void
    {
        $groups = Groups::normalize([['id' => 1, 'name' => 'Δίκτυο', 'supervisors' => [50], 'network' => true]]);

        self::assertSame([50], Groups::visibleTo($groups, 50));
        self::assertSame([50], Groups::peopleOf($groups[0]));
    }

    public function testSavingAsNetworkDropsTheMembers(): void
    {
        $saved = Groups::save([], 0, 'Δίκτυο συνεργατών', '', [50], [3, 4], [], true);

        self::assertSame([], $saved['groups'][0]['members']);
        self::assertTrue($saved['groups'][0]['network']);
    }
}
