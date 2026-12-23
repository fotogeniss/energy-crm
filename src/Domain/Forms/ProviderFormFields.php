<?php

/**
 * Which CRM inputs a given provider application actually needs, and what to
 * call them on screen.
 *
 * Every provider asks for a different subset under its own wording. Showing an
 * agent one generic form and hoping they know which boxes matter for today's
 * provider is how applications come back rejected.
 *
 * Two rules govern the caption:
 *
 *   1. A field never shows its internal key. If nothing better is known, it
 *      falls back to the Greek name in LABELS — a screen that reads
 *      "contact_onomateponymo" is a bug, not a label.
 *   2. Where the provider's own wording is unambiguous it wins, because the
 *      point is that the agent reads on screen what is printed on the paper.
 *      For contact and legal-representative boxes it does not win: the form
 *      says plain "Τηλέφωνο" and that could be anyone's.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Forms;

final class ProviderFormFields
{
    /**
     * Fill keys backed by customer or contract columns. Already on the main
     * form, so never repeated in the provider-specific section.
     *
     * @var list<string>
     */
    private const FROM_COLUMNS = [
        'onomateponymo_pelati', 'eponymo_pelati', 'onoma_pelati', 'patronymo_pelati', 'eponymia_etaireias',
        'afm_pelati', 'afm_etaireias', 'doy_pelati', 'adt_pelati', 'imerominia_gennisis',
        'tilefono_pelati', 'kinito_pelati', 'email_pelati', 'epaggelma_pelati',
        'odos_arithmos_katoikias', 'dieuthynsi_katoikias', 'arithmos_odou_katoikias', 'odos_katoikias',
        'poli_katoikias', 'tk_katoikias', 'nomos_katoikias',
        'dieuthynsi_paroxis', 'odos_arithmos_paroxis', 'odos_paroxis',
        'arithmos_odou_paroxis', 'poli_paroxis', 'tk_paroxis', 'nomos_paroxis',
        'dieuthynsi_apostolis', 'dieuthynsi_apostolis_etiketa', 'odos_arithmos_apostolis', 'odos_apostolis',
        'arithmos_odou_apostolis', 'poli_apostolis', 'tk_apostolis', 'nomos_apostolis',
        'arithmos_paroxis', 'hkasp', 'arithmos_metriti', 'kodikos_timologiou', 'onoma_programmatos',
        'diarkeia_symvasis', 'arithmos_aitisis', 'imerominia_aitisis', 'imerominia_liksis', 'topos_aitisis',
        'topos_imerominia_aitisis', 'eponymia_etaireias_mas', 'onomateponymo_politi', 'kodikos_synergati',
        'typos_pelati_idiotis', 'typos_pelati_atomiki', 'typos_pelati_etaireia', 'katigoria_paroxis_oikiaki',
        'katigoria_paroxis_epaggelmatiki', 'energopoiisi_allagi_paroxou',
        'energopoiisi_diadoxi', 'energopoiisi_epanasyndesi', 'energopoiisi_ananeosi',
        'energopoiisi_nea_syndesi', 'energopoiisi_allagi_programmatos', 'energopoiisi_apaiteitai',
        'diarkeia_aoristou', 'diarkeia_6_mines', 'diarkeia_12_mines',
        'diarkeia_18_mines', 'diarkeia_24_mines', 'diarkeia_36_mines',
        'ypovoli_ilektronika', 'ypovoli_taxydromika',
        // (285) Φ.Α. Protergia Single Value: Αυτόνομο/Κοινόχρηστο από την κατηγορία της σύμβασης.
        'fa_aftonomo', 'fa_koinoxristo',
        // (319) Όρος Θ των οικιακών Protergia: τσεκάρεται πάντα, δεν το ρωτά κανείς.
        'protergia_oros_th',
        // (380) ΔΕΗ: «Τιμολόγιο:» με την έκδοση και «υπό τάση», τα βάζει η μηχανή.
        'onoma_timologiou', 'tasi_paroxis',
        // (321) Φύλλα αερίου Protergia 2026: σταθερά της ίδιας της Protergia --
        // 12 μήνες, «Εμπορικό» στο επαγγελματικό, όροι που τικάρονται πάντα.
        'fa_diarkeia', 'fa_emporiko', 'fa_oros_panta',

        // Κινητή τηλεφωνία -- έλειπαν εντελώς από εδώ (214). Τα τρία έντυπα
        // Orizon (family/combo/mobile) τα τυπώνουν ήδη μέσω του
        // class-ecrm-formfill.php· το φίλτρο απλώς δεν το ήξερε.
        'arithmos_kinitou', 'arithmoi_kinitou_synduastikou', 'arithmos_sim',
        'typos_epidotisis', 'poso_eggiisis', 'tropos_apostolis_logariasmou',
        'combo_arithmos_paroxis', 'combo_onoma_programmatos',
        'energopoiisi_foritotita',
        'programma_5gb', 'programma_10gb_5gb', 'programma_40gb', 'programma_unlimited',
        // (265) Ανώτατο Όριο Λογαριασμού -- πίνακας 15 κουτιών στη σελ.4 του
        // orizon_mobile.json, ένα fill key ανά τιμή, όλα από το ίδιο dropdown
        // 'mobile_bill_cap' (βλ. COLUMN_INPUTS παρακάτω).
        'mobile_cap_0', 'mobile_cap_10', 'mobile_cap_25', 'mobile_cap_50', 'mobile_cap_100',
        'mobile_cap_150', 'mobile_cap_200', 'mobile_cap_250', 'mobile_cap_300', 'mobile_cap_350',
        'mobile_cap_400', 'mobile_cap_450', 'mobile_cap_500', 'mobile_cap_1000', 'mobile_cap_2000',
        // (293) Σελ.3 του ίδιου εντύπου: «ΧΡΗΣΗ ΥΠΗΡΕΣΙΑΣ ΑΝΩΤΑΤΟ ΟΡΙΟ» ΝΑΙ/ΟΧΙ
        // και η γραμμή «ΑΝΩΤΑΤΟ ΟΡΙΟ:».
        'mobile_cap_nai', 'mobile_cap_oxi', 'mobile_anotato_orio',
        // (268) Σελ.5: «Χρήση προσωπικών δεδομένων για προωθητικές
        // ενέργειες». 'mitroo_11_nai/oxi' είναι το ήδη υπάρχον
        // 'no_marketing_calls' -- τυπώνεται τώρα και εδώ, όχι μόνο στα
        // Protergia έντυπα. Οι άλλες τρεις είναι νέες συναινέσεις
        // Orizon/Volton (βλ. COLUMN_INPUTS παρακάτω).
        'mitroo_11_nai', 'mitroo_11_oxi',
        'synainesi_prowthisis_nai', 'synainesi_prowthisis_oxi',
        'synainesi_volton_nai', 'synainesi_volton_oxi',
        'synainesi_meta_lysi_nai', 'synainesi_meta_lysi_oxi',
        // (269) Μονό κουτί στην κορυφή της σελ.6 -- συνέχεια της ίδιας
        // ενότητας του (268), νέο input.
        'gdpr_rights_ack',
        // (269) Το 'mi_katachorisi_katalogous' υπήρχε ήδη στο INPUTS (άλλοι
        // καταναλωτές) αλλά ποτέ σε πρότυπο JSON -- τώρα που το
        // orizon_mobile.json το τυπώνει πρώτη φορά, χρειάζεται δικιά του
        // εγγραφή εδώ, όπως και το 'mitroo_11_*' παραπάνω.
        'mi_katachorisi_katalogous',
        'xristis_kyrios', 'xristis_defterevon',

        // Το δεύτερο μπλοκ ταυτότητας του COMBO (219/220): «ΣΤΟΙΧΕΙΑ ΠΕΛΑΤΗ
        // ΕΝΕΡΓΕΙΑΣ», που μπορεί να είναι άλλο πρόσωπο από τον πελάτη κινητής.
        // Εδώ μέσα σημαίνει «μη ζητηθεί ξανά στο "Πάνω στο έντυπο"» -- η φόρμα
        // τα συλλέγει ήδη στην κάρτα Στοιχεία Κινητής.
        'onomateponymo_energeias', 'adt_energeias', 'afm_energeias', 'doy_energeias',
        'xristis_kyrios_energeias', 'xristis_defterevon_energeias',

        // Το ΑΝΤΙΣΤΡΟΦΟ μπλοκ, Σταδιο 4 (05/09/2026): «ΣΤΟΙΧΕΙΑ ΠΕΛΑΤΗ
        // ΚΙΝΗΤΗΣ» της σελ.1 του orizon_combo, οταν το COMBO ξεκινα απο
        // αιτηση Volton και ο πελατης κινητης ειναι «ο αλλος». Ιδιο νοημα
        // εδω μεσα: η καρτα «6γ» τα συλλεγει ηδη, να μη ζητηθουν ξανα στο
        // «Πανω στο εντυπο».
        //
        // Ξεχωριστα κλειδια απο τα `*_pelati` της ιδιας σελιδας -- ητανε
        // `onomateponymo_pelati` κ.λπ. και μετονομαστηκαν: η values() ειναι
        // ΚΑΘΑΡΗ συναρτηση της γραμμης, υπολογιζεται μια φορα και την
        // καταναλωνουν ΟΛΑ τα προτυπα μαζι, οποτε οταν το volton_he και το
        // orizon_combo τυπωνονται στην ιδια αιτηση, κοινο ονομα με αλλο
        // νοημα θα τυπωνε σιωπηλα λαθος προσωπο.
        'onomateponymo_kinitou', 'adt_kinitou', 'afm_kinitou', 'doy_kinitou',
        // (483) Volton: συναίνεση για προωθητικές επικοινωνίες συνεργατών (ΝΑΙ/ΟΧΙ).
        'synainesi_synergaton',
        // (482) ΔΕΗ Fiber: όλα από πεδία της κύριας φόρμας (κάρτες 6γ-6ε και πελάτης).
        'fiber_tilefono', 'fiber_gen_d', 'fiber_gen_m', 'fiber_gen_y', 'fiber_rep_first', 'fiber_rep_last',
        'fiber_rep_phone', 'fiber_rep_adt', 'fiber_rep_gen_d', 'fiber_rep_gen_m', 'fiber_rep_gen_y',
        'fiber_street', 'fiber_street_no', 'fiber_settlement', 'fiber_floor', 'fiber_apartment',
        'fiber_postal_code', 'fiber_city', 'fiber_region', 'fiber_geo', 'fiber_manager_name',
        'fiber_manager_phone', 'fiber_own_router', 'fiber_port', 'fiber_port_number', 'fiber_port_provider',
        'fiber_owner_first', 'fiber_owner_last', 'fiber_owner_adt', 'fiber_owner_afm',
        'fiber_analysi_synoptiki', 'fiber_analysi_pliris', 'fiber_cap_80', 'fiber_cap_120', 'fiber_cap_150',
        'fiber_cap_none', 'fiber_owner_nai', 'fiber_owner_oxi', 'fiber_group', 'fiber_art11_nai',
        'fiber_art11_oxi', 'fiber_no_directory', 'fiber_ypanaxorisi', 'fiber_imera', 'fiber_minas',
        'fiber_etos',
    ];

    /**
     * Fill key => the CRM inputs that supply it.
     *
     * Several fill keys share one input: a single-choice group on paper is one
     * dropdown on screen. And one fill key can need two inputs: a person's
     * name is a first and a last.
     *
     * @var array<string, list<string>>
     */
    private const INPUTS = [
        'kad'                        => ['kad'],
        'gemi'                       => ['gemi'],
        'nomiki_morfi'               => ['company_type'],
        'antikeimeno_epixeirisis'    => ['activity'],
        'eidiki_katigoria'           => ['eidiki_katigoria'],
        'anotato_orio'               => ['anotato_orio'],
        'arithmos_koinoxristou'      => ['ar_koinoxristou'],
        'isxis_paroxis'              => ['agreed_power'],
        // (319) Protergia: «ΦΑΣΕΙΣ ΠΑΡΟΧΗΣ» -- ένα dropdown, δύο κουτιά.
        'fasi_monofasiki'            => ['supply_phases'],
        'fasi_trifasiki'             => ['supply_phases'],
        // (319) Παρατηρήσεις: ειδική κατηγορία (ΚΟΤ) και Promotion, μία γραμμή το καθένα.
        'paratiriseis'               => ['eidiki_katigoria', 'promotion'],
        'teleftaia_endeixi_metriti'  => ['day_indication'],
        // (513) ΗΡΩΝ: «Αρχική Μέτρηση Νυχτερινή», δίπλα στην ημερήσια.
        'endeixi_nyxterini'          => ['night_indication'],
        'poso_eggiisis'              => ['guarantee'],
        // (424) Η εγγύηση στην «Αίτηση/Σύμβαση» ΔΕΗ: σε αριθμό (μικρός πελάτης)
        // ή ευρώ (μεγάλος). Τα ολογράφως και τα λεπτά βγαίνουν από το ίδιο
        // ποσό, δεν πληκτρολογούνται χωριστά.
        'eggiisi_arithmos'           => ['guarantee'],
        'eggiisi_evro'               => ['guarantee'],
        'ipistamenos_promitheftis'   => ['previous_provider'],
        'idiotita_idioktitis'        => ['capacity_role'],
        'idiotita_misthotis'         => ['capacity_role'],
        'thesi_metriti_esoterikos'   => ['meter_position'],
        'thesi_metriti_exoterikos'   => ['meter_position'],
        'metrisi_imerisia'           => ['meter_reading_type'],
        'metrisi_imerisia_nyxterini' => ['meter_reading_type'],
        'metrisi_tilemetroumeni'     => ['meter_reading_type'],
        'pliromi_pagia_entoli'       => ['payment_method'],
        'tropos_apostolis_logariasmou' => ['bill_delivery'],
        // (286) Τα κουτάκια «Ταχυδρομικώς / Με e-mail» -- ίδιο dropdown.
        'apostoli_logariasmou_email'  => ['bill_delivery'],
        'apostoli_logariasmou_entypo' => ['bill_delivery'],
        'onomateponymo_ekprosopou'   => ['rep_first_name', 'rep_last_name'],
        'onomateponymo_epikoinonias' => ['contact_first_name', 'contact_last_name'],
        'adt_epikoinonias'           => ['contact_adt'],
        'afm_epikoinonias'           => ['contact_afm'],
        'tilefono_epikoinonias'      => ['contact_phone'],
        'kinito_epikoinonias'        => ['contact_mobile'],
        'email_epikoinonias'         => ['contact_email'],

        // Κινητή τηλεφωνία
        'arithmos_kinitou'           => ['mobile_msisdn'],
        // (264) Το 'deuteros_arithmos_kinitou' που ζούσε εδώ έφυγε -- ήταν
        // μόνο του orizon_family.json, που δεν το χρησιμοποιεί πια (βλ.
        // COLUMN_INPUTS παρακάτω). Το πεδίο του orizon_family.json που
        // δείχνει ΚΑΙ τους δύο αριθμούς μαζί στη σελίδα 1:
        'arithmoi_kinitou_synduastikou' => ['mobile_msisdn', 'mobile_msisdn_2'],
        'arithmos_sim'               => ['sim_number'],
        'typos_epidotisis'           => ['subsidy_type'],
        'arxiki_timi_pagiou'         => ['base_price'],
        'timi_prosforas'             => ['offer_price'],
        'pagio_meta_ti_prosfora'     => ['price_after'],

        // Ερωτήσεις προς τον πελάτη — κάθε Ναι/Όχι είναι δύο κουτιά στο
        // έντυπο αλλά μία ερώτηση στην οθόνη.
        'orio_logariasmou_nai'       => ['bill_cap'],
        'orio_logariasmou_oxi'       => ['bill_cap'],
        'mitroo_11_nai'              => ['no_marketing_calls'],
        'mitroo_11_oxi'              => ['no_marketing_calls'],
        'synainesi_omilou_nai'       => ['group_data_consent'],
        'synainesi_omilou_oxi'       => ['group_data_consent'],
        'synainesi_erevnas_nai'      => ['survey_consent'],
        'synainesi_erevnas_oxi'      => ['survey_consent'],
        'enarksi_stin_ypanaxorisi'   => ['waive_withdrawal'],
        // (319) Β1/Β2 της «Αποδοχής όρων» Protergia: έξι κουτιά, μία ερώτηση.
        'enimerosi_oron_taxydromika' => ['terms_notice'],
        'enimerosi_oron_email'       => ['terms_notice'],
        'enimerosi_oron_logariasmos' => ['terms_notice'],
        'enimerosi_oron_systimeni'   => ['terms_notice'],
        'enimerosi_oron_tilefonika'  => ['terms_notice'],
        'enimerosi_oron_eidopoiisi'  => ['terms_notice'],
        'mi_katachorisi_katalogous'  => ['no_directory_listing'],
        // (321) Φύλλα αερίου Protergia 2026.
        'fa_typos_metriti'             => ['gas_meter_type'],
        'fa_arithmos_paroxis_revmatos' => ['gas_power_supply_number'],
        'fa_paratiriseis'              => ['promotion'],
        'fa_eggiisi_1os_logariasmos'   => ['payment_method'],
        'fa_logariasmos_email'         => ['bill_delivery'],
        'adt_ekprosopou'               => ['rep_id'],
        'nomimos_ekprosopos_ypografi'  => ['rep_first_name', 'rep_last_name'],
    ];

    /**
     * Fill keys backed by a column, mapped to the inputs of the MAIN form.
     *
     * FROM_COLUMNS answers «is this already on the main form?» so the ★ section
     * does not repeat it. That was the only question anyone asked, so the
     * answer stayed a flat list. But the list is only half the knowledge: it
     * knows the key is on the main form and not WHERE. That is why the main
     * form still shows all 63 of its inputs for a template that prints seven.
     *
     * This map is the other half, and it is what lets the form ask only what
     * will be printed. It duplicates on purpose what class-ecrm-formfill.php
     * does in the opposite direction — that file goes contract → paper, this
     * one goes paper → screen — and the two are kept honest by
     * ProviderFormFieldsColumnsTest, which fails if a FROM_COLUMNS key has no
     * entry here.
     *
     * Keys that no input can supply are mapped to an empty list rather than
     * left out: «the paper prints it, nobody types it» is a real answer, and
     * omitting them would make a missing entry indistinguishable from a
     * forgotten one.
     *
     * @var array<string, list<string>>
     */
    private const COLUMN_INPUTS = [
        // Πελάτης
        'onomateponymo_pelati'    => ['first_name', 'last_name'],
        'eponymo_pelati'          => ['last_name'],
        'onoma_pelati'            => ['first_name'],
        'patronymo_pelati'        => ['father_name'],
        'eponymia_etaireias'      => ['company_name'],
        'afm_pelati'              => ['afm'],
        'afm_etaireias'           => ['afm'],
        'doy_pelati'              => ['doy'],
        'adt_pelati'              => ['adt'],
        'imerominia_gennisis'     => ['birth_date'],
        'tilefono_pelati'         => ['phone'],
        'kinito_pelati'           => ['mobile'],
        'email_pelati'            => ['email'],
        'epaggelma_pelati'        => ['activity'],

        // Διεύθυνση κατοικίας
        'odos_arithmos_katoikias' => ['street', 'street_no'],
        'dieuthynsi_katoikias'    => ['street', 'street_no', 'city', 'postal_code'],
        'arithmos_odou_katoikias' => ['street_no'],
        'odos_katoikias'          => ['street'],
        'poli_katoikias'          => ['city'],
        'tk_katoikias'            => ['postal_code'],
        'nomos_katoikias'         => ['region'],

        // Διεύθυνση παροχής — εκεί που είναι ο μετρητής
        'dieuthynsi_paroxis'      => ['supply_street', 'supply_street_no', 'supply_city', 'supply_postal_code'],
        'odos_arithmos_paroxis'   => ['supply_street', 'supply_street_no'],
        'odos_paroxis'            => ['supply_street'],
        'arithmos_odou_paroxis'   => ['supply_street_no'],
        'poli_paroxis'            => ['supply_city'],
        'tk_paroxis'              => ['supply_postal_code'],
        'nomos_paroxis'           => ['supply_region'],

        // Διεύθυνση αποστολής λογαριασμού
        'dieuthynsi_apostolis'     => ['billing_street', 'billing_street_no', 'billing_city', 'billing_postal_code'],
        'dieuthynsi_apostolis_etiketa' => [
            'billing_street', 'billing_street_no', 'billing_city', 'billing_postal_code',
        ],
        'odos_arithmos_apostolis'  => ['billing_street', 'billing_street_no'],
        'odos_apostolis'           => ['billing_street'],
        'arithmos_odou_apostolis'  => ['billing_street_no'],
        'poli_apostolis'           => ['billing_city'],
        'tk_apostolis'             => ['billing_postal_code'],
        'nomos_apostolis'          => ['billing_region'],

        // Παροχή και μετρητής
        'arithmos_paroxis'        => ['supply_number'],
        'hkasp'                   => ['supply_number'],
        'arithmos_metriti'        => ['meter_number'],

        // Το τυπώνει η μηχανή, δεν το πληκτρολογεί κανείς: προκύπτει από τα
        // chips του βήματος 1, από τη βάση, ή από τον ίδιο τον λογαριασμό.
        'kodikos_timologiou'             => [],
        'onoma_programmatos'             => [],
        'onoma_timologiou'               => [],
        'tasi_paroxis'                   => [],
        'diarkeia_symvasis'              => [],
        // (349) Ο «Αριθμός Αίτησης» που γράφει ο agent στο βήμα 1.
        'arithmos_aitisis'               => ['provider_ref'],
        'imerominia_aitisis'             => [],
        'imerominia_liksis'              => ['end_date'],
        'topos_aitisis'                  => [],
        'topos_imerominia_aitisis'       => [],
        'eponymia_etaireias_mas'         => [],
        'onomateponymo_politi'           => [],
        'kodikos_synergati'              => [],
        'typos_pelati_idiotis'           => [],
        'typos_pelati_atomiki'           => [],
        'typos_pelati_etaireia'          => [],
        'katigoria_paroxis_oikiaki'      => [],
        'katigoria_paroxis_epaggelmatiki' => [],
        'energopoiisi_allagi_paroxou'    => [],
        'energopoiisi_diadoxi'           => [],
        'energopoiisi_epanasyndesi'      => [],
        'energopoiisi_ananeosi'          => [],
        'energopoiisi_nea_syndesi'       => [],
        'energopoiisi_allagi_programmatos' => [],
        'energopoiisi_apaiteitai'        => [],
        'diarkeia_aoristou'              => [],
        'diarkeia_6_mines'               => [],
        'diarkeia_12_mines'              => [],
        'diarkeia_18_mines'              => [],
        'diarkeia_24_mines'              => [],
        'diarkeia_36_mines'              => [],
        'ypovoli_ilektronika'            => [],
        'ypovoli_taxydromika'            => [],
        'fa_aftonomo'                    => [],
        'fa_koinoxristo'                 => [],
        'protergia_oros_th'              => [],
        'fa_diarkeia'                    => [],
        'fa_emporiko'                    => [],
        'fa_oros_panta'                  => [],

        // Κινητή τηλεφωνία (214) -- ίδιο σχόλιο με το FROM_COLUMNS παραπάνω.
        'arithmos_kinitou'               => ['mobile_msisdn'],
        // (264) 'deuteros_arithmos_kinitou' αφαιρέθηκε: ζούσε μόνο στο
        // orizon_family.json, που πλέον τυπώνει και τους δύο αριθμούς της
        // Συνδυαστικής μαζί, στο κουτί "ΑΡΙΘΜΟΣ ΚΙΝΗΤΟΥ" της σελ.1 --
        // αντί για τον δεύτερο σε ξεχωριστή σημείωση στη σελ.3. Ένα fill
        // key, δύο inputs: χωρίς αυτό, το
        // mainFormInputsForTemplate('orizon_family', ...) θα σταματούσε να
        // ζητά το mobile_msisdn_2 -- το κουτί θα έμενε μισό.
        'arithmoi_kinitou_synduastikou'  => ['mobile_msisdn', 'mobile_msisdn_2'],
        'arithmos_sim'                   => ['sim_number'],
        'typos_epidotisis'               => ['subsidy_type'],
        'poso_eggiisis'                  => ['guarantee'],
        'tropos_apostolis_logariasmou'   => ['bill_delivery'],
        'combo_arithmos_paroxis'         => ['combo_supply_number'],
        'combo_onoma_programmatos'       => ['combo_energy_program'],
        // Παράγονται από το πρόγραμμα/τον ρόλο χρήστη που διαλέχτηκε στο
        // βήμα 1, κανείς δεν τα πληκτρολογεί -- ίδια λογική με το
        // 'onoma_programmatos' λίγο πιο πάνω.
        'energopoiisi_foritotita'        => [],
        'programma_5gb'                  => [],
        'programma_10gb_5gb'             => [],
        'programma_40gb'                 => [],
        'programma_unlimited'            => [],
        // (265) Ένα dropdown, δεκαπέντε κουτιά -- ίδιο σχήμα με το
        // 'idiotita_idioktitis'/'idiotita_misthotis' => ['capacity_role']
        // πιο πάνω. Χωρίς αυτό, το mainFormInputsForTemplate('orizon_mobile', ...)
        // δεν θα έδειχνε το 'mobile_bill_cap' ως κάτι που τυπώνεται.
        'mobile_cap_0'                   => ['mobile_bill_cap'],
        'mobile_cap_10'                  => ['mobile_bill_cap'],
        'mobile_cap_25'                  => ['mobile_bill_cap'],
        'mobile_cap_50'                  => ['mobile_bill_cap'],
        'mobile_cap_100'                 => ['mobile_bill_cap'],
        'mobile_cap_150'                 => ['mobile_bill_cap'],
        'mobile_cap_200'                 => ['mobile_bill_cap'],
        'mobile_cap_250'                 => ['mobile_bill_cap'],
        'mobile_cap_300'                 => ['mobile_bill_cap'],
        'mobile_cap_350'                 => ['mobile_bill_cap'],
        'mobile_cap_400'                 => ['mobile_bill_cap'],
        'mobile_cap_450'                 => ['mobile_bill_cap'],
        'mobile_cap_500'                 => ['mobile_bill_cap'],
        'mobile_cap_1000'                => ['mobile_bill_cap'],
        'mobile_cap_2000'                => ['mobile_bill_cap'],
        // (293) Σελ.3: το ΝΑΙ/ΟΧΙ είναι δική του ερώτηση· η γραμμή
        // «ΑΝΩΤΑΤΟ ΟΡΙΟ:» τυπώνει την ίδια τιμή με τον πίνακα της σελ.4.
        'mobile_cap_nai'                 => ['mobile_bill_cap_use'],
        'mobile_cap_oxi'                 => ['mobile_bill_cap_use'],
        'mobile_anotato_orio'            => ['mobile_bill_cap'],
        // (268) Σελ.5 -- 'mitroo_11_*' μοιράζεται input με τα Protergia
        // έντυπα (βλ. INPUTS παραπάνω), οι άλλες τρεις είναι νέα, δικά
        // τους inputs.
        'mitroo_11_nai'                  => ['no_marketing_calls'],
        'mitroo_11_oxi'                  => ['no_marketing_calls'],
        'synainesi_prowthisis_nai'       => ['orizon_marketing_consent'],
        'synainesi_prowthisis_oxi'       => ['orizon_marketing_consent'],
        'synainesi_volton_nai'           => ['volton_marketing_consent'],
        'synainesi_volton_oxi'           => ['volton_marketing_consent'],
        'synainesi_meta_lysi_nai'        => ['promo_after_termination'],
        'synainesi_meta_lysi_oxi'        => ['promo_after_termination'],
        // (269) Σελ.6 -- μονό κουτί, νέο input.
        'gdpr_rights_ack'                => ['gdpr_rights_ack'],
        'mi_katachorisi_katalogous'      => ['no_directory_listing'],
        'xristis_kyrios'                 => [],
        'xristis_defterevon'             => [],

        // Όταν ο πελάτης ενέργειας είναι ο ίδιος (η προεπιλογή), αυτά
        // αντιγράφονται από τα στοιχεία του πελάτη κινητής και κανείς δεν
        // πληκτρολογεί τίποτα. Τα inputs που δηλώνονται εδώ είναι η ΑΛΛΗ
        // περίπτωση -- ο λόγος που τα κλειδιά υπάρχουν χωριστά.
        'onomateponymo_energeias'        => ['combo_energy_name'],
        'afm_energeias'                  => ['combo_energy_afm'],
        'adt_energeias'                  => ['combo_energy_adt'],
        'doy_energeias'                  => ['combo_energy_doy'],
        // Ανεστραμμένα από το ένα πεδίο ρόλου -- βλ. MobilePaperwork::energyUserTicks().
        'xristis_kyrios_energeias'       => [],
        'xristis_defterevon_energeias'   => [],

        // Στάδιο 4 (05/09/2026) -- COMBO από αίτηση Volton. Σελ.1 του
        // orizon_combo.json με ΔΙΚΑ ΤΗΣ κλειδιά (όχι onomateponymo_pelati
        // κ.λπ., που τα θέλει το volton_he.json για τον ΚΥΡΙΟ πελάτη -- δύο
        // πρότυπα, ίδια κλήση values(), βλ. class-ecrm-formfill.php).
        'onomateponymo_kinitou'          => ['combo_mobile_name'],
        'afm_kinitou'                    => ['combo_mobile_afm'],
        'adt_kinitou'                    => ['combo_mobile_adt'],
        'doy_kinitou'                    => ['combo_mobile_doy'],
        // (483) Volton: ένα κουτί, ΝΑΙ = X.
        'synainesi_synergaton'           => ['partner_consent'],
        // (482) ΔΕΗ Fiber. Η υπαναχώρηση και η ημερομηνία δεν πληκτρολογούνται.
        'fiber_tilefono'                 => ['mobile', 'phone'],
        'fiber_gen_d'                    => ['birth_date'],
        'fiber_gen_m'                    => ['birth_date'],
        'fiber_gen_y'                    => ['birth_date'],
        'fiber_rep_first'                => ['rep_first_name'],
        'fiber_rep_last'                 => ['rep_last_name'],
        'fiber_rep_phone'                => ['rep_mobile', 'rep_phone'],
        'fiber_rep_adt'                  => ['rep_id'],
        'fiber_rep_gen_d'                => ['rep_birth_date'],
        'fiber_rep_gen_m'                => ['rep_birth_date'],
        'fiber_rep_gen_y'                => ['rep_birth_date'],
        'fiber_street'                   => ['fiber_street'],
        'fiber_street_no'                => ['fiber_street_no'],
        'fiber_settlement'               => ['fiber_settlement'],
        'fiber_floor'                    => ['fiber_floor'],
        'fiber_apartment'                => ['fiber_apartment'],
        'fiber_postal_code'              => ['fiber_postal_code'],
        'fiber_city'                     => ['fiber_city'],
        'fiber_region'                   => ['fiber_region'],
        'fiber_geo'                      => ['fiber_geo'],
        'fiber_manager_name'             => ['fiber_manager_name'],
        'fiber_manager_phone'            => ['fiber_manager_phone'],
        'fiber_own_router'               => ['fiber_own_router'],
        'fiber_port'                     => ['fiber_port'],
        'fiber_port_number'              => ['fiber_port_number'],
        'fiber_port_provider'            => ['fiber_port_provider'],
        'fiber_owner_first'              => ['fiber_owner_first'],
        'fiber_owner_last'               => ['fiber_owner_last'],
        'fiber_owner_adt'                => ['fiber_owner_adt'],
        'fiber_owner_afm'                => ['fiber_owner_afm'],
        'fiber_analysi_synoptiki'        => ['fiber_call_detail'],
        'fiber_analysi_pliris'           => ['fiber_call_detail'],
        'fiber_cap_80'                   => ['fiber_cap'],
        'fiber_cap_120'                  => ['fiber_cap'],
        'fiber_cap_150'                  => ['fiber_cap'],
        'fiber_cap_none'                 => ['fiber_cap'],
        'fiber_owner_nai'                => ['fiber_port_owner'],
        'fiber_owner_oxi'                => ['fiber_port_owner'],
        'fiber_group'                    => ['fiber_group_consent'],
        'fiber_art11_nai'                => ['fiber_art11'],
        'fiber_art11_oxi'                => ['fiber_art11'],
        'fiber_no_directory'             => ['fiber_directories'],
        'fiber_ypanaxorisi'              => [],
        'fiber_imera'                    => [],
        'fiber_minas'                    => [],
        'fiber_etos'                     => [],
    ];

    /**
     * What each input is called in the CRM's own words.
     *
     * @var array<string, string>
     */
    private const LABELS = [
        'kad'                => 'Κ.Α.Δ.',
        'gemi'               => 'Αρ. Γ.Ε.ΜΗ.',
        'company_type'       => 'Νομική Μορφή',
        'activity'           => 'Αντικείμενο Δραστηριότητας',
        'eidiki_katigoria'   => 'Ειδική Κατηγορία (ΚΟΤ Α/Β/Γ, Ευάλωτος)',
        'anotato_orio'       => 'Ανώτατο Όριο Λογαριασμού (€)',
        // (265) Ξεχωριστό από το 'anotato_orio' από πάνω -- εκείνο είναι
        // ρεύμα/αέριο, ελεύθερο κείμενο. Αυτό είναι κινητή, με τις 15
        // συγκεκριμένες τιμές του χαρτιού.
        'mobile_bill_cap'    => 'Ανώτατο Όριο Λογαριασμού (Κινητή, €)',
        'mobile_bill_cap_use' => 'Θέλει ανώτατο όριο λογαριασμού (κινητή);',
        'ar_koinoxristou'    => 'Αρ. Κοινόχρηστου Μετρητή',
        'agreed_power'       => 'Συμφωνημένη Ισχύς (kVA)',
        'supply_phases'      => 'Φάσεις Παροχής',
        'promotion'          => 'Promotion',
        'day_indication'     => 'Τελευταία Ένδειξη Μετρητή',
        'night_indication'   => 'Τελευταία Ένδειξη Νυχτερινή',
        'guarantee'          => 'Εγγύηση (€)',
        'previous_provider'  => 'Υφιστάμενος Προμηθευτής',
        'capacity_role'      => 'Ιδιότητα (Ιδιοκτήτης / Ενοικιαστής)',
        'meter_position'     => 'Θέση Μετρητή (Εσωτερικός / Εξωτερικός)',
        'meter_reading_type' => 'Είδος Μέτρησης',
        'payment_method'     => 'Τρόπος Πληρωμής',
        'bill_delivery'      => 'Τρόπος Αποστολής Λογαριασμού',
        'rep_first_name'     => 'Όνομα Νόμιμου Εκπροσώπου',
        'rep_last_name'      => 'Επώνυμο Νόμιμου Εκπροσώπου',
        'contact_first_name' => 'Όνομα Υπεύθυνου Επικοινωνίας',
        'contact_last_name'  => 'Επώνυμο Υπεύθυνου Επικοινωνίας',
        'contact_adt'        => 'Α.Δ.Τ. Υπεύθυνου Επικοινωνίας',
        'contact_afm'        => 'ΑΦΜ Υπεύθυνου Επικοινωνίας',
        'contact_phone'      => 'Τηλέφωνο Υπεύθυνου Επικοινωνίας',
        'contact_mobile'     => 'Κινητό Υπεύθυνου Επικοινωνίας',
        'contact_email'      => 'Email Υπεύθυνου Επικοινωνίας',

        'mobile_msisdn'      => 'Αριθμός Κινητού',
        'mobile_msisdn_2'    => 'Αριθμός Κινητού (2ο, Συνδυαστικού)',
        'sim_number'         => 'Αριθμός Κάρτας SIM',
        'subsidy_type'       => 'Τύπος Επιδότησης',
        'base_price'         => 'Αρχική Τιμή Παγίου (€)',
        'offer_price'        => 'Τιμή Προσφοράς ανά Μήνα (€)',
        'price_after'        => 'Πάγιο μετά τη Λήξη της Προσφοράς (€)',

        // COMBO: τα στοιχεία του πελάτη ενέργειας, όταν είναι άλλο πρόσωπο από
        // τον πελάτη κινητής. Ονομάζονται με το «Ενέργειας» μπροστά ώστε στη
        // λίστα «Πάνω στο έντυπο» να μη μοιάζουν με δεύτερο ΑΦΜ του ίδιου.
        'combo_energy_name'  => 'Ονοματεπώνυμο Πελάτη Ενέργειας',
        'combo_energy_afm'   => 'ΑΦΜ Πελάτη Ενέργειας',
        'combo_energy_adt'   => 'Αρ. Ταυτότητας Πελάτη Ενέργειας',
        'combo_energy_doy'   => 'ΔΟΥ Πελάτη Ενέργειας',

        // Διατυπωμένες όπως τις θέτει ο συνεργάτης στον πελάτη, όχι όπως τις
        // γράφει το νομικό κείμενο του εντύπου.
        'bill_cap'           => 'Θέλει ανώτατο όριο λογαριασμού;',
        'no_marketing_calls' => 'Να μπει στο μητρώο του άρθρου 11 (να ΜΗΝ δέχεται προωθητικές κλήσεις);',
        // (268) Σελ.5 -- τρεις νέες συναινέσεις Orizon/Volton.
        'orizon_marketing_consent' => 'Επιθυμεί προωθητικά μηνύματα Orizon (SMS/Viber/email);',
        'volton_marketing_consent' => 'Συναινεί σε επεξεργασία δεδομένων από Volton για προώθηση;',
        // (483) Νέες αιτήσεις Volton, 12/2026.
        'partner_consent' => 'Συναίνεση για προωθητικές επικοινωνίες συνεργατών',
        'promo_after_termination'  => 'Συναινεί σε επεξεργασία από Orizon μετά τη λήξη σύμβασης (προώθηση);',
        // (269) Σελ.6 -- μονό κουτί, συνέχεια της ίδιας ενότητας.
        'gdpr_rights_ack'  => 'Ενημερώθηκε για δικαίωμα ανάκλησης συναίνεσης & καταγγελίας (dpa.gr);',
        'group_data_consent' => 'Συναινεί στην επεξεργασία δεδομένων από τον όμιλο;',
        'survey_consent'     => 'Δέχεται τηλεφωνικές έρευνες ικανοποίησης πελατών;',
        'terms_notice'       => 'Πώς θέλει να ενημερώνεται για αλλαγή όρων;',
        'waive_withdrawal'   => 'Θέλει άμεση έναρξη, παραιτούμενος από το δικαίωμα υπαναχώρησης;',
        'no_directory_listing' => 'Να ΜΗΝ καταχωρηθεί στους τηλεφωνικούς καταλόγους;',
        // (321) Αέριο Protergia.
        'gas_meter_type'          => 'Τύπος Μετρητή',
        'gas_power_supply_number' => 'Αριθμός Παροχής Ρεύματος (Power + Gas)',
        'rep_id'                  => 'Αρ. Ταυτότητας Νόμιμου Εκπροσώπου',
    ];

    /**
     * Inputs that describe the supply, not the person.
     *
     * Used on erasure: the extras bag is free-form, so anything *not* named
     * here is treated as personal and removed. Getting this list wrong in the
     * safe direction costs a meter reading; getting it wrong the other way
     * leaves an IBAN behind, which is why the default is to delete.
     *
     * Deliberately absent, though they may look technical: ΚΑΔ, ΓΕΜΗ, νομική
     * μορφή and αντικείμενο δραστηριότητας identify a business customer the
     * same way a name identifies a private one; ειδική κατηγορία records that
     * someone is vulnerable or on a social tariff; and the yes/no answers are
     * that person's own choices.
     *
     * `request_type` and `mobile_offer` are product choices (new number vs.
     * porting, which discount route), not facts about a person — erasing them
     * destroys sales-history reporting for no privacy benefit. `combo_supply_number`
     * stays personal on purpose: it is the electricity meter's own supply
     * number, tied to an address (ORIZON-TODO.md #6).
     *
     * @var list<string>
     */
    private const NON_PERSONAL_INPUTS = [
        'anotato_orio', 'ar_koinoxristou', 'agreed_power', 'supply_phases', 'day_indication', 'night_indication',
        'guarantee',
        'previous_provider', 'capacity_role', 'meter_position', 'meter_reading_type', 'payment_method', 'bill_delivery',
        'subsidy_type', 'base_price', 'offer_price', 'price_after',
        'request_type', 'mobile_offer', 'mobile_bill_cap', 'mobile_bill_cap_use',
        // «Ίδιο πρόσωπο με τον πελάτη κινητής;» -- δομικό στοιχείο της αίτησης,
        // όχι προσωπικό δεδομένο: ένα ναι/όχι που δεν ταυτοποιεί κανέναν, ακριβώς
        // όπως το `mobile_offer` δίπλα του. **Και πρέπει να μένει αναγνώσιμο:**
        // καθορίζει ΠΟΣΕΣ υπογραφές χρειάζεται η αίτηση, και το διαβάζει και η
        // δημόσια σελίδα υπογραφής (`ECRM_Tracking`), που δουλεύει με raw στήλη
        // χωρίς αποκρυπτογράφηση. Ως «προσωπικό» γινόταν ciphertext με το
        // ECRM_ENCRYPT_PII ανοιχτό, οπότε ο έλεγχος «!== '0'» έβγαινε πάντα
        // αληθής και το COMBO δύο προσώπων ζητούσε σιωπηλά ΜΙΑ υπογραφή. Δες
        // CHANGELOG (226).
        'combo_energy_same',
        // Στάδιο 4 (05/09/2026) -- ίδιο μοτίβο ανεστραμμένο: το COMBO από
        // αίτηση Volton έχει δικό του checkbox `combo_mobile_same` (κάρτα
        // 6γ, ποτέ ταυτόχρονα ορατή με την 6β) και δική του επιλογή
        // προγράμματος `combo_mobile_plan` -- προϊοντική επιλογή, όχι
        // προσωπικό δεδομένο, ίδιος λόγος με το `mobile_offer`.
        'combo_mobile_same', 'combo_mobile_plan', 'combo_mobile_offer',
        // (321) Ο τύπος μετρητή (G4, G6…) περιγράφει τον μετρητή, όχι πρόσωπο.
        // Ο αριθμός παροχής ρεύματος ΟΧΙ: δένεται σε διεύθυνση, ίδιος λόγος
        // με το `combo_supply_number`.
        'gas_meter_type',
        // (335) Ετήσια κατανάλωση: αριθμός για τη σύγκριση στην ανανέωση, δεν
        // ταυτοποιεί κανέναν. Πρέπει να μένει αναγνώσιμη (όχι ciphertext), γιατί
        // τη διαβάζει η λίστα «Λήξεις» χωρίς αποκρυπτογράφηση.
        'annual_kwh',
    ];

    /**
     * Inputs rendered as a single-choice dropdown.
     *
     * On paper these are a row of boxes, so the caption next to any one of them
     * is an *option* — "ΜΙΣΘΩΤΗΣ", "Ημερήσια & Νυχτερινή" — never the question
     * being asked. Using it as the field label would tell the agent to enter
     * one specific answer.
     *
     * @var list<string>
     */
    private const DROPDOWNS = [
        'capacity_role', 'meter_position', 'meter_reading_type', 'payment_method',
        'bill_cap', 'no_marketing_calls', 'group_data_consent', 'survey_consent',
        'waive_withdrawal', 'no_directory_listing',
        // (319) Φάσεις παροχής και τρόπος ενημέρωσης για αλλαγή όρων.
        'supply_phases', 'terms_notice',
        // (268) Σελ.5 -- ίδιο σκεπτικό: καταγράφουν ΤΙ επέλεξε ο πελάτης,
        // δεν ταυτοποιούν κανέναν.
        'orizon_marketing_consent', 'volton_marketing_consent', 'promo_after_termination',
        // (483) Volton: συναίνεση συνεργατών, ΝΑΙ/ΟΧΙ.
        'partner_consent',
        // (269) Σελ.6 -- ίδιο σκεπτικό: απλή επιβεβαίωση ενημέρωσης.
        'gdpr_rights_ack',
        // (293) Σελ.3 orizon_mobile -- ΝΑΙ/ΟΧΙ ανώτατου ορίου κινητής.
        'mobile_bill_cap_use',
        // (321) Τύπος μετρητή αερίου: λίστα του πίνακα εγγυήσεων Protergia.
        'gas_meter_type',
    ];

    private function __construct()
    {
    }

    /** Whether an extras-bag key must not survive erasure. */
    public static function isPersonalInput(string $input): bool
    {
        return ! in_array($input, self::NON_PERSONAL_INPUTS, true);
    }

    /**
     * Inputs required by a template, keyed by input name.
     *
     * @return array<string, array{label: string, onForm: string, source: string}>
     */
    public static function forTemplate(string $key, string $formsDir): array
    {
        $path = FormTemplates::mapPath($formsDir, $key);

        if ($key === '' || ! is_readable($path)) {
            return [];
        }

        $map = json_decode((string) file_get_contents($path), true);

        if (! is_array($map)) {
            return [];
        }

        /** @var array<string, string> $printed */
        $printed = is_array($map['labels'] ?? null) ? $map['labels'] : [];
        $needed  = array_keys(is_array($map['fields'] ?? null) ? $map['fields'] : []);
        $out     = [];

        foreach ($needed as $fillKey) {
            if (in_array($fillKey, self::FROM_COLUMNS, true)) {
                continue;
            }

            $inputs = self::INPUTS[$fillKey] ?? [];

            foreach ($inputs as $input) {
                // Two fill keys can share an input — ΙΔΙΟΚΤΗΤΗΣ and ΜΙΣΘΩΤΗΣ
                // are one dropdown — so the first caption wins.
                if (isset($out[$input])) {
                    continue;
                }

                $out[$input] = [
                    'label'  => self::caption($input, $inputs, (string) ($printed[$fillKey] ?? '')),
                    'onForm' => (string) ($printed[$fillKey] ?? ''),
                    'source' => $fillKey,
                ];
            }
        }

        return $out;
    }

    /**
     * The MAIN-form inputs a template actually prints, as a flat set.
     *
     * The mirror image of forTemplate(): that one answers «what extra does this
     * provider want?», this one answers «of everything the form already asks,
     * what will end up on the paper?». Both read the same JSON; they differ
     * only in which side of FROM_COLUMNS they keep.
     *
     * An unknown or unreadable template returns an EMPTY list, and the caller
     * must read that as «I don't know» and show everything — never as «nothing
     * is needed». Hiding the whole form because a JSON is missing would turn a
     * packaging mistake into an agent who cannot type an application.
     *
     * @return list<string> Input names, deduplicated, in template order.
     */
    public static function mainFormInputsForTemplate(string $key, string $formsDir): array
    {
        $path = FormTemplates::mapPath($formsDir, $key);

        if ($key === '' || ! is_readable($path)) {
            return [];
        }

        $map = json_decode((string) file_get_contents($path), true);

        if (! is_array($map)) {
            return [];
        }

        $out = [];

        foreach (array_keys(is_array($map['fields'] ?? null) ? $map['fields'] : []) as $fillKey) {
            foreach (self::COLUMN_INPUTS[$fillKey] ?? [] as $input) {
                $out[$input] = true;
            }

            // (526) Ιδιώτης και ατομική υπογράφουν οι ίδιοι: στη θέση του
            // εκπροσώπου τυπώνεται η δική τους ταυτότητα.
            if ($fillKey === 'adt_ekprosopou') {
                $out['adt'] = true;
            }
        }

        return array_keys($out);
    }

    /**
     * (482) Το ίδιο για αίτηση που τυπώνεται σε πολλά φύλλα (ΔΕΗ Fiber): η
     * ένωσή τους, με τη σειρά των φύλλων. Ένα άγνωστο φύλλο δεν κρύβει τίποτα
     * από τα υπόλοιπα.
     *
     * @param list<string> $keys
     *
     * @return list<string>
     */
    public static function mainFormInputsForTemplates(array $keys, string $formsDir): array
    {
        $out = [];

        foreach ($keys as $key) {
            foreach (self::mainFormInputsForTemplate($key, $formsDir) as $input) {
                $out[$input] = true;
            }
        }

        return array_keys($out);
    }

    /**
     * Every fill key this class claims to know, for the test that keeps
     * COLUMN_INPUTS and FROM_COLUMNS from drifting apart.
     *
     * @return list<string>
     */
    public static function columnFillKeys(): array
    {
        return self::FROM_COLUMNS;
    }

    /**
     * Raw field coordinates for a template -- «πάνω στο έντυπο», 30/08.
     *
     * Same JSON, same page-1-mm-from-top-left convention that
     * class-ecrm-formfill.php already trusts to PRINT the finished PDF; this
     * reads the identical file to POSITION live inputs on top of the page
     * image instead. One file, two consumers, no second measurement to drift
     * out of sync with the first.
     *
     * An unknown or unreadable template returns an empty array -- the caller
     * must read that as «no overlay for this template» and fall back to the
     * classic form, never as an error.
     *
     * @return array{
     *     pageSize: array{w: float, h: float},
     *     fields: array<string, array{page: int, x: float, y: float}>
     * }|array{}
     */
    public static function positionsForTemplate(string $key, string $formsDir): array
    {
        $path = FormTemplates::mapPath($formsDir, $key);

        if ($key === '' || ! is_readable($path)) {
            return [];
        }

        $map = json_decode((string) file_get_contents($path), true);

        if (! is_array($map) || ! is_array($map['fields'] ?? null)) {
            return [];
        }

        return [
            'pageSize' => [
                'w' => (float) ($map['page_w'] ?? 210.0),
                'h' => (float) ($map['page_h'] ?? 297.0),
            ],
            'fields' => $map['fields'],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    public static function columnInputMap(): array
    {
        return self::COLUMN_INPUTS;
    }

    /**
     * @param list<string> $siblings Inputs sharing the same fill key.
     */
    private static function caption(string $input, array $siblings, string $printed): string
    {
        $ours = self::LABELS[$input] ?? $input;

        // One paper box split across two inputs: the provider's single caption
        // cannot tell them apart, so ours has to.
        if (count($siblings) > 1) {
            return $ours;
        }

        // "Τηλέφωνο" on a contact-person line is ambiguous once it sits in a
        // section of its own; keep the qualified name.
        if (str_starts_with($input, 'contact_') || str_starts_with($input, 'rep_')) {
            return $ours;
        }

        if (in_array($input, self::DROPDOWNS, true)) {
            return $ours;
        }

        $printed = trim($printed);

        if ($printed === '' || $printed === $input) {
            return $ours;
        }

        // A whole sentence scraped off the page, or a quoted clause, is not a
        // caption. Forty-five characters is roughly where a label stops being
        // readable in a form grid.
        if (mb_strlen($printed) > 45 || str_contains($printed, '“') || str_contains($printed, '"')) {
            return $ours;
        }

        // Fragments like "AM (kWh)" carry no Greek at all and mean nothing on
        // their own; three Greek letters is the floor for a real caption.
        if (preg_match_all('/\p{Greek}/u', $printed) < 3) {
            return $ours;
        }

        // "ΕΓΓΥΗΣΗΣ" is the tail of "ΠΟΣΟ ΕΓΓΥΗΣΗΣ" that wrapped onto its own
        // line. A caption is a thing, not a genitive hanging off one.
        if (! str_contains($printed, ' ') && preg_match('/(ΗΣ|ΟΥ|ΩΝ)$/u', $printed) === 1) {
            return $ours;
        }

        return $printed;
    }
}
