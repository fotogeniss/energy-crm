<?php

/**
 * (495) Ομάδες Supervisor: ο Supervisor βλέπει μόνο την ομάδα του.
 *
 * @kanonas K8
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Team;

use EnergyCRM\Domain\Team\Groups;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class GroupsTest extends TestCase
{
    /**
     * @return list<array{
     *   id: int, name: string, note: string, supervisors: list<int>, members: list<int>, providers: list<int>
     * }>
     */
    private static function two(): array
    {
        $g = Groups::save([], 0, 'Call center', '', [10], [1, 2, 3])['groups'];

        return Groups::save($g, 0, 'D2D', 'Πόρτα-πόρτα', [20], [4, 5])['groups'];
    }

    /** @kanonas K8 */
    public function testASupervisorSeesOnlyHisOwnGroup(): void
    {
        $groups = self::two();

        self::assertEqualsCanonicalizing([10, 1, 2, 3], Groups::visibleTo($groups, 10));
        self::assertEqualsCanonicalizing([20, 4, 5], Groups::visibleTo($groups, 20));
    }

    /** @kanonas K8 */
    public function testASupervisorWithoutAGroupSeesOnlyHimself(): void
    {
        self::assertSame([30], Groups::visibleTo(self::two(), 30));
        self::assertSame([30], Groups::visibleTo([], 30));
    }

    public function testASupervisorMayLeadMoreThanOneGroup(): void
    {
        $groups = Groups::save(self::two(), 2, 'D2D', '', [20, 10], [4, 5])['groups'];

        self::assertEqualsCanonicalizing([10, 20, 1, 2, 3, 4, 5], Groups::visibleTo($groups, 10));
        self::assertCount(2, Groups::ledBy($groups, 10));
    }

    public function testAMemberBelongsToOneGroupAndMovesWhenAddedElsewhere(): void
    {
        $groups = Groups::save(self::two(), 2, 'D2D', '', [20], [4, 5, 3])['groups'];

        self::assertSame(2, Groups::groupOf($groups, 3));
        self::assertSame([1, 2], Groups::find($groups, 1)['members'] ?? null);
        self::assertSame(0, Groups::groupOf($groups, 99));
    }

    public function testNewGroupsGetTheNextNumberAndNeedAName(): void
    {
        $result = Groups::save(self::two(), 0, '  Τρίτη  ομάδα ', '', [], []);

        self::assertSame(3, $result['id']);
        self::assertSame('Τρίτη ομάδα', Groups::find($result['groups'], 3)['name'] ?? null);

        $this->expectException(InvalidArgumentException::class);
        Groups::save(self::two(), 0, '   ', '', [], []);
    }

    public function testASupervisorIsNotAlsoAMemberOfHisGroup(): void
    {
        $groups = Groups::save([], 0, 'X', '', [10], [10, 1])['groups'];

        self::assertSame([1], $groups[0]['members']);
    }

    public function testWhatIsReadBackIsCleaned(): void
    {
        $raw = [
            ['id' => 1, 'name' => 'A', 'supervisors' => ['10'], 'members' => [1, 1, '2', -3]],
            ['id' => 2, 'name' => 'B', 'supervisors' => [20], 'members' => [2, 4]],
            ['id' => 2, 'name' => 'Διπλό', 'supervisors' => [], 'members' => []],
            ['id' => 0, 'name' => 'Χωρίς id'],
            'σκουπίδι',
        ];

        $groups = Groups::normalize($raw);

        self::assertSame([1, 2], array_column($groups, 'id'));
        self::assertSame([1, 2], $groups[0]['members']);
        self::assertSame([4], $groups[1]['members']);
        self::assertSame([], Groups::normalize('όχι λίστα'));
    }

    public function testRemovingAGroupLeavesTheOthers(): void
    {
        self::assertSame([2], array_column(Groups::remove(self::two(), 1), 'id'));
    }

    /** (496) Πάροχοι ανά ομάδα: κενή λίστα = όλοι. */
    public function testEachGroupMayLimitItsProviders(): void
    {
        $groups = Groups::save(self::two(), 2, 'D2D', '', [20], [4, 5], [7, 3])['groups'];

        self::assertSame([3, 7], Groups::find($groups, 2)['providers'] ?? null);
        self::assertSame([3, 7], Groups::providersOfMember($groups, 4));
        self::assertNull(Groups::providersOfMember($groups, 1), 'Ομάδα με όλους: κανένας περιορισμός.');
        self::assertNull(Groups::providersOfMember($groups, 99), 'Χωρίς ομάδα: κανένας περιορισμός.');
        self::assertSame([3, 7], Groups::providersOfSupervisor($groups, 20));
        self::assertNull(Groups::providersOfSupervisor($groups, 10));
        self::assertNull(Groups::providersOfSupervisor($groups, 30));
    }

    public function testASupervisorOfSeveralGroupsSeesTheirProvidersTogether(): void
    {
        $groups = Groups::save(self::two(), 1, 'Call center', '', [20], [1, 2, 3], [5])['groups'];
        $groups = Groups::save($groups, 2, 'D2D', '', [20], [4, 5], [3, 5])['groups'];

        self::assertSame([3, 5], Groups::providersOfSupervisor($groups, 20));
    }
}
