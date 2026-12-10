<?php

/**
 * (475) Ο τίτλος ενός γεγονότος αίτησης στη «Δραστηριότητα» της αρχικής.
 *
 * Η αλλαγή κατάστασης γράφεται χωρίς μήνυμα, και η οθόνη έδειχνε τον τύπο
 * του γεγονότος όπως είναι στη βάση («status_change»). Εδώ κάθε γεγονός
 * παίρνει ελληνικό τίτλο· όπου υπάρχει μήνυμα, μένει το μήνυμα.
 *
 * Καθαρή λογική, χωρίς WordPress.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Contract;

final class EventTitle
{
    private const TITLES = [
        'created'      => 'Νέα αίτηση',
        'reassigned'   => 'Άλλαξε συνεργάτης',
        'note'         => 'Σημείωση',
        'field_change' => 'Άλλαξαν στοιχεία της αίτησης',
    ];

    private function __construct()
    {
    }

    public static function of(string $type, string $toStatus, string $message): string
    {
        if ($type === 'status_change') {
            $status = ContractStatus::tryFromSlug($toStatus);
            $title  = 'Κατάσταση: ' . ($status !== null ? $status->label() : ($toStatus !== '' ? $toStatus : '—'));

            return trim($message) !== '' ? $title . ' · ' . trim($message) : $title;
        }

        if (trim($message) !== '') {
            return trim($message);
        }

        return self::TITLES[$type] ?? 'Ενέργεια στην αίτηση';
    }
}
