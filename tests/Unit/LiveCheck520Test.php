<?php

/**
 * (520) Έλεγχος του live 21/12/2026: διάρκεια προγράμματος για κάθε πάροχο,
 * μηδενική εγγύηση ΗΡΩΝ με πάγια εντολή, ονόματα στο κινητό, διευθύνσεις
 * Εκπαίδευσης και Εφαρμογής.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit;

use EnergyCRM\Domain\Forms\ProgramTerm;
use EnergyCRM\Domain\Guarantee\HeronGuarantee;
use EnergyCRM\Domain\Sales\SalesScript;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LiveCheck520Test extends TestCase
{
    /** @return iterable<array{string, int|null}> */
    public static function terms(): iterable
    {
        yield ['volton_blue_flat_24m', 24];
        yield ['volton_blue_flat_24m_g21', 24];
        yield ['volton_blue_fixed_plus_18m', 18];
        yield ['volton_blue_smart', 18];
        yield ['volton_blue_smart_m', 18];
        yield ['volton_blue_flat_12m', 12];
        yield ['protergia_value_sure5_12m', 12];
        yield ['protergia_epag3_sure12m_2', 12];
        yield ['dei_myhome_gascontrol', 18];
        yield ['dei_mybuilding_gasbenefit', 24];
        yield ['heron_blue_zone_more_home', 24];
        yield ['heron_blue_zone_home', null];
        yield ['volton_yellow_zero', null];
        yield ['', null];
    }

    #[DataProvider('terms')]
    public function testEveryProviderHasItsOwnTerm(string $code, ?int $months): void
    {
        self::assertSame($months, ProgramTerm::months($code), $code);
    }

    public function testTheSellerSaysTheRealTerm(): void
    {
        $out = SalesScript::for([
            'code' => 'volton_blue_flat_24m', 'price_type' => 'fixed', 'price_kwh' => 0.155, 'fixed_charge' => 9.9,
        ]);

        self::assertSame('Σταθερό · 24 μήνες', $out['label']);
        self::assertStringContainsString('για 24 μήνες', $out['lines'][0]['text']);
    }

    public function testHeronAsksNoGuaranteeWithAStandingOrder(): void
    {
        foreach (['home', 'business', 'communal'] as $category) {
            $out = HeronGuarantee::suggest(35.0, $category, 'change_provider', 'standing_order');
            self::assertSame(0.0, $out['amount'] ?? null, $category);
        }

        self::assertSame(50.0, HeronGuarantee::suggest(8.0, 'home', 'change_provider', 'bank')['amount'] ?? null);
    }

    public function testTheNameKeepsItsWidthOnAPhoneAndTheAddressesOpen(): void
    {
        $root = dirname(__DIR__, 2) . '/public/assets/';
        $css  = (string) file_get_contents($root . 'ecrm-signature.css');
        $js   = (string) file_get_contents($root . 'ecrm-app.js');

        self::assertStringContainsString('.sig-crow__st { grid-column: 2; flex-flow: row wrap;', $css);
        self::assertStringContainsString("'profile','training','install'];", $js);
    }
}
