<?php

/**
 * (484) «Πάνω στο έντυπο»: τι σημαίνει κάθε τετραγωνάκι του χαρτιού.
 *
 * Ο καθρέφτης του ECRM_FormFill::values() για τα κουτιά (`"check": true`):
 * εκεί «η απάντηση X → τυπώνει X στο κουτί Y», εδώ «πάτημα στο κουτί Y →
 * απάντηση X». Η οθόνη γράφει στο ΙΔΙΟ πεδίο της φόρμας, οπότε ό,τι τσεκάρει ο
 * συνεργάτης πάνω στο έντυπο τυπώνεται εκεί που το είδε.
 *
 * Μορφές:
 *   ['input' => όνομα, 'value' => τιμή]        λίστα/κρυφό πεδίο της φόρμας
 *     + 'empty' => true                          τσεκαρισμένο και όταν το πεδίο είναι κενό
 *   ['input' => 'bill_delivery', 'flag' => …]  δύο κουτιά, μία λίστα (email/post/both)
 *   ['chip' => πεδίο, 'value' => τιμή]          κουμπιά της φόρμας (τύπος πελάτη κ.λπ.)
 *   ['chip' => πεδίο, 'values' => [...]]       τσεκαρισμένο για οποιαδήποτε· πάτημα → η πρώτη
 *   ['program' => κωδικός]                      το πρόγραμμα της αίτησης
 *   ['addr' => 'billing', 'same' => bool]       «ίδια / διαφορετική διεύθυνση αποστολής»
 *   ['fixed' => true]                           το CRM το τσεκάρει πάντα· δεν αλλάζει
 *
 * Laravel-ready: καθαρή PHP, σταθερός πίνακας.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Forms;

final class PaperChoices
{
    /** @var array<string, array<string, mixed>> */
    private const CHOICES = [
        // Τύπος πελάτη και κατηγορία.
        'typos_pelati_idiotis'            => ['chip' => 'customer_type', 'value' => 'individual'],
        'typos_pelati_atomiki'            => ['chip' => 'customer_type', 'value' => 'sole_prop'],
        'typos_pelati_etaireia'           => ['chip' => 'customer_type', 'value' => 'company'],
        'katigoria_paroxis_oikiaki'       => ['chip' => 'customer_type', 'value' => 'individual'],
        'katigoria_paroxis_epaggelmatiki' => [
            'chip'   => 'customer_type',
            'values' => ['company', 'sole_prop'],
        ],
        'fa_aftonomo'                     => ['chip' => 'category', 'value' => 'home', 'unless' => 'communal'],
        'fa_koinoxristo'                  => ['chip' => 'category', 'value' => 'communal'],

        // Ενεργοποίηση.
        'energopoiisi_allagi_paroxou'      => ['chip' => 'activation_type', 'value' => 'change_provider'],
        'energopoiisi_nea_syndesi'         => ['chip' => 'activation_type', 'value' => 'new_connection'],
        'energopoiisi_epanasyndesi'        => ['chip' => 'activation_type', 'value' => 'reconnection'],
        'energopoiisi_ananeosi'            => ['chip' => 'activation_type', 'value' => 'renewal'],
        'energopoiisi_foritotita'          => ['chip' => 'activation_type', 'value' => 'portability'],
        // (499) ΗΡΩΝ αέριο: «ΔΙΑΔΟΧΗ/ΜΕΤΑΒΙΒΑΣΗ».
        'energopoiisi_diadoxi'             => ['chip' => 'activation_type', 'value' => 'succession'],
        'energopoiisi_apaiteitai'          => [
            'chip'   => 'activation_type',
            'values' => ['new_connection', 'reconnection'],
        ],

        // Ιδιότητα, πληρωμή, αποστολή λογαριασμού.
        'idiotita_idioktitis'          => ['input' => 'capacity_role', 'value' => 'owner'],
        'idiotita_misthotis'           => ['input' => 'capacity_role', 'value' => 'tenant'],
        'pliromi_pagia_entoli'         => ['input' => 'payment_method', 'value' => 'standing_order'],
        'fa_eggiisi_1os_logariasmos'   => ['input' => 'payment_method', 'value' => 'manual'],
        'apostoli_logariasmou_email'   => ['input' => 'bill_delivery', 'flag' => 'email'],
        'apostoli_logariasmou_entypo'  => ['input' => 'bill_delivery', 'flag' => 'post'],
        'fa_logariasmos_email'         => ['input' => 'bill_delivery', 'value' => 'email'],
        // (499) ΗΡΩΝ: «μόνο έντυπα» και «και τα δύο» είναι χωριστά κουτιά.
        'heron_logariasmos_mono_entypo' => ['input' => 'bill_delivery', 'value' => 'post'],
        'heron_logariasmos_kai_entypo'  => ['input' => 'bill_delivery', 'value' => 'both'],
        'idia_diefthynsi_apostolis'        => ['addr' => 'billing', 'same' => true],
        'diaforetiki_diefthynsi_apostolis' => ['addr' => 'billing', 'same' => false],

        // Μετρητής και παροχή.
        'metrisi_imerisia'           => ['input' => 'meter_reading_type', 'value' => 'day'],
        'metrisi_imerisia_nyxterini' => ['input' => 'meter_reading_type', 'value' => 'day_night'],
        'metrisi_tilemetroumeni'     => ['input' => 'meter_reading_type', 'value' => 'telemetry'],
        'fasi_monofasiki'            => ['input' => 'supply_phases', 'value' => 'single'],
        'fasi_trifasiki'             => ['input' => 'supply_phases', 'value' => 'three'],

        // Διάρκεια.
        'diarkeia_aoristou'  => ['input' => 'term_months', 'value' => '0', 'empty' => true],
        'diarkeia_6_mines'   => ['input' => 'term_months', 'value' => '6'],
        'diarkeia_12_mines'  => ['input' => 'term_months', 'value' => '12'],
        'diarkeia_18_mines'  => ['input' => 'term_months', 'value' => '18'],
        'diarkeia_24_mines'  => ['input' => 'term_months', 'value' => '24'],
        'diarkeia_36_mines'  => ['input' => 'term_months', 'value' => '36'],

        // Συναινέσεις και ενημερώσεις.
        'synainesi_omilou_nai'      => ['input' => 'group_data_consent', 'value' => 'yes'],
        'synainesi_omilou_oxi'      => ['input' => 'group_data_consent', 'value' => 'no'],
        'synainesi_erevnas_nai'     => ['input' => 'survey_consent', 'value' => 'yes'],
        'synainesi_erevnas_oxi'     => ['input' => 'survey_consent', 'value' => 'no'],
        'synainesi_synergaton'      => ['input' => 'partner_consent', 'value' => 'yes'],
        'enimerosi_oron_taxydromika' => ['input' => 'terms_notice', 'value' => 'post'],
        'enimerosi_oron_email'       => ['input' => 'terms_notice', 'value' => 'email'],
        'enimerosi_oron_logariasmos' => ['input' => 'terms_notice', 'value' => 'with_bill'],
        'enimerosi_oron_systimeni'   => ['input' => 'terms_notice', 'value' => 'registered'],
        'enimerosi_oron_tilefonika'  => ['input' => 'terms_notice', 'value' => 'phone'],
        'enimerosi_oron_eidopoiisi'  => ['input' => 'terms_notice', 'value' => 'bill_note'],

        // Orizon κινητή.
        'mitroo_11_nai'            => ['input' => 'no_marketing_calls', 'value' => 'yes'],
        'mitroo_11_oxi'            => ['input' => 'no_marketing_calls', 'value' => 'no'],
        'synainesi_prowthisis_nai' => ['input' => 'orizon_marketing_consent', 'value' => 'yes'],
        'synainesi_prowthisis_oxi' => ['input' => 'orizon_marketing_consent', 'value' => 'no'],
        'synainesi_volton_nai'     => ['input' => 'volton_marketing_consent', 'value' => 'yes'],
        'synainesi_volton_oxi'     => ['input' => 'volton_marketing_consent', 'value' => 'no'],
        'synainesi_meta_lysi_nai'  => ['input' => 'promo_after_termination', 'value' => 'yes'],
        'synainesi_meta_lysi_oxi'  => ['input' => 'promo_after_termination', 'value' => 'no'],
        'gdpr_rights_ack'          => ['input' => 'gdpr_rights_ack', 'value' => 'yes'],
        'mi_katachorisi_katalogous' => ['input' => 'no_directory_listing', 'value' => 'yes'],
        'mobile_cap_nai'           => ['input' => 'mobile_bill_cap_use', 'value' => 'yes'],
        'mobile_cap_oxi'           => ['input' => 'mobile_bill_cap_use', 'value' => 'no'],
        'mobile_cap_0'             => ['input' => 'mobile_bill_cap', 'value' => '0'],
        'mobile_cap_10'            => ['input' => 'mobile_bill_cap', 'value' => '10'],
        'mobile_cap_25'            => ['input' => 'mobile_bill_cap', 'value' => '25'],
        'mobile_cap_50'            => ['input' => 'mobile_bill_cap', 'value' => '50'],
        'mobile_cap_100'           => ['input' => 'mobile_bill_cap', 'value' => '100'],
        'mobile_cap_150'           => ['input' => 'mobile_bill_cap', 'value' => '150'],
        'mobile_cap_200'           => ['input' => 'mobile_bill_cap', 'value' => '200'],
        'mobile_cap_250'           => ['input' => 'mobile_bill_cap', 'value' => '250'],
        'mobile_cap_300'           => ['input' => 'mobile_bill_cap', 'value' => '300'],
        'mobile_cap_350'           => ['input' => 'mobile_bill_cap', 'value' => '350'],
        'mobile_cap_400'           => ['input' => 'mobile_bill_cap', 'value' => '400'],
        'mobile_cap_450'           => ['input' => 'mobile_bill_cap', 'value' => '450'],
        'mobile_cap_500'           => ['input' => 'mobile_bill_cap', 'value' => '500'],
        'mobile_cap_1000'          => ['input' => 'mobile_bill_cap', 'value' => '1000'],
        'mobile_cap_2000'          => ['input' => 'mobile_bill_cap', 'value' => '2000'],
        'programma_5gb'            => ['program' => MobilePlans::P_5GB],
        'programma_10gb_5gb'       => ['program' => MobilePlans::P_10GB_5GB],
        'programma_40gb'           => ['program' => MobilePlans::P_40GB],
        'programma_unlimited'      => ['program' => MobilePlans::P_UNLIMITED],
        'xristis_kyrios'               => ['input' => 'combo_user_role', 'value' => 'main'],
        'xristis_defterevon'           => ['input' => 'combo_user_role', 'value' => 'secondary'],
        'xristis_kyrios_energeias'     => ['input' => 'combo_user_role', 'value' => 'secondary'],
        'xristis_defterevon_energeias' => ['input' => 'combo_user_role', 'value' => 'main'],

        // ΔΕΗ Fiber.
        'fiber_cap_80'            => ['input' => 'fiber_cap', 'value' => '80'],
        'fiber_cap_120'           => ['input' => 'fiber_cap', 'value' => '120'],
        'fiber_cap_150'           => ['input' => 'fiber_cap', 'value' => '150'],
        'fiber_cap_none'          => ['input' => 'fiber_cap', 'value' => 'none'],
        'fiber_analysi_synoptiki' => ['input' => 'fiber_call_detail', 'value' => 'no', 'empty' => true],
        'fiber_analysi_pliris'    => ['input' => 'fiber_call_detail', 'value' => 'yes'],
        'fiber_own_router'        => ['input' => 'fiber_own_router', 'value' => 'yes'],
        'fiber_port'              => ['input' => 'fiber_port', 'value' => 'yes'],
        'fiber_owner_nai'         => ['input' => 'fiber_port_owner', 'value' => 'yes'],
        'fiber_owner_oxi'         => ['input' => 'fiber_port_owner', 'value' => 'no'],
        'fiber_group'             => ['input' => 'fiber_group_consent', 'value' => 'yes'],
        'fiber_art11_nai'         => ['input' => 'fiber_art11', 'value' => 'yes'],
        'fiber_art11_oxi'         => ['input' => 'fiber_art11', 'value' => 'no'],
        'fiber_no_directory'      => ['input' => 'fiber_directories', 'value' => 'no'],

        // Τα τσεκάρει πάντα το CRM.
        'ypovoli_ilektronika' => ['fixed' => true],
        'fa_emporiko'         => ['fixed' => true],
        'fa_oros_panta'       => ['fixed' => true],
        'protergia_oros_th'   => ['fixed' => true],
        'fiber_ypanaxorisi'   => ['fixed' => true],
    ];

    /**
     * Το φύλλο COMBO της Orizon: σε αίτηση κινητής, το πρόγραμμα και ο ρόλος
     * είναι της ίδιας της αίτησης (`combo_user_role`)· όταν συνοδεύει αίτηση
     * ρεύματος Volton, έχουν δικές τους λίστες (`combo_mobile_plan`,
     * `combo_mobile_user_role`). Ίδιος κανόνας με το ECRM_FormFill::values().
     */
    private const COMBO_SHEET = 'orizon_combo';

    private function __construct()
    {
    }

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return self::CHOICES;
    }

    /**
     * Τα κουτιά ενός φύλλου: μόνο όσα έχει πράγματι ο χάρτης του.
     *
     * @param array<string, mixed> $fields Τα `fields` του χάρτη.
     * @param string               $energy Το είδος της αίτησης (power, gas, mobile…).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function forSheet(string $key, array $fields, string $energy = 'power'): array
    {
        $attached = $key === self::COMBO_SHEET && $energy !== 'mobile';

        $out = [];

        foreach (array_keys($fields) as $fillKey) {
            if (! isset(self::CHOICES[$fillKey])) {
                continue;
            }

            $spec = self::CHOICES[$fillKey];

            if ($attached && isset($spec['program'])) {
                $spec = ['input' => 'combo_mobile_plan', 'value' => $spec['program']];
            }

            if ($attached && ($spec['input'] ?? '') === 'combo_user_role') {
                $spec['input'] = 'combo_mobile_user_role';
            }

            $out[$fillKey] = $spec;
        }

        return $out;
    }
}
