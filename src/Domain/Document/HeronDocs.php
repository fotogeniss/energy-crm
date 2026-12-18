<?php

/**
 * (516) Τα δικαιολογητικά που ζητά ο ΗΡΩΝ, ανά είδος αίτησης, ως υπενθύμιση.
 *
 * Πηγή: Back office, 18/12/2026 («ΔΙΚΑΙΟΛΟΓΗΤΙΚΑ ΗΡΩΝ»). Απόφαση ιδιοκτήτη
 * 18/12: μόνο υπενθύμιση. Δεν μπλοκάρουν ούτε την οριστικοποίηση ούτε τη
 * δρομολόγηση· φαίνονται με «!» στον «Έλεγχο πριν την αποστολή» και στην
 * καρτέλα της αίτησης, και η γραμμή φεύγει μόλις ανέβει έγγραφο του είδους
 * της (ή γραφτούν οι ενδείξεις στη φόρμα).
 *
 * Αλλαγή παρόχου: ταυτότητα, τελευταίος εξοφλημένος λογαριασμός (αν γίνεται,
 * αλλιώς μισθωτήριο TAXIS τελευταίου τετραμήνου ή Ε9 με αριθμό παροχής), το
 * ανεξόφλητο όταν ξεπερνά το μισό της οφειλής, ενδείξεις μετρητή· ελεύθερος
 * επαγγελματίας και η έναρξη με ΚΑΔ, εταιρεία και τα στοιχεία ΓΕΜΗ.
 * Διαδοχή, επανασύνδεση, νέα σύνδεση: όπως τα γράφει το Back office.
 *
 * Μόνο ρεύμα: τα δικαιολογητικά μιλούν για μετρητή και ΔΕΔΔΗΕ. Χωρίς WordPress, tested.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Document;

/**
 * @phpstan-type HeronLine array{label: string, kinds: list<string>, field: string}
 */
final class HeronDocs
{
    public const SLUG = 'heron';

    private function __construct()
    {
    }

    /**
     * @param array{slug: string, energy: string, activation: string, category?: string,
     *              customer_type?: string, company_type?: string} $c
     * @return list<HeronLine>
     */
    public static function lines(array $c): array
    {
        if ($c['slug'] !== self::SLUG || $c['energy'] !== 'power') {
            return [];
        }

        $id = self::line('Ταυτότητα (δύο όψεις), διαβατήριο ή άδεια παραμονής σε ισχύ', ['id_card']);

        switch ($c['activation']) {
            case 'change_provider':
                return array_merge([
                    $id,
                    self::line(
                        'Τελευταίος εξοφλημένος λογαριασμός (αν γίνεται) · χωρίς λογαριασμό: μισθωτήριο TAXIS '
                            . 'με έναρξη στο τελευταίο τετράμηνο (ενοικιαστής) ή Ε9 με αριθμό παροχής (ιδιοκτήτης)',
                        ['provider_bill', 'lease', 'e9']
                    ),
                    self::line(
                        'Ανεξόφλητο πάνω από το μισό της οφειλής: απόδειξη για το ανεξόφλητο ή για όλη την '
                            . 'οφειλή, ή διακανονισμός και απόδειξη εξόφλησης της δόσης',
                        ['payment_proof', 'installments']
                    ),
                    self::line('Ενδείξεις μετρητή', ['meter_photo'], 'day_indication'),
                ], self::businessPapers($c));

            case 'succession':
                return [
                    self::line('Ταυτότητα, διαβατήριο ή άδεια παραμονής (ευκρινές αντίγραφο)', ['id_card']),
                    self::line('Ε9 ιδιοκτήτη και λύση μίσθωσης, ή μισθωτήριο νέου χρήστη', ['e9', 'lease']),
                ];

            case 'reconnection':
                return [
                    self::line('Αστυνομική ταυτότητα (δύο όψεις) ή διαβατήριο', ['id_card']),
                    self::line(
                        'Ιδιοκτήτης: Ε9 με την παροχή ή συμβόλαιο αγοραπωλησίας · μισθωτής: μισθωτήριο TAXISnet',
                        ['e9', 'lease']
                    ),
                    self::line(
                        'Φωτογραφία μετρητή με το μεταλλικό ταμπελάκι, ή (αν δεν υπάρχει) παλαιότερος λογαριασμός',
                        ['meter_photo', 'provider_bill']
                    ),
                ];

            case 'new_connection':
                return [
                    self::line('Ταυτότητα, διαβατήριο ή άδεια παραμονής (ευκρινές αντίγραφο)', ['id_card']),
                    self::line('Συμβόλαιο σύνδεσης ΔΕΔΔΗΕ', ['connection_contract']),
                ];
        }

        return [];
    }

    /**
     * Όσες γραμμές δεν έχουν ακόμα έγγραφο, ως κείμενο για την καρτέλα αίτησης.
     *
     * @param array{slug: string, energy: string, activation: string, category?: string,
     *              customer_type?: string, company_type?: string} $c
     * @param list<string> $present Τα είδη εγγράφου που έχουν ανέβει.
     * @param string $filledField Το πεδίο της γραμμής που είναι ήδη γραμμένο (ενδείξεις).
     * @return list<string>
     */
    public static function reminders(array $c, array $present, string $filledField = ''): array
    {
        $out = [];

        foreach (self::lines($c) as $line) {
            $byField = $line['field'] !== '' && $line['field'] === $filledField;

            if (! $byField && ! array_intersect($line['kinds'], $present)) {
                $out[] = $line['label'];
            }
        }

        return $out;
    }

    /**
     * Ελεύθερος επαγγελματίας: η έναρξη από το TAXISnet με ΚΑΔ. Εταιρεία: τα
     * «Στοιχεία Δημοσιότητας» από το ΓΕΜΗ. Εταιρεία χωρίς νομική μορφή
     * γραμμένη: και τα δύο, για να μη χαθεί κανένα.
     *
     * @param array{category?: string, customer_type?: string, company_type?: string} $c
     * @return list<HeronLine>
     */
    private static function businessPapers(array $c): array
    {
        $type = (string) ($c['customer_type'] ?? '');
        $kad  = self::line('Ελεύθερος επαγγελματίας: έναρξη από το TAXISnet με τη δραστηριότητα (ΚΑΔ)', ['kad']);
        $gemi = self::line('Εταιρεία: «Στοιχεία Δημοσιότητας» από το ΓΕΜΗ', ['gemi']);

        if ($type === 'sole_prop') {
            return [$kad];
        }

        if ($type === 'company') {
            $form = (string) ($c['company_type'] ?? '');

            if (ProtergiaDocs::isSoleTrader($form)) {
                return [$kad];
            }

            return trim($form) === '' ? [$kad, $gemi] : [$gemi];
        }

        return ($c['category'] ?? '') === 'business' ? [$kad] : [];
    }

    /**
     * @param list<string> $kinds
     * @return HeronLine
     */
    private static function line(string $label, array $kinds, string $field = ''): array
    {
        return ['label' => $label, 'kinds' => $kinds, 'field' => $field];
    }
}
