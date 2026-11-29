<?php

/**
 * (459) Ο χρήστης αλλάζει μόνος του το email του, από το Προφίλ → Ασφάλεια.
 *
 * Απόφαση ιδιοκτήτη 29/11/2026: «με κωδικό και σύνδεσμο επιβεβαίωσης». Ο
 * χρήστης γράφει νέο email και τον τωρινό κωδικό του· στο νέο email φεύγει
 * σύνδεσμος, και η αλλαγή γίνεται μόνο όταν πατηθεί. Ένας ξένος που βρήκε
 * ανοιχτή τη σύνδεση δεν παίρνει τον λογαριασμό (δεν ξέρει τον κωδικό), και
 * ένα λάθος γράμμα δεν κλειδώνει τον χρήστη έξω (ο σύνδεσμος δεν φτάνει
 * πουθενά). Στο παλιό email το WordPress στέλνει ειδοποίηση με την αλλαγή.
 *
 * Εδώ οι κανόνες, χωρίς WordPress, tested. Το WordPress στο
 * `Infrastructure\EmailChangeRequests`.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Security;

final class EmailChange
{
    /** Πόσο ισχύει ο σύνδεσμος. */
    public const TTL = 86400;

    private function __construct()
    {
    }

    /** Γιατί δεν γίνεται, ή null αν γίνεται. */
    public static function problem(string $new, string $current, bool $takenByAnother): ?string
    {
        $new = trim($new);

        if ($new === '') {
            return 'Γράψε το νέο email.';
        }

        if (filter_var($new, FILTER_VALIDATE_EMAIL) === false) {
            return 'Το email δεν είναι σωστό.';
        }

        if (strcasecmp($new, trim($current)) === 0) {
            return 'Αυτό είναι ήδη το email σου.';
        }

        if ($takenByAnother) {
            return 'Το email χρησιμοποιείται από άλλον λογαριασμό.';
        }

        return null;
    }

    public static function expired(int $requestedAt, int $now): bool
    {
        return $requestedAt <= 0 || $now - $requestedAt > self::TTL;
    }

    /** Ο σύνδεσμος κρατά το κλειδί· η βάση μόνο το αποτύπωμά του. */
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function matches(string $token, string $storedHash): bool
    {
        return $token !== '' && $storedHash !== '' && hash_equals($storedHash, self::hash($token));
    }
}
