<?php

/**
 * (516) Εγγύηση ρεύματος ΗΡΩΝ (Back office 18/12/2026).
 *
 * Οικιακές παροχές:
 * - ο λογαριασμός γράφει πάνω από 50 € → 50 €·
 * - γράφει λιγότερο από 50 € → όσο γράφει· γράφει 0,00 € → 0 €·
 * - το πεδίο είναι κενό, ή δεν υπάρχει λογαριασμός → 50 €.
 *
 * Επαγγελματικές Γ21, Γ22 και Γ23:
 * - ο λογαριασμός γράφει ποσό (και 0,00 €) → το ίδιο·
 * - κενό πεδίο, ή χωρίς λογαριασμό → έως 25 kVA χωρίς ανεξόφλητο 100 €, πάνω
 *   από 25 kVA από τον πίνακα (35 / 55 / 85 / 135 / 250 kVA →
 *   300 / 600 / 900 / 1.200 / 1.500 €).
 *
 * Το κοινόχρηστο του ΗΡΩΝ είναι Γ21: κρίνεται όπως το επαγγελματικό.
 *
 * Το CRM δεν ξέρει τι γράφει ο λογαριασμός: προτείνει το ποσό «χωρίς
 * λογαριασμό / κενό» και γράφει στην αιτία τι αλλάζει αν ο λογαριασμός γράφει
 * εγγύηση. Ανανέωση και αλλαγή προγράμματος μένουν στον ίδιο πάροχο: καμία
 * πρόταση, αποφασίζουν οι κανόνες των Ρυθμίσεων.
 *
 * Πρόταση, ΠΟΤΕ αυτόματο γέμισμα (απόφαση ιδιοκτήτη 01/09). Χωρίς WordPress, tested.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Guarantee;

final class HeronGuarantee
{
    public const SOURCE = 'Εγγυήσεις ΗΡΩΝ (Back office 18/12/2026)';

    public const SLUG = 'heron';

    private const HOME = 50;

    private const BUSINESS_SMALL = 100;

    private const SMALL_UP_TO_KVA = 25.0;

    /** [έως kVA, ευρώ] πάνω από 25 kVA, όπως ο πίνακας του ΗΡΩΝ. */
    private const BUSINESS_TABLE = [[35, 300], [55, 600], [85, 900], [135, 1200], [PHP_INT_MAX, 1500]];

    private const NO_TABLE = ['renewal', 'program_change'];

    private const LABEL = ['home' => 'Οικιακό', 'communal' => 'Κοινόχρηστο Γ21', 'business' => 'Επαγγελματικό'];

    private function __construct()
    {
    }

    /**
     * @return array{amount: float, reason: string}|null
     */
    public static function suggest(float $kva, string $category, string $activation, string $payment = ''): ?array
    {
        if (! isset(self::LABEL[$category]) || in_array($activation, self::NO_TABLE, true)) {
            return null;
        }

        $label = self::LABEL[$category];

        // (520) Σελ. 1, «Λοιπές πιστώσεις», σε κάθε αίτηση ρεύματος του ΗΡΩΝ.
        if ($payment === 'standing_order') {
            return ['amount' => 0.0, 'reason' => $label . ' · μηδενική με πάγια εντολή και εμπρόθεσμη εξόφληση'];
        }

        if ($category === 'home') {
            return [
                'amount' => (float) self::HOME,
                'reason' => $label . ' · χωρίς λογαριασμό ή με κενό πεδίο εγγύησης'
                    . ' · αν ο λογαριασμός γράφει εγγύηση: έως 50 € η ίδια (και 0 €), πάνω από 50 € τα 50 €',
            ];
        }

        $sameAsBill = ' · αν ο λογαριασμός γράφει εγγύηση: η ίδια (και 0 €)';

        if ($kva <= 0) {
            return [
                'amount' => (float) self::BUSINESS_SMALL,
                'reason' => $label . ' · έως 25 kVA χωρίς ανεξόφλητο, χωρίς λογαριασμό ή με κενό πεδίο'
                    . ' · πάνω από 25 kVA: 300–1.500 € κατά την ισχύ' . $sameAsBill,
            ];
        }

        $text = $label . ' · ' . self::kvaText($kva) . ' kVA';

        if ($kva <= self::SMALL_UP_TO_KVA) {
            return [
                'amount' => (float) self::BUSINESS_SMALL,
                'reason' => $text . ' · χωρίς ανεξόφλητο, χωρίς λογαριασμό ή με κενό πεδίο' . $sameAsBill,
            ];
        }

        return [
            'amount' => (float) self::fromTable($kva),
            'reason' => $text . ' · χωρίς λογαριασμό ή με κενό πεδίο' . $sameAsBill,
        ];
    }

    private static function fromTable(float $kva): int
    {
        foreach (self::BUSINESS_TABLE as [$upTo, $euro]) {
            if ($kva <= $upTo) {
                return $euro;
            }
        }

        return self::BUSINESS_TABLE[count(self::BUSINESS_TABLE) - 1][1];
    }

    private static function kvaText(float $kva): string
    {
        return rtrim(rtrim(number_format($kva, 1, ',', ''), '0'), ',');
    }
}
