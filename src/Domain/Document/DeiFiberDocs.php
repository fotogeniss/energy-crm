<?php

/**
 * (489) ΔΕΗ Fiber, επαγγελματικό: τα επιπλέον έγγραφα, ως υπενθύμιση.
 *
 * Πηγή: Back Office, 14/12/2026, απάντηση στο email για το Fiber: «αυτά
 * χρειάζεται και για επαγγελματικό: καταστατικό, ΓΕΜΗ, έναρξη». Ταυτότητα και
 * λογαριασμός μένουν όπως ζητούνται ήδη (`ECRM_Docs::required_for()`).
 *
 * Αποφάσεις ιδιοκτήτη 14/12:
 * - «Όλα, σε όλους»: και η ατομική επιχείρηση βλέπει καταστατικό/ΓΕΜΗ, όπως
 *   το έγραψε το Back Office (όχι όπως η Protergia, που τα χωρίζει).
 * - «Υπενθύμιση»: δεν μπλοκάρουν ούτε την οριστικοποίηση ούτε τη δρομολόγηση.
 *   Η γραμμή φεύγει μόλις ανέβει έγγραφο του είδους της.
 *
 * Internet σήμερα πουλά μόνο η ΔΕΗ (`DeiFiber::ENERGY`), γι' αυτό αρκεί το
 * είδος ενέργειας. Χωρίς WordPress, tested.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Document;

use EnergyCRM\Domain\Forms\DeiFiber;

final class DeiFiberDocs
{
    private const LINES = [
        ['label' => 'Επαγγελματικό: καταστατικό και ΓΕΜΗ', 'kinds' => ['gemi']],
        ['label' => 'Επαγγελματικό: έναρξη εργασιών', 'kinds' => ['kad']],
    ];

    private function __construct()
    {
    }

    public static function isBusiness(string $category, string $customerType): bool
    {
        return $category === 'business' || $customerType === 'company';
    }

    /**
     * Όλες οι γραμμές για αυτή την αίτηση, με τα είδη εγγράφου που τις καλύπτουν.
     *
     * @return list<array{label: string, kinds: list<string>}>
     */
    public static function lines(string $energy, string $category, string $customerType): array
    {
        if ($energy !== DeiFiber::ENERGY || ! self::isBusiness($category, $customerType)) {
            return [];
        }

        return self::LINES;
    }

    /**
     * Όσες γραμμές δεν έχουν ακόμα έγγραφο, ως κείμενο για την καρτέλα αίτησης.
     *
     * @param list<string> $present Τα είδη εγγράφου που έχουν ανέβει.
     * @return list<string>
     */
    public static function reminders(string $energy, string $category, string $customerType, array $present): array
    {
        $out = [];

        foreach (self::lines($energy, $category, $customerType) as $line) {
            if (! array_intersect($line['kinds'], $present)) {
                $out[] = $line['label'];
            }
        }

        return $out;
    }
}
