<?php

/**
 * (380) ΔΕΗ: κατάλογος, τιμές και έντυπα.
 *
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Forms;

use EnergyCRM\Domain\Forms\DeiCatalogue;
use EnergyCRM\Domain\Forms\FormTemplates;
use EnergyCRM\Domain\Pricing\DeiPrices2026;
use EnergyCRM\Domain\Pricing\ProgramPricing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeiCatalogueTest extends TestCase
{
    private static function formsDir(): string
    {
        return dirname(__DIR__, 4) . '/assets/forms';
    }

    /** @return array<string, mixed> */
    private static function map(string $key): array
    {
        $map = json_decode((string) file_get_contents(FormTemplates::mapPath(self::formsDir(), $key)), true);
        self::assertIsArray($map, $key);

        return $map;
    }

    public function testEveryProgramHasACodeThatFitsTheColumn(): void
    {
        self::assertCount(21, DeiCatalogue::all());

        foreach (DeiCatalogue::all() as $code => $plan) {
            self::assertStringStartsWith('dei_', $code);
            self::assertLessThanOrEqual(32, strlen($code), $code);
            self::assertContains($plan['priceType'], ['fixed', 'variable', 'dynamic', 'special'], $code);
            self::assertContains($plan['category'], ['home', 'business', 'communal'], $code);
            self::assertContains(DeiCatalogue::energy($code), ['power', 'gas'], $code);
            self::assertSame($plan['priceType'] === 'dynamic', $plan['dynamic'], $code);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function templates(): iterable
    {
        foreach (DeiCatalogue::templates() as $key) {
            yield $key => [$key];
        }
    }

    #[DataProvider('templates')]
    public function testEverySheetIsOnDisk(string $key): void
    {
        self::assertSame('dei', FormTemplates::provider($key));
        self::assertFileExists(FormTemplates::pagePath(self::formsDir(), $key, 1));
        self::assertNotSame([], FormTemplates::pages(self::formsDir(), $key, self::map($key)));
    }

    public function testTheApplicationDependsOnPowerAndOnDynamicPricing(): void
    {
        // (424) Τα προγράμματα που πουλάμε: η «Αίτηση/Σύμβαση» του ιδιοκτήτη.
        self::assertSame(DeiCatalogue::CONTRACT_SMALL, DeiCatalogue::application('dei_myhome_enter', 0.0));
        self::assertSame(DeiCatalogue::CONTRACT_SMALL, DeiCatalogue::application('dei_mybusiness_enter', 34.9));
        self::assertSame(DeiCatalogue::CONTRACT_LARGE, DeiCatalogue::application('dei_mybusiness_enter', 35.0));
        // Τα αποσυρμένα κρατούν την «Αίτηση Προσφοράς» πάνω στην οποία πουλήθηκαν.
        self::assertSame(DeiCatalogue::APP_SMALL, DeiCatalogue::application('dei_myhome_online', 8.0));
        self::assertSame(DeiCatalogue::APP_LARGE, DeiCatalogue::application('dei_mybusiness_4all', 40.0));
        self::assertSame(DeiCatalogue::APP_DYN_SMALL, DeiCatalogue::application('dei_myhome_dynamic', 12.0));
        self::assertSame(DeiCatalogue::APP_DYN_LARGE, DeiCatalogue::application('dei_mybusiness_dynamic', 50.0));
        // Πρόγραμμα φτιαγμένο με το χέρι: η απλή αίτηση.
        self::assertSame(DeiCatalogue::APP_SMALL, DeiCatalogue::application('', 0.0));
    }

    /**
     * (408) Ο ιδιοκτήτης, 17/11: «μεγαλύτερο ή ίσο με 35 μεγάλος, τα άλλα
     * μικρά». Έτσι πληκτρολογεί ο συνεργάτης την ισχύ, και η φόρμα δείχνει
     * αμέσως την αντίστοιχη αίτηση.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function supplyPowers(): iterable
    {
        yield '8'      => ['8', DeiCatalogue::CONTRACT_SMALL];
        yield '12 kVA' => ['12 kVA', DeiCatalogue::CONTRACT_SMALL];
        yield '25'     => ['25', DeiCatalogue::CONTRACT_SMALL];
        yield '34,9'   => ['34,9', DeiCatalogue::CONTRACT_SMALL];
        yield '35'     => ['35', DeiCatalogue::CONTRACT_LARGE];
        yield '35kVA'  => ['35kVA', DeiCatalogue::CONTRACT_LARGE];
        yield '40'     => ['40', DeiCatalogue::CONTRACT_LARGE];
        yield '55'     => ['55', DeiCatalogue::CONTRACT_LARGE];
        yield 'κενό'   => ['', DeiCatalogue::CONTRACT_SMALL];
    }

    #[DataProvider('supplyPowers')]
    public function testTheTypedPowerPicksSmallOrLargeCustomer(string $typed, string $expected): void
    {
        self::assertSame($expected, DeiCatalogue::application('dei_mybusiness_enter', DeiCatalogue::kva($typed)));
    }

    public function testThePaperworkFollowsTheOrderOfTheApplication(): void
    {
        // (424) Ακριβώς τα πακέτα του ιδιοκτήτη (19/11): Αίτηση/Σύμβαση, Green
        // Pass στα οικιακά, Ειδικοί Όροι.
        self::assertSame(
            ['dei_symvasi_mikrou', 'dei_greenpass_v2', 'dei_eo_myhome_enter'],
            DeiCatalogue::paperwork('dei_myhome_enter', 8.0)
        );
        self::assertSame(
            ['dei_symvasi_megalou', 'dei_greenpass_v2', 'dei_eo_myhome_4all'],
            DeiCatalogue::paperwork('dei_myhome_4all', 40.0)
        );
        self::assertSame(
            ['dei_symvasi_megalou', 'dei_greenpass_pro', 'dei_eo_mybusiness_enter'],
            DeiCatalogue::paperwork('dei_mybusiness_enter', 40.0)
        );
        self::assertSame(
            ['dei_aitisi_mikrou', 'dei_eo_myhome_online', 'dei_gos_mikrou'],
            DeiCatalogue::paperwork('dei_myhome_online', 8.0)
        );
        self::assertSame(
            ['dei_aitisi_dyn_mikrou', 'dei_eo_myhome_dynamic', 'dei_gos_mikrou',
            'dei_prosymv_oikiakou'],
            DeiCatalogue::paperwork('dei_myhome_dynamic', 0.0)
        );
        self::assertSame(
            ['dei_aitisi_dyn_megalou', 'dei_eo_mybusiness_dynamic', 'dei_gos_dyn_megalou',
            'dei_prosymv_epaggelmatikou'],
            DeiCatalogue::paperwork('dei_mybusiness_dynamic', 40.0)
        );
        self::assertSame(['dei_aitisi_mikrou', 'dei_gos_mikrou'], DeiCatalogue::paperwork('', 0.0));
    }

    public function testTypedPowerIsRead(): void
    {
        self::assertSame(8.0, DeiCatalogue::kva('8'));
        self::assertSame(17.3, DeiCatalogue::kva('17,3 kVA'));
        self::assertSame(0.0, DeiCatalogue::kva(''));
        self::assertSame(0.0, DeiCatalogue::kva('—'));
    }

    public function testTheApplicationsAskForWhatTheDeiFormAsks(): void
    {
        $apps = [
            DeiCatalogue::APP_SMALL, DeiCatalogue::APP_LARGE,
            DeiCatalogue::APP_DYN_SMALL, DeiCatalogue::APP_DYN_LARGE,
        ];

        foreach ($apps as $key) {
            $map = self::map($key);

            foreach (
                ['arithmos_aitisis', 'kodikos_synergati', 'onoma_timologiou', 'topos_aitisis', 'imerominia_aitisis',
                'onomateponymo_pelati', 'patronymo_pelati', 'afm_pelati', 'doy_pelati', 'adt_pelati',
                'eponymia_etaireias', 'onomateponymo_ekprosopou', 'tasi_paroxis', 'isxis_paroxis',
                'odos_paroxis', 'arithmos_odou_paroxis', 'tk_paroxis', 'arithmos_paroxis',
                'odos_arithmos_apostolis', 'kinito_pelati', 'email_pelati'] as $field
            ) {
                self::assertArrayHasKey($field, $map['fields'], $key . ': ' . $field);
            }

            self::assertCount(1, $map['sigs'], $key);
        }
    }

    /**
     * (424) Ό,τι υπογράφηκε πριν από το πακέτο ξανατυπώνεται στο έντυπο που
     * υπέγραψε ο πελάτης: η υπογραφή του δεν μπαίνει σε άλλο χαρτί.
     *
     * @kanonas K1
     */
    public function testWhatWasSignedBeforeKeepsItsForm(): void
    {
        self::assertSame(
            ['dei_aitisi_mikrou', 'dei_eo_myhome_enter', 'dei_gos_mikrou'],
            DeiCatalogue::paperwork('dei_myhome_enter', 8.0, '2026-09-02 12:19:59')
        );
        self::assertSame(
            DeiCatalogue::APP_LARGE,
            DeiCatalogue::application('dei_mybusiness_enter', 40.0, '2026-11-18 23:59:59')
        );
        self::assertSame(
            ['dei_symvasi_mikrou_v1', DeiCatalogue::GREEN_PASS_V1, 'dei_eo_myhome_enter'],
            DeiCatalogue::paperwork('dei_myhome_enter', 8.0, '2026-11-19 09:00:00')
        );
        // Ανυπόγραφη: το πακέτο.
        self::assertSame(DeiCatalogue::CONTRACT_SMALL, DeiCatalogue::application('dei_myhome_enter', 8.0, ''));
    }

    /**
     * (424) Η «Αίτηση/Σύμβαση» του ιδιοκτήτη: τα στοιχεία της πρώτης σελίδας,
     * τιμολόγιο και εγγύηση στους Όρους Τιμολόγησης, υπογραφή και στις δύο
     * σελίδες (όπως το ζητά το έντυπο: «Ο/Η ΑΙΤΩΝ… και υπογραφή»).
     */
    public function testTheContractsAskForWhatTheOwnersFormsAsk(): void
    {
        foreach ([DeiCatalogue::CONTRACT_SMALL, DeiCatalogue::CONTRACT_LARGE] as $key) {
            $map = self::map($key);

            foreach (
                ['arithmos_aitisis', 'kodikos_synergati', 'onoma_timologiou', 'imerominia_aitisis',
                'onomateponymo_pelati', 'afm_pelati', 'doy_pelati', 'adt_pelati', 'poli_katoikias',
                'odos_arithmos_katoikias', 'eponymia_etaireias', 'dieuthynsi_katoikias',
                'onomateponymo_ekprosopou', 'tasi_paroxis', 'isxis_paroxis', 'odos_paroxis',
                'arithmos_odou_paroxis', 'poli_paroxis', 'tk_paroxis', 'arithmos_paroxis',
                'odos_arithmos_apostolis', 'tk_apostolis', 'poli_apostolis', 'kinito_pelati',
                'tilefono_pelati', 'email_pelati'] as $field
            ) {
                self::assertArrayHasKey($field, $map['fields'], $key . ': ' . $field);
            }

            self::assertSame([1, 2], array_column($map['sigs'], 'page'), $key);
            self::assertCount(2, FormTemplates::pages(self::formsDir(), $key, $map), $key);
        }

        self::assertArrayHasKey('eggiisi_se_lexeis', self::map(DeiCatalogue::CONTRACT_SMALL)['fields']);
        self::assertArrayHasKey('eggiisi_arithmos', self::map(DeiCatalogue::CONTRACT_SMALL)['fields']);
        self::assertArrayHasKey('eggiisi_evro', self::map(DeiCatalogue::CONTRACT_LARGE)['fields']);

        $green = self::map(DeiCatalogue::GREEN_PASS_V1);
        foreach (['arithmos_paroxis', 'dieuthynsi_paroxis', 'afm_pelati', 'topos_imerominia_aitisis'] as $field) {
            self::assertArrayHasKey($field, $green['fields'], 'Green Pass: ' . $field);
        }
        self::assertSame([2], array_column($green['sigs'], 'page'));
    }

    /**
     * Υπογραφή στους Ειδικούς Όρους μόνο όπου τη ζητά η ΔΕΗ· όπου όχι, το
     * φύλλο είναι μόνο για εκτύπωση. Οι Γενικοί Όροι και η Προσυμβατική
     * ποτέ δεν συμπληρώνονται.
     */
    public function testSignaturesOnlyWhereTheDeiAsksForThem(): void
    {
        // (466) Το myHome 4All υπογράφεται πια· το παλιό φύλλο του (v1) όχι.
        // (502) Το Γ1 υπογράφεται πια· το παλιό φύλλο του (v1) όχι.
        $unsigned = ['dei_myhome_4all_onerate', 'dei_mybusiness_4all'];

        foreach (array_keys(DeiCatalogue::all()) as $code) {
            $map = self::map(DeiCatalogue::termsSheet($code));
            self::assertSame(in_array($code, $unsigned, true), ! empty($map['print_only']), $code);
            self::assertSame(in_array($code, $unsigned, true), empty($map['sigs']), $code);
        }

        self::assertTrue(self::map(DeiCatalogue::TERMS_G1_V1)['print_only']);

        $v1 = self::map(DeiCatalogue::TERMS_4ALL_V1);
        self::assertTrue($v1['print_only']);
        self::assertArrayNotHasKey('sigs', $v1);

        foreach (
            [DeiCatalogue::TERMS_SMALL, DeiCatalogue::TERMS_LARGE, DeiCatalogue::TERMS_DYN_LARGE,
            DeiCatalogue::PRECONTRACT_HOME, DeiCatalogue::PRECONTRACT_BUSINESS] as $key
        ) {
            $map = self::map($key);
            self::assertTrue($map['print_only'], $key);
            self::assertSame([], $map['fields'], $key);
        }

        // Οι Γενικοί Όροι έως 25 kVA είναι σε χαρτί Letter.
        self::assertSame(215.9, self::map(DeiCatalogue::TERMS_SMALL)['page_w']);
    }

    public function testTheTariffCarriesTheVersionOfTheForm(): void
    {
        self::assertSame('ΔΕΗ myHome Enter 11.26', DeiCatalogue::tariff('dei_myhome_enter'));
        self::assertSame('Γ1Ν Οικιακό', DeiCatalogue::tariff('dei_g1', true));
        self::assertSame('Γ1 Οικιακό', DeiCatalogue::tariff('dei_g1'));
        self::assertSame('', DeiCatalogue::tariff('protergia_value_sure5_12m'));
    }

    public function testNotesAreTheDeiConditions(): void
    {
        $notes = DeiCatalogue::notes();

        self::assertStringContainsString('διζωνικό', $notes['dei_myhome_entertwo']);
        self::assertStringContainsString('τηλεμετρούμενο', $notes['dei_myhome_dynamic']);
        self::assertStringContainsString('myΔΕΗ', $notes['dei_myhome_online']);
        self::assertArrayNotHasKey('dei_myhome_4all', $notes);
    }

    public function testEveryProgramButTheDynamicOnesHasAPrice(): void
    {
        $prices = DeiPrices2026::all();

        foreach (DeiCatalogue::all() as $code => $plan) {
            self::assertSame(! $plan['dynamic'], isset($prices[$code]), $code);
        }

        self::assertSame([], array_diff(array_keys($prices), array_keys(DeiCatalogue::all())));
    }

    public function testThePricesReadAsTheForms(): void
    {
        $program = static function (string $code): array {
            $p = DeiPrices2026::all()[$code];

            return [
                'price_kwh'    => $p['price_kwh'],
                'fixed_charge' => $p['fixed_charge'],
                'pricing'      => json_encode($p['pricing']),
                'price_type'   => DeiCatalogue::all()[$code]['priceType'],
            ];
        };

        // Enter 11.26: 0,179 €/kWh, πάγιο 7,5 → 1.000 kWh: 179 + 90.
        self::assertSame(269.0, ProgramPricing::annualCost($program('dei_myhome_enter'), 1000.0));

        // Maxima 11.26: κλιμακωτό 600 kWh/30 ημέρες.
        $rule = ProgramPricing::rule($program('dei_myhome_maxima'));
        self::assertSame('tiered', $rule['kind']);
        self::assertSame([[600.0, 0.175], [null, 0.163]], $rule['tiers']);
        self::assertSame(13.5, $rule['fixed']);

        // Τα κυμαινόμενα παλιώνουν όπως όλα.
        $variable = $program('dei_myhome_4all') + ['price_updated' => '2026-11-13'];
        self::assertFalse(ProgramPricing::isStale($variable, '2026-12-01'));
        self::assertTrue(ProgramPricing::isStale($variable, '2027-01-15'));
    }

    /**
     * (405) Ο ιδιοκτήτης (16/11) έστειλε τα έντυπα όσων δουλεύει: αυτά
     * προσφέρονται, τα υπόλοιπα μένουν μόνο για τις παλιές αιτήσεις.
     */
    public function testOnlyTheProgramsTheOwnerSentAreOffered(): void
    {
        self::assertSame(
            [
                'dei_myhome_enter', 'dei_myhome_entertwo', 'dei_myhome_maxima', 'dei_myhome_4all',
                // (502) Γ1/Γ1Ν, Γ22, Γ23: Back office 16/12/2026.
                'dei_g1', 'dei_mybusiness_enter', 'dei_g21', 'dei_g22', 'dei_g23',
                'dei_myhome_gascontrol', 'dei_mybuilding_gascontrol',
                // (501) GasBenefit, Back office 16/12/2026.
                'dei_myhome_gasbenefit', 'dei_mybuilding_gasbenefit', 'dei_mybusiness_gasbenefit',
            ],
            array_keys(DeiCatalogue::offered())
        );
        self::assertTrue(DeiCatalogue::isRetired('dei_myhome_online'));
        self::assertFalse(DeiCatalogue::isRetired('dei_g1'));
        self::assertFalse(DeiCatalogue::isRetired('dei_g21'));
        // Οι αποσυρμένοι κρατούν τα έντυπά τους για τις παλιές αιτήσεις.
        self::assertSame('dei_eo_myhome_online', DeiCatalogue::termsSheet('dei_myhome_online'));
    }

    /** (405) Τιμές όπως στους τιμοκαταλόγους των εντύπων 16/11. */
    public function testTheNewProgramsArePricedAsTheirForms(): void
    {
        $prices = DeiPrices2026::all();

        self::assertSame(0.172, $prices['dei_g21']['price_kwh']);
        self::assertSame(5.0, $prices['dei_g21']['fixed_charge']);
        self::assertSame(0.0649, $prices['dei_myhome_gascontrol']['price_kwh']);
        self::assertSame(14.9, $prices['dei_myhome_gascontrol']['fixed_charge']);
        self::assertSame(0.0799, $prices['dei_mybuilding_gascontrol']['price_kwh']);
        self::assertSame(14.9, $prices['dei_mybuilding_gascontrol']['fixed_charge']);
        self::assertSame('special', DeiCatalogue::all()['dei_g21']['priceType']);
        self::assertSame('communal', DeiCatalogue::all()['dei_mybuilding_gascontrol']['category']);
    }

    /** (405) Αέριο: η αίτηση αερίου και οι Ειδικοί Όροι, χωρίς Γενικούς Όρους ρεύματος. */
    public function testGasPrintsItsOwnApplicationAndTerms(): void
    {
        self::assertTrue(DeiCatalogue::isGas('dei_myhome_gascontrol'));
        self::assertSame(
            ['dei_fa_aitisi', 'dei_eo_myhome_gascontrol'],
            DeiCatalogue::paperwork('dei_myhome_gascontrol', 0.0)
        );
        self::assertSame(
            ['dei_fa_aitisi', 'dei_eo_mybuilding_gascontrol'],
            DeiCatalogue::paperwork('dei_mybuilding_gascontrol', 40.0)
        );
        self::assertSame(
            ['dei_symvasi_mikrou', 'dei_greenpass_pro', 'dei_eo_g21'],
            DeiCatalogue::paperwork('dei_g21', 15.0)
        );
        self::assertSame('Τριακόσια ευρώ (300,00 €)', DeiCatalogue::gasGuarantee('dei_mybuilding_gascontrol'));
        self::assertSame('', DeiCatalogue::gasGuarantee('dei_myhome_enter'));

        $map = self::map(DeiCatalogue::APP_GAS);
        foreach (
            ['onoma_timologiou', 'onomateponymo_pelati', 'afm_pelati', 'doy_pelati', 'adt_pelati',
            'eponymia_etaireias', 'onomateponymo_ekprosopou', 'hkasp', 'odos_paroxis', 'tk_paroxis',
            'eggiisi_olografos', 'kinito_pelati', 'email_pelati', 'idiotita_idioktitis'] as $field
        ) {
            self::assertArrayHasKey($field, $map['fields'], $field);
        }
        self::assertCount(1, $map['sigs']);
    }

    /**
     * (466) Ειδικοί Όροι myHome 4All με θέση υπογραφής στην 3η σελίδα. Ό,τι
     * υπογράφηκε πριν τυπώνει το παλιό φύλλο, χωρίς υπογραφή.
     *
     * @kanonas K1
     */
    public function testTheFourAllTermsAreSignedFromTheNewSheetOn(): void
    {
        $new = self::map('dei_eo_myhome_4all');
        self::assertSame([3], array_column($new['sigs'], 'page'));
        self::assertArrayHasKey('onomateponymo_pelati', $new['fields']);
        self::assertArrayHasKey('onomateponymo_ekprosopou', $new['fields']);
        self::assertCount(3, FormTemplates::pages(self::formsDir(), 'dei_eo_myhome_4all', $new));
        self::assertCount(
            3,
            FormTemplates::pages(self::formsDir(), DeiCatalogue::TERMS_4ALL_V1, self::map(DeiCatalogue::TERMS_4ALL_V1))
        );

        self::assertSame(
            ['dei_symvasi_mikrou_v1', DeiCatalogue::GREEN_PASS_V1, DeiCatalogue::TERMS_4ALL_V1],
            DeiCatalogue::paperwork('dei_myhome_4all', 8.0, '2026-12-01 18:00:00')
        );
        self::assertSame(
            ['dei_symvasi_mikrou_v1', DeiCatalogue::GREEN_PASS_V1, 'dei_eo_myhome_4all'],
            DeiCatalogue::paperwork('dei_myhome_4all', 8.0, '2026-12-02 09:00:00')
        );
        self::assertSame('dei_eo_myhome_4all', DeiCatalogue::termsSheet('dei_myhome_4all'));
        self::assertSame('dei_eo_myhome_enter', DeiCatalogue::termsSheet('dei_myhome_enter', '2026-11-20 10:00:00'));
    }

    /**
     * (473) Νέες «Αίτηση/Σύμβαση» ΔΕΗ 09/12/2026: έως 34,9 kVA ο μικρός, από
     * 35 ο μεγάλος. Ό,τι υπογράφηκε πριν τυπώνει το παλιό φύλλο (v1), με τα
     * ίδια πεδία και τις ίδιες θέσεις υπογραφής.
     *
     * @kanonas K1
     */
    public function testTheNewContractsFromTheTenthOfDecemberOn(): void
    {
        $cases = [
            [DeiCatalogue::CONTRACT_SMALL, 'dei_myhome_enter', 8.0, ''],
            [DeiCatalogue::CONTRACT_SMALL, 'dei_myhome_enter', 25.0, '2026-12-10 00:00:00'],
            [DeiCatalogue::CONTRACT_LARGE, 'dei_mybusiness_enter', 35.0, '2026-12-11 10:00:00'],
            [DeiCatalogue::CONTRACT_SMALL_V1, 'dei_myhome_enter', 8.0, '2026-12-09 23:59:59'],
            [DeiCatalogue::CONTRACT_LARGE_V1, 'dei_mybusiness_enter', 40.0, '2026-11-20 10:00:00'],
            // Πριν από τα πακέτα (19/11): η παλιά αίτηση, όπως πριν.
            [DeiCatalogue::APP_LARGE, 'dei_mybusiness_enter', 40.0, '2026-11-18 10:00:00'],
        ];

        foreach ($cases as [$expected, $code, $kva, $signedAt]) {
            self::assertSame($expected, DeiCatalogue::application($code, $kva, $signedAt), $signedAt);
        }

        self::assertSame(
            ['dei_symvasi_megalou', DeiCatalogue::GREEN_PASS_V1, 'dei_eo_myhome_4all'],
            DeiCatalogue::paperwork('dei_myhome_4all', 35.0, '2026-12-10 09:00:00')
        );

        $versions = [
            DeiCatalogue::CONTRACT_SMALL => DeiCatalogue::CONTRACT_SMALL_V1,
            DeiCatalogue::CONTRACT_LARGE => DeiCatalogue::CONTRACT_LARGE_V1,
        ];

        foreach ($versions as $new => $old) {
            $now  = self::map($new);
            $then = self::map($old);
            self::assertSame(array_keys($then['fields']), array_keys($now['fields']), $new);
            self::assertSame(array_column($then['sigs'], 'page'), array_column($now['sigs'], 'page'), $new);
            self::assertCount(2, FormTemplates::pages(self::formsDir(), $old, $then), $old);
            self::assertContains($old, DeiCatalogue::templates());
        }

        // Η πρώτη σελίδα του μικρού κατέβηκε 3,4 mm· η δεύτερη έμεινε.
        $small = self::map(DeiCatalogue::CONTRACT_SMALL)['sigs'];
        self::assertEqualsWithDelta(205.5 + 3.4, $small[0]['y'], 0.01);
        self::assertEqualsWithDelta(238.0, $small[1]['y'], 0.01);
    }

    /**
     * (492) Νέα «Αίτηση/Σύμβαση Προμήθειας Φυσικού Αερίου» ΔΕΗ 15/12/2026,
     * χωρίς «FHI 2160002387». Ό,τι υπογράφηκε πριν τυπώνει το παλιό φύλλο,
     * με τα ίδια πεδία και την ίδια θέση υπογραφής.
     *
     * @kanonas K1
     */
    public function testTheNewGasApplicationFromTheFifteenthOfDecemberOn(): void
    {
        self::assertSame(DeiCatalogue::APP_GAS, DeiCatalogue::gasApplication(''));
        self::assertSame(DeiCatalogue::APP_GAS, DeiCatalogue::gasApplication('2026-12-15 00:00:00'));
        self::assertSame(DeiCatalogue::APP_GAS_V1, DeiCatalogue::gasApplication('2026-12-14 23:59:59'));

        self::assertSame(
            [DeiCatalogue::APP_GAS_V1, 'dei_eo_myhome_gascontrol'],
            DeiCatalogue::paperwork('dei_myhome_gascontrol', 0.0, '2026-12-01 10:00:00')
        );
        self::assertSame(
            DeiCatalogue::APP_GAS,
            DeiCatalogue::application('dei_mybuilding_gascontrol', 0.0, '2026-12-16 10:00:00')
        );
        self::assertTrue(DeiCatalogue::isGasApplication(DeiCatalogue::APP_GAS_V1));
        self::assertFalse(DeiCatalogue::isGasApplication(DeiCatalogue::CONTRACT_SMALL));

        $now  = self::map(DeiCatalogue::APP_GAS);
        $then = self::map(DeiCatalogue::APP_GAS_V1);
        self::assertSame(array_keys($then['fields']), array_keys($now['fields']));
        self::assertSame($then['sigs'], $now['sigs']);
        self::assertCount(1, FormTemplates::pages(self::formsDir(), DeiCatalogue::APP_GAS_V1, $then));
        self::assertContains(DeiCatalogue::APP_GAS_V1, DeiCatalogue::templates());
    }

    /**
     * (493) Green Pass 2025_09_30-V2 (15/12/2026) σε όλα τα οικιακά του
     * πακέτου· όχι στο Γ1 (αποσυρμένο, παλιά αίτηση), όχι στα επαγγελματικά.
     * Ό,τι υπογράφηκε πριν τυπώνει το παλιό Green Pass.
     *
     * @kanonas K1
     */
    public function testTheNewGreenPassInEveryHomePlanButG1(): void
    {
        foreach (array_keys(DeiCatalogue::offered()) as $code) {
            if (DeiCatalogue::isGas($code)) {
                continue;
            }

            $home  = (DeiCatalogue::all()[$code]['category'] ?? '') === 'home' && $code !== 'dei_g1';
            $sheet = DeiCatalogue::paperwork($code, 8.0, '2026-12-16 10:00:00');
            self::assertSame($home, in_array(DeiCatalogue::GREEN_PASS, $sheet, true), $code);
            self::assertNotContains(DeiCatalogue::GREEN_PASS_V1, $sheet, $code);
        }

        self::assertNotContains(DeiCatalogue::GREEN_PASS, DeiCatalogue::paperwork('dei_g1', 8.0));
        self::assertNotContains(DeiCatalogue::GREEN_PASS_V1, DeiCatalogue::paperwork('dei_g1', 8.0));

        self::assertSame(DeiCatalogue::GREEN_PASS_V1, DeiCatalogue::greenPass('2026-12-14 23:59:59'));
        self::assertSame(DeiCatalogue::GREEN_PASS, DeiCatalogue::greenPass('2026-12-15 00:00:00'));
        self::assertSame(DeiCatalogue::GREEN_PASS, DeiCatalogue::greenPass(''));

        $new = self::map(DeiCatalogue::GREEN_PASS);
        self::assertSame([1], array_column($new['sigs'], 'page'));
        self::assertCount(1, FormTemplates::pages(self::formsDir(), DeiCatalogue::GREEN_PASS, $new));
        $old = self::map(DeiCatalogue::GREEN_PASS_V1);
        self::assertCount(2, FormTemplates::pages(self::formsDir(), DeiCatalogue::GREEN_PASS_V1, $old));
        self::assertContains(DeiCatalogue::GREEN_PASS_V1, DeiCatalogue::templates());
    }
}
