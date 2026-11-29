<?php

/**
 * (461) Τι είδους αίτηση βγάζει το «Ανανέωση» των Λήξεων.
 *
 * Ως τώρα πάντα «Ανανέωση», ακόμη κι όταν ο πωλητής διάλεγε την πιο φθηνή
 * προσφορά σε ΑΛΛΟ πάροχο: το έντυπο τύπωνε «Ανανέωση» αντί για «Αλλαγή
 * παρόχου», η εγγύηση δεν ζητούνταν, και έμενε το ποσό εγγύησης του παλιού.
 *
 * Απόφαση ιδιοκτήτη 29/11/2026:
 *  - άλλος πάροχος          → «Αλλαγή παρόχου»
 *  - ίδιος πάροχος, άλλο πρόγραμμα → «Αλλαγή προγράμματος»
 *  - ίδιο πρόγραμμα ή χωρίς προσφορά → «Ανανέωση»
 *
 * Χωρίς WordPress, tested.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Contract;

final class RenewalKind
{
    public const RENEWAL         = 'renewal';
    public const PROGRAM_CHANGE  = 'program_change';
    public const CHANGE_PROVIDER = 'change_provider';

    private function __construct()
    {
    }

    /**
     * @param int $offeredProvider 0 = καμία προσφορά (μένει το ίδιο πρόγραμμα)
     */
    public static function of(
        int $sourceProvider,
        int $sourceProgram,
        int $offeredProvider,
        int $offeredProgram
    ): string {
        if ($offeredProvider <= 0 || $offeredProgram <= 0) {
            return self::RENEWAL;
        }

        if ($sourceProvider > 0 && $offeredProvider !== $sourceProvider) {
            return self::CHANGE_PROVIDER;
        }

        if ($offeredProgram !== $sourceProgram) {
            return self::PROGRAM_CHANGE;
        }

        return self::RENEWAL;
    }

    /** Η εγγύηση του παλιού παρόχου δεν ισχύει στον νέο: υπολογίζεται ξανά. */
    public static function keepsGuarantee(string $kind): bool
    {
        return $kind !== self::CHANGE_PROVIDER;
    }
}
