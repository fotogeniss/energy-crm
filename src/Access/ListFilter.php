<?php

/**
 * (503) Τα φίλτρα της λίστας Αιτήσεων: Ομάδα, Συνεργάτης, Πωλητής, Πάροχος,
 * Διάστημα. (520) Το διάστημα μετρά την καταχώρηση ή, με `byChange`, την
 * τελευταία αλλαγή («Άλλαξαν», ιδιοκτήτης 21/12/2026).
 *
 * Δεν είναι δικαίωμα, είναι στένεμα: το `ScopeClause` τα προσθέτει ΜΕΤΑ το
 * scope του χρήστη (K8), οπότε ένα φίλτρο δεν δείχνει ποτέ κάτι που ο χρήστης
 * δεν έβλεπε ήδη -- μόνο λιγότερα. Ομάδα, Συνεργάτης και Πωλητής γίνονται
 * εδώ μία λίστα κατόχων (τομή αν δοθούν πολλά).
 *
 * Χωρίς WordPress, tested.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Access;

final class ListFilter
{
    /**
     * @param list<int>|null $ownerIds   null = χωρίς φίλτρο κατόχου· [] = κανένας
     * @param int            $providerId 0 = όλοι
     * @param string         $from       Y-m-d ή ''
     * @param string         $to         Y-m-d ή '' (συμπεριλαμβάνεται)
     * @param bool           $byChange   (520) το διάστημα μετρά την τελευταία αλλαγή, όχι την καταχώρηση
     */
    private function __construct(
        public readonly ?array $ownerIds,
        public readonly int $providerId,
        public readonly string $from,
        public readonly string $to,
        public readonly bool $byChange = false,
    ) {
    }

    public static function none(): self
    {
        return new self(null, 0, '', '');
    }

    /**
     * @param list<list<int>> $ownerSets κάθε φίλτρο κατόχου (ομάδα, συνεργάτης, πωλητής)· τομή
     */
    public static function of(
        array $ownerSets,
        int $providerId,
        string $from,
        string $to,
        bool $byChange = false,
    ): self {
        $owners = null;

        foreach ($ownerSets as $set) {
            $set    = array_values(array_unique(array_filter(
                array_map('intval', $set),
                static fn (int $id): bool => $id > 0
            )));
            $owners = $owners === null ? $set : array_values(array_intersect($owners, $set));
        }

        if ($owners !== null) {
            sort($owners);
        }

        return new self($owners, max(0, $providerId), self::day($from), self::day($to), $byChange);
    }

    public function isEmpty(): bool
    {
        return $this->ownerIds === null && $this->providerId === 0 && $this->from === '' && $this->to === '';
    }

    /** Μόνο έγκυρη ημερομηνία Y-m-d· οτιδήποτε άλλο = χωρίς όριο. */
    private static function day(string $value): string
    {
        $value = trim($value);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
            return '';
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : '';
    }
}
