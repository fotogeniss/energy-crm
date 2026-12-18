<?php

/**
 * (499) ΗΡΩΝ: είκοσι έξι προγράμματα (21 ρεύματος, 5 αερίου), καθένα με το έντυπό του (σελίδες
 * 1–3) και τους Γενικούς Όρους της οικογένειας του (σελίδες 4–7) ως `tail`.
 *
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Forms;

use EnergyCRM\Domain\Forms\FormTemplates;
use EnergyCRM\Domain\Forms\HeronPlans;
use PHPUnit\Framework\TestCase;

final class HeronPlansTest extends TestCase
{
    private const FORMS = __DIR__ . '/../../../../assets/forms';

    public function testTheTwentySixProgramsOfTheSixEmailsAndTheCommunal(): void
    {
        $categories = array_count_values(array_column(HeronPlans::all(), 'category'));

        // (516) +1: το BLUE ZONE MORE BUSINESS και για κοινόχρηστο Γ21.
        self::assertCount(27, HeronPlans::codes());
        self::assertSame(['home' => 14, 'business' => 12, 'communal' => 1], $categories);
        self::assertCount(5, array_filter(HeronPlans::all(), static fn (array $p): bool => $p['energyType'] === 'gas'));
    }

    public function testPricesAreThoseOfPageOne(): void
    {
        $expected = [
            // (516) Back office 18/12: η τελική χρέωση.
            'heron_basic_home'               => [5.00, 0.29883, 'special'],
            'heron_basic_business_s'         => [5.00, 0.31828, 'special'],
            'heron_basic_business_l'         => [5.00, 0.31928, 'special'],
            'heron_blue_simple_more_home'    => [0.00, 0.235, 'fixed'],
            'heron_blue_zone_business'       => [14.90, 0.159, 'fixed'],
            'heron_blue_smart_more_business' => [7.95, 0.194, 'fixed'],
            // Ανά ώρα / ανά μήνα: κανένας φτιαχτός αριθμός.
            'heron_happy_hour_home'             => [null, null, 'dynamic'],
            'heron_happy_hour_forall_business' => [null, null, 'variable'],
            'heron_yellow_free_student'         => [null, null, 'variable'],
            'heron_yellow_one_business_s'       => [5.00, 0.139, 'variable'],
            'heron_yellow_plus_business_l'      => [null, null, 'variable'],
            'heron_gas_max_home'                => [4.30, null, 'variable'],
            'heron_gas_blue_more_home'          => [14.90, 0.056, 'fixed'],
            'heron_gas_pass'                    => [3.40, null, 'variable'],
        ];

        foreach ($expected as $code => $row) {
            $plan = HeronPlans::all()[$code];

            self::assertSame($row, [$plan['fixedCharge'], $plan['priceKwh'], $plan['priceType']], $code);
        }
    }

    public function testEveryCodeFitsTheColumnAndIsAFormKey(): void
    {
        foreach (HeronPlans::codes() as $code) {
            self::assertLessThanOrEqual(32, strlen($code), $code . ' > VARCHAR(32)');
            self::assertSame(HeronPlans::SLUG, FormTemplates::provider($code), $code);
            self::assertSame(HeronPlans::SLUG, FormTemplates::provider(HeronPlans::templateKey($code)), $code);
        }

        self::assertSame('', HeronPlans::templateKey('Σταθερό Οικιακό'));
        self::assertSame('', HeronPlans::tail('unknown'));
    }

    public function testEachSheetHasThreePagesAndTheFamilyTerms(): void
    {
        foreach (HeronPlans::codes() as $code) {
            $sheet = HeronPlans::templateKey($code);
            $map   = $this->map($sheet);

            self::assertIsArray($map, $code);
            self::assertSame(HeronPlans::tail($code), FormTemplates::tail($sheet, $map), $code);
            self::assertCount(self::layout($code)[0], FormTemplates::pagePaths(self::FORMS, $sheet, $map), $code);
        }
    }

    public function testTheCustomerSignsWhereTheFormAsks(): void
    {
        foreach (HeronPlans::codes() as $code) {
            $map   = $this->map(HeronPlans::templateKey($code));
            $pages = array_map(static fn (array $s): int => (int) $s['page'], $map['sigs']);

            // Η «ΥΠΟΓΡΑΦΗ ΕΚΠΡΟΣΩΠΟΥ» της σελίδας 2 είναι του πωλητή: μένει κενή.
            self::assertSame(self::layout($code)[1], $pages, $code);
        }
    }

    /** Οι Γενικοί Όροι των YELLOW είναι οι ίδιες εικόνες με υπάρχοντες. */
    public function testYellowSharesTheTermsItWasSentWith(): void
    {
        self::assertSame(HeronPlans::TAIL_BLUE, HeronPlans::tail('heron_yellow_free_home'));
        self::assertSame(HeronPlans::TAIL_BLUE, HeronPlans::tail('heron_yellow_free_business'));
        self::assertSame(HeronPlans::TAIL_HAPPY_HOUR_FOR_ALL, HeronPlans::tail('heron_yellow_free_student'));
        self::assertSame(HeronPlans::TAIL_HAPPY_HOUR_FOR_ALL, HeronPlans::tail('heron_yellow_one_home'));
        self::assertSame(HeronPlans::TAIL_HAPPY_HOUR_FOR_ALL, HeronPlans::tail('heron_yellow_plus_business_l'));
    }

    public function testEveryFieldIsAValueTheFormFillProduces(): void
    {
        $source = (string) file_get_contents(__DIR__ . '/../../../../includes/class-ecrm-formfill.php');

        foreach (HeronPlans::codes() as $code) {
            $map = $this->map(HeronPlans::templateKey($code));

            foreach (array_keys($map['fields']) as $field) {
                self::assertStringContainsString("'" . $field . "'", $source, $code . ': ' . $field);
            }
        }
    }

    public function testCompanyAndPersonNeverPrintOnTheSameLine(): void
    {
        $map = $this->map('heron_blue_zone_business');

        self::assertSame('not_company', $map['fields']['onomateponymo_pelati'][0]['when']);
        self::assertSame('company', $map['fields']['eponymia_etaireias'][0]['when']);
        self::assertSame('company', $map['fields']['onomateponymo_ekprosopou'][0]['when']);
    }

    /**
     * Σελίδες και σελίδες υπογραφής πελάτη, ανά είδος εντύπου.
     *
     * @return array{0: int, 1: list<int>}
     */
    private static function layout(string $code): array
    {
        if (str_starts_with($code, 'heron_gas_')) {
            return [4, [1, 2, 4]];
        }

        if (str_starts_with($code, 'heron_happy_hour_') && ! str_contains($code, 'forall')) {
            return [8, [1, 2, 2, 4, 7]];
        }

        return [7, [1, 2, 2, 3, 6]];
    }

    /** @return array<string, mixed> */
    private function map(string $code): array
    {
        $map = json_decode((string) file_get_contents(FormTemplates::mapPath(self::FORMS, $code)), true);

        return is_array($map) ? $map : [];
    }
}
