<?php

/**
 * (468) Ο περιορισμός παρόχων ενός Back office / Supervisor μπαίνει στο ίδιο
 * και μοναδικό σημείο που φτιάχνει το «ποιος βλέπει τι» σε SQL.
 *
 * @kanonas K10
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Persistence;

use EnergyCRM\Access\UserScope;
use EnergyCRM\Persistence\HiddenOwnerRepository;
use EnergyCRM\Persistence\ScopeClause;
use PHPUnit\Framework\TestCase;

final class ScopeClauseProvidersTest extends TestCase
{
    public function testWithoutLimitsNothingChanges(): void
    {
        self::assertSame(['', []], ScopeClause::forScope(UserScope::forAdministrator(1), 'c'));
        self::assertSame(
            [' AND c.partner_user_id IN (%d,%d)', [7, 8]],
            ScopeClause::forScope(UserScope::forTeam(7, [8]), 'c')
        );
    }

    public function testHiddenOwnersAreSimplyNotInTheList(): void
    {
        $scope = UserScope::forCompanyWithLimits(5, [1, 2, 5, 9], null);

        self::assertFalse($scope->isAdministrator());
        self::assertSame([' AND partner_user_id IN (%d,%d,%d,%d)', [1, 2, 5, 9]], ScopeClause::forScope($scope));
        self::assertNull($scope->providerIds());
    }

    public function testProvidersAreAddedOnlyOnContracts(): void
    {
        $scope = UserScope::forCompanyWithLimits(5, [5, 9], [4, 2, 4]);

        self::assertSame([2, 4], $scope->providerIds());
        self::assertSame(
            [' AND c.partner_user_id IN (%d,%d) AND c.provider_id IN (%d,%d)', [5, 9, 2, 4]],
            ScopeClause::forScope($scope, 'c')
        );
        self::assertSame(
            [' AND l.partner_user_id IN (%d,%d)', [5, 9]],
            ScopeClause::forScope($scope, 'l', false),
            'Οι υποψήφιοι δεν έχουν πάροχο.'
        );
    }

    public function testNoProviderMeansNoRow(): void
    {
        [$sql] = ScopeClause::forScope(UserScope::forCompanyWithLimits(5, [5], []), 'c');

        self::assertStringEndsWith(' AND 1 = 0', $sql);
    }

    public function testOwnRecordsKeepTheProviderLimit(): void
    {
        $own = UserScope::forCompanyWithLimits(5, [5, 9], [2])->toSelfOnly();

        self::assertSame([5], $own->userIds());
        self::assertSame([2], $own->providerIds());
    }

    public function testTheHiddenListIsCleanedLikeTheProviderList(): void
    {
        self::assertSame([3, 7], HiddenOwnerRepository::parse(' 7,3,,x,7 '));
        self::assertSame([], HiddenOwnerRepository::parse(''));
    }
}
