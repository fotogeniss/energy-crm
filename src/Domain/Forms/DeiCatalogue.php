<?php

/**
 * (380) Τα προγράμματα ρεύματος της ΔΕΗ και τα έντυπα που τυπώνει το καθένα.
 *
 * Πηγή: τα επίσημα PDF του dei.gr, όπως τα κατέβασε ο ιδιοκτήτης στις
 * 13/11/2026 (`deploy\dei`, `dei-download.ps1`). Το dei.gr δεν διαβάζεται
 * αυτόματα από εδώ· κάθε νέα έκδοση έρχεται με τον ίδιο τρόπο.
 *
 * ## Τι τυπώνεται
 *
 * 1. Η «Αίτηση Προσφοράς Προμήθειας» (μία σελίδα, έκδοση 01.04.2026). Η ΔΕΗ
 *    έχει τέσσερις: μικρού πελάτη, μεγάλου πελάτη, και οι δύο ξανά για προϊόν
 *    δυναμικής τιμολόγησης. Διαλέγει η ισχύς παροχής και το πρόγραμμα.
 * 2. Οι Ειδικοί Όροι του προγράμματος, με τον τιμοκατάλογό του. Υπογραφή
 *    μόνο όπου τη ζητά η ίδια η ΔΕΗ («ΠΕΛΑΤΗΣ (ΥΠΟΓΡΑΦΗ)»).
 * 3. Οι Γενικοί Όροι Σύμβασης (μικρού ή μεγάλου πελάτη), χωρίς συμπλήρωση.
 * 4. Στα δυναμικά, η Προσυμβατική Ενημέρωση -- την αναφέρει η ίδια η αίτηση.
 *
 * (424) Αυτά ισχύουν πλέον μόνο για τα αποσυρμένα προγράμματα. Όσα πουλάμε
 * τυπώνουν ακριβώς το πακέτο που έστειλε ο ιδιοκτήτης 19/11: «Αίτηση/Σύμβαση
 * Προμήθειας» (μικρού ή μεγάλου πελάτη, με τους «Όρους Τιμολόγησης» στη 2η
 * σελίδα), Green Pass στα οικιακά, και οι Ειδικοί Όροι του προγράμματος
 * (ίδιοι στο pixel με αυτούς που υπήρχαν ήδη). Δες `paperwork()`.
 *
 * ## Εκδόσεις
 *
 * Η ΔΕΗ βγάζει νέα έκδοση σχεδόν κάθε μήνα («myHome Enter 11.26», «12.26»).
 * Ο κωδικός του προγράμματος μένει ο ίδιος· αλλάζουν οι σελίδες των
 * Ειδικών Όρων, το `tariff` (τυπώνεται στο «Τιμολόγιο:» της αίτησης) και η
 * τιμή. Οι παλιές αιτήσεις κρατούν το πρόγραμμα, όχι την έκδοση.
 *
 * Καθαρή κλάση, χωρίς WordPress.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Forms;

final class DeiCatalogue
{
    /** Το slug του παρόχου στον πίνακα providers. */
    public const SLUG = 'dei';

    /** Ημερομηνία των εντύπων από τα οποία πάρθηκαν τιμές και σελίδες. */
    public const AS_OF = '2026-11-13';

    /**
     * Από αυτή την ισχύ παροχής ΚΑΙ πάνω τυπώνεται η αίτηση «Μεγάλου Πελάτη».
     *
     * (408) Ο ιδιοκτήτης, 17/11: «μεγαλύτερο ή ίσο με 35 μεγάλος, τα άλλα
     * μικρά». Ως τώρα: πάνω από 25.
     */
    public const LARGE_KVA = 35.0;

    public const APP_SMALL = 'dei_aitisi_mikrou';

    public const APP_LARGE = 'dei_aitisi_megalou';

    public const APP_DYN_SMALL = 'dei_aitisi_dyn_mikrou';

    public const APP_DYN_LARGE = 'dei_aitisi_dyn_megalou';

    public const TERMS_SMALL = 'dei_gos_mikrou';

    public const TERMS_LARGE = 'dei_gos_megalou';

    public const TERMS_DYN_LARGE = 'dei_gos_dyn_megalou';

    /**
     * (424) Η «Αίτηση/Σύμβαση Προμήθειας» με τους «Όρους Τιμολόγησης» στη
     * δεύτερη σελίδα: το έντυπο που έστειλε ο ιδιοκτήτης 19/11 («αυτές
     * θέλουμε»), αντί για την «Αίτηση Προσφοράς» του dei.gr και τους Γενικούς
     * Όρους. Μία για μικρό πελάτη (έως 25 kVA στον τίτλο της) και μία για
     * μεγάλο, όπως και η παλιά.
     */
    public const CONTRACT_SMALL = 'dei_symvasi_mikrou';

    public const CONTRACT_LARGE = 'dei_symvasi_megalou';

    /**
     * (473) Οι «Αίτηση/Σύμβαση» μικρού (8-25 kVA) και μεγάλου (35+) πελάτη
     * που έστειλε ο ιδιοκτήτης 09/12/2026: ίδιο κείμενο και ίδιοι Όροι
     * Τιμολόγησης, χωρίς την ένδειξη «FHI 2160002387» κάτω από την υπογραφή
     * της ΔΕΗ· η πρώτη σελίδα του μικρού 3,4 mm πιο κάτω. Ό,τι υπογράφηκε πριν
     * από το `CONTRACTS_V2_FROM` ξανατυπώνεται στο φύλλο που υπέγραψε (K1).
     */
    public const CONTRACT_SMALL_V1 = 'dei_symvasi_mikrou_v1';

    public const CONTRACT_LARGE_V1 = 'dei_symvasi_megalou_v1';

    public const CONTRACTS_V2_FROM = '2026-12-10 00:00:00';

    /**
     * (424) Οι Ειδικοί Όροι της υπηρεσίας Green Pass, στα οικιακά του πακέτου.
     *
     * (493) Η έκδοση 2025_09_30-V2 που έστειλε ο ιδιοκτήτης 15/12/2026: μία
     * σελίδα, με θέση μόνο για την υπογραφή του πελάτη (χωρίς αριθμό ή
     * διεύθυνση παροχής, ΑΦΜ)· το ονοματεπώνυμο τυπώνεται κάτω από την
     * υπογραφή, όπως στην αίτηση αερίου. Νέο κλειδί, ώστε τα αρχεία του παλιού να μείνουν όπως είναι: ό,τι
     * υπογράφηκε πριν από το `GREEN_PASS_V2_FROM` ξανατυπώνεται στο παλιό (K1).
     */
    public const GREEN_PASS = 'dei_greenpass_v2';

    public const GREEN_PASS_V1 = 'dei_greenpass';

    public const GREEN_PASS_V2_FROM = '2026-12-15 00:00:00';

    /**
     * (523) Green Pass Pro, στα επαγγελματικά ρεύματος (Back office 21/12/2026,
     * ιδιοκτήτης 22/12: «όλα»). Δύο σελίδες, υπογραφή στη δεύτερη. Ό,τι
     * υπογράφηκε πριν δεν το είχε στο πακέτο και ξανατυπώνεται χωρίς (K1).
     */
    public const GREEN_PASS_PRO = 'dei_greenpass_pro';

    public const GREEN_PASS_PRO_FROM = '2026-12-22 00:00:00';

    /**
     * (523) Προγράμματα που προσφέρονται και σε δεύτερη κατηγορία: το Γ21
     * είναι και το τιμολόγιο των κοινόχρηστων χώρων (Γεωργία, 22/12/2026).
     */
    private const ALSO_IN = ['dei_g21' => ['communal']];

    /**
     * (424) Ό,τι υπογράφηκε πριν από αυτή τη μέρα, υπογράφηκε πάνω στην
     * «Αίτηση Προσφοράς». Ξανατυπώνεται σε εκείνη, με την υπογραφή του: η
     * υπογραφή του πελάτη δεν μπαίνει ποτέ σε έντυπο που δεν υπέγραψε (K1).
     * Στο live, 19/11, υπήρχε μία μόνο υπογεγραμμένη αίτηση ΔΕΗ (02/09).
     */
    public const PACKAGES_FROM = '2026-11-19 00:00:00';

    /**
     * (466) Οι Ειδικοί Όροι myHome 4All 07.25 που έστειλε ο ιδιοκτήτης
     * 01/12/2026: ίδιο κείμενο και έκδοση (2024_06_01-ΠΕ-V8), με θέση
     * υπογραφής «Πελάτης/Εξουσιοδοτούμενος» στην 3η σελίδα. Ό,τι υπογράφηκε
     * πριν από το `FOUR_ALL_SIGNED_FROM` υπογράφηκε χωρίς αυτή τη θέση και
     * ξανατυπώνεται στο παλιό φύλλο, χωρίς υπογραφή (K1).
     */
    public const TERMS_4ALL_V1 = 'dei_eo_myhome_4all_v1';

    public const FOUR_ALL_SIGNED_FROM = '2026-12-02 00:00:00';

    /**
     * (502) Γ1/Γ1Ν ξαναμπαίνει στα προγράμματα που πουλάμε (Back office
     * 16/12/2026, με τα πακέτα Γ1/Γ1Ν, Γ22 και Γ23). Ό,τι Γ1 υπογράφηκε πριν,
     * υπογράφηκε ενώ ήταν αποσυρμένο: στην παλιά αίτηση με τους παλιούς Όρους
     * (`dei_eo_g1_v1`), και εκεί ξανατυπώνεται (K1).
     */
    public const G1_PACKAGED_FROM = '2026-12-16 00:00:00';

    public const TERMS_G1_V1 = 'dei_eo_g1_v1';

    /** (502) Οικιακά του πακέτου ΧΩΡΙΣ Green Pass (ιδιοκτήτης 15/12: «εκτός από το Γ1»). */
    private const NO_GREEN_PASS = ['dei_g1'];

    public const PRECONTRACT_HOME = 'dei_prosymv_oikiakou';

    public const PRECONTRACT_BUSINESS = 'dei_prosymv_epaggelmatikou';

    /**
     * (405) Η αίτηση φυσικού αερίου: μία σελίδα, ίδια για το myHome και το
     * myBuilding GasControl (έντυπα που έστειλε ο ιδιοκτήτης 16/11). Οι
     * Ειδικοί Όροι με τον τιμοκατάλογο είναι η δεύτερη σελίδα του καθενός.
     */
    public const APP_GAS = 'dei_fa_aitisi';

    /**
     * (492) Η νέα «Αίτηση/Σύμβαση Προμήθειας Φυσικού Αερίου» που έστειλε η
     * ΔΕΗ 15/12/2026: ίδιο κείμενο και ίδιες θέσεις, χωρίς την ένδειξη
     * «FHI 2160002387» κάτω από την υπογραφή της ΔΕΗ (όπως οι συμβάσεις
     * ρεύματος του 473). Ό,τι υπογράφηκε πριν από το `GAS_V2_FROM`
     * ξανατυπώνεται στο φύλλο που υπέγραψε (K1).
     */
    public const APP_GAS_V1 = 'dei_fa_aitisi_v1';

    public const GAS_V2_FROM = '2026-12-15 00:00:00';

    /** (405) Ημερομηνία των εντύπων που έστειλε ο ιδιοκτήτης (Γ21, αέριο). */
    public const AS_OF_NOVEMBER = '2026-11-16';

    /**
     * (405) Ό,τι δεν πουλάμε πια. Ο ιδιοκτήτης (16/11) έστειλε τα έντυπα των
     * προγραμμάτων που δουλεύει («βγάλε τα άλλα»): myHome Enter, EnterTwo,
     * Maxima, 4All, myBusiness Enter, Γ21, myHome και myBuilding GasControl.
     * Τα υπόλοιπα μένουν στον κατάλογο για τις παλιές αιτήσεις (τυπώνουν τα
     * έντυπά τους), αλλά δεν προσφέρονται σε νέα· η 0063 τα απενεργοποιεί.
     */
    private const RETIRED = [
        'dei_myhome_online',
        'dei_myhome_plan',
        'dei_myhome_4all_onerate',
        'dei_myhome_4students',
        'dei_myhome_dynamic',
        'dei_mybusiness_4all',
        'dei_mybusiness_dynamic',
    ];

    /** (405) Εγγύηση φυσικού αερίου ολογράφως, όπως στους Ειδικούς Όρους. */
    private const GAS_GUARANTEE = [
        // «Ο πελάτης δεν υποχρεούται στην καταβολή εγγύησης» (Προωθητική
        // Ενέργεια, Ειδικοί Όροι myHome GasControl 11.26).
        'dei_myhome_gascontrol'     => 'Μηδέν ευρώ (0,00 €) - προωθητική ενέργεια',
        'dei_mybuilding_gascontrol' => 'Τριακόσια ευρώ (300,00 €)',
        // (501) GasBenefit, Ειδικοί Όροι που έστειλε το Back office 16/12/2026.
        // myHome: «Προωθητική Ενέργεια — Μηδενική Εγγύηση» (κατά παρέκκλιση
        // των 100 € του Όρου 2). myBuilding / myBusiness: 300 € στον 1ο λογαριασμό.
        'dei_myhome_gasbenefit'     => 'Μηδέν ευρώ (0,00 €) - προωθητική ενέργεια',
        'dei_mybuilding_gasbenefit' => 'Τριακόσια ευρώ (300,00 €)',
        'dei_mybusiness_gasbenefit' => 'Τριακόσια ευρώ (300,00 €)',
    ];

    /**
     * Κωδικός => πρόγραμμα.
     *
     * `tariff`: όπως γράφεται στο «Τιμολόγιο:» της αίτησης, με την έκδοση
     * όπου την έχει το έντυπο. `note`: προϋπόθεση της ΔΕΗ, φαίνεται κάτω από
     * το πρόγραμμα στη «Νέα αίτηση».
     *
     * @var array<string, array{
     *     label: string, tariff: string, category: string, priceType: string,
     *     sort: int, dynamic: bool, note: string
     * }>
     */
    private const PLANS = [
        'dei_myhome_enter' => [
            'label' => 'ΔΕΗ myHome Enter', 'tariff' => 'ΔΕΗ myHome Enter 11.26', 'category' => 'home',
            'priceType' => 'fixed', 'sort' => 1, 'dynamic' => false,
            'note' => 'Όχι σε πελάτη με ενεργό ενεργειακό συμψηφισμό.',
        ],
        'dei_myhome_entertwo' => [
            'label' => 'ΔΕΗ myHome EnterTwo', 'tariff' => 'ΔΕΗ myHome EnterTwo 11.26', 'category' => 'home',
            'priceType' => 'fixed', 'sort' => 2, 'dynamic' => false,
            'note' => 'Μόνο για παροχή με διζωνικό (νυχτερινό) μετρητή.',
        ],
        'dei_myhome_online' => [
            'label' => 'ΔΕΗ myHome Online', 'tariff' => 'ΔΕΗ myHome Online 11.26', 'category' => 'home',
            'priceType' => 'fixed', 'sort' => 3, 'dynamic' => false,
            'note' => 'Λογαριασμός μόνο ηλεκτρονικά στο myΔΕΗ και πάγια εντολή σε κάρτα.',
        ],
        'dei_myhome_maxima' => [
            'label' => 'ΔΕΗ myHome Maxima', 'tariff' => 'ΔΕΗ myHome Maxima 11.26', 'category' => 'home',
            'priceType' => 'fixed', 'sort' => 4, 'dynamic' => false,
            'note' => 'Όχι σε πελάτη με ενεργό ενεργειακό συμψηφισμό.',
        ],
        'dei_myhome_plan' => [
            'label' => 'ΔΕΗ myHome Plan', 'tariff' => 'ΔΕΗ myHome Plan 06.26', 'category' => 'home',
            'priceType' => 'fixed', 'sort' => 5, 'dynamic' => false,
            'note' => 'Έως 25 kVA, όχι με τηλεμετρούμενο μετρητή ή ενεργειακό συμψηφισμό.',
        ],
        'dei_myhome_4all' => [
            'label' => 'ΔΕΗ myHome 4All', 'tariff' => 'ΔΕΗ myHome 4All', 'category' => 'home',
            'priceType' => 'variable', 'sort' => 6, 'dynamic' => false, 'note' => '',
        ],
        'dei_myhome_4all_onerate' => [
            'label' => 'ΔΕΗ myHome 4All OneRate', 'tariff' => 'ΔΕΗ myHome 4All OneRate', 'category' => 'home',
            'priceType' => 'variable', 'sort' => 7, 'dynamic' => false, 'note' => '',
        ],
        'dei_myhome_4students' => [
            'label' => 'ΔΕΗ myHome 4Students', 'tariff' => 'ΔΕΗ myHome4Students 11.26', 'category' => 'home',
            'priceType' => 'variable', 'sort' => 8, 'dynamic' => false,
            'note' => 'Μόνο για φοιτητές, με ενεργή ακαδημαϊκή ταυτότητα.',
        ],
        'dei_myhome_dynamic' => [
            'label' => 'ΔΕΗ myHome Dynamic', 'tariff' => 'ΔΕΗ myHome Dynamic', 'category' => 'home',
            'priceType' => 'dynamic', 'sort' => 9, 'dynamic' => true,
            'note' => 'Μόνο με τηλεμετρούμενο μετρητή.',
        ],
        'dei_g1' => [
            'label' => 'ΔΕΗ Γ1 / Γ1Ν Οικιακό', 'tariff' => 'Γ1 / Γ1Ν Οικιακό', 'category' => 'home',
            'priceType' => 'special', 'sort' => 10, 'dynamic' => false, 'note' => '',
        ],
        'dei_mybusiness_enter' => [
            'label' => 'ΔΕΗ myBusiness Enter', 'tariff' => 'ΔΕΗ myBusiness Enter 11.26', 'category' => 'business',
            'priceType' => 'fixed', 'sort' => 20, 'dynamic' => false,
            'note' => 'Για εγκατεστημένη ισχύ έως 35 kVA.',
        ],
        'dei_mybusiness_4all' => [
            'label' => 'ΔΕΗ myBusiness 4All', 'tariff' => 'ΔΕΗ myBusiness 4All', 'category' => 'business',
            'priceType' => 'variable', 'sort' => 21, 'dynamic' => false,
            'note' => 'Για ετήσια κατανάλωση έως 10 MWh.',
        ],
        'dei_mybusiness_dynamic' => [
            'label' => 'ΔΕΗ myBusiness Dynamic', 'tariff' => 'ΔΕΗ myBusiness Dynamic', 'category' => 'business',
            'priceType' => 'dynamic', 'sort' => 22, 'dynamic' => true,
            'note' => 'Μόνο με τηλεμετρούμενο μετρητή.',
        ],
        // (405) Από τα έντυπα του ιδιοκτήτη (16/11). Γ21: «Ειδικό Τιμολόγιο»
        // (πράσινο), επαγγελματίες ΧΤ έως 25 kVA, αορίστου διάρκειας.
        'dei_g21' => [
            'label' => 'ΔΕΗ Γ21 Επαγγελματικό', 'tariff' => 'Γ21 Επαγγελματικό', 'category' => 'business',
            'priceType' => 'special', 'sort' => 23, 'dynamic' => false,
            'note' => 'Επαγγελματίες χαμηλής τάσης, έως 25 kVA.',
        ],
        // (502) Back office 16/12/2026: Γ22 «Κυμαινόμενο» (κτίρια γραφείων,
        // καταστήματα, βιοτεχνίες 25-250 kVA) και Γ23 «Ειδικό» (διζωνικός
        // μετρητής, έως 250 kVA). Πάνω από 35 kVA η αίτηση μεγάλου πελάτη.
        'dei_g22' => [
            'label' => 'ΔΕΗ Γ22 Επαγγελματικό', 'tariff' => 'Γ22 Επαγγελματικό', 'category' => 'business',
            'priceType' => 'variable', 'sort' => 24, 'dynamic' => false,
            'note' => 'Επαγγελματίες χαμηλής τάσης, 25 έως 250 kVA. Χρέωση ισχύος 2,2 €/kW τον μήνα.',
        ],
        'dei_g23' => [
            'label' => 'ΔΕΗ Γ23 Επαγγελματικό', 'tariff' => 'Γ23 Επαγγελματικό', 'category' => 'business',
            'priceType' => 'special', 'sort' => 25, 'dynamic' => false,
            'note' => 'Επαγγελματίες με διζωνικό μετρητή, έως 250 kVA.',
        ],
        // (405) Φυσικό αέριο, «Σταθερό Τιμολόγιο» 18 μηνών.
        'dei_myhome_gascontrol' => [
            'label' => 'ΔΕΗ myHome GasControl', 'tariff' => 'ΔΕΗ myHome GasControl 11.26', 'category' => 'home',
            'priceType' => 'fixed', 'sort' => 30, 'dynamic' => false, 'energy' => 'gas',
            'note' => 'Αυτόνομη θέρμανση, ζεστό νερό, κουζίνα. 18 μήνες, χωρίς εγγύηση (προωθητική).',
        ],
        'dei_mybuilding_gascontrol' => [
            'label' => 'ΔΕΗ myBuilding GasControl', 'tariff' => 'ΔΕΗ myBuilding GasControl 11.26',
            'category' => 'communal', 'priceType' => 'fixed', 'sort' => 31, 'dynamic' => false, 'energy' => 'gas',
            'note' => 'Κεντρική θέρμανση (πολυκατοικία). 18 μήνες, εγγύηση 300 €.',
        ],
        // (501) Φυσικό αέριο, «Κυμαινόμενο Τιμολόγιο» 24 μηνών πάνω στο TTF
        // (Ειδικοί Όροι GasBenefit, Back office 16/12/2026).
        'dei_myhome_gasbenefit' => [
            'label' => 'ΔΕΗ myHome GasBenefit', 'tariff' => 'ΔΕΗ myHome GasBenefit', 'category' => 'home',
            'priceType' => 'variable', 'sort' => 32, 'dynamic' => false, 'energy' => 'gas',
            'note' => 'Αυτόνομη θέρμανση, ζεστό νερό, κουζίνα. Κυμαινόμενο (TTF), 24 μήνες,'
                . ' χωρίς εγγύηση (προωθητική).',
        ],
        'dei_mybuilding_gasbenefit' => [
            'label' => 'ΔΕΗ myBuilding GasBenefit', 'tariff' => 'ΔΕΗ myBuilding GasBenefit',
            'category' => 'communal', 'priceType' => 'variable', 'sort' => 33, 'dynamic' => false, 'energy' => 'gas',
            'note' => 'Κεντρική θέρμανση (πολυκατοικία). Κυμαινόμενο (TTF), 24 μήνες, εγγύηση 300 €.',
        ],
        'dei_mybusiness_gasbenefit' => [
            'label' => 'ΔΕΗ myBusiness GasBenefit', 'tariff' => 'ΔΕΗ myBusiness GasBenefit',
            'category' => 'business', 'priceType' => 'variable', 'sort' => 34, 'dynamic' => false, 'energy' => 'gas',
            'note' => 'Επαγγελματίες. Κυμαινόμενο (TTF), 24 μήνες, εγγύηση 300 €.',
        ],
    ];

    private function __construct()
    {
    }

    /**
     * @return array<string, array{
     *     label: string, tariff: string, category: string, priceType: string,
     *     sort: int, dynamic: bool, note: string, energy?: string
     * }>
     */
    public static function all(): array
    {
        return self::PLANS;
    }

    /**
     * (405) Όσα προσφέρονται σε νέα αίτηση: όλα εκτός από τα αποσυρμένα.
     *
     * @return array<string, array{
     *     label: string, tariff: string, category: string, priceType: string,
     *     sort: int, dynamic: bool, note: string, energy?: string
     * }>
     */
    public static function offered(): array
    {
        return array_diff_key(self::PLANS, array_flip(self::RETIRED));
    }

    public static function isRetired(string $code): bool
    {
        return in_array($code, self::RETIRED, true);
    }

    /** (405) power ή gas. */
    public static function energy(string $code): string
    {
        return self::PLANS[$code]['energy'] ?? 'power';
    }

    public static function isGas(string $code): bool
    {
        return self::energy($code) === 'gas';
    }

    /** (405) Το «ΠΟΣΟ ΕΓΓΥΗΣΗΣ (ολογράφως)» της αίτησης αερίου, ή ''. */
    public static function gasGuarantee(string $code): string
    {
        return self::GAS_GUARANTEE[$code] ?? '';
    }

    public static function exists(string $code): bool
    {
        return isset(self::PLANS[$code]);
    }

    public static function isDynamic(string $code): bool
    {
        return (self::PLANS[$code]['dynamic'] ?? false) === true;
    }

    /**
     * Το «Τιμολόγιο:» της αίτησης. Για Γ1 ο κωδικός τιμολογίου του πελάτη
     * (Γ1 ή Γ1Ν) λέει ποιο από τα δύο. '' για ό,τι δεν είναι του καταλόγου.
     */
    public static function tariff(string $code, bool $night = false): string
    {
        if ($code === 'dei_g1') {
            return $night ? 'Γ1Ν Οικιακό' : 'Γ1 Οικιακό';
        }

        return self::PLANS[$code]['tariff'] ?? '';
    }

    /**
     * Οι προϋποθέσεις της ΔΕΗ, κωδικός => κείμενο, μόνο όπου υπάρχει.
     *
     * @return array<string, string>
     */
    public static function notes(): array
    {
        $out = [];

        foreach (self::PLANS as $code => $plan) {
            if ($plan['note'] !== '') {
                $out[$code] = $plan['note'];
            }
        }

        return $out;
    }

    /** Οι Ειδικοί Όροι του προγράμματος, ή '' για ό,τι δεν είναι του καταλόγου. */
    public static function termsSheet(string $code, string $signedAt = ''): string
    {
        if ($code === 'dei_myhome_4all' && trim($signedAt) !== '' && $signedAt < self::FOUR_ALL_SIGNED_FROM) {
            return self::TERMS_4ALL_V1;
        }

        if ($code === 'dei_g1' && trim($signedAt) !== '' && $signedAt < self::G1_PACKAGED_FROM) {
            return self::TERMS_G1_V1;
        }

        return self::exists($code) ? 'dei_eo_' . substr($code, 4) : '';
    }

    /**
     * Η αίτηση που θέλει η ΔΕΗ για αυτό το πρόγραμμα και αυτή την ισχύ.
     *
     * Χωρίς δηλωμένη ισχύ (0): η αίτηση μικρού πελάτη, που καλύπτει όλα τα
     * οικιακά και τις περισσότερες μικρές επιχειρήσεις.
     */
    public static function application(string $code, float $kva, string $signedAt = ''): string
    {
        if (self::isGas($code)) {
            return self::gasApplication($signedAt);
        }

        $large = $kva >= self::LARGE_KVA;

        if (self::isPackaged($code, $signedAt)) {
            if (trim($signedAt) !== '' && $signedAt < self::CONTRACTS_V2_FROM) {
                return $large ? self::CONTRACT_LARGE_V1 : self::CONTRACT_SMALL_V1;
            }

            return $large ? self::CONTRACT_LARGE : self::CONTRACT_SMALL;
        }

        if (self::isDynamic($code)) {
            return $large ? self::APP_DYN_LARGE : self::APP_DYN_SMALL;
        }

        return $large ? self::APP_LARGE : self::APP_SMALL;
    }

    /** (493) Το Green Pass: το νέο, ή το παλιό για ό,τι υπογράφηκε πάνω του (K1). */
    public static function greenPass(string $signedAt = ''): string
    {
        return trim($signedAt) !== '' && $signedAt < self::GREEN_PASS_V2_FROM ? self::GREEN_PASS_V1 : self::GREEN_PASS;
    }

    /** (523) Επαγγελματικό που τυπώνει Green Pass Pro. */
    private static function hasGreenPassPro(string $code, string $signedAt): bool
    {
        return (self::PLANS[$code]['category'] ?? '') === 'business'
            && (trim($signedAt) === '' || $signedAt >= self::GREEN_PASS_PRO_FROM);
    }

    /**
     * (523) Κωδικός => οι επιπλέον κατηγορίες όπου φαίνεται στη «Νέα αίτηση».
     *
     * @return array<string, list<string>>
     */
    public static function alsoIn(): array
    {
        return self::ALSO_IN;
    }

    /** (492) Η αίτηση αερίου: η νέα, ή η παλιά για ό,τι υπογράφηκε πάνω της (K1). */
    public static function gasApplication(string $signedAt = ''): string
    {
        return trim($signedAt) !== '' && $signedAt < self::GAS_V2_FROM ? self::APP_GAS_V1 : self::APP_GAS;
    }

    /** (492) Είναι αυτό το φύλλο μια από τις αιτήσεις αερίου της ΔΕΗ; */
    public static function isGasApplication(string $key): bool
    {
        return $key === self::APP_GAS || $key === self::APP_GAS_V1;
    }

    /**
     * Όλα τα έντυπα της αίτησης, με τη σειρά που τυπώνονται.
     *
     * @return list<string>
     */
    public static function paperwork(string $code, float $kva, string $signedAt = ''): array
    {
        // (405) Αέριο: η αίτηση και οι Ειδικοί Όροι. Γενικοί Όροι φυσικού
        // αερίου δεν ήρθαν με τα έντυπα, και αυτοί του ρεύματος δεν ισχύουν.
        if (self::isGas($code)) {
            return [self::gasApplication($signedAt), self::termsSheet($code)];
        }

        // (424) Τα προγράμματα που πουλάμε: ακριβώς το πακέτο του ιδιοκτήτη.
        // Αίτηση/Σύμβαση (με Όρους Τιμολόγησης), Green Pass στα οικιακά,
        // (523) Green Pass Pro στα επαγγελματικά, Ειδικοί Όροι. Χωρίς Γενικούς Όρους και Προσυμβατική.
        if (self::isPackaged($code, $signedAt)) {
            $keys = [self::application($code, $kva, $signedAt)];

            if ((self::PLANS[$code]['category'] ?? '') === 'home' && ! in_array($code, self::NO_GREEN_PASS, true)) {
                $keys[] = self::greenPass($signedAt);
            }

            if (self::hasGreenPassPro($code, $signedAt)) {
                $keys[] = self::GREEN_PASS_PRO;
            }

            $keys[] = self::termsSheet($code, $signedAt);

            return $keys;
        }

        $large = $kva >= self::LARGE_KVA;
        $keys  = [self::application($code, $kva, $signedAt)];

        if (self::termsSheet($code, $signedAt) !== '') {
            $keys[] = self::termsSheet($code, $signedAt);
        }

        if (! $large) {
            $keys[] = self::TERMS_SMALL;
        } else {
            $keys[] = self::isDynamic($code) ? self::TERMS_DYN_LARGE : self::TERMS_LARGE;
        }

        if (self::isDynamic($code)) {
            $keys[] = (self::PLANS[$code]['category'] ?? '') === 'business'
                ? self::PRECONTRACT_BUSINESS
                : self::PRECONTRACT_HOME;
        }

        return $keys;
    }

    /**
     * (424) Πρόγραμμα ρεύματος που πουλάμε (όχι αποσυρμένο, όχι αέριο): τυπώνει
     * το πακέτο «Αίτηση/Σύμβαση». Τα αποσυρμένα, και ό,τι υπογράφηκε πριν από
     * το `PACKAGES_FROM`, κρατούν τα έντυπα πάνω στα οποία πουλήθηκαν.
     */
    public static function isPackaged(string $code, string $signedAt = ''): bool
    {
        if (trim($signedAt) !== '' && $signedAt < self::PACKAGES_FROM) {
            return false;
        }

        if ($code === 'dei_g1' && trim($signedAt) !== '' && $signedAt < self::G1_PACKAGED_FROM) {
            return false;
        }

        return self::exists($code) && ! self::isRetired($code) && ! self::isGas($code);
    }

    /**
     * Κάθε έντυπο της ΔΕΗ που πρέπει να υπάρχει στον δίσκο.
     *
     * @return list<string>
     */
    public static function templates(): array
    {
        $keys = [
            self::APP_SMALL, self::APP_LARGE, self::APP_DYN_SMALL, self::APP_DYN_LARGE, self::APP_GAS,
            self::TERMS_SMALL, self::TERMS_LARGE, self::TERMS_DYN_LARGE,
            self::PRECONTRACT_HOME, self::PRECONTRACT_BUSINESS,
            self::CONTRACT_SMALL, self::CONTRACT_LARGE, self::GREEN_PASS, self::TERMS_4ALL_V1,
            self::CONTRACT_SMALL_V1, self::CONTRACT_LARGE_V1, self::APP_GAS_V1, self::GREEN_PASS_V1,
            self::TERMS_G1_V1, self::GREEN_PASS_PRO,
        ];

        foreach (array_keys(self::PLANS) as $code) {
            $keys[] = self::termsSheet($code);
        }

        return $keys;
    }

    /**
     * Ισχύς παροχής από ό,τι πληκτρολόγησε ο συνεργάτης («8», «8 kVA»,
     * «17,3»). 0 όταν δεν διαβάζεται.
     */
    public static function kva(string $typed): float
    {
        if (preg_match('/\d+(?:[.,]\d+)?/', $typed, $m) !== 1) {
            return 0.0;
        }

        return (float) str_replace(',', '.', $m[0]);
    }
}
