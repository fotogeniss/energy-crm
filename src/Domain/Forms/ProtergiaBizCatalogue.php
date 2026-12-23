<?php

/**
 * (319) Τα επαγγελματικά προγράμματα ρεύματος της Protergia, όπως τα δείχνει
 * σήμερα η ίδια (protergia.gr → Για την Επιχείρηση → Ρεύμα, 17/10/2026).
 *
 * Η λίστα της Protergia έχει 16 επαγγελματικά ρεύματος. Τα δύο υπήρχαν ήδη
 * με δικό τους έντυπο (`ProtergiaBizPlans`: 1 Value Simple 2.0, 1 Value
 * Seasonal) και το Picasso ως S/M/L (`ProtergiaPicassoPlans`). Εδώ είναι τα
 * υπόλοιπα 13 ρεύματος, και τα 2 επαγγελματικά φυσικού αερίου της ίδιας
 * λίστας (Value Gas Flex, Value Gas Standard).
 *
 * ## «1», «2», «3»
 *
 * Το νούμερο είναι μέρος του ονόματος στη Protergia και αντιστοιχεί στο
 * τιμολόγιο του ΔΕΔΔΗΕ (Γ21 / Γ22 / Γ23 -- η ίδια γράφει «Value SURE 2.0
 * (ΑΦΟΡΑ Γ23)» για το 3). Κρατιέται αυτούσιο στο όνομα: ο πωλητής ψάχνει με
 * το όνομα που βλέπει στο υλικό της Protergia.
 *
 * ## Έντυπο
 *
 * (322) Τα ρεύματος τυπώνουν το δικό τους φύλλο (`ProtergiaBizSheets`, έντυπα
 * Protergia 22/10) -- και αυτό ΑΚΟΜΑ κι αν ο πελάτης καταχωρήθηκε κατά λάθος
 * ως ιδιώτης (ίδιος κανόνας με το (283): το τιμολόγιο αποφασίζει το έντυπο).
 * Ως τότε τύπωναν το γενικό `protergia_he_biz` (`TEMPLATE`), που μένει ως
 * επιστροφή για ό,τι μπει στον κατάλογο χωρίς φύλλο.
 * Τα αερίου τυπώνουν από το (321) τα δικά τους επαγγελματικά φύλλα
 * («Εμπορικό», `ProtergiaGasSheets`)· ως τότε έπεφταν στο γενικό
 * `protergia_fa`, το οικιακό Value Gas Sure.
 *
 * ## Αποσυρμένο
 *
 * Το «Γ21 Value Sure 12 Μήνες 3.0» (`ProtergiaBizPlans::SURE_12`) δεν είναι πια
 * στη λίστα της Protergia· ο ιδιοκτήτης είπε να απενεργοποιηθεί (17/10/2026).
 * (374) Το ίδιο το Value Seasonal 2026 (Ε1) και το Ε3 Value Sure 12M 2.0.
 * Δεν σβήνονται: οι παλιές αιτήσεις τα κρατάνε και τυπώνουν το φύλλο τους.
 *
 * ## Τιμές
 *
 * ΟΧΙ εδώ. Αλλάζουν κάθε μήνα στη σελίδα της Protergia· γραμμένες στον κώδικα
 * θα ήταν λάθος από τον επόμενο μήνα. Ίδια απόφαση με το `ProtergiaCatalogue`.
 * Το χρώμα (price_type) μόνο όπου το λέει το όνομα ή ο πίνακας της Protergia:
 * Sure = σταθερό, Dynamic = δυναμικό, Special = ειδικό, Standard/Simple με
 * μηνιαία τιμή = κυμαινόμενο. (373) Value Power 2.0: σταθερό, από τον «Τύπο
 * τιμολόγησης» του εντύπου του (κλιμακωτή, αλλά σταθερή χρέωση). Ό,τι μένει
 * χωρίς χρώμα φαίνεται σε κάθε φίλτρο· ο διαχειριστής το αλλάζει από τη
 * σελίδα παρόχων.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Forms;

final class ProtergiaBizCatalogue
{
    /** Το γενικό φύλλο, για ό,τι δεν έχει δικό του (`ProtergiaBizSheets`). */
    public const TEMPLATE = 'protergia_he_biz';

    /**
     * Με τη σειρά της λίστας της Protergia.
     *
     * @var array<string, array{label: string, energy: string, priceType: string, sort: int}>
     */
    private const PLANS = [
        'protergia_epag1_balance_12m' => [
            'label'     => 'Protergia Επαγγελματικό 1 — Value Balance 12M',
            'energy'    => 'power',
            'priceType' => '',
            'sort'      => 40,
        ],
        // (371) Νέα έκδοση, Protergia 12/11/2026 (`REPLACED`).
        'protergia_epag1_balance2_12m' => [
            'label'     => 'Protergia Επαγγελματικό 1 — Value Balance 2.0 12M',
            'energy'    => 'power',
            'priceType' => 'fixed',
            'sort'      => 40,
        ],
        // (526) Έντυπο ΕΟ.1250-2_308, 11/2026.
        'protergia_epag1_sure_24m' => [
            'label'     => 'Protergia Επαγγελματικό 1 — Value Sure 24M',
            'energy'    => 'power',
            'priceType' => 'fixed',
            'sort'      => 40,
        ],
        'protergia_epag1_standard2' => [
            'label'     => 'Protergia Επαγγελματικό 1 — Value Standard 2.0',
            'energy'    => 'power',
            'priceType' => 'variable',
            'sort'      => 41,
        ],
        'protergia_epag1_dynamic_one' => [
            'label'     => 'Protergia Επαγγελματικό 1 — Dynamic One',
            'energy'    => 'power',
            'priceType' => 'dynamic',
            'sort'      => 42,
        ],
        'protergia_epag1_special' => [
            'label'     => 'Protergia Επαγγελματικό 1 — Value Special',
            'energy'    => 'power',
            'priceType' => 'special',
            'sort'      => 43,
        ],
        'protergia_epag2_power2' => [
            'label'     => 'Protergia Επαγγελματικό 2 — Value Power 2.0',
            'energy'    => 'power',
            'priceType' => 'fixed',
            'sort'      => 44,
        ],
        'protergia_epag2_standard2' => [
            'label'     => 'Protergia Επαγγελματικό 2 — Value Standard 2.0',
            'energy'    => 'power',
            'priceType' => 'variable',
            'sort'      => 45,
        ],
        'protergia_epag2_simple2' => [
            'label'     => 'Protergia Επαγγελματικό 2 — Value Simple 2.0',
            'energy'    => 'power',
            'priceType' => 'variable',
            'sort'      => 46,
        ],
        'protergia_epag2_dynamic_one' => [
            'label'     => 'Protergia Επαγγελματικό 2 — Dynamic One',
            'energy'    => 'power',
            'priceType' => 'dynamic',
            'sort'      => 47,
        ],
        'protergia_epag2_special' => [
            'label'     => 'Protergia Επαγγελματικό 2 — Value Special',
            'energy'    => 'power',
            'priceType' => 'special',
            'sort'      => 48,
        ],
        'protergia_epag3_sure12m_2' => [
            'label'     => 'Protergia Επαγγελματικό 3 — Value Sure 12M 2.0',
            'energy'    => 'power',
            'priceType' => 'fixed',
            'sort'      => 49,
        ],
        'protergia_epag3_standard2' => [
            'label'     => 'Protergia Επαγγελματικό 3 — Value Standard 2.0',
            'energy'    => 'power',
            'priceType' => 'variable',
            'sort'      => 50,
        ],
        'protergia_epag3_simple2' => [
            'label'     => 'Protergia Επαγγελματικό 3 — Value Simple 2.0',
            'energy'    => 'power',
            'priceType' => 'variable',
            'sort'      => 51,
        ],
        'protergia_epag3_special' => [
            'label'     => 'Protergia Επαγγελματικό 3 — Value Special',
            'energy'    => 'power',
            'priceType' => 'special',
            'sort'      => 52,
        ],
        // Φυσικό αέριο, ίδια λίστα. Κυμαινόμενα, όπως τα οικιακά Gas Flex/Standard.
        'protergia_epag_gas_flex' => [
            'label'     => 'Protergia Επαγγελματικό — Value Gas Flex',
            'energy'    => 'gas',
            'priceType' => 'variable',
            'sort'      => 53,
        ],
        'protergia_epag_gas_standard' => [
            'label'     => 'Protergia Επαγγελματικό — Value Gas Standard',
            'energy'    => 'gas',
            'priceType' => 'variable',
            'sort'      => 54,
        ],
    ];

    /**
     * Όσα επαγγελματικά δεν είναι πια στη λίστα της Protergia.
     * (374) Protergia 13/11/2026: «Καταργούνται τα επαγγελματικά Value
     * Seasonal 2026 (Ε1) και Value Sure 2.0 (Ε3)» (μετάβαση 0061).
     */
    public const RETIRED = [
        ProtergiaBizPlans::SURE_12,
        ProtergiaBizPlans::SEASONAL,
        'protergia_epag3_sure12m_2',
    ];

    /**
     * (371) Protergia 12/11/2026: «Το Value Balance 12M έγινε Value Balance
     * 2.0 12M (E1)». Παλιό => νέο· το παλιό απενεργοποιείται (0058), οι
     * αιτήσεις του τυπώνουν το φύλλο τους όπως πριν.
     */
    public const REPLACED = [
        'protergia_epag1_balance_12m' => 'protergia_epag1_balance2_12m',
    ];

    private function __construct()
    {
    }

    /** @return array<string, array{label: string, energy: string, priceType: string, sort: int}> */
    public static function all(): array
    {
        return self::PLANS;
    }

    public static function exists(string $code): bool
    {
        return isset(self::PLANS[$code]);
    }

    /** Ένα από τα επαγγελματικά ΡΕΥΜΑΤΟΣ του καταλόγου (→ `TEMPLATE`). */
    public static function isPower(string $code): bool
    {
        return (self::PLANS[$code]['energy'] ?? '') === 'power';
    }

    public static function isRetired(string $code): bool
    {
        return in_array($code, self::RETIRED, true) || array_key_exists($code, self::REPLACED);
    }
}
