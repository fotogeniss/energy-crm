<?php

/**
 * (329) Εγγύηση φυσικού αερίου Protergia από τον τύπο μετρητή.
 *
 * Πίνακας «Εγγυήσεις ΦΑ», Version 17 (Protergia· Back Office 30/11/2026). Το
 * ποσό εξαρτάται από τον τύπο μετρητή (G2,5 … ≥G100) και την κατηγορία:
 * Οικιακά, Κοινόχρηστα, Εμπορικά. Οι κανόνες εγγύησης της σελίδας Ρυθμίσεων
 * ξέρουν μόνο kVA, οπότε για το αέριο ο πωλητής έψαχνε τον πίνακα στο PDF.
 *
 * Τι λέει ο πίνακας πέρα από τα ποσά:
 * - Ισχύει για «Αλλαγή Προμηθευτή στα ίδια ή άλλα στοιχεία, με ή χωρίς
 *   διακανονισμό». (465) Η v16 έλεγε ότι στον ίδιο χρήστη ισχύει η εγγύηση
 *   του προηγούμενου προμηθευτή· η v17 δεν το λέει πια.
 * - «Μηδενική Εγγύηση με ενεργοποίηση πάγιας εντολής».
 * - (465) Τα κοινόχρηστα από G40 έχουν πια ποσό (1.000 €)· στη v16 «-».
 *
 * Πρόταση, ΠΟΤΕ αυτόματο γέμισμα -- απόφαση ιδιοκτήτη 01/09, όπως όλες οι
 * προτάσεις εγγύησης.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Guarantee;

final class GasMeterGuarantee
{
    public const SOURCE = 'Πίνακας Εγγυήσεων ΦΑ Protergia v17';

    /** Τύπος μετρητή => [Οικιακά, Κοινόχρηστα, Εμπορικά]. */
    private const TABLE = [
        'G2,5' => [60, 60, 125],
        'G4'   => [60, 60, 125],
        'G6'   => [150, 150, 320],
        'G10'  => [250, 250, 550],
        'G16'  => [450, 450, 700],
        'G25'  => [600, 600, 1000],
        'G40'  => [1000, 1000, 1500],
        'G65'  => [1000, 1000, 2500],
        // Ο πίνακας γράφει «≥G100».
        'G100' => [1000, 1000, 5200],
        'G160' => [1000, 1000, 5200],
    ];

    private const COLUMN = ['home' => 0, 'communal' => 1, 'business' => 2];

    private const CATEGORY_LABEL = ['home' => 'Οικιακό', 'communal' => 'Κοινόχρηστο', 'business' => 'Εμπορικό'];

    private function __construct()
    {
    }

    /**
     * @return array{amount: float, reason: string}|null null όταν ο
     *         πίνακας δεν έχει λόγο (άγνωστος μετρητής ή κατηγορία).
     */
    public static function suggest(string $meter, string $category, string $payment, string $activation): ?array
    {
        $meter = self::meter($meter);

        if ($meter === '' || ! isset(self::COLUMN[$category])) {
            return null;
        }

        $label = $meter . ' · ' . self::CATEGORY_LABEL[$category];

        if ($payment === 'standing_order') {
            return ['amount' => 0.0, 'reason' => $label . ' · μηδενική με πάγια εντολή'];
        }

        // (465) Η v17 ισχύει ίδια για κάθε αλλαγή προμηθευτή (ίδια ή άλλα
        // στοιχεία, με ή χωρίς διακανονισμό): το είδος αίτησης δεν αλλάζει το ποσό.
        unset($activation);

        return ['amount' => (float) self::TABLE[$meter][self::COLUMN[$category]], 'reason' => $label];
    }

    /** «G 2.5», «g2,5» → «G2,5»· ό,τι δεν είναι στον πίνακα → ''. */
    public static function meter(string $value): string
    {
        $value = strtoupper((string) preg_replace('/\s+/', '', $value));
        $value = str_replace('.', ',', $value);

        return isset(self::TABLE[$value]) ? $value : '';
    }
}
