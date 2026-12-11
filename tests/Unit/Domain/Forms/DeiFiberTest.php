<?php

/**
 * (481) ΔΕΗ Fiber: οι τιμές είναι αυτές που τυπώνουν τα 24 έντυπα.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Forms;

use EnergyCRM\Domain\Forms\DeiFiber;
use EnergyCRM\Persistence\Schema\Migrations\SeedDeiFiber;
use PHPUnit\Framework\TestCase;

final class DeiFiberTest extends TestCase
{
    /**
     * Η σελίδα 3 κάθε εντύπου (12/2026): τελική τιμή και τιμή μετά τη λήξη,
     * χωρίς και με Στατική IP. Ο Repeater δεν αλλάζει τη μηνιαία.
     *
     * @kanonas K7
     */
    public function testThePricesAreTheOnesThePaperPrints(): void
    {
        $paper = [
            'dei_fiber_500'         => ['17,90 €', '50,00 €', '20,90 €', '53,00 €'],
            'dei_fiber_500_voice'   => ['21,90 €', '54,00 €', '24,90 €', '57,00 €'],
            'dei_fiber_500_bundle'  => ['31,90 €', '64,00 €', '34,90 €', '67,00 €'],
            'dei_fiber_2500'        => ['52,90 €', '80,00 €', '55,90 €', '83,00 €'],
            'dei_fiber_2500_voice'  => ['56,90 €', '84,00 €', '59,90 €', '87,00 €'],
            'dei_fiber_2500_bundle' => ['66,90 €', '94,00 €', '69,90 €', '97,00 €'],
        ];

        self::assertSame(array_keys($paper), array_keys(DeiFiber::all()));

        foreach ($paper as $code => [$offer, $after, $offerStatic, $afterStatic]) {
            self::assertSame($offer, DeiFiber::euro((int) DeiFiber::offer($code, false)), $code);
            self::assertSame($after, DeiFiber::euro((int) DeiFiber::after($code, false)), $code);
            self::assertSame($offerStatic, DeiFiber::euro((int) DeiFiber::offer($code, true)), $code);
            self::assertSame($afterStatic, DeiFiber::euro((int) DeiFiber::after($code, true)), $code);
        }
    }

    public function testEachChoicePointsToOneOfTheTwentyFourSheets(): void
    {
        $sheets = [];

        foreach (array_keys(DeiFiber::all()) as $code) {
            foreach ([false, true] as $static) {
                foreach ([false, true] as $repeater) {
                    $sheets[] = DeiFiber::sheet($code, $static, $repeater);
                }
            }
        }

        self::assertCount(24, array_unique($sheets));
        self::assertSame('dei_fiber_500_voice_s_r', DeiFiber::sheet('dei_fiber_500_voice', true, true));
        self::assertNull(DeiFiber::sheet('dei_enter', false, false));
        self::assertNull(DeiFiber::offer('dei_enter', false));
    }

    public function testOnlyTheVoicePlansAskAboutTheLandline(): void
    {
        self::assertFalse(DeiFiber::hasVoice('dei_fiber_500'));
        self::assertTrue(DeiFiber::hasVoice('dei_fiber_500_voice'));
        self::assertTrue(DeiFiber::hasVoice('dei_fiber_2500_bundle'));
        self::assertFalse(DeiFiber::hasVoice('dei_enter'));
    }

    /** Οι κωδικοί χωρούν στη στήλη programs.code (VARCHAR 32). */
    public function testTheCodesFitTheColumn(): void
    {
        foreach (array_keys(DeiFiber::all()) as $code) {
            self::assertLessThanOrEqual(32, strlen($code));
        }

        self::assertLessThanOrEqual(8, strlen(DeiFiber::ENERGY));
    }

    public function testTheProviderKeepsWhatItSoldAndGainsInternetOnce(): void
    {
        self::assertSame('power,gas,internet', SeedDeiFiber::withInternet('power,gas'));
        self::assertSame('power,gas,internet', SeedDeiFiber::withInternet('power, gas,internet'));
        self::assertSame('internet', SeedDeiFiber::withInternet(''));
    }
}
