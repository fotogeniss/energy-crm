<?php

/**
 * (503) Ομάδα «δίκτυο»: ο Supervisor της βλέπει όλο το δίκτυο συνεργατών,
 * όπως είναι κάθε στιγμή. (511) Με το χέρι: προσθήκη (μέλη) και αφαίρεση
 * (εξαιρέσεις, δεν ξαναμπαίνουν αυτόματα).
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
    public function testANetworkGroupKeepsHandPickedMembersAndExclusions(): void
    {
        $groups = Groups::normalize([
            ['id' => 1, 'name' => 'Δίκτυο συνεργατών', 'supervisors' => [50], 'members' => [3, 4], 'network' => true,
                'excluded' => [11, 3]],
        ]);

        self::assertTrue($groups[0]['network']);
        self::assertSame([3, 4], $groups[0]['members']);
        self::assertSame([11], $groups[0]['excluded'], 'Όποιος προστέθηκε με το χέρι δεν είναι και εξαίρεση.');
        self::assertFalse(Groups::normalize([['id' => 2, 'name' => 'D2D']])[0]['network']);
        self::assertSame([], Groups::normalize([['id' => 2, 'name' => 'D2D', 'excluded' => [5]]])[0]['excluded']);
    }

    public function testPeopleAreTheNetworkPlusAddedMinusExcluded(): void
    {
        $groups = Groups::normalize([
            ['id' => 1, 'name' => 'Partner Network', 'supervisors' => [50], 'members' => [90], 'network' => true,
                'excluded' => [11]],
        ]);

        self::assertSame([50, 10, 12, 90], Groups::peopleOf($groups[0], static fn (): array => [10, 11, 12]));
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

    public function testSavingAsNetworkKeepsTheHandChoices(): void
    {
        $saved = Groups::save([], 0, 'Δίκτυο συνεργατών', '', [50], [3, 4], [], true, [11, 4, 50])['groups'][0];

        self::assertSame([3, 4], $saved['members']);
        self::assertSame([11], $saved['excluded']);
        self::assertTrue($saved['network']);
        self::assertSame([], Groups::save([], 0, 'D2D', '', [50], [3], [], false, [11])['groups'][0]['excluded']);
    }
}
