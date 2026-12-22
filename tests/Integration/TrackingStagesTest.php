<?php

/**
 * (525) Η σελίδα παρακολούθησης έδειχνε «✓ Αποστολή SIM» σε πελάτη ρεύματος.
 * Το βήμα υπάρχει μόνο όταν η αίτηση έχει γραμμή κινητής.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use ECRM_Tracking;
use EnergyCRM\Domain\Contract\ContractStatus;

final class TrackingStagesTest extends IntegrationTestCase
{
    public function testOnlyAMobileApplicationHasTheSimStep(): void
    {
        self::assertContains('Αποστολή SIM', ECRM_Tracking::stages(true));
        self::assertNotContains('Αποστολή SIM', ECRM_Tracking::stages(false));
    }

    public function testEachStatusPointsAtTheSameStepWithAndWithoutTheSimStep(): void
    {
        $steps = [
            'registration'       => 'Καταχώρηση',
            'awaiting_signature' => 'Περιμένει υπογραφή',
            'to_finalisation'    => 'Οριστικοποίηση',
            'thalis_confirmed'   => 'Οριστικοποίηση',
            'active'             => 'Ενεργοποίηση',
        ];

        foreach ($steps as $status => $step) {
            foreach ([true, false] as $mobile) {
                self::assertSame($step, ECRM_Tracking::stages($mobile)[ECRM_Tracking::stage_index($status, $mobile)]);
            }
        }

        self::assertSame(
            'Οριστικοποίηση',
            ECRM_Tracking::stages(false)[ECRM_Tracking::stage_index('signature_complete', false)]
        );
        self::assertSame('Αποστολή SIM', ECRM_Tracking::stages(true)[ECRM_Tracking::stage_index('awaiting_sim', true)]);
    }

    public function testEveryStatusFallsInsideTheJourney(): void
    {
        foreach (ContractStatus::cases() as $status) {
            foreach ([true, false] as $mobile) {
                self::assertLessThan(
                    count(ECRM_Tracking::stages($mobile)),
                    ECRM_Tracking::stage_index($status->value, $mobile),
                    $status->value
                );
            }
        }
    }
}
