<?php

/**
 * (404) Ποιες αιτήσεις έχουν κερδίσει προμήθεια: όσες έγιναν ΠΟΤΕ Ενεργές.
 *
 * Απόφαση ιδιοκτήτη 16/11 (επιλογή α), ίδια με τον κανόνα της ακύρωσης
 * (`CancellationGate::keepsCommission()`, 05/10): η αίτηση που δούλεψε κρατά
 * την προμήθειά της, όπου κι αν βρίσκεται τώρα. Ως τότε οι Προμήθειες και οι
 * Εκκαθαρίσεις κοίταζαν μόνο την ΤΩΡΙΝΗ κατάσταση: μια Ενεργή που περνούσε σε
 * «Εκκρεμότητα», «Οφειλή» ή «Ακυρώθηκε» πριν μπει σε παρτίδα δεν πληρωνόταν
 * ποτέ, αν και ο κανόνας της ακύρωσης έλεγε ότι κρατά την προμήθεια.
 *
 * Το ίδιο κείμενο SQL για κάθε ερώτημα που μετρά λεφτά, ώστε η οθόνη
 * Προμηθειών, οι Εκκαθαρίσεις και η κατάταξη να μη διαφωνούν ποτέ.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Persistence;

use EnergyCRM\Domain\Contract\ContractStatus;

final class PayableClause
{
    private function __construct()
    {
    }

    /**
     * «Είναι πληρωτέα τώρα Ή έγινε κάποτε πληρωτέα». Ο πίνακας των αιτήσεων
     * ΠΡΕΠΕΙ να έχει το $alias: στο υποερώτημα, ένα σκέτο `id` θα διάβαζε το
     * id του γεγονότος.
     *
     * (517) Δύο είδη πληρωτέας: η Ενεργός και το Closed κρατούν την
     * προμήθεια όπου κι αν πάει μετά η αίτηση· η Επιβεβαίωση ΘΑΛΗΣ την κρατά
     * μόνο όσο η αίτηση δεν είναι σε «Απόρριψη ΘΑΛΗΣ» ή «Ακυρώθηκε», εκτός αν
     * μπήκε ήδη σε πληρωμένη εκκαθάριση (απόφαση ιδιοκτήτη 18/12/2026).
     *
     * @param list<string> $payable
     *
     * @return array{0: string, 1: list<string>}
     */
    public static function earned(array $payable, string $alias): array
    {
        $in      = self::placeholders($payable);
        $sql     = "({$alias}.status IN ({$in})";
        $params  = $payable;
        $lasting = array_values(array_intersect($payable, ContractStatus::lastingPayableValues()));
        $interim = array_values(array_diff($payable, $lasting));

        if ($lasting !== []) {
            $sql    .= " OR EXISTS (SELECT 1 FROM %i pe WHERE pe.contract_id = {$alias}.id"
                . ' AND pe.to_status IN (' . self::placeholders($lasting) . '))';
            $params = [...$params, Tables::name(Tables::EVENTS), ...$lasting];
        }

        if ($interim !== []) {
            $losing  = ContractStatus::losingValues();
            $sql    .= " OR (EXISTS (SELECT 1 FROM %i pp WHERE pp.contract_id = {$alias}.id"
                . ' AND pp.to_status IN (' . self::placeholders($interim) . '))'
                . " AND ({$alias}.status NOT IN (" . self::placeholders($losing) . ')'
                . " OR EXISTS (SELECT 1 FROM %i po WHERE po.id = {$alias}.payout_id AND po.status = 'paid')))";
            $params = [
                ...$params,
                Tables::name(Tables::EVENTS),
                ...$interim,
                ...$losing,
                Tables::name(Tables::PAYOUTS),
            ];
        }

        return [$sql . ')', $params];
    }

    /**
     * Η αντίθετη: δεν έγινε ποτέ πληρωτέα (ή έχασε την προσωρινή). Για την
     * «αναμενόμενη» προμήθεια, ώστε μια αίτηση που κέρδισε και μετά πήγε σε
     * «Εκκρεμότητα» να μη μετρά δύο φορές.
     *
     * @param list<string> $payable
     *
     * @return array{0: string, 1: list<string>}
     */
    public static function neverEarned(array $payable, string $alias): array
    {
        [$sql, $params] = self::earned($payable, $alias);

        return ['NOT ' . $sql, $params];
    }

    /**
     * Πότε κερδήθηκε: η ΠΡΩΤΗ φορά που έγινε πληρωτέα. Ο μήνας της
     * προμήθειας είναι αυτός, όχι η τελευταία αλλαγή της αίτησης (μια
     * διόρθωση τηλεφώνου τη μετακόμιζε στον τρέχοντα μήνα).
     *
     * @param list<string> $payable
     *
     * @return array{0: string, 1: list<string>}
     */
    public static function earnedAt(array $payable, string $alias): array
    {
        $in = self::placeholders($payable);

        return [
            "(SELECT MIN(pa.created_at) FROM %i pa WHERE pa.contract_id = {$alias}.id AND pa.to_status IN ({$in}))",
            [Tables::name(Tables::EVENTS), ...$payable],
        ];
    }

    /**
     * Ο μήνας (Y-m) της προμήθειας μιας γραμμής: κέρδισης, αλλιώς υπογραφής,
     * αλλιώς δημιουργίας.
     *
     * (416) Όχι πια η τελευταία αλλαγή (`updated_at`) πριν από αυτά: σε
     * αιτήσεις χωρίς γεγονός «Ενεργή» (εισαγωγές, παλιές) αλλάζει σε κάθε
     * επεξεργασία (ON UPDATE), και η προμήθεια μετακόμιζε σε άλλο μήνα.
     * Το `updated_at` μένει μόνο για γραμμή που δεν έχει τίποτε από τα τρία.
     *
     * @param array<string, mixed> $row
     */
    public static function monthOf(array $row): string
    {
        foreach (['earned_at', 'signed_at', 'created_at', 'updated_at'] as $column) {
            $at = (string) ($row[$column] ?? '');

            if ($at !== '') {
                return substr($at, 0, 7);
            }
        }

        return '';
    }

    /** @param list<string> $values */
    private static function placeholders(array $values): string
    {
        return implode(',', array_fill(0, max(1, count($values)), '%s'));
    }
}
