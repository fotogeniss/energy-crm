<?php

/**
 * (503) Τα φίλτρα της λίστας Αιτήσεων στενεύουν το scope, ποτέ δεν το
 * ανοίγουν: μπαίνουν ΜΕΤΑ το «ποιος βλέπει τι», στο ίδιο και μοναδικό σημείο
 * (ScopeClause).
 *
 * @kanonas K8
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Persistence;

use EnergyCRM\Access\ListFilter;
use EnergyCRM\Access\UserScope;
use EnergyCRM\Persistence\ScopeClause;
use PHPUnit\Framework\TestCase;

final class ListFilterTest extends TestCase
{
    public function testOwnerSetsIntersect(): void
    {
        $f = ListFilter::of([[3, 4, 5, 9], [5, 9, 11], [9]], 0, '', '');

        self::assertSame([9], $f->ownerIds);
        self::assertNull(ListFilter::of([], 0, '', '')->ownerIds);
        self::assertSame([], ListFilter::of([[1, 2], [3]], 0, '', '')->ownerIds);
    }

    public function testOnlyRealDatesCount(): void
    {
        $f = ListFilter::of([], 0, '2026-12-01', '2026-02-30');

        self::assertSame('2026-12-01', $f->from);
        self::assertSame('', $f->to);
        self::assertTrue(ListFilter::of([], 0, 'χθες', "1' OR 1=1")->isEmpty());
    }

    public function testTheFilterNarrowsAfterTheScope(): void
    {
        $filter = ListFilter::of([[9, 40]], 3, '2026-12-01', '2026-12-16');
        $scope  = UserScope::forTeam(7, [8, 9])->withListFilter($filter);

        self::assertSame(
            [
                ' AND c.partner_user_id IN (%d,%d,%d) AND c.partner_user_id IN (%d,%d) AND c.provider_id = %d'
                    . ' AND (YEAR(c.created_at) * 10000 + MONTH(c.created_at) * 100 + DAY(c.created_at)) >= %d'
                    . ' AND (YEAR(c.created_at) * 10000 + MONTH(c.created_at) * 100 + DAY(c.created_at)) <= %d',
                [7, 8, 9, 9, 40, 3, 20261201, 20261216],
            ],
            ScopeClause::forScope($scope, 'c')
        );
    }

    /** (520) «Άλλαξαν»: το διάστημα μετρά την τελευταία αλλαγή. */
    public function testChangedCountsTheLastChange(): void
    {
        $scope = UserScope::forAdministrator(1)->withListFilter(ListFilter::of([], 0, '2026-12-21', '', true));

        self::assertSame(
            [
                ' AND (YEAR(c.updated_at) * 10000 + MONTH(c.updated_at) * 100 + DAY(c.updated_at)) >= %d',
                [20261221],
            ],
            ScopeClause::forScope($scope, 'c')
        );
        self::assertFalse(ListFilter::of([], 0, '', '')->byChange);
    }

    public function testAnAdministratorIsFilteredToo(): void
    {
        $scope = UserScope::forAdministrator(1)->withListFilter(ListFilter::of([[5]], 0, '', ''));

        self::assertSame([' AND partner_user_id IN (%d)', [5]], ScopeClause::forScope($scope));
    }

    public function testAnEmptyOwnerSetMatchesNothing(): void
    {
        $scope = UserScope::forAdministrator(1)->withListFilter(ListFilter::of([[]], 0, '', ''));

        self::assertSame([' AND 1 = 0', []], ScopeClause::forScope($scope));
    }

    public function testNotOnTablesWithoutContracts(): void
    {
        $scope = UserScope::forTeam(7, [])->withListFilter(ListFilter::of([[5]], 2, '', ''));

        self::assertSame([' AND partner_user_id IN (%d)', [7]], ScopeClause::forScope($scope, '', false));
    }

    public function testSelfOnlyKeepsTheFilter(): void
    {
        $f     = ListFilter::of([[7]], 0, '', '');
        $scope = UserScope::forTeam(7, [8])->withListFilter($f)->toSelfOnly();

        self::assertSame($f, $scope->listFilter());
        self::assertNull(UserScope::forSelf(7)->withListFilter(ListFilter::none())->listFilter());
    }
}
