<?php

/**
 * (524) Πάροχοι που δέχονται μόνο υπογραφή σε χαρτί.
 *
 * Ιδιοκτήτης 22/12/2026 (το ζήτησε ο Γιώργος): στη ΔΕΗ δεν υπάρχει ηλεκτρονική
 * υπογραφή, σε ρεύμα, αέριο και Fiber. Ο συνεργάτης τυπώνει την αίτηση, ο
 * πελάτης υπογράφει με το χέρι, και το σκαναρισμένο ανεβαίνει ως
 * «Υπογεγραμμένη αίτηση»: δικαιολογητικό που ζητείται στη θέση της υπογραφής.
 *
 * Ό,τι έχει ήδη υπογραφεί ηλεκτρονικά (`signed_at`) μένει όπως είναι.
 *
 * Καθαρή κλάση, χωρίς WordPress.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Contract;

final class PaperSignature
{
    /** Το είδος εγγράφου που κρατά το υπογεγραμμένο χαρτί. */
    public const KIND = 'signed_form';

    public const REFUSED = 'Στη ΔΕΗ δεν υπάρχει ηλεκτρονική υπογραφή. Τύπωσε την αίτηση, να την υπογράψει '
        . 'ο πελάτης με το χέρι, και ανέβασέ την ως «Υπογεγραμμένη αίτηση».';

    /** Για τον πελάτη, στη σελίδα παρακολούθησης. */
    public const REFUSED_CUSTOMER = 'Η υπογραφή γίνεται σε χαρτί. Επικοινωνήστε με τον συνεργάτη σας.';

    private const SLUGS = ['dei'];

    /** Εδώ δεν ζητείται πια χαρτί: η αίτηση έκλεισε ή έγινε ήδη ενεργή. */
    private const DONE = ['active', 'closed', 'cancelled'];

    private function __construct()
    {
    }

    public static function appliesTo(string $providerSlug): bool
    {
        return in_array($providerSlug, self::SLUGS, true);
    }

    /** Ζητά αυτή η αίτηση το υπογεγραμμένο χαρτί στα δικαιολογητικά της; */
    public static function needsForm(string $providerSlug, string $signedAt, string $status): bool
    {
        return self::appliesTo($providerSlug)
            && trim($signedAt) === ''
            && ! in_array($status, self::DONE, true);
    }
}
