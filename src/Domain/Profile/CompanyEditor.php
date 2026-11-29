<?php

/**
 * (458) Ποιος αλλάζει την επωνυμία ενός μέλους.
 *
 * Απόφαση ιδιοκτήτη 29/11/2026: «στο προφίλ του ίδιου μόνο από τον ίδιο, και
 * από τα άλλα ο admin». Δηλαδή ο ίδιος από το προφίλ του, και ο διαχειριστής
 * για όλους (φόρμα νέου μέλους, καρτέλα μέλους). Ο συνεργάτης που έφτιαξε
 * έναν πωλητή ΔΕΝ του αλλάζει επωνυμία: την επωνυμία τη βάζει το γραφείο.
 *
 * Χωρίς WordPress, tested.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Profile;

final class CompanyEditor
{
    private function __construct()
    {
    }

    public static function may(int $actorId, int $memberId, bool $actorIsAdmin): bool
    {
        if ($actorId <= 0 || $memberId <= 0) {
            return false;
        }

        return $actorIsAdmin || $actorId === $memberId;
    }
}
