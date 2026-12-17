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

    public function testTheRowShowsItUnderTheStatusAndOpensTheHistory(): void
    {
        $js  = self::read('public/assets/ecrm-view-contracts.js');
        $css = self::read('public/assets/ecrm-signature.css');

        self::assertStringContainsString('class="sig-crow__since" data-sthist="', $js);
        self::assertStringContainsString(
            "' title=\"Ιστορικό σταδίων\">από ' + esc(fmtDate(r.status_since)) + '</button>'",
            $js
        );
        // (514) Το ιστορικό: κάθε γεγονός με to_status, από την καρτέλα (ίδιο scope).
        self::assertStringContainsString('var c = (d && d.contract) || {};', $js);
        self::assertStringContainsString('.filter(function (ev) { return ev.to_status; })', $js);
        self::assertStringContainsString('esc(statuses[ev.to_status] || ev.to_status)', $js);
        self::assertStringContainsString('.sig-sthist {', $css);
    }
}
