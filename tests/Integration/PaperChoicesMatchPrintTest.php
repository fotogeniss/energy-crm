<?php

/**
 * (484) Ό,τι τσεκάρει ο συνεργάτης «Πάνω στο έντυπο» τυπώνεται στο ίδιο κουτί.
 *
 * Το PaperChoices λέει «πάτημα στο κουτί Υ → απάντηση Χ»· εδώ η απάντηση Χ
 * περνά από το ECRM_FormFill::values() και πρέπει να βγάλει X στο Υ.
 *
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use ECRM_FormFill;
use EnergyCRM\Domain\Forms\PaperChoices;

final class PaperChoicesMatchPrintTest extends IntegrationTestCase
{
    public function testEveryChoicePrintsInItsOwnBox(): void
    {
        $wrong = [];

        foreach (PaperChoices::all() as $fillKey => $spec) {
            if (! empty($spec['fixed']) || isset($spec['addr'])) {
                continue;
            }

            $printed = false;

            foreach ($this->rowsFor($fillKey, $spec) as $row) {
                if ((ECRM_FormFill::values($row)[$fillKey] ?? '') === 'X') {
                    $printed = true;
                    break;
                }
            }

            if (! $printed) {
                $wrong[] = $fillKey;
            }
        }

        self::assertSame([], $wrong, 'Κουτιά που το πάτημα δεν τα τυπώνει');
    }

    /** Τα σταθερά τσεκάρονται πάντα. */
    public function testTheFixedBoxesAreAlwaysTicked(): void
    {
        foreach (PaperChoices::all() as $fillKey => $spec) {
            if (empty($spec['fixed'])) {
                continue;
            }

            $ticked = false;

            foreach (['power', 'gas', 'internet'] as $energy) {
                $row = ['energy_type' => $energy, 'program_code' => 'dei_fiber_500', 'extra_json' => '{}'];
                $ticked = $ticked || (ECRM_FormFill::values($row)[$fillKey] ?? '') === 'X';
            }

            self::assertTrue($ticked, $fillKey);
        }
    }

    /**
     * Η απάντηση σε κάθε είδος αίτησης όπου μπορεί να εμφανιστεί το κουτί.
     *
     * @param array<string, mixed> $spec
     *
     * @return list<array<string, mixed>>
     */
    private function rowsFor(string $fillKey, array $spec): array
    {
        $value = (string) ($spec['value'] ?? ($spec['values'][0] ?? ($spec['flag'] ?? '')));
        $extra = [];
        $row   = [];

        if (isset($spec['chip'])) {
            $row[(string) $spec['chip']] = $value;
        } elseif (isset($spec['program'])) {
            $row['program_code'] = (string) $spec['program'];
        } else {
            $extra[(string) $spec['input']] = $value;
            $row[(string) $spec['input']]   = $value;
        }

        if (str_starts_with($fillKey, 'fiber_owner_')) {
            $extra['fiber_port'] = 'yes';
        }

        $rows = [];

        foreach (['power', 'gas', 'mobile', 'internet'] as $energy) {
            $x = $extra;

            // Κινητή: ό,τι γράφει η αποθήκευση (ContractSaveMapping) -- το
            // request_type από την ενεργοποίηση -- και η προσφορά COMBO, όπου
            // ζουν τα κουτιά ρόλου του μπλοκ ενέργειας.
            if ($energy === 'mobile') {
                $x['request_type'] = match ((string) ($row['activation_type'] ?? '')) {
                    'portability' => 'portability',
                    'renewal'     => 'renewal',
                    default       => 'new_number',
                };
                $x['mobile_offer'] = 'combo';
            }

            $r = $row + ['energy_type' => $energy, 'extra_json' => (string) wp_json_encode($x)];

            if ($energy === 'internet' && ! isset($r['program_code'])) {
                $r['program_code'] = 'dei_fiber_500_voice';
            }

            $rows[] = $r;
        }

        return $rows;
    }
}
