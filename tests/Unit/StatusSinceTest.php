<?php

/**
 * (512) Ιδιοκτήτης 17/12/2026: στη λίστα Αιτήσεων, κάτω από το στάδιο, πότε
 * μπήκε σε αυτό. Από το γεγονός εισόδου (όπως το StatusDwellRepository), όχι
 * από το updated_at, που αλλάζει και με μια σημείωση.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class StatusSinceTest extends TestCase
{
    private static function read(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testTheListCarriesWhenTheContractEnteredItsStatus(): void
    {
        $sql = self::read('src/Persistence/ContractQueries.php');

        self::assertMatchesRegularExpression(
            '/SELECT MAX\(e\.created_at\) FROM %i e\s+WHERE e\.contract_id = c\.id'
                . ' AND e\.to_status = c\.status \) AS status_since/',
            $sql
        );
    }

    public function testTheRowShowsItUnderTheStatus(): void
    {
        $js = self::read('public/assets/ecrm-view-contracts.js');

        self::assertStringContainsString(
            "'<small class=\"sig-crow__since\">από ' + esc(fmtDate(r.status_since)) + '</small>'",
            $js
        );
    }
}
