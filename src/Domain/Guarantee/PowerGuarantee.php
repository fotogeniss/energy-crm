<?php

/**
 * (431) Εγγύηση ρεύματος Protergia από την ισχύ και τον χρήστη.
 *
 * (465) Πίνακες «Εγγυήσεις ΗΕ», Version 17 (Protergia, σελ. 7 και 8· Back
 * Office 30/11/2026). Οι κανόνες της σελίδας Ρυθμίσεων ξέρουν μόνο ισχύ· ο
 * πίνακας της Protergia κρίνει και από το αν αλλάζει ο χρήστης, τον
 * διακανονισμό, την ειδική κατηγορία (ΚΟΤ) και την πάγια εντολή.
 *
 * Τι λέει ο πίνακας και πώς διαβάζεται εδώ:
 * - Οικιακά και κοινόχρηστα έως 25 kVA (σελ. 7): χωριστά ποσά για ίδιο
 *   χρήστη (χωρίς διακανονισμό ή ≤ 400 €, και με διακανονισμό 400–1.000 €)
 *   και για νέο χρήστη. ΚΟΤ και ευάλωτοι: 40 €. Καθολική Υπηρεσία:
 *   προκαταβολή 110 €, με διακανονισμό απορρίπτεται.
 * - Επαγγελματικά και κοινόχρηστα από 35 kVA (σελ. 8): ίδιος χρήστης χωρίς
 *   διακανονισμό ή ≤ 400 €, ίδιος χρήστης με διακανονισμό, νέος χρήστης.
 *   Καθολική Υπηρεσία: προκαταβολή.
 * - «Μηδενική εγγύηση με πάγια εντολή» (εκτός Καθολικής Υπηρεσίας).
 * - Η v16 έλεγε «η μικρότερη / η μεγαλύτερη με την εγγύηση του προηγούμενου
 *   προμηθευτή»· η v17 δεν το λέει πια, οπότε ούτε η πρόταση.
 *
 * Το CRM δεν ξέρει αν υπάρχει διακανονισμός ή Καθολική Υπηρεσία: προτείνει
 * το ποσό χωρίς διακανονισμό και γράφει στην αιτία τα άλλα ποσά.
 *
 * Ίδιος χρήστης = «Αλλαγή προμηθευτή»· νέος χρήστης = διαδοχή, επανασύνδεση,
 * νέα σύνδεση (ο πίνακας: «αλλαγή προμηθευτή στα στοιχεία νέου χρήστη,
 * επανενεργοποίηση, νέα ενεργοποίηση, αλλαγή χρήσης»). Ανανέωση και αλλαγή
 * προγράμματος μένουν στον ίδιο πάροχο με την εγγύηση που ήδη έχει: καμία
 * πρόταση από τον πίνακα.
 *
 * Πρόταση, ΠΟΤΕ αυτόματο γέμισμα (απόφαση ιδιοκτήτη 01/09).
 *
 * Χωρίς WordPress, tested.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Guarantee;

final class PowerGuarantee
{
    public const SOURCE = 'Πίνακας Εγγυήσεων ΗΕ Protergia v17';

    /*
     * Πίνακες [έως kVA, ευρώ], όπως οι γραμμές του PDF. Το «250 kVA → 2.000 €»
     * των οικιακών (μικρότερο από τα 135 kVA) είναι όπως το γράφει ο πίνακας.
     */

    /** Οικιακά / κοινόχρηστα ≤ 25 kVA, ίδιος χρήστης, χωρίς διακανονισμό ή ≤ 400 €. */
    private const HOME_SAME = [[25, 92], [35, 250], [55, 600], [85, 1500], [135, 2500], [PHP_INT_MAX, 2000]];

    /** Οικιακά / κοινόχρηστα ≤ 25 kVA, ίδιος χρήστης, διακανονισμός 400–1.000 €. */
    private const HOME_SETTLED = [[25, 125], [35, 290], [55, 790], [85, 1750], [135, 2900], [PHP_INT_MAX, 2600]];

    /** Οικιακά / κοινόχρηστα ≤ 25 kVA, νέος χρήστης. */
    private const HOME_NEW = [[25, 92], [35, 275], [55, 660], [85, 1650], [135, 2750], [PHP_INT_MAX, 2200]];

    /** Επαγγελματικά / κοινόχρηστα ≥ 35 kVA, ίδιος χρήστης, χωρίς διακανονισμό ή ≤ 400 €. */
    private const BUSINESS_SAME = [
        [15, 150], [25, 200], [35, 700], [55, 1000], [85, 1800], [135, 2600], [PHP_INT_MAX, 4600],
    ];

    /** Επαγγελματικά / κοινόχρηστα ≥ 35 kVA, ίδιος χρήστης, με διακανονισμό πάνω από 400 €. */
    private const BUSINESS_SETTLED = [
        [8, 200], [15, 240], [25, 440], [35, 940], [55, 1300], [85, 2000], [135, 3200], [PHP_INT_MAX, 5890],
    ];

    /** Επαγγελματικά / κοινόχρηστα ≥ 35 kVA, νέος χρήστης. */
    private const BUSINESS_NEW = [
        [8, 150], [15, 240], [25, 370], [35, 850], [55, 1200], [85, 1850], [135, 2900], [PHP_INT_MAX, 5350],
    ];

    private const KOT = 40;

    private const UNIVERSAL_HOME = ' · σε Καθολική Υπηρεσία: προκαταβολή 110 €';

    private const UNIVERSAL_BUSINESS = ' · σε Καθολική Υπηρεσία ισχύει άλλο ποσό (προκαταβολή)';

    /** Μένουν στον ίδιο πάροχο, με την εγγύηση που ήδη έχουν. */
    private const NO_TABLE = ['renewal', 'program_change'];

    private const NEW_USER = ['succession', 'reconnection', 'new_connection'];

    private const LABEL = ['home' => 'Οικιακό', 'communal' => 'Κοινόχρηστο', 'business' => 'Επαγγελματικό'];

    private function __construct()
    {
    }

    /**
     * @return array{amount: float, reason: string}|null null όταν ο πίνακας δεν
     *         έχει λόγο (ανανέωση, αλλαγή προγράμματος, χωρίς ισχύ, άγνωστη κατηγορία).
     */
    public static function suggest(
        float $kva,
        string $category,
        string $payment,
        string $activation,
        string $special = '',
    ): ?array {
        // Χωρίς ισχύ ο πίνακας δεν απαντά, και αποφασίζουν οι κανόνες των
        // Ρυθμίσεων, όπως στο αέριο χωρίς τύπο μετρητή.
        if (! isset(self::LABEL[$category]) || in_array($activation, self::NO_TABLE, true) || $kva <= 0) {
            return null;
        }

        $label   = self::LABEL[$category] . ' · ' . self::kvaText($kva) . ' kVA';
        $newUser = in_array($activation, self::NEW_USER, true);

        if ($payment === 'standing_order') {
            return ['amount' => 0.0, 'reason' => $label . ' · μηδενική με πάγια εντολή (όχι σε Καθολική Υπηρεσία)'];
        }

        // Ο πίνακας της σελ. 7 είναι «κοινόχρηστες ≤ 25 kVA & οικιακές»· τα
        // κοινόχρηστα πάνω από 25 kVA πάνε στη σελ. 8, μαζί με τα επαγγελματικά.
        $homeTable = $category === 'home' || ($category === 'communal' && $kva <= 25);

        if ($homeTable) {
            if ($newUser) {
                return [
                    'amount' => (float) self::from(self::HOME_NEW, $kva),
                    'reason' => $label . ' · νέος χρήστης' . self::UNIVERSAL_HOME,
                ];
            }

            if (self::isKot($special)) {
                return ['amount' => (float) self::KOT, 'reason' => $label . ' · ΚΟΤ / ευάλωτος'];
            }

            return [
                'amount' => (float) self::from(self::HOME_SAME, $kva),
                'reason' => $label . ' · ίδιος χρήστης'
                    . ' · με διακανονισμό 400–1.000 €: ' . self::euro(self::from(self::HOME_SETTLED, $kva)) . ' €'
                    . self::UNIVERSAL_HOME . ' (με διακανονισμό απορρίπτεται)',
            ];
        }

        if ($newUser) {
            return [
                'amount' => (float) self::from(self::BUSINESS_NEW, $kva),
                'reason' => $label . ' · νέος χρήστης' . self::UNIVERSAL_BUSINESS,
            ];
        }

        return [
            'amount' => (float) self::from(self::BUSINESS_SAME, $kva),
            'reason' => $label . ' · ίδιος χρήστης'
                . ' · με διακανονισμό πάνω από 400 €: ' . self::euro(self::from(self::BUSINESS_SETTLED, $kva)) . ' €'
                . ' · αν αλλάζει χρήστης: ' . self::euro(self::from(self::BUSINESS_NEW, $kva)) . ' €'
                . self::UNIVERSAL_BUSINESS,
        ];
    }

    /** «ΚΟΤ Α», «κοτ», «Ευάλωτος Πελάτης»: ο πίνακας τους χειρίζεται το ίδιο. */
    public static function isKot(string $special): bool
    {
        return preg_match('/κοτ|kot|ευάλωτ|ευαλωτ/iu', $special) === 1;
    }

    /** @param list<array{int, int}> $table */
    private static function from(array $table, float $kva): int
    {
        foreach ($table as [$upTo, $euro]) {
            if ($kva <= $upTo) {
                return $euro;
            }
        }

        return $table[count($table) - 1][1];
    }

    private static function kvaText(float $kva): string
    {
        return rtrim(rtrim(number_format($kva, 1, ',', ''), '0'), ',');
    }

    private static function euro(int $amount): string
    {
        return number_format($amount, 0, ',', '.');
    }
}
