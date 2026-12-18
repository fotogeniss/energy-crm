<?php

/**
 * (517) Γεωργία μέσω ιδιοκτήτη 18/12/2026: «Παρατηρήσεις Back office» (νέο
 * πεδίο, γράφει μόνο ο Back office), ημερομηνία καταχώρησης και ενεργοποίησης
 * στη λίστα, νέο στάδιο «Closed», πληρωτέα και η Επιβεβαίωση ΘΑΛΗΣ, και στις
 * Εκκρεμότητες ομάδα, συνεργάτης, προμήθεια και η σημείωση Back office.
 *
 * @kanonas K5
 * @kanonas K8
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use EnergyCRM\Domain\Contract\PendingRemarks;
use EnergyCRM\Domain\Team\Groups;
use EnergyCRM\Persistence\PayableClause;
use PHPUnit\Framework\TestCase;

final class BackOfficeRemarksAndClosedTest extends TestCase
{
    private static function read(string $rel): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $rel);
    }

    public function testOnlyTheBackOfficeWritesTheBackOfficeRemarkInAnyStatus(): void
    {
        self::assertContains(PendingRemarks::BACKOFFICE, PendingRemarks::kinds());
        self::assertSame('remark_backoffice', PendingRemarks::eventType('backoffice'));
        self::assertSame('backoffice', PendingRemarks::kindOf('remark_backoffice'));
        self::assertSame('Παρατηρήσεις Back office', PendingRemarks::label('backoffice'));
        self::assertTrue(PendingRemarks::isRemark('remark_backoffice'));
        self::assertNotNull(PendingRemarks::problem('backoffice', 'pending_issue', 'Λείπει ΑΔΤ', false));

        foreach (['registration', 'thalis_confirmed', 'active', 'closed'] as $status) {
            self::assertNull(PendingRemarks::problem('backoffice', $status, 'Λείπει ΑΔΤ', true), $status);
        }
    }

    public function testTheProviderAndAgentRulesStayAsTheyWere(): void
    {
        self::assertSame('remark_provider', PendingRemarks::eventType('provider'));
        self::assertSame('remark_agent', PendingRemarks::eventType('agent'));
        self::assertSame('agent', PendingRemarks::kindOf('remark_agent'));
        self::assertNull(PendingRemarks::problem('agent', 'active', 'x', false));
    }

    public function testEachPersonShowsTheirHandPickedGroupBeforeTheNetwork(): void
    {
        $groups = Groups::normalize([
            ['id' => 1, 'name' => 'Partner Network', 'supervisors' => [50], 'members' => [], 'network' => true],
            ['id' => 2, 'name' => 'Call Center', 'supervisors' => [60], 'members' => [7]],
        ]);

        $names = Groups::nameByPerson($groups, static fn (): array => [7, 8]);

        self::assertSame('Call Center', $names[7]);
        self::assertSame('Partner Network', $names[8]);
        self::assertSame('Call Center', $names[60]);
        self::assertArrayNotHasKey(9, $names);
    }

    public function testThalisPaysOnlyUntilItIsRejectedOrCancelled(): void
    {
        global $wpdb;
        $saved = $wpdb ?? null;
        $wpdb  = (object) ['prefix' => 'wp_']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        [$sql, $params] = PayableClause::earned(['thalis_confirmed', 'active', 'closed'], 'c');

        self::assertStringContainsString('c.status NOT IN (%s,%s)', $sql);
        self::assertStringContainsString("po.status = 'paid'", $sql);
        self::assertContains('thalis_rejected', $params);
        self::assertContains('cancelled', $params);
        self::assertSame(substr_count($sql, '%'), count($params), 'ένα όρισμα για κάθε placeholder');

        [$never, $neverParams] = PayableClause::neverEarned(['thalis_confirmed', 'active', 'closed'], 'c');

        self::assertSame('NOT ' . $sql, $never);
        self::assertSame($params, $neverParams);

        // Μόνο Ενεργός: ο παλιός κανόνας, χωρίς τον κλάδο της ΘΑΛΗΣ.
        [$old] = PayableClause::earned(['active'], 'c');
        self::assertStringNotContainsString('NOT IN', $old);

        $wpdb = $saved; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    }

    public function testRejectedThalisLeavesTheUnpaidBatch(): void
    {
        $lifecycle = self::read('src/Domain/Contract/ContractLifecycle.php');

        self::assertStringContainsString(
            '$loses = $target->isCancellation() || $target === ContractStatus::ThalisRejected;',
            $lifecycle
        );
        self::assertStringContainsString(
            'if ($loses && ! $this->cancellation->keepsCommission($contractId)) {',
            $lifecycle
        );
    }

    public function testClosedIsNotOpenAnywhere(): void
    {
        self::assertStringContainsString(
            "c.status NOT IN ('active', 'closed', 'cancelled', 'draft')",
            self::read('src/Persistence/ContractQueries.php')
        );
        self::assertStringContainsString(
            "NOT_OPEN = ['active', 'closed', 'cancelled']",
            self::read('src/Persistence/DashboardRepository.php')
        );
        self::assertStringContainsString("'closed',", self::read('src/Http/ContractsReadController.php'));
        self::assertStringContainsString('.ecrm-badge--closed', self::read('public/assets/ecrm-app.css'));
        self::assertStringContainsString('.ecrm-tabdot--closed', self::read('public/assets/ecrm-signature.css'));
    }

    public function testTheListCarriesActivationAndTheBackOfficeRemark(): void
    {
        $sql  = self::read('src/Persistence/ContractQueries.php');
        $ctrl = self::read('src/Http/ContractsReadController.php');
        $js   = self::read('public/assets/ecrm-view-contracts.js');

        self::assertMatchesRegularExpression(
            "/SELECT MIN\\(a\\.created_at\\) FROM %i a\\s+WHERE a\\.contract_id = c\\.id"
                . " AND a\\.to_status = 'active' \\) AS activated_at/",
            $sql
        );
        self::assertStringContainsString("\$rows[\$i]['bo_remark'] = \$latest[", $ctrl);
        self::assertStringContainsString("'can_backoffice' => PendingRemarksController::canWriteProvider(),", $ctrl);
        self::assertStringContainsString('regTile(r.created_at, name) +', $js);
        self::assertStringContainsString('boChip(r.bo_remark)', $js);
        self::assertStringContainsString('activePill(r.activated_at)', $js);
        self::assertStringContainsString("body: JSON.stringify({ kind: 'backoffice', text: text }),", $js);
        self::assertStringContainsString('return banner + boCard(c) + cards + actions;', $js);
    }

    public function testThePendingScreenShowsTeamPartnerCommissionAndTheRemark(): void
    {
        $ctrl = self::read('src/Http/NotificationsController.php');
        $js   = self::read('public/assets/ecrm-view-pending.js');
        $css  = self::read('public/assets/ecrm-signature.css');

        self::assertStringContainsString('$data[\'rows\']           = self::forPendingScreen($data[\'rows\']);', $ctrl);
        // Προμήθεια μόνο σε όσους βλέπουν Προμήθειες.
        self::assertStringContainsString(
            "\$rows[\$i]['commission'] = \$money ? round((float) ECRM_Commissions::amount_for(\$row), 2) : null;",
            $ctrl
        );
        self::assertStringContainsString('data-pteam="', $js);
        self::assertStringContainsString('data-psort="', $js);
        self::assertStringContainsString("JSON.stringify({ kind: 'backoffice', text: text })", $js);
        self::assertStringContainsString('.sig-pend__note', $css);
    }
}
