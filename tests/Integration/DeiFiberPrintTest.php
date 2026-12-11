<?php

/**
 * (482) Αίτηση internet της ΔΕΗ: τυπώνει τα φύλλα ΔΕΗ Fiber, όχι την αίτηση ρεύματος.
 *
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use ECRM_FormFill;

final class DeiFiberPrintTest extends IntegrationTestCase
{
    public function testTheInternetApplicationPrintsTheFiberSheets(): void
    {
        $keys = ECRM_FormFill::template_keys([
            'provider_name' => 'ΔΕΗ',
            'energy_type'   => 'internet',
            'program_code'  => 'dei_fiber_2500_bundle',
            'extra_json'    => '{"fiber_static":"yes","fiber_repeater":"yes"}',
        ]);

        self::assertSame(
            ['dei_fiber_a', 'dei_fiber_2500_bundle_s_r', 'dei_fiber_p4_2500', 'dei_fiber_b', 'dei_fiber_terms_voice'],
            $keys
        );
    }

    public function testTheFiberValuesReachTheSheet(): void
    {
        $v = ECRM_FormFill::values([
            'energy_type'  => 'internet',
            'program_code' => 'dei_fiber_500',
            'extra_json'   => '{"fiber_cap":"none","fiber_street":"ΕΡΜΟΥ"}',
        ]);

        self::assertSame('X', $v['fiber_cap_none']);
        self::assertSame('ΕΡΜΟΥ', $v['fiber_street']);
    }
}
