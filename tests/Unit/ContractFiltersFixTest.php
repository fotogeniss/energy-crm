<?php

/**
 * (519) Ιδιοκτήτης 21/12/2026: «κάποια φίλτρα δεν λειτουργούν». Ο server
 * φιλτράρει σωστά (ελέγχθηκε στο live)· έφταιγαν η σειρά των απαντήσεων, η
 * μισογραμμένη ημερομηνία και το «Αποθήκευση φίλτρου» που κρατούσε μόνο
 * κατάσταση/αναζήτηση.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use EnergyCRM\Http\SavedFiltersController;
use PHPUnit\Framework\TestCase;

final class ContractFiltersFixTest extends TestCase
{
    private static function js(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/ecrm-view-contracts.js');
    }

    public function testAnOlderAnswerNeverOverwritesTheList(): void
    {
        $js = self::js();

        self::assertStringContainsString('var seq = ++listSeq;', $js);
        self::assertStringContainsString('if (seq === listSeq) renderContracts(view, res[0]);', $js);
    }

    public function testAHalfTypedDateIsNotSent(): void
    {
        self::assertStringContainsString(
            'if (el.value && !/^(19|20)\\d\\d-\\d\\d-\\d\\d$/.test(el.value)) return;',
            self::js()
        );
    }

    public function testASavedFilterKeepsTheWholeScreen(): void
    {
        $js = self::js();

        self::assertStringContainsString("view: contractsHash().replace(/^contracts\\?/, '')", $js);
        self::assertStringContainsString('if (f.view) { setContractsFromHash(f.view);', $js);
    }

    /** (520) Διακόπτης «Καταχώρηση | Άλλαξαν» στο Διάστημα. */
    public function testTheChangedSwitchTravelsToTheServerAndTheAddress(): void
    {
        $js   = self::js();
        $ctrl = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Http/ContractListFiltersController.php');

        self::assertStringContainsString("[['', 'Καταχώρηση'], ['changed', 'Άλλαξαν']]", $js);
        self::assertStringContainsString(
            "(contractsState.period && contractsState.basis === 'changed' ? '&basis=changed' : '')",
            $js
        );
        self::assertStringContainsString("parts.push('basis=changed')", $js);
        self::assertStringContainsString("(string) \$request['basis'] === 'changed'", $ctrl);
        self::assertSame('period=today&basis=changed', SavedFiltersController::cleanView('period=today&basis=changed'));
    }

    public function testTheStoredViewKeepsOnlyListKeys(): void
    {
        self::assertSame(
            'status=active&group=1&seller=123&provider=9&period=custom&from=2026-12-06&scope=team',
            SavedFiltersController::cleanView(
                'status=active&group=1&seller=123&provider=9&period=custom&from=2026-12-06&scope=team&x=1'
            )
        );
        self::assertSame('group=2', SavedFiltersController::cleanView('group=2&q=<script>&provider=a b'));
        self::assertSame('', SavedFiltersController::cleanView(''));
    }
}
