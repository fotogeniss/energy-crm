<?php

/**
 * (481) ΔΕΗ Fiber: τα έξι προγράμματα internet και οι δύο επιλογές τους.
 *
 * Οι τιμές είναι τυπωμένες στη σελίδα 3 της Συνοπτικής Σύμβασης, σε πεδία που
 * ο πωλητής δεν γράφει· άρα ζουν σε κώδικα, όχι σε γραμμή της βάσης που θα
 * άλλαζε χωρίς να αλλάξει το χαρτί (ίδιο σκεπτικό με το MobilePlans).
 *
 * ## Από πού βγήκαν
 *
 * Από τα 24 έντυπα της ΔΕΗ (12/2026), ένα ανά συνδυασμό ταχύτητας ×
 * τηλεφωνίας × Στατικής IP × Repeater. Ελέγχθηκαν και τα 24:
 *
 *     500 Mbps   μόνο 17,90 → 50   Voice 21,90 → 54   Voice+Bundle 31,90 → 64
 *     2,5 Gbps   μόνο 52,90 → 80   Voice 56,90 → 84   Voice+Bundle 66,90 → 94
 *
 * Η Στατική IP προσθέτει 3 €/μήνα και στις δύο τιμές (σε όλα τα έντυπα)· ο
 * Repeater είναι 55 € εφάπαξ και δεν αλλάζει τη μηνιαία.
 *
 * Laravel-ready: καθαρή PHP, καμία εξάρτηση από WordPress.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Forms;

final class DeiFiber
{
    public const ENERGY = 'internet';

    public const SPEED_500  = '500';
    public const SPEED_2500 = '2500';

    public const ONLY   = 'only';
    public const VOICE  = 'voice';
    public const BUNDLE = 'bundle';

    /** €/μήνα, πάνω στην τιμή προσφοράς ΚΑΙ στην τιμή μετά τη λήξη. */
    public const STATIC_IP_MONTHLY = 300;

    /** € εφάπαξ. */
    public const REPEATER_ONCE = 5500;

    /** Τα όρια δαπάνης της σελίδας 3, όπως τα γράφει το έντυπο. */
    public const CAPS = ['80' => '80 €/μήνα', '120' => '120 €/μήνα', '150' => '150 €/μήνα', 'none' => 'Δεν το θέλω'];

    /** Διάρκεια σύμβασης σε μήνες (ίδια σε όλα τα έντυπα). */
    public const MONTHS = 24;

    /**
     * Τιμές σε λεπτά, με ΦΠΑ, χωρίς Στατική IP.
     *
     * @var array<string, array{label: string, speed: string, variant: string, offer: int, after: int, sort: int}>
     */
    private const PLANS = [
        'dei_fiber_500' => [
            'label' => 'ΔΕΗ Fiber 500', 'speed' => self::SPEED_500, 'variant' => self::ONLY,
            'offer' => 1790, 'after' => 5000, 'sort' => 1,
        ],
        'dei_fiber_500_voice' => [
            'label' => 'ΔΕΗ Fiber 500 + Voice', 'speed' => self::SPEED_500, 'variant' => self::VOICE,
            'offer' => 2190, 'after' => 5400, 'sort' => 2,
        ],
        'dei_fiber_500_bundle' => [
            'label' => 'ΔΕΗ Fiber 500 + Voice + Bundle', 'speed' => self::SPEED_500, 'variant' => self::BUNDLE,
            'offer' => 3190, 'after' => 6400, 'sort' => 3,
        ],
        'dei_fiber_2500' => [
            'label' => 'ΔΕΗ Fiber 2,5 Gbps', 'speed' => self::SPEED_2500, 'variant' => self::ONLY,
            'offer' => 5290, 'after' => 8000, 'sort' => 4,
        ],
        'dei_fiber_2500_voice' => [
            'label' => 'ΔΕΗ Fiber 2,5 Gbps + Voice', 'speed' => self::SPEED_2500, 'variant' => self::VOICE,
            'offer' => 5690, 'after' => 8400, 'sort' => 5,
        ],
        'dei_fiber_2500_bundle' => [
            'label' => 'ΔΕΗ Fiber 2,5 Gbps + Voice + Bundle', 'speed' => self::SPEED_2500, 'variant' => self::BUNDLE,
            'offer' => 6690, 'after' => 9400, 'sort' => 6,
        ],
    ];

    private function __construct()
    {
    }

    /** @return array<string, array{label: string, speed: string, variant: string, offer: int, after: int, sort: int}> */
    public static function all(): array
    {
        return self::PLANS;
    }

    public static function has(string $code): bool
    {
        return isset(self::PLANS[$code]);
    }

    /** Έχει τηλεφωνία (Voice ή Voice+Bundle); Τότε ρωτάμε φορητότητα. */
    public static function hasVoice(string $code): bool
    {
        return self::has($code) && self::PLANS[$code]['variant'] !== self::ONLY;
    }

    /** Τελική μηνιαία τιμή με ΦΠΑ, σε λεπτά· null για άγνωστο πρόγραμμα. */
    public static function offer(string $code, bool $staticIp): ?int
    {
        return self::has($code) ? self::PLANS[$code]['offer'] + ($staticIp ? self::STATIC_IP_MONTHLY : 0) : null;
    }

    /** Τιμή μετά τη λήξη των 24 μηνών, σε λεπτά. */
    public static function after(string $code, bool $staticIp): ?int
    {
        return self::has($code) ? self::PLANS[$code]['after'] + ($staticIp ? self::STATIC_IP_MONTHLY : 0) : null;
    }

    /**
     * Ποιο από τα 24 έντυπα: `dei_fiber_500_voice_s_r` κ.λπ. Το χρησιμοποιεί η
     * εκτύπωση (482)· εδώ για να μένει ο κανόνας σε ένα σημείο.
     */
    public static function sheet(string $code, bool $staticIp, bool $repeater): ?string
    {
        if (! self::has($code)) {
            return null;
        }

        return $code . ($staticIp ? '_s' : '') . ($repeater ? '_r' : '');
    }

    /** (482) Σελ. 1-2 της Συνοπτικής Σύμβασης: ίδιες σε όλα τα έντυπα. */
    public const SHEET_FRONT = 'dei_fiber_a';

    /** (482) Σελ. 5-6: συγκαταθέσεις, υπαναχώρηση, υπογραφή. */
    public const SHEET_BACK = 'dei_fiber_b';

    /** (482) Γενικοί Όροι, μόνο για εκτύπωση: μία σειρά χωρίς τηλεφωνία, μία με. */
    public const TERMS_ONLY  = 'dei_fiber_terms_only';
    public const TERMS_VOICE = 'dei_fiber_terms_voice';

    /** (482) Σελ. 4 (ουδετερότητα: ταχύτητες) ανά ταχύτητα. */
    public static function speedSheet(string $code): ?string
    {
        return self::has($code) ? 'dei_fiber_p4_' . self::PLANS[$code]['speed'] : null;
    }

    /**
     * (482) Τα φύλλα της αίτησης με τη σειρά που τυπώνονται: σελ. 1-2, η σελ. 3
     * του συνδυασμού, σελ. 4 της ταχύτητας, σελ. 5-6, Γενικοί Όροι.
     *
     * @return list<string>
     */
    public static function paperwork(string $code, bool $staticIp, bool $repeater): array
    {
        if (! self::has($code)) {
            return [];
        }

        return [
            self::SHEET_FRONT,
            (string) self::sheet($code, $staticIp, $repeater),
            (string) self::speedSheet($code),
            self::SHEET_BACK,
            self::hasVoice($code) ? self::TERMS_VOICE : self::TERMS_ONLY,
        ];
    }

    /**
     * Κάθε φύλλο ΔΕΗ Fiber που πρέπει να υπάρχει στον δίσκο.
     *
     * @return list<string>
     */
    public static function templates(): array
    {
        $keys = [self::SHEET_FRONT, self::SHEET_BACK, self::TERMS_ONLY, self::TERMS_VOICE];

        foreach (array_keys(self::PLANS) as $code) {
            foreach ([false, true] as $static) {
                foreach ([false, true] as $repeater) {
                    $keys[] = (string) self::sheet($code, $static, $repeater);
                }
            }
        }

        $keys[] = 'dei_fiber_p4_' . self::SPEED_500;
        $keys[] = 'dei_fiber_p4_' . self::SPEED_2500;

        return $keys;
    }

    /** «17,90 €» -- όπως το γράφει το έντυπο. */
    public static function euro(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.') . ' €';
    }

    /**
     * Για την οθόνη: ό,τι χρειάζεται η φόρμα για τις κάρτες και την τελική τιμή.
     *
     * @return array<string, array{label: string, speed: string, variant: string, offer: int, after: int}>
     */
    public static function pricingTable(): array
    {
        return array_map(
            static fn (array $p): array => [
                'label'   => $p['label'],
                'speed'   => $p['speed'],
                'variant' => $p['variant'],
                'offer'   => $p['offer'],
                'after'   => $p['after'],
            ],
            self::PLANS
        );
    }
}
