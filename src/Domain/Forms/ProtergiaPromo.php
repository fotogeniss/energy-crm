<?php

/**
 * Προωθητικές ενέργειες της Protergia που μπαίνουν στο πακέτο της αίτησης.
 *
 * (515) «Protergia Xmas Energy Deal» (Protergia, μέσω ιδιοκτήτη 17/12/2026):
 * πίστωση 100 € (40 € στον 4ο, 30 € στον 8ο, 30 € στον 12ο λογαριασμό) σε
 * νέα σύμβαση ρεύματος στα σταθερά Value Sure 5.0 12M και Value Balance 2.0
 * 12M (οικιακά) και Value Balance 2.0 12M (Επαγγελματικό 1), όχι σε διαδοχή,
 * από 01.12.2026 έως 31.12.2026 ή μέχρι εξαντλήσεως. Το έντυπο («Πρόσθετοι
 * Ειδικοί Όροι», 2 σελίδες) υπογράφεται από τον πελάτη, οπότε τυπώνεται μαζί
 * με την αίτηση.
 *
 * Ποια μέρα μετράει: η υπογραφή της αίτησης (K1)· πριν υπογραφεί, η σημερινή.
 * Έτσι μια αίτηση που υπογράφηκε μέσα στον Δεκέμβριο κρατά το έντυπο και μετά.
 *
 * Το «Value Sure 24M» του Επαγγελματικού 1, που αναφέρει το έντυπο, δεν
 * υπάρχει στον κατάλογο (δεν έχουμε τη σύμβασή του)· μπαίνει εδώ μόλις έρθει.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Forms;

final class ProtergiaPromo
{
    public const XMAS_2026 = 'protergia_promo_xmas_2026';

    public const XMAS_FROM = '2026-12-01 00:00:00';

    public const XMAS_UNTIL = '2026-12-31 23:59:59';

    /** Τα «Τιμολόγια» του εντύπου (§2). */
    public const XMAS_PROGRAMS = [
        'protergia_value_sure5_12m',
        'protergia_value_balance2_12m',
        'protergia_epag1_balance2_12m',
    ];

    /** Η διαδοχή δεν είναι «νέα εκπροσώπηση» (εξαιρείται, email Protergia). */
    private const NOT_NEW = ['succession'];

    private function __construct()
    {
    }

    /**
     * Το έντυπο της προωθητικής για αυτή την αίτηση, ή ''.
     *
     * @param string $when «Y-m-d H:i:s»: η υπογραφή, αλλιώς τώρα
     */
    public static function sheetFor(string $program, string $activation, string $when): string
    {
        if (! in_array($program, self::XMAS_PROGRAMS, true) || in_array($activation, self::NOT_NEW, true)) {
            return '';
        }

        $when = trim($when);

        return $when !== '' && $when >= self::XMAS_FROM && $when <= self::XMAS_UNTIL ? self::XMAS_2026 : '';
    }

    /** @return list<string> */
    public static function templates(): array
    {
        return [self::XMAS_2026];
    }
}
