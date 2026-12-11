<?php

/**
 * (456) Volton: αίτηση + Ειδικοί Όροι του προγράμματος + Προωθητική.
 * (457) + Γενικοί Όροι, νέα αίτηση, νέα μπλε.
 *
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Forms;

use EnergyCRM\Domain\Forms\FormTemplates;
use EnergyCRM\Domain\Forms\VoltonPaperwork;
use EnergyCRM\Domain\Forms\VoltonPlans;
use PHPUnit\Framework\TestCase;

final class VoltonPaperworkTest extends TestCase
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

    public function testStayAndWinGetsItsTermsAndThePromotion(): void
    {
        self::assertSame(
            ['volton_he', 'volton_go', 'volton_eo_stay_win', 'volton_promo_stay_win_g1_g21'],
            VoltonPaperwork::forProgram('volton_stay_win')
        );
        self::assertSame(
            ['volton_he', 'volton_go', 'volton_eo_stay_win_g21', 'volton_promo_stay_win_g1_g21'],
            VoltonPaperwork::forProgram('volton_stay_win_g21')
        );
        self::assertSame(
            ['volton_he', 'volton_go', 'volton_eo_stay_win_g23', 'volton_promo_stay_win_g23'],
            VoltonPaperwork::forProgram('volton_stay_win_g23')
        );
    }

    public function testAProgramWithoutPromotionGetsOnlyItsTerms(): void
    {
        self::assertSame(
            ['volton_he', 'volton_go', 'volton_eo_yellow_simple_g22'],
            VoltonPaperwork::forProgram('volton_yellow_simple_g22')
        );
    }

    /** Παλιά μπλε, πράσινα, άγνωστο: η αίτηση και οι Γενικοί Όροι. */
    public function testWithoutTermsTheApplicationAndTheGeneralTerms(): void
    {
        self::assertSame(['volton_he', 'volton_go'], VoltonPaperwork::forProgram('volton_blue_flat'));
        self::assertSame(['volton_he', 'volton_go'], VoltonPaperwork::forProgram(''));
    }

    /** (457) Τα νέα μπλε: Ειδικοί Όροι, και Προωθητική μόνο στα Fixed Plus. */
    public function testTheNewBluePlansGetTheirTerms(): void
    {
        self::assertSame(
            ['volton_he', 'volton_go', 'volton_eo_blue_fixed_plus_18m', 'volton_promo_blue_fixed_plus_18m'],
            VoltonPaperwork::forProgram('volton_blue_fixed_plus_18m')
        );
        self::assertSame(
            [
                'volton_he', 'volton_go',
                'volton_eo_blue_fixed_plus_18m_g21', 'volton_promo_blue_fixed_plus_18m_g21',
            ],
            VoltonPaperwork::forProgram('volton_blue_fixed_plus_18m_g21')
        );
        self::assertSame(
            ['volton_he', 'volton_go', 'volton_eo_blue_flat_12m'],
            VoltonPaperwork::forProgram('volton_blue_flat_12m')
        );
        self::assertSame(
            ['volton_he', 'volton_go', 'volton_eo_blue_flat_24m_g21'],
            VoltonPaperwork::forProgram('volton_blue_flat_24m_g21')
        );
        self::assertSame(
            ['volton_he', 'volton_go', 'volton_eo_blue_flat_12m_g21'],
            VoltonPaperwork::forProgram('volton_blue_flat_12m_g21')
        );
    }

    /** K1/K3: ό,τι υπογράφηκε πριν κρατά το χαρτί του. */
    public function testSignedBeforeKeepsTheOldPaper(): void
    {
        self::assertSame(['volton_he_v1'], VoltonPaperwork::forProgram('volton_stay_win', '2026-11-20 10:00:00'));
        self::assertSame(
            ['volton_he_v1', 'volton_eo_stay_win', 'volton_promo_stay_win_g1_g21'],
            VoltonPaperwork::forProgram('volton_stay_win', VoltonPaperwork::FROM)
        );
        // (483) Από την έκδοση 27/11 ως το νέο χαρτί 12/12: η αίτηση v2.
        self::assertSame(
            ['volton_he_v2', 'volton_go', 'volton_eo_stay_win', 'volton_promo_stay_win_g1_g21'],
            VoltonPaperwork::forProgram('volton_stay_win', VoltonPaperwork::EDITION)
        );
    }

    /**
     * (457) Η νέα αίτηση συμπληρώνεται όπως η παλιά. Μόνη διαφορά: η Volton
     * έβαλε το «ΚΙΝΗΤΟ:» αμέσως μετά το «ΤΗΛΕΦΩΝΟ:» του πελάτη, οπότε το
     * σταθερό δεν έχει πια θέση· και ο τόπος γράφεται δίπλα στην υπογραφή.
     */
    public function testTheNewApplicationFillsWhatTheOldOneDid(): void
    {
        $old = array_keys(self::map(VoltonPaperwork::APPLICATION_V1)['fields']);
        $new = array_keys(self::map(VoltonPaperwork::APPLICATION_V2)['fields']);

        self::assertSame(['tilefono_pelati'], array_values(array_diff($old, $new)));
        self::assertSame(['topos_imerominia_aitisis'], array_values(array_diff($new, $old)));
        $pages = FormTemplates::pages(self::formsDir(), VoltonPaperwork::APPLICATION_V2, self::map('volton_he_v2'));
        self::assertCount(2, $pages);
    }

    /**
     * (483) Οι αιτήσεις 12/2026: ό,τι τύπωνε η προηγούμενη, συν το σταθερό
     * τηλέφωνο (ξανά χωριστό από το κινητό) και το κουτί συναίνεσης συνεργατών.
     *
     * @kanonas K7
     */
    public function testTheDecemberApplicationsAddThePartnerConsent(): void
    {
        $old = array_keys(self::map(VoltonPaperwork::APPLICATION_V2)['fields']);
        $new = array_keys(self::map(VoltonPaperwork::APPLICATION)['fields']);

        self::assertSame([], array_values(array_diff($old, $new)));
        self::assertSame(['tilefono_pelati', 'synainesi_synergaton'], array_values(array_diff($new, $old)));

        $gasOld = array_keys(self::map(VoltonPaperwork::GAS_APPLICATION_V1)['fields']);
        $gasNew = array_keys(self::map(VoltonPaperwork::GAS_APPLICATION)['fields']);

        self::assertSame([], array_values(array_diff($gasOld, $gasNew)));
        self::assertSame(['synainesi_synergaton'], array_values(array_diff($gasNew, $gasOld)));

        foreach ([VoltonPaperwork::APPLICATION, VoltonPaperwork::GAS_APPLICATION] as $key) {
            self::assertTrue(self::map($key)['fields']['synainesi_synergaton']['check'], $key);
            self::assertSame(2, self::map($key)['sigs'][0]['page'], $key);
        }

        self::assertCount(3, FormTemplates::pages(self::formsDir(), 'volton_fa', self::map('volton_fa')));
    }

    /** K1: ό,τι υπογράφηκε πριν το νέο χαρτί κρατά το παλιό, και δεν ρωτιέται η συναίνεση. */
    public function testSignedBeforeTheDecemberPaperKeepsIt(): void
    {
        $before = '2026-12-11 18:00:00';

        self::assertSame(['volton_he_v2', 'volton_go'], VoltonPaperwork::forProgram('', $before));
        self::assertSame(['volton_he', 'volton_go'], VoltonPaperwork::forProgram('', VoltonPaperwork::CONSENT_FROM));
        self::assertSame('volton_fa_v1', VoltonPaperwork::gasApplication($before));
        self::assertSame('volton_fa', VoltonPaperwork::gasApplication(''));
        self::assertFalse(VoltonPaperwork::asksPartnerConsent($before));
        self::assertTrue(VoltonPaperwork::asksPartnerConsent(''));
        self::assertTrue(VoltonPaperwork::asksPartnerConsent(VoltonPaperwork::CONSENT_FROM));
    }

    /** Κάθε πρόγραμμα με όρους υπάρχει στον κατάλογο, αλλιώς δεν θα το διάλεγε κανείς. */
    public function testEveryProgramWithTermsIsInTheCatalogue(): void
    {
        foreach (VoltonPaperwork::programsWithTerms() as $code) {
            self::assertTrue(VoltonPlans::exists($code), $code);
        }
    }

    /** Σελίδες Letter (οι Γενικοί Όροι 5 σελίδες 215,9 × 303), υπογραφή και τόπος/ημερομηνία στην τελευταία σελίδα. */
    public function testEverySheetIsOnDiskWithASignature(): void
    {
        foreach (VoltonPaperwork::templates() as $key) {
            $map   = self::map($key);
            $pages = FormTemplates::pages(self::formsDir(), $key, $map);

            self::assertNotSame([], $pages, $key);

            // Οι αιτήσεις (ρεύμα και αέριο, όλες οι εκδόσεις) είναι A4.
            $applications = [
                VoltonPaperwork::APPLICATION, VoltonPaperwork::APPLICATION_V1, VoltonPaperwork::APPLICATION_V2,
                VoltonPaperwork::GAS_APPLICATION, VoltonPaperwork::GAS_APPLICATION_V1,
            ];

            if (in_array($key, $applications, true)) {
                continue;
            }

            self::assertSame(215.9, $map['page_w'], $key);
            self::assertSame($key === VoltonPaperwork::GENERAL_TERMS ? 303.0 : 279.4, $map['page_h'], $key);
            self::assertCount(1, $map['sigs'], $key);
            self::assertSame(count($pages), $map['sigs'][0]['page'], $key);
            self::assertNotSame([], $map['fields'], $key);
        }

        self::assertCount(5, FormTemplates::pages(self::formsDir(), 'volton_go', self::map('volton_go')));
    }
}
