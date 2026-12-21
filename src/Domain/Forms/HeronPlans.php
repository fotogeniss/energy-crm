<?php

/**
 * (499) Ο κατάλογος ρεύματος και φυσικού αερίου του ΗΡΩΝ και το έντυπο κάθε προγράμματος.
 *
 * Ο ΗΡΩΝ έμπαινε στο CRM με το γενικό «Σταθερό Οικιακό» και χωρίς κανένα
 * έντυπο: μια αίτηση ΗΡΩΝ δεν τύπωνε τίποτα. Στις 15/12/2026 ο ΗΡΩΝ έστειλε
 * (email 1 από 6) τις επεξεργάσιμες αιτήσεις δέκα προγραμμάτων ρεύματος.
 * Κάθε αίτηση έχει 7 σελίδες:
 *
 * - σελίδες 1–3: δικές του προγράμματος (αίτηση, αποδοχή όρων, Ειδικοί Όροι)·
 * - σελίδες 4–7: Γενικοί Όροι, **ίδιοι** σε όλα τα BASIC και σε όλα τα BLUE.
 *   Κάθονται μία φορά στον δίσκο ως `tail` (`heron_go_basic`, `heron_go_blue`).
 *
 * Email 2 (ίδια μέρα): πέντε HAPPY HOUR. Τα τρία HAPPY HOUR (δυναμικά, μόνο
 * για ευφυείς μετρητές) έχουν 8 σελίδες, 4 δικές τους και 4 κοινές· τα δύο
 * HAPPY HOUR FOR ALL (κυμαινόμενα) 7, 3 + 4. Κάθε οικογένεια έχει το δικό της
 * `tail`. Η χρέωση τους αλλάζει ανά ώρα/μήνα και το πάγιο δεν αναγράφεται στη
 * σελίδα 1, άρα πάγιο και €/kWh μένουν `null`: όχι φτιαχτός αριθμός.
 *
 * Email 3: YELLOW FREE HOME 2 / BUSINESS 2 / STUDENT, κυμαινόμενα (βασική
 * 0,084 €/kWh + διακύμανση), 3 δικές σελίδες. Οι Γενικοί Όροι τους είναι
 * εικόνα-προς-εικόνα ίδιοι με υπάρχοντες: των HOME/BUSINESS με των BLUE, του
 * STUDENT με των HAPPY HOUR FOR ALL. Γι' αυτό κάθε πρόγραμμα δηλώνει ρητά τους
 * όρους του στο `TAILS`, όχι από το όνομα.
 *
 * Email 4: YELLOW ONE HOME 2 / BUSINESS S 2 και YELLOW PLUS BUSINESS L,
 * κυμαινόμενα, με τους Γενικούς Όρους των HAPPY HOUR FOR ALL. Τα YELLOW ONE
 * γράφουν πάγιο 5 € και βασική τιμή με Μηχανισμό Διακύμανσης της ΥΑ (όπως τα
 * BASIC), άρα καταγράφεται η βασική τιμή. Το YELLOW PLUS ακολουθεί την ΤΕΑ
 * ανά ώρα και δεν γράφει πάγιο: `null`.
 *
 * Email 5: φυσικό αέριο. Άλλο έντυπο (4 σελίδες: αίτηση, Ειδικοί Όροι, και 2
 * σελίδες Γενικών Όρων κοινές, `heron_go_gas`). GAS MAX HOME 2 / SHARE /
 * BUSINESS: κυμαινόμενα με έκπτωση επί της Αρχικής Τιμής, πάγιο 4,30 / 0 / 0.
 * GAS BLUE MORE HOME: σταθερό, 14,90 €/μήνα και 0,056 €/kWh.
 *
 * Email 6: GAS PASS, κυμαινόμενο, πάγιο 3,40 €, ίδιο έντυπο αερίου.
 *
 * Οι τιμές είναι αυτές της σελίδας 1 κάθε αίτησης. Στα κλιμακωτά BLUE ZONE
 * γράφεται η τιμή της πρώτης κλίμακας (έως 200 kWh/μήνα)· στα BLUE SMART MORE
 * το πρώτο πάγιο (0–150 kWh) και η τιμή **με** την έκπτωση. Τα BASIC είναι
 * «Ειδικό Τιμολόγιο» (βασική τιμή + Μηχανισμός Διακύμανσης), άρα `special`.
 *
 * (516) Back office 18/12/2026: τα BASIC με την τελική χρέωση (0,29883 /
 * 0,31828 / 0,31928 €/kWh), διάρκεια 24 μήνες στα BLUE MORE, οι δύο κλίμακες
 * των BLUE ZONE και το κλιμακωτό πάγιο των BLUE SMART στις σημειώσεις, σε ποια
 * τιμολόγια (Γ21/Γ22/Γ23) φαίνεται κάθε επαγγελματικό, και το BLUE ZONE MORE
 * BUSINESS και για κοινόχρηστο Γ21.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Forms;

final class HeronPlans
{
    public const SLUG = 'heron';

    /** Οι Γενικοί Όροι, κοινοί ανά οικογένεια. */
    public const TAIL_BASIC = 'heron_go_basic';
    public const TAIL_BLUE  = 'heron_go_blue';
    public const TAIL_HAPPY_HOUR = 'heron_go_happy_hour';
    public const TAIL_HAPPY_HOUR_FOR_ALL = 'heron_go_happy_hour_for_all';
    public const TAIL_GAS = 'heron_go_gas';

    /**
     * code => πρόγραμμα. Το `code` είναι και το κλειδί του εντύπου.
     *
     * @var array<string, array{
     *   label: string, energyType: string, category: string, priceType: string,
     *   fixedCharge: float|null, priceKwh: float|null
     * }>
     */
    private const PLANS = [
        'heron_basic_home' => [
            'label' => 'ΗΡΩΝ BASIC HOME', 'energyType' => 'power', 'category' => 'home',
            'priceType' => 'special', 'fixedCharge' => 5.00, 'priceKwh' => 0.29883,
        ],
        'heron_blue_simple_more_home' => [
            'label' => 'ΗΡΩΝ BLUE SIMPLE MORE HOME 2', 'energyType' => 'power', 'category' => 'home',
            'priceType' => 'fixed', 'fixedCharge' => 0.00, 'priceKwh' => 0.235,
        ],
        'heron_blue_smart_more_home' => [
            'label' => 'ΗΡΩΝ BLUE SMART MORE HOME 2', 'energyType' => 'power', 'category' => 'home',
            'priceType' => 'fixed', 'fixedCharge' => 7.95, 'priceKwh' => 0.169,
        ],
        'heron_blue_zone_home' => [
            'label' => 'ΗΡΩΝ BLUE ZONE HOME', 'energyType' => 'power', 'category' => 'home',
            'priceType' => 'fixed', 'fixedCharge' => 14.90, 'priceKwh' => 0.149,
        ],
        'heron_blue_zone_more_home' => [
            'label' => 'ΗΡΩΝ BLUE ZONE MORE HOME', 'energyType' => 'power', 'category' => 'home',
            'priceType' => 'fixed', 'fixedCharge' => 12.90, 'priceKwh' => 0.139,
        ],
        'heron_basic_business_s' => [
            'label' => 'ΗΡΩΝ BASIC BUSINESS S', 'energyType' => 'power', 'category' => 'business',
            'priceType' => 'special', 'fixedCharge' => 5.00, 'priceKwh' => 0.31828,
        ],
        'heron_basic_business_l' => [
            'label' => 'ΗΡΩΝ BASIC BUSINESS L', 'energyType' => 'power', 'category' => 'business',
            'priceType' => 'special', 'fixedCharge' => 5.00, 'priceKwh' => 0.31928,
        ],
        'heron_blue_smart_more_business' => [
            'label' => 'ΗΡΩΝ BLUE SMART MORE BUSINESS 2', 'energyType' => 'power', 'category' => 'business',
            'priceType' => 'fixed', 'fixedCharge' => 7.95, 'priceKwh' => 0.194,
        ],
        'heron_blue_zone_business' => [
            'label' => 'ΗΡΩΝ BLUE ZONE BUSINESS', 'energyType' => 'power', 'category' => 'business',
            'priceType' => 'fixed', 'fixedCharge' => 14.90, 'priceKwh' => 0.159,
        ],
        'heron_blue_zone_more_business' => [
            'label' => 'ΗΡΩΝ BLUE ZONE MORE BUSINESS', 'energyType' => 'power', 'category' => 'business',
            'priceType' => 'fixed', 'fixedCharge' => 12.90, 'priceKwh' => 0.149,
        ],
        // (516) Το ίδιο πρόγραμμα για κοινόχρηστο Γ21, με το έντυπο του BUSINESS.
        'heron_blue_zone_more_communal' => [
            'label' => 'ΗΡΩΝ BLUE ZONE MORE BUSINESS (κοινόχρηστο)', 'energyType' => 'power', 'category' => 'communal',
            'priceType' => 'fixed', 'fixedCharge' => 12.90, 'priceKwh' => 0.149,
        ],
        // Email 2: HAPPY HOUR (δυναμικά) και HAPPY HOUR FOR ALL (κυμαινόμενα).
        'heron_happy_hour_home' => [
            'label' => 'ΗΡΩΝ HAPPY HOUR HOME', 'energyType' => 'power', 'category' => 'home',
            'priceType' => 'dynamic', 'fixedCharge' => null, 'priceKwh' => null,
        ],
        'heron_happy_hour_forall_home' => [
            'label' => 'ΗΡΩΝ HAPPY HOUR FOR ALL HOME', 'energyType' => 'power', 'category' => 'home',
            'priceType' => 'variable', 'fixedCharge' => null, 'priceKwh' => null,
        ],
        'heron_happy_hour_business_s' => [
            'label' => 'ΗΡΩΝ HAPPY HOUR BUSINESS S', 'energyType' => 'power', 'category' => 'business',
            'priceType' => 'dynamic', 'fixedCharge' => null, 'priceKwh' => null,
        ],
        'heron_happy_hour_business_l' => [
            'label' => 'ΗΡΩΝ HAPPY HOUR BUSINESS L', 'energyType' => 'power', 'category' => 'business',
            'priceType' => 'dynamic', 'fixedCharge' => null, 'priceKwh' => null,
        ],
        'heron_happy_hour_forall_business' => [
            'label' => 'ΗΡΩΝ HAPPY HOUR FOR ALL BUSINESS', 'energyType' => 'power', 'category' => 'business',
            'priceType' => 'variable', 'fixedCharge' => null, 'priceKwh' => null,
        ],
        // Email 3: YELLOW FREE (κυμαινόμενα).
        'heron_yellow_free_home' => [
            'label' => 'ΗΡΩΝ YELLOW FREE HOME 2', 'energyType' => 'power', 'category' => 'home',
            'priceType' => 'variable', 'fixedCharge' => null, 'priceKwh' => null,
        ],
        'heron_yellow_free_student' => [
            'label' => 'ΗΡΩΝ YELLOW FREE STUDENT', 'energyType' => 'power', 'category' => 'home',
            'priceType' => 'variable', 'fixedCharge' => null, 'priceKwh' => null,
        ],
        'heron_yellow_free_business' => [
            'label' => 'ΗΡΩΝ YELLOW FREE BUSINESS 2', 'energyType' => 'power', 'category' => 'business',
            'priceType' => 'variable', 'fixedCharge' => null, 'priceKwh' => null,
        ],
        // Email 4: YELLOW ONE / YELLOW PLUS (κυμαινόμενα).
        'heron_yellow_one_home' => [
            'label' => 'ΗΡΩΝ YELLOW ONE HOME 2', 'energyType' => 'power', 'category' => 'home',
            'priceType' => 'variable', 'fixedCharge' => 5.00, 'priceKwh' => 0.117,
        ],
        'heron_yellow_one_business_s' => [
            'label' => 'ΗΡΩΝ YELLOW ONE BUSINESS S 2', 'energyType' => 'power', 'category' => 'business',
            'priceType' => 'variable', 'fixedCharge' => 5.00, 'priceKwh' => 0.139,
        ],
        'heron_yellow_plus_business_l' => [
            'label' => 'ΗΡΩΝ YELLOW PLUS BUSINESS L', 'energyType' => 'power', 'category' => 'business',
            'priceType' => 'variable', 'fixedCharge' => null, 'priceKwh' => null,
        ],
        // Email 5: φυσικό αέριο.
        'heron_gas_max_home' => [
            'label' => 'ΗΡΩΝ GAS MAX HOME 2', 'energyType' => 'gas', 'category' => 'home',
            'priceType' => 'variable', 'fixedCharge' => 4.30, 'priceKwh' => null,
        ],
        'heron_gas_max_share' => [
            'label' => 'ΗΡΩΝ GAS MAX SHARE', 'energyType' => 'gas', 'category' => 'home',
            'priceType' => 'variable', 'fixedCharge' => 0.00, 'priceKwh' => null,
        ],
        'heron_gas_blue_more_home' => [
            'label' => 'ΗΡΩΝ GAS BLUE MORE HOME', 'energyType' => 'gas', 'category' => 'home',
            'priceType' => 'fixed', 'fixedCharge' => 14.90, 'priceKwh' => 0.056,
        ],
        'heron_gas_pass' => [
            'label' => 'ΗΡΩΝ GAS PASS', 'energyType' => 'gas', 'category' => 'home',
            'priceType' => 'variable', 'fixedCharge' => 3.40, 'priceKwh' => null,
        ],
        'heron_gas_max_business' => [
            'label' => 'ΗΡΩΝ GAS MAX BUSINESS', 'energyType' => 'gas', 'category' => 'business',
            'priceType' => 'variable', 'fixedCharge' => 0.00, 'priceKwh' => null,
        ],
    ];

    /** code => οι Γενικοί Όροι του (σελίδες που ακολουθούν, ίδιες ανά ομάδα). */
    private const TAILS = [
        'heron_basic_home'                  => self::TAIL_BASIC,
        'heron_basic_business_s'            => self::TAIL_BASIC,
        'heron_basic_business_l'            => self::TAIL_BASIC,
        'heron_blue_simple_more_home'       => self::TAIL_BLUE,
        'heron_blue_smart_more_home'        => self::TAIL_BLUE,
        'heron_blue_smart_more_business'    => self::TAIL_BLUE,
        'heron_blue_zone_home'              => self::TAIL_BLUE,
        'heron_blue_zone_business'          => self::TAIL_BLUE,
        'heron_blue_zone_more_home'         => self::TAIL_BLUE,
        'heron_blue_zone_more_business'     => self::TAIL_BLUE,
        'heron_blue_zone_more_communal'     => self::TAIL_BLUE,
        'heron_happy_hour_home'             => self::TAIL_HAPPY_HOUR,
        'heron_happy_hour_business_s'       => self::TAIL_HAPPY_HOUR,
        'heron_happy_hour_business_l'       => self::TAIL_HAPPY_HOUR,
        'heron_happy_hour_forall_home'     => self::TAIL_HAPPY_HOUR_FOR_ALL,
        'heron_happy_hour_forall_business' => self::TAIL_HAPPY_HOUR_FOR_ALL,
        'heron_yellow_free_home'            => self::TAIL_BLUE,
        'heron_yellow_free_business'        => self::TAIL_BLUE,
        'heron_yellow_free_student'         => self::TAIL_HAPPY_HOUR_FOR_ALL,
        'heron_yellow_one_home'             => self::TAIL_HAPPY_HOUR_FOR_ALL,
        'heron_yellow_one_business_s'       => self::TAIL_HAPPY_HOUR_FOR_ALL,
        'heron_yellow_plus_business_l'      => self::TAIL_HAPPY_HOUR_FOR_ALL,
        'heron_gas_max_home'                => self::TAIL_GAS,
        'heron_gas_max_share'               => self::TAIL_GAS,
        'heron_gas_blue_more_home'          => self::TAIL_GAS,
        'heron_gas_max_business'            => self::TAIL_GAS,
        'heron_gas_pass'                    => self::TAIL_GAS,
    ];

    /** (516) Κωδικός => το έντυπο που τυπώνει, όταν δεν είναι ο ίδιος κωδικός. */
    private const SHEET = [
        'heron_blue_zone_more_communal' => 'heron_blue_zone_more_business',
    ];

    /**
     * (516) Back office 18/12/2026: διάρκεια 24 μήνες (όχι 12). Ίδια με την
     * «Ελάχιστη Διάρκεια Ισχύος του Ύψους των Χρεώσεων» της σελίδας 1.
     */
    private const TERMS = [
        'heron_blue_simple_more_home'    => 24,
        'heron_blue_smart_more_home'     => 24,
        'heron_blue_zone_more_home'      => 24,
        'heron_blue_smart_more_business' => 24,
        'heron_blue_zone_more_business'  => 24,
        'heron_blue_zone_more_communal'  => 24,
    ];

    /**
     * (516) Σε ποια τιμολόγια του ΔΕΔΔΗΕ φαίνεται κάθε επαγγελματικό πρόγραμμα.
     * Back office 18/12: τα BLUE επαγγελματικά για Γ21 και Γ23 (σε Γ22 δεν
     * υπάρχει σταθερό), το BASIC BUSINESS S για Γ21 και Γ23, το BASIC BUSINESS
     * L για Γ22 και Γ23. Όσα δεν είναι εδώ φαίνονται σε κάθε τιμολόγιο.
     */
    private const TARIFFS = [
        'heron_basic_business_s'         => ['Γ21', 'Γ23'],
        'heron_basic_business_l'         => ['Γ22', 'Γ23'],
        'heron_blue_smart_more_business' => ['Γ21', 'Γ23'],
        'heron_blue_zone_business'       => ['Γ21', 'Γ23'],
        'heron_blue_zone_more_business'  => ['Γ21', 'Γ23'],
        'heron_blue_zone_more_communal'  => ['Γ21'],
    ];

    /** (518) Κλιμακωτό πάγιο των BLUE SMART MORE: [έως kWh/μήνα, €/μήνα έως εκεί, €/μήνα πάνω]. */
    private const SMART_FIXED = [150, 7.95, 15.90];

    /**
     * (518) Ό,τι λέει ο πωλητής στον πελάτη («Τι λέω στον πελάτη»), Back office
     * 18/12/2026. Ο ιδιοκτήτης 21/12: «δεν αλλάξαμε το τι λέω στον πελάτη, το
     * οποίο είναι το ζητούμενο»· το πράσινο πλαίσιο της (516) έφυγε.
     *
     * - `tiers`: χρέωση προμήθειας [έως kWh/μήνα, €/kWh έως εκεί, €/kWh πάνω].
     * - `fixed_steps`: κλιμακωτό πάγιο, όπως το `SMART_FIXED`.
     * - `final`: τελική χρέωση €/kWh (BASIC).
     * - `hourly`: δυναμικό, η τιμή αλλάζει κάθε ώρα και κάθε μήνα.
     * - `smart_meter`: μόνο για ευφυείς μετρητές (σελ. 1 των HAPPY HOUR).
     * - `no_discount`: η τιμή χωρίς έκπτωση συνέπειας (σελ. 1 των BLUE SMART MORE).
     *
     * Στα BLUE ZONE η σελ. 1 γράφει και τα όρια της διπλής εγγραφής (150 kWh
     * ημέρα / 50 kWh νύχτα), και ότι πάνω από το όριο η δεύτερη τιμή ισχύει σε
     * όλη την κατανάλωση του μήνα.
     *
     * Η διάρκεια έρχεται από το `TERMS` (αλλιώς 12 μήνες).
     *
     * @var array<string, array{tiers?: array{int, float, float}, fixed_steps?: array{int, float, float},
     *                          final?: float, hourly?: bool, smart_meter?: bool, no_discount?: float}>
     */
    private const FACTS = [
        'heron_blue_smart_more_home'     => ['fixed_steps' => self::SMART_FIXED, 'no_discount' => 0.299],
        'heron_blue_smart_more_business' => ['fixed_steps' => self::SMART_FIXED, 'no_discount' => 0.299],
        'heron_blue_zone_home'           => ['tiers' => [200, 0.149, 0.199]],
        'heron_blue_zone_more_home'      => ['tiers' => [200, 0.139, 0.189]],
        'heron_blue_zone_business'       => ['tiers' => [200, 0.159, 0.219]],
        'heron_blue_zone_more_business'  => ['tiers' => [200, 0.149, 0.209]],
        'heron_blue_zone_more_communal'  => ['tiers' => [200, 0.149, 0.209]],
        'heron_basic_home'               => ['final' => 0.29883],
        'heron_basic_business_s'         => ['final' => 0.31828],
        'heron_basic_business_l'         => ['final' => 0.31928],
        'heron_happy_hour_home'          => ['hourly' => true, 'smart_meter' => true],
        'heron_happy_hour_business_s'    => ['hourly' => true, 'smart_meter' => true],
        'heron_happy_hour_business_l'    => ['hourly' => true, 'smart_meter' => true],
    ];

    private function __construct()
    {
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_keys(self::PLANS);
    }

    public static function exists(string $code): bool
    {
        return isset(self::PLANS[$code]);
    }

    /**
     * @return array<string, array{
     *   label: string, energyType: string, category: string, priceType: string,
     *   fixedCharge: float|null, priceKwh: float|null
     * }>
     */
    public static function all(): array
    {
        return self::PLANS;
    }

    /**
     * Το έντυπο του προγράμματος, ή '' για πρόγραμμα εκτός καταλόγου.
     *
     * Το πρόγραμμα αποφασίζει, όχι ο τύπος πελάτη (κανόνας (283)): ένα
     * BUSINESS πρόγραμμα σε πελάτη περασμένο ως ιδιώτης τυπώνει πάλι το δικό του.
     */
    public static function templateKey(string $code): string
    {
        if (! self::exists($code)) {
            return '';
        }

        return self::SHEET[$code] ?? $code;
    }

    /** (516) Η διάρκεια του προγράμματος σε μήνες, ή null όταν ο κατάλογος δεν τη γράφει. */
    public static function termMonths(string $code): ?int
    {
        return self::TERMS[$code] ?? null;
    }

    /** @return array<string, int> */
    public static function terms(): array
    {
        return self::TERMS;
    }

    /** @return array<string, list<string>> */
    public static function tariffs(): array
    {
        return self::TARIFFS;
    }

    /**
     * (518) Τα στοιχεία του «Τι λέω στον πελάτη» για ένα πρόγραμμα, με τη διάρκεια.
     *
     * @return array{term: int|null, tiers?: array{int, float, float}, fixed_steps?: array{int, float, float},
     *               final?: float, hourly?: bool, smart_meter?: bool, no_discount?: float}
     */
    public static function facts(string $code): array
    {
        return ['term' => self::termMonths($code)] + (self::FACTS[$code] ?? []);
    }

    /** Οι Γενικοί Όροι που ακολουθούν το έντυπο. */
    public static function tail(string $code): string
    {
        return self::TAILS[$code] ?? '';
    }
}
