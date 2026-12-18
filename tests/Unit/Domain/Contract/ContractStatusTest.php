<?php

/**
 * Το μοντέλο καταστάσεων της 05/10/2026: δύο λίστες (ρεύμα/αέριο, κινητή),
 * ελεύθερη κίνηση στις ενδιάμεσες, μία «Ακυρώθηκε».
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Contract;

use EnergyCRM\Domain\Contract\ContractStatus;
use EnergyCRM\Domain\Contract\StatusTrack;
use PHPUnit\Framework\TestCase;

final class ContractStatusTest extends TestCase
{
    public function testTheSlugsMatchWhatIsStoredInTheDatabase(): void
    {
        self::assertSame('awaiting_signature', ContractStatus::AwaitingSignature->value);
        self::assertSame('presale', ContractStatus::Presale->value);
        self::assertSame('awaiting_sim', ContractStatus::AwaitingSim->value);
        self::assertSame('cancelled', ContractStatus::Cancelled->value);
    }

    public function testEveryStatusHasALabel(): void
    {
        foreach (ContractStatus::cases() as $status) {
            self::assertNotSame('', $status->label(), $status->value . ' has no label');
        }
    }

    /** Η λίστα του ρεύματος, με τη σειρά του χαρτιού του ιδιοκτήτη. */
    public function testThePowerListIsThePaperOne(): void
    {
        self::assertSame(
            [
                'Πρόχειρο', 'Presale', 'Καταχώρηση', 'Αναμονή υπογραφής', 'Προς οριστικοποίηση',
                'Οριστικοποίηση', 'Επιβεβαίωση ΘΑΛΗΣ', 'Απόρριψη ΘΑΛΗΣ', 'Εκκρεμότητα',
                'Επανέλεγχος', 'Ενεργός', 'Closed', 'Ακυρώθηκε',
            ],
            self::labelsOf(StatusTrack::POWER)
        );
    }

    public function testGasIsPowerWithoutThalis(): void
    {
        $power = self::labelsOf(StatusTrack::POWER);
        $gas   = self::labelsOf(StatusTrack::GAS);

        self::assertSame(
            array_values(array_diff($power, ['Επιβεβαίωση ΘΑΛΗΣ', 'Απόρριψη ΘΑΛΗΣ'])),
            $gas
        );
    }

    /** Η λίστα της κινητής Orizon, με τη σειρά του χαρτιού. */
    public function testTheMobileListIsThePaperOne(): void
    {
        self::assertSame(
            [
                'Πρόχειρο', 'Presale', 'Καταχώρηση', 'Αναμονή υπογραφής', 'Ολοκλήρωση υπογραφής',
                'Αναμονή παράδοσης SIM', 'Παράδοση SIM', 'Οριστικοποίηση', 'Εκκρεμότητα',
                'Οφειλή', 'Ενεργός', 'For review', 'MP reject', 'Closed', 'Ακυρώθηκε',
            ],
            self::labelsOf(StatusTrack::MOBILE)
        );
    }

    public function testNothingLeavesCancelled(): void
    {
        self::assertTrue(ContractStatus::Cancelled->isTerminal());
        self::assertSame([], ContractStatus::Cancelled->allowedNext());
    }

    public function testCancelledIsTheOnlyTerminalAndTheOnlyCancellation(): void
    {
        foreach (ContractStatus::cases() as $status) {
            $expected = $status === ContractStatus::Cancelled;

            self::assertSame($expected, $status->isTerminal(), $status->value);
            self::assertSame($expected, $status->isCancellation(), $status->value);
        }
    }

    public function testNoStatusEverReturnsToDraft(): void
    {
        foreach (ContractStatus::cases() as $status) {
            self::assertFalse(
                $status->canMoveTo(ContractStatus::Draft),
                $status->value . ' must not return to draft'
            );
        }
    }

    public function testADraftCanOnlyBeSubmittedOrCancelled(): void
    {
        self::assertSame(
            [ContractStatus::Presale, ContractStatus::Registration, ContractStatus::Cancelled],
            ContractStatus::Draft->allowedNext()
        );
    }

    /** Επιλογή του ιδιοκτήτη: ελεύθερα ανάμεσα στις ενδιάμεσες. */
    public function testEveryIntermediateReachesEveryOtherAndActiveAndCancelled(): void
    {
        foreach (ContractStatus::cases() as $from) {
            if (! $from->isIntermediate()) {
                continue;
            }

            foreach (ContractStatus::cases() as $to) {
                // (517) Στο Closed μπαίνει μόνο από το Ενεργός.
                if ($to === $from || $to === ContractStatus::Draft || $to === ContractStatus::Closed) {
                    continue;
                }

                self::assertTrue($from->canMoveTo($to), $from->value . ' -> ' . $to->value);
            }
        }
    }

    /** Η παλιά Διακοπή: μια Ενεργός ακυρώνεται, και διορθώνεται προς τα πίσω. */
    public function testActiveCanBeCancelledOrCorrected(): void
    {
        self::assertTrue(ContractStatus::Active->canMoveTo(ContractStatus::Cancelled));
        self::assertTrue(ContractStatus::Active->canMoveTo(ContractStatus::Finalisation));
        self::assertTrue(ContractStatus::exitsActive(ContractStatus::Active, ContractStatus::Cancelled));
    }

    public function testTheTrackFiltersTheNextSteps(): void
    {
        $power = ContractStatus::Finalisation->allowedNextFor(StatusTrack::POWER);

        self::assertContains(ContractStatus::ThalisConfirmed, $power);
        self::assertNotContains(ContractStatus::SimDelivered, $power);

        $mobile = ContractStatus::Finalisation->allowedNextFor(StatusTrack::MOBILE);

        self::assertContains(ContractStatus::SimDelivered, $mobile);
        self::assertNotContains(ContractStatus::ThalisConfirmed, $mobile);
    }

    /** (384) Η λίστα και η καρτέλα παίρνουν τις επόμενες από το ίδιο σημείο. */
    public function testNextSlugsForFollowTheRowsTrack(): void
    {
        self::assertSame(
            ['presale', 'registration', 'cancelled'],
            ContractStatus::nextSlugsFor(['status' => 'draft', 'energy_type' => 'power'])
        );
        self::assertSame([], ContractStatus::nextSlugsFor(['status' => 'cancelled']));

        $power  = ContractStatus::nextSlugsFor(['status' => 'presale', 'energy_type' => 'power']);
        $mobile = ContractStatus::nextSlugsFor(['status' => 'presale', 'energy_type' => 'mobile']);

        self::assertContains('thalis_confirmed', $power);
        self::assertNotContains('thalis_confirmed', $mobile);
        self::assertContains('awaiting_sim', $mobile);
        self::assertNotContains('presale', $power, 'όχι η ίδια κατάσταση');
        self::assertNotContains('draft', $power, 'ποτέ πίσω στο πρόχειρο');
    }

    /** Άγνωστη κατάσταση: όλες, όπως η καρτέλα πριν, ώστε να μη «παγώνει». */
    public function testNextSlugsForAnUnknownStatusOffersEverything(): void
    {
        self::assertSame(
            array_keys(ContractStatus::labels()),
            ContractStatus::nextSlugsFor(['status' => 'signed'])
        );
    }

    /** (517) Πληρωτέα: Επιβεβαίωση ΘΑΛΗΣ (προσωρινά), Ενεργός και Closed. */
    public function testThalisActiveAndClosedArePayable(): void
    {
        $payable = [ContractStatus::ThalisConfirmed, ContractStatus::Active, ContractStatus::Closed];

        foreach (ContractStatus::cases() as $status) {
            self::assertSame(in_array($status, $payable, true), $status->isPayable(), $status->value);
        }

        self::assertTrue(ContractStatus::ThalisConfirmed->isProvisionallyPayable());
        self::assertFalse(ContractStatus::Active->isProvisionallyPayable());
        self::assertSame(['active', 'closed'], ContractStatus::lastingPayableValues());
        self::assertSame(['thalis_confirmed'], ContractStatus::provisionalPayableValues());
        self::assertSame(['thalis_rejected', 'cancelled'], ContractStatus::losingValues());
    }

    /** (517) Closed: μόνο από Ενεργός, και πίσω μόνο σε Ενεργός ή ακύρωση. */
    public function testClosedFollowsActiveOnly(): void
    {
        self::assertTrue(ContractStatus::Active->canMoveTo(ContractStatus::Closed));
        self::assertFalse(ContractStatus::Finalisation->canMoveTo(ContractStatus::Closed));
        self::assertFalse(ContractStatus::ThalisConfirmed->canMoveTo(ContractStatus::Closed));
        self::assertSame([ContractStatus::Active, ContractStatus::Cancelled], ContractStatus::Closed->allowedNext());
        self::assertFalse(ContractStatus::Closed->isIntermediate());
        self::assertFalse(ContractStatus::exitsActive(ContractStatus::Active, ContractStatus::Closed));
        self::assertTrue(ContractStatus::exitsActive(ContractStatus::Closed, ContractStatus::Cancelled));
        self::assertNotContains('closed', ContractStatus::intermediateValues());
    }

    public function testExitsActiveIsTrueOnlyWhenLeavingActive(): void
    {
        self::assertTrue(ContractStatus::exitsActive(ContractStatus::Active, ContractStatus::Finalisation));
        self::assertFalse(ContractStatus::exitsActive(ContractStatus::Active, ContractStatus::Active));
        self::assertFalse(ContractStatus::exitsActive(ContractStatus::Finalisation, ContractStatus::Active));
    }

    public function testAnUnknownSlugResolvesToNothing(): void
    {
        self::assertNull(ContractStatus::tryFromSlug('nonsense'));
        self::assertNull(ContractStatus::tryFromSlug('terminated'));
        self::assertNull(ContractStatus::tryFromSlug(null));
        self::assertSame(ContractStatus::Active, ContractStatus::tryFromSlug('active'));
    }

    public function testLabelsCoverEveryCase(): void
    {
        self::assertCount(count(ContractStatus::cases()), ContractStatus::labels());
    }

    /** @return list<string> */
    private static function labelsOf(string $track): array
    {
        return array_map(
            static fn (ContractStatus $s): string => $s->label(),
            ContractStatus::forTrack($track)
        );
    }
}
