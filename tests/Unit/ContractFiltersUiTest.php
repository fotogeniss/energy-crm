<?php

/**
 * (503) Τα φίλτρα της λίστας Αιτήσεων: μόνο στη νέα εμφάνιση, μόνο σε όσους
 * τα επιτρέπει ο server, και ο server τα εφαρμόζει μέσα από το scope.
 *
 * @kanonas K8
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ContractFiltersUiTest extends TestCase
{
    private static function read(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testTheBarShowsOnlyInTheNewLookAndOnlyWhenAllowed(): void
    {
        $js = self::read('public/assets/ecrm-view-contracts.js');

        self::assertStringContainsString(
            "if (!isSignature() || !filterMeta || !filterMeta.allowed) return '';",
            $js
        );
        self::assertStringContainsString("api('/contracts/filters')", $js);
    }

    public function testTheServerDecidesWhoMayFilterAndNarrowsTheScope(): void
    {
        $php  = self::read('src/Http/ContractListFiltersController.php');
        $read = self::read('src/Http/ContractsReadController.php');

        self::assertStringContainsString("current_user_can('manage_options')", $php);
        self::assertStringContainsString('Capability::VIEW_ALL', $php);
        self::assertStringContainsString('Roles::SUPERVISOR', $php);
        self::assertStringContainsString('$scope->withListFilter($this->filters->fromRequest($request))', $read);
        // Ο Supervisor διαλέγει μόνο από τις δικές του ομάδες.
        self::assertStringContainsString('Groups::ledBy($all, get_current_user_id())', $php);
    }
}
