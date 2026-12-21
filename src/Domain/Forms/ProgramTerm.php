<?php

/**
 * (520) Η διάρκεια ενός προγράμματος σε μήνες, όπου ο πάροχος την ορίζει.
 *
 * Έλεγχος στο live 21/12/2026: τέσσερις Volton Blue Flat **24M** πήραν στην
 * ενεργοποίηση λήξη σε 12 μήνες, και το «Τι λέω στον πελάτη» έλεγε «σταθερή
 * τιμή για 12 μήνες» σε προγράμματα 18 και 24 μηνών: μόνο ο ΗΡΩΝ έγραφε
 * διάρκεια (516), όλοι οι άλλοι έπαιρναν την προεπιλογή.
 *
 * Σειρά: ΗΡΩΝ από τον κατάλογό του· «_24m» στον κωδικό· «18M» στο όνομα της
 * Volton· «18 μήνες» στις προϋποθέσεις της ΔΕΗ (GasControl, GasBenefit).
 * Τίποτα από αυτά: null, και ο καλών κρατά τη δική του προεπιλογή.
 *
 * Χωρίς WordPress, tested.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Forms;

final class ProgramTerm
{
    private function __construct()
    {
    }

    public static function months(string $code): ?int
    {
        if ($code === '') {
            return null;
        }

        $heron = HeronPlans::termMonths($code);

        if ($heron !== null) {
            return $heron;
        }

        if (preg_match('/(?:^|[_a-z])(\d{2})m(?:_|$)/', $code, $m) === 1) {
            return (int) $m[1];
        }

        $label = (string) (VoltonPlans::all()[$code]['label'] ?? '');

        if (preg_match('/\b(\d{2})M\b/', $label, $m) === 1) {
            return (int) $m[1];
        }

        if (preg_match('/(\d{2}) μήνες/u', DeiCatalogue::notes()[$code] ?? '', $m) === 1) {
            return (int) $m[1];
        }

        return null;
    }
}
