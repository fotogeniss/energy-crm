<?php

/**
 * (469) Ποιος αλλάζει κατάσταση ακόμη κι όταν λείπει κάτι.
 *
 * Διαχειριστής, Back office και Supervisor (απόφαση ιδιοκτήτη 02/12/2026):
 * δικαιολογητικά, υπογραφή πελάτη, ΑΦΜ, εγγύηση ΔΕΗ και η σειρά των
 * καταστάσεων γίνονται προειδοποίηση αντί για άρνηση. Η αλλαγή γίνεται σε δύο
 * βήματα: πρώτα ο server λέει τι λείπει, μετά ο χρήστης επιβεβαιώνει
 * (`override`), και οι ελλείψεις γράφονται στο ιστορικό της αίτησης.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Http;

use EnergyCRM\Access\Capability;
use EnergyCRM\Domain\Contract\ContractStatus;

final class StatusOverride
{
    private function __construct()
    {
    }

    public static function allowed(): bool
    {
        return current_user_can('manage_options') || current_user_can(Capability::VIEW_ALL);
    }

    /**
     * Οι καταστάσεις που προσφέρει η οθόνη για αυτή την αίτηση.
     *
     * @param array<string, mixed> $contract
     *
     * @return list<string>
     */
    public static function nextSlugsFor(array $contract): array
    {
        return self::allowed()
            ? ContractStatus::anyNextSlugsFor($contract)
            : ContractStatus::nextSlugsFor($contract);
    }
}
