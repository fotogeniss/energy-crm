<?php

/**
 * (516) ΗΡΩΝ, Back office 18/12/2026: διάρκεια 24 μήνες στα BLUE MORE, σε ποια
 * τιμολόγια φαίνεται κάθε επαγγελματικό, οι κλίμακες στις σημειώσεις, και το
 * BLUE ZONE MORE BUSINESS για κοινόχρηστο. (518) Το «Τι λέω στον πελάτη».
 *
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Forms;

use EnergyCRM\Domain\Forms\HeronPlans;
use EnergyCRM\Domain\Sales\SalesScript;
use EnergyCRM\Persistence\Schema\Migrations\UpdateHeronDecember2026;
use PHPUnit\Framework\TestCase;

final class HeronDecemberTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    public function testTwentyFourMonthsOnTheBlueMorePlans(): void
    {
        foreach (
            [
                'heron_blue_simple_more_home', 'heron_blue_smart_more_home', 'heron_blue_zone_more_home',
                'heron_blue_smart_more_business', 'heron_blue_zone_more_business', 'heron_blue_zone_more_communal',
            ] as $code
        ) {
            self::assertSame(24, HeronPlans::termMonths($code), $code);
        }

        self::assertNull(HeronPlans::termMonths('heron_blue_zone_home'));
        self::assertNull(HeronPlans::termMonths('heron_basic_home'));
    }

    public function testBasicBusinessLIsForG22AndG23AndTheBlueNeverForG22(): void
    {
        $tariffs = HeronPlans::tariffs();

        self::assertSame(['Γ22', 'Γ23'], $tariffs['heron_basic_business_l']);
        self::assertSame(['Γ21', 'Γ23'], $tariffs['heron_basic_business_s']);

        $blue = ['heron_blue_smart_more_business', 'heron_blue_zone_business', 'heron_blue_zone_more_business'];

        foreach ($blue as $c) {
            self::assertNotContains('Γ22', $tariffs[$c], $c);
        }

        foreach (array_keys($tariffs) as $code) {
            self::assertTrue(HeronPlans::exists($code), $code);
        }
    }

    /**
     * (518) «Τι λέω στον πελάτη» είναι αυτό που λέει ο Back office 18/12, και
     * όχι πράσινο πλαίσιο κάτω από το πρόγραμμα.
     */
    public function testWhatTheSellerSaysIsTheBackOfficeList(): void
    {
        $say = static function (string $code): string {
            $plan = HeronPlans::all()[$code];
            $out  = SalesScript::for([
                'code'         => $code,
                'price_type'   => $plan['priceType'],
                'price_kwh'    => $plan['priceKwh'],
                'fixed_charge' => $plan['fixedCharge'],
            ]);

            return $out['label'] . ' | ' . implode(' | ', array_column($out['lines'], 'text'));
        };

        $zoneMore = $say('heron_blue_zone_more_home');
        self::assertStringContainsString('Σταθερό · 24 μήνες', $zoneMore);
        self::assertStringContainsString('**Σταθερή τιμή για 24 μήνες: 0,139 €/kWh έως 200 kWh τον μήνα**', $zoneMore);
        self::assertStringContainsString('0,189 €/kWh πάνω από 200 kWh τον μήνα', $zoneMore);
        self::assertStringContainsString('(τότε για όλη την κατανάλωση του μήνα)', $zoneMore);
        self::assertStringNotContainsString('12 μήνες', $zoneMore);

        $zone = $say('heron_blue_zone_home');
        self::assertStringContainsString('Σταθερό · 12 μήνες', $zone);
        self::assertStringContainsString('0,149 €/kWh έως 200', $zone);
        self::assertStringContainsString('0,199 €/kWh πάνω', $zone);

        self::assertStringContainsString('0,159 €/kWh έως 200', $say('heron_blue_zone_business'));
        self::assertStringContainsString('0,219 €/kWh πάνω', $say('heron_blue_zone_business'));
        self::assertStringContainsString('0,209 €/kWh πάνω', $say('heron_blue_zone_more_communal'));

        $smart = $say('heron_blue_smart_more_business');
        self::assertStringContainsString('· 24 μήνες', $smart);
        self::assertStringContainsString(
            '**Κλιμακωτό πάγιο**: 7,95 €/μήνα για κατανάλωση έως 150 kWh τον μήνα, 15,90 €/μήνα από 151 kWh και άνω.',
            $smart
        );
        self::assertStringNotContainsString('Πάγιο **7,95', $smart);
        // Σελ. 1: 0,194 με έκπτωση συνέπειας, 0,299 χωρίς.
        self::assertStringContainsString('ο λογαριασμός βγαίνει με 0,299 €/kWh', $smart);
        self::assertStringContainsString('150 kWh ημέρα και 50 kWh νύχτα', $zoneMore);

        self::assertStringContainsString('για 24 μήνες', $say('heron_blue_simple_more_home'));
        self::assertStringContainsString('Τελική χρέωση **0,29883 €/kWh**', $say('heron_basic_home'));
        self::assertStringContainsString('Τελική χρέωση **0,31828 €/kWh**', $say('heron_basic_business_s'));
        self::assertStringContainsString('Τελική χρέωση **0,31928 €/kWh**', $say('heron_basic_business_l'));
        self::assertStringContainsString('κάθε ώρα της ημέρας και κάθε μήνα', $say('heron_happy_hour_home'));
        self::assertStringContainsString('Μόνο για έξυπνο (ευφυή) μετρητή', $say('heron_happy_hour_home'));
        $dynamic = SalesScript::for(['code' => 'heron_happy_hour_home', 'price_type' => 'dynamic']);
        self::assertFalse($dynamic['missing_price']);
        self::assertStringContainsString('αναρτημένες στην ιστοσελίδα', $say('heron_happy_hour_business_l'));
    }

    public function testTheGreenBoxIsGoneForHeron(): void
    {
        $cat = (string) file_get_contents(self::ROOT . '/src/Http/CatalogueController.php');

        self::assertStringContainsString("'program_notes'    => DeiCatalogue::notes(),", $cat);
        self::assertStringNotContainsString('HeronPlans::notes()', $cat);
    }

    public function testTheCommunalPrintsTheBusinessSheet(): void
    {
        $plan = HeronPlans::all()[UpdateHeronDecember2026::COMMUNAL];

        self::assertSame('communal', $plan['category']);
        self::assertSame('heron_blue_zone_more_business', HeronPlans::templateKey(UpdateHeronDecember2026::COMMUNAL));
        self::assertSame(HeronPlans::TAIL_BLUE, HeronPlans::tail(UpdateHeronDecember2026::COMMUNAL));
    }

    public function testTheMigrationRepricesOnlyTheBasicAndIsListed(): void
    {
        $list = (string) file_get_contents(self::ROOT . '/src/Persistence/Schema/MigrationList.php');

        self::assertStringContainsString('new UpdateHeronDecember2026()', $list);
        self::assertSame('0075_update_heron_december_2026', (new UpdateHeronDecember2026())->id());

        foreach (UpdateHeronDecember2026::REPRICED as $code) {
            self::assertStringStartsWith('heron_basic_', $code);
            self::assertGreaterThan(0.29, HeronPlans::all()[$code]['priceKwh']);
        }
    }

    public function testTheFormShowsTermsAndTariffs(): void
    {
        $js   = (string) file_get_contents(self::ROOT . '/public/assets/ecrm-form.js');
        $cat  = (string) file_get_contents(self::ROOT . '/src/Http/CatalogueController.php');
        $term = (string) file_get_contents(self::ROOT . '/src/Infrastructure/ActivationTerm.php');

        self::assertStringContainsString("'program_terms'    => HeronPlans::terms()", $cat);
        self::assertStringContainsString("'program_tariffs'  => HeronPlans::tariffs()", $cat);
        self::assertStringContainsString('function tariffFits(pr)', $js);
        self::assertStringContainsString('function applyProgramTerm()', $js);
        self::assertStringContainsString("field === 'invoice_code'", $js);
        self::assertStringContainsString('HeronPlans::termMonths($row[\'program_code\'])', $term);
    }
}
