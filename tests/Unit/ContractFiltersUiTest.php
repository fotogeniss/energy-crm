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

    /**
     * (504) Μακέτα «A + γρήγορο διάστημα»: το ενεργό φίλτρο κλείνει με × πάνω
     * του, το διάστημα είναι κουμπιά, και το select μένει εγγενές (πληκτρολόγιο,
     * κινητό) αλλά διάφανο πάνω στο κουμπί.
     */
    public function testTheBarIsTheApprovedRailWithQuickPeriods(): void
    {
        // (508) Μακέτα «A»: η λωρίδα έγινε κουμπί «Φίλτρα (N)» με πάνελ, τα
        // ενεργά chips με ×· το διάστημα μένει κουμπιά, τα select εγγενή.
        $js  = self::read('public/assets/ecrm-view-contracts.js');
        $css = self::read('public/assets/ecrm-signature.css');

        self::assertStringContainsString('class="sig-cfchip__x" data-cf-x="', $js);
        self::assertStringContainsString('data-cf-period="', $js);
        // (509) Δικές μας λίστες (λογότυπα, ✓), όχι <select>.
        self::assertStringContainsString("' data-pick-val=\"' + (x ? x.id : 0) + '\"", $js);
        self::assertStringContainsString("if (key === 'provider') return providerMark(x.name, x.logo || '');", $js);
        self::assertStringNotContainsString('sig-cfp__sel', $js);
        self::assertStringContainsString(
            '\'logo\' => (string) ($p[\'logo_url\'] ?? \'\'),',
            self::read('src/Http/ContractListFiltersController.php')
        );
        self::assertStringContainsString("data-cf-pop' + (cfOpen ? '' : ' hidden')", $js);
        self::assertStringContainsString("if (e.key !== 'Escape' || !cfOpen) return;", $js);
        self::assertStringNotContainsString('sig-cf__', $js);
        self::assertStringContainsString('.sig-cfp[hidden] { display: none; }', $css);
        // Στο κινητό το backdrop-filter της κάρτας έστελνε το fixed πάνελ εκτός οθόνης.
        self::assertStringContainsString('.ecrm-card:has(.sig-cfp:not([hidden])) {', $css);
    }

    /**
     * (505) Μακέτα «B»: οι καταστάσεις σε λωρίδα ίδια με των φίλτρων, με το
     * «Επιλογή όλων» δεξιά· η κλασική εμφάνιση μένει όπως ήταν.
     */
    public function testTheStatusTabsSitInTheirOwnStripWithSelectAll(): void
    {
        $js  = self::read('public/assets/ecrm-view-contracts.js');
        $css = self::read('public/assets/ecrm-signature.css');

        self::assertStringContainsString(
            '<div class="sig-strow"><div class="ecrm-tabs" data-tabs>',
            $js
        );
        self::assertStringContainsString(": '<div class=\"ecrm-tabs\" data-tabs>' + tabs + '</div>') +", $js);
        self::assertSame(1, substr_count($js, 'data-checkall> Επιλογή όλων'));
        self::assertStringContainsString('.sig-strow .ecrm-tabs {', $css);
    }

    /**
     * (506) Κοινή λογική: ομάδα Call center -> μόνο συνεργάτες/πωλητές της· ο
     * server στέλνει ποιοι είναι σε κάθε ομάδα και δίκτυο (μόνο όσοι φαίνονται),
     * η οθόνη κρύβει ό,τι θα έβγαζε 0 και ξεχνά ό,τι δεν ταιριάζει πια.
     */
    public function testEachListOffersOnlyChoicesThatMatchTheOthers(): void
    {
        $js  = self::read('public/assets/ecrm-view-contracts.js');
        $php = self::read('src/Http/ContractListFiltersController.php');

        self::assertStringContainsString('$people = $seen(Groups::peopleOf(', $php);
        self::assertStringContainsString('\'network\'   => $seen($p[\'net\'])', $php);
        self::assertStringContainsString('static fn (int $id): bool => $scope->includes($id)', $php);
        self::assertStringContainsString('var list = cfOptions(key);', $js);
        self::assertStringContainsString('cfPrune(key);', $js);
    }

    /**
     * (507) «Εδώ χάνεται»: η κύλιση έκρυβε την ενεργή κατάσταση στον υπολογιστή.
     * Στον υπολογιστή αναδιπλώνεται· στο κινητό κυλά και η ενεργή έρχεται σε θέα.
     */
    public function testTheActiveStatusIsNeverHiddenOffTheStrip(): void
    {
        $js  = self::read('public/assets/ecrm-view-contracts.js');
        $css = self::read('public/assets/ecrm-signature.css');

        self::assertMatchesRegularExpression('/\.sig-strow \.ecrm-tabs \{[^}]*flex-wrap: wrap;/', $css);
        self::assertStringContainsString("view.querySelector('.sig-strow .ecrm-tab.is-on')", $js);
    }

    /**
     * (510) «Να εμφανίζει μόνο τις εταιρείες με τις οποίες είναι συνδεδεμένος
     * ο χρήστης»: κάθε άνθρωπος/ομάδα στέλνει τους παρόχους του (από το
     * ProviderVisibility, null = όλοι)· η λίστα Πάροχος κρατά μόνο αυτούς, και
     * με επιλεγμένο πάροχο οι λίστες ανθρώπων μόνο όσους δουλεύουν μαζί του.
     */
    public function testProvidersFollowWhoIsSelectedAndBack(): void
    {
        $js  = self::read('public/assets/ecrm-view-contracts.js');
        $php = self::read('src/Http/ContractListFiltersController.php');

        self::assertStringContainsString('$this->reachOf($id)', $php);
        self::assertStringContainsString('$this->access->forUser($userId)->ids()', $php);
        self::assertStringContainsString('\'providers\' => $this->reachOfAll($people),', $php);
        self::assertStringContainsString(
            'return limits.every(function (ids) { return ids.indexOf(p.id) !== -1; });',
            $js
        );
        self::assertStringContainsString('cfReaches(u, prov)', $js);
        self::assertStringContainsString(
            'Services::providerVisibility()',
            self::read('src/Http/ControllerFactory.php')
        );
    }
}
