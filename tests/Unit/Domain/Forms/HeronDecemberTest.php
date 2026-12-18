<?php

/**
 * (516) ΗΡΩΝ, Back office 18/12/2026: διάρκεια 24 μήνες στα BLUE MORE, σε ποια
 * τιμολόγια φαίνεται κάθε επαγγελματικό, οι κλίμακες στις σημειώσεις, και το
 * BLUE ZONE MORE BUSINESS για κοινόχρηστο.
 *
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Forms;

use EnergyCRM\Domain\Forms\HeronPlans;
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

    public function testNotesCarryTheTiersAndTheSteppedFixedCharge(): void
    {
        $notes = HeronPlans::notes();

        self::assertStringContainsString('0,139 €/kWh', $notes['heron_blue_zone_more_home']);
        self::assertStringContainsString('0,199 €/kWh', $notes['heron_blue_zone_more_home']);
        self::assertStringContainsString('0,219 €/kWh', $notes['heron_blue_zone_business']);
        self::assertStringContainsString('0,209 €/kWh', $notes['heron_blue_zone_more_business']);
        self::assertStringContainsString('15,90 €/μήνα', $notes['heron_blue_smart_more_home']);
        self::assertStringContainsString('κάθε ώρα', $notes['heron_happy_hour_home']);
        self::assertSame(0.149, HeronPlans::all()['heron_blue_zone_home']['priceKwh']);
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
