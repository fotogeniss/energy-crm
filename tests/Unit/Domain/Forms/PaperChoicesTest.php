<?php

/**
 * (484) «Πάνω στο έντυπο»: κάθε τετραγωνάκι κάθε εντύπου πατιέται, και γράφει
 * σε πεδίο που υπάρχει στη φόρμα.
 *
 * @kanonas K7
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Forms;

use EnergyCRM\Domain\Forms\FormTemplates;
use EnergyCRM\Domain\Forms\PaperChoices;
use PHPUnit\Framework\TestCase;

final class PaperChoicesTest extends TestCase
{
    private static function root(): string
    {
        return dirname(__DIR__, 4);
    }

    /** Ό,τι τυπώνεται ως X σε οποιοδήποτε έντυπο έχει νόημα πάτημα (ή είναι σταθερό). */
    public function testEveryBoxOfEveryFormHasAMeaning(): void
    {
        $missing = [];
        $checked = 0;

        foreach (FormTemplates::keys(self::root() . '/assets/forms') as $key) {
            $path = FormTemplates::mapPath(self::root() . '/assets/forms', $key);
            $map  = json_decode((string) file_get_contents($path), true);

            if (! is_array($map) || ! empty($map['print_only'])) {
                continue;
            }

            foreach ((array) ($map['fields'] ?? []) as $fillKey => $pos) {
                $list = isset($pos['page']) ? [$pos] : (array) $pos;

                foreach ($list as $p) {
                    if (is_array($p) && ! empty($p['check'])) {
                        $checked++;

                        if (! isset(PaperChoices::all()[$fillKey])) {
                            $missing[$fillKey] = $key;
                        }
                    }
                }
            }
        }

        self::assertGreaterThan(0, $checked);
        self::assertSame([], $missing, 'Κουτιά χωρίς νόημα πατήματος στο PaperChoices');
    }

    /** Κάθε πεδίο και κάθε ομάδα κουμπιών που ονομάζεται υπάρχει στη «Νέα αίτηση». */
    public function testEveryChoiceWritesToARealField(): void
    {
        $form = (string) file_get_contents(self::root() . '/public/class-ecrm-shortcodes.php');

        foreach (PaperChoices::all() as $fillKey => $spec) {
            if (isset($spec['input'])) {
                $named = str_contains($form, 'name="' . $spec['input'] . '"')
                    || str_contains($form, "'" . $spec['input'] . "'");
                self::assertTrue($named, $fillKey . ' → ' . $spec['input']);
            }

            if (isset($spec['chip'])) {
                self::assertStringContainsString('data-field="' . $spec['chip'] . '"', $form, $fillKey);
            }

            if (isset($spec['addr'])) {
                self::assertStringContainsString('data-addr-same="' . $spec['addr'] . '"', $form, $fillKey);
            }
        }
    }

    /** Το COMBO δίπλα σε αίτηση ρεύματος έχει δικές του λίστες· σε αίτηση κινητής, της αίτησης. */
    public function testTheComboSheetFollowsTheApplication(): void
    {
        $fields = ['programma_5gb' => ['check' => true], 'xristis_kyrios' => ['check' => true]];

        $power  = PaperChoices::forSheet('orizon_combo', $fields, 'power');
        $mobile = PaperChoices::forSheet('orizon_combo', $fields, 'mobile');

        self::assertSame('combo_mobile_plan', $power['programma_5gb']['input']);
        self::assertSame('combo_mobile_user_role', $power['xristis_kyrios']['input']);
        self::assertSame('orizon_5gb', $mobile['programma_5gb']['program']);
        self::assertSame('combo_user_role', $mobile['xristis_kyrios']['input']);
        self::assertSame([], PaperChoices::forSheet('volton_he', ['onoma_pelati' => []]));
    }
}
