<?php

/**
 * (353) Ποια εμφάνιση βλέπει ένας χρήστης: η κλασική ή η νέα «Signature».
 *
 * (470) Η νέα εμφάνιση είναι πλέον για όλους (απόφαση ιδιοκτήτη 02/12/2026).
 * Την παλιά μπορεί να διαλέξει ΜΟΝΟ ο διαχειριστής (`mayTry()`), για τον
 * εαυτό του· για όλους τους άλλους η απάντηση είναι πάντα «signature», ακόμα
 * κι αν έμεινε «classic» στη βάση. Προεπιλογή και για τον διαχειριστή η νέα.
 * docs/UI-REDESIGN-WOW.html.
 *
 * Ίδιο σχήμα με το `ThemePreference`: ένα κλειδί user meta, γνωστό μόνο εδώ,
 * διαβασμένο από την PHP πριν τυπωθεί το HTML (κανένα τρεμόπαιγμα).
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Infrastructure;

final class UiPreference
{
    public const CLASSIC   = 'classic';
    public const SIGNATURE = 'signature';

    private const META_KEY = 'ecrm_ui';

    private function __construct()
    {
    }

    /**
     * @return list<string>
     */
    public static function allowed(): array
    {
        return [self::CLASSIC, self::SIGNATURE];
    }

    /** Ποιος διαλέγει εμφάνιση (και άρα μπορεί να γυρίσει στην παλιά): μόνο ο διαχειριστής. */
    public static function mayTry(int $userId): bool
    {
        return $userId > 0 && user_can($userId, 'manage_options');
    }

    public static function forUser(int $userId): string
    {
        if (! self::mayTry($userId)) {
            return self::SIGNATURE;
        }

        $stored = get_user_meta($userId, self::META_KEY, true);

        return $stored === self::CLASSIC ? self::CLASSIC : self::SIGNATURE;
    }

    /** Αποθηκεύει και επιστρέφει ό,τι ισχύει μετά. */
    public static function save(int $userId, string $ui): string
    {
        if (self::mayTry($userId) && in_array($ui, self::allowed(), true)) {
            update_user_meta($userId, self::META_KEY, $ui);
        }

        return self::forUser($userId);
    }
}
