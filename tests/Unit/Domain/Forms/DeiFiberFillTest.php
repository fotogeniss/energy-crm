<?php

/**
 * (482) ΔΕΗ Fiber: τι τυπώνει η Συνοπτική Σύμβαση και σε ποια φύλλα.
 *
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Forms;

use EnergyCRM\Domain\Forms\DeiFiber;
use EnergyCRM\Domain\Forms\DeiFiberFill;
use EnergyCRM\Domain\Forms\FormTemplates;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeiFiberFillTest extends TestCase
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

    public function testTheSheetsFollowThePlanAndTheTwoOptions(): void
    {
        self::assertSame(
            ['dei_fiber_a', 'dei_fiber_500_voice_s', 'dei_fiber_p4_500', 'dei_fiber_b', 'dei_fiber_terms_voice'],
            DeiFiber::paperwork('dei_fiber_500_voice', true, false)
        );
        self::assertSame(
            ['dei_fiber_a', 'dei_fiber_2500_r', 'dei_fiber_p4_2500', 'dei_fiber_b', 'dei_fiber_terms_only'],
            DeiFiber::paperwork('dei_fiber_2500', false, true)
        );
        self::assertSame([], DeiFiber::paperwork('dei_myhome_enter', false, false));
        self::assertCount(30, array_unique(DeiFiber::templates()));
    }

    /** @return iterable<string, array{string}> */
    public static function templates(): iterable
    {
        foreach (DeiFiber::templates() as $key) {
            yield $key => [$key];
        }
    }

    /** Σελ. 1-2 και 5-6: δύο σελίδες· σελ. 3 και 4: μία· Όροι 7 και 10. */
    #[DataProvider('templates')]
    public function testEverySheetIsOnDiskWithItsPages(string $key): void
    {
        $expected = match ($key) {
            DeiFiber::SHEET_FRONT, DeiFiber::SHEET_BACK => 2,
            DeiFiber::TERMS_ONLY => 7,
            DeiFiber::TERMS_VOICE => 10,
            default => 1,
        };

        self::assertSame('dei', FormTemplates::provider($key));
        self::assertCount($expected, FormTemplates::pages(self::formsDir(), $key, self::map($key)), $key);
    }

    public function testOnlyTheLastPageIsSignedAndTheTermsArePrintOnly(): void
    {
        self::assertSame([2], array_column(self::map(DeiFiber::SHEET_BACK)['sigs'], 'page'));
        self::assertArrayNotHasKey('sigs', self::map(DeiFiber::SHEET_FRONT));
        self::assertTrue(self::map(DeiFiber::TERMS_ONLY)['print_only']);
        self::assertTrue(self::map(DeiFiber::TERMS_VOICE)['print_only']);
    }

    /** Κάθε τιμή που βγάζει το DeiFiberFill έχει θέση σε κάποιο φύλλο. */
    public function testEveryValueHasAPlaceOnPaper(): void
    {
        $placed = [];
        foreach (DeiFiber::templates() as $key) {
            $placed += self::map($key)['fields'];
        }

        foreach (array_keys(DeiFiberFill::values([], [])) as $field) {
            self::assertArrayHasKey($field, $placed, $field);
        }
    }

    public function testVoiceAndPortingTickOnlyWhatTheSellerChose(): void
    {
        $x = [
            'fiber_call_detail' => 'yes', 'fiber_port' => 'yes', 'fiber_port_owner' => 'no',
            'fiber_port_number' => '2101234567', 'fiber_owner_first' => 'ΕΛΕΝΗ', 'fiber_cap' => '120',
            'fiber_art11' => 'no', 'fiber_directories' => 'no', 'fiber_own_router' => 'yes',
        ];
        $c = [
            'program_code' => 'dei_fiber_500_voice',
            'birth_date'   => '1985-03-07',
            'created_at'   => '2026-12-10 11:00:00',
        ];

        $v = DeiFiberFill::values($x, $c);

        self::assertSame('X', $v['fiber_analysi_pliris']);
        self::assertSame('', $v['fiber_analysi_synoptiki']);
        self::assertSame('X', $v['fiber_port']);
        self::assertSame('X', $v['fiber_owner_oxi']);
        self::assertSame('ΕΛΕΝΗ', $v['fiber_owner_first']);
        self::assertSame('X', $v['fiber_cap_120']);
        self::assertSame('', $v['fiber_cap_80']);
        self::assertSame('X', $v['fiber_art11_oxi']);
        self::assertSame('X', $v['fiber_no_directory']);
        self::assertSame('X', $v['fiber_own_router']);
        self::assertSame(['07', '03', '1985'], [$v['fiber_gen_d'], $v['fiber_gen_m'], $v['fiber_gen_y']]);
        self::assertSame(['10', '12', '2026'], [$v['fiber_imera'], $v['fiber_minas'], $v['fiber_etos']]);

        // Χωρίς τηλεφωνία: ούτε ανάλυση κλήσεων ούτε φορητότητα, ό,τι κι αν έμεινε στο extra.
        $only = DeiFiberFill::values($x, ['program_code' => 'dei_fiber_500']);
        self::assertSame('', $only['fiber_analysi_pliris'] . $only['fiber_analysi_synoptiki']);
        self::assertSame('', $only['fiber_port'] . $only['fiber_port_number'] . $only['fiber_owner_first']);
    }

    public function testDatesInBothWaysTheyAreStored(): void
    {
        self::assertSame(['07', '03', '1985'], DeiFiberFill::dateParts('07/03/1985'));
        self::assertSame(['07', '03', '1985'], DeiFiberFill::dateParts('7.3.1985'));
        self::assertSame(['', '', ''], DeiFiberFill::dateParts('χθες'));
    }
}
