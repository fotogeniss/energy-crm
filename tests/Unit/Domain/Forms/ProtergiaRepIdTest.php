<?php

/**
 * (526) Το ΑΔΤ στο «Νόμιμος εκπρόσωπος» των επαγγελματικών Protergia είναι του
 * εκπροσώπου. Ζητούσε του πελάτη: σε εταιρεία έμενε πάντα κενό, και η φόρμα
 * δεν έδειχνε κανένα πεδίο για να γραφτεί.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Forms;

use EnergyCRM\Domain\Forms\ProviderFormFields;
use PHPUnit\Framework\TestCase;

final class ProtergiaRepIdTest extends TestCase
{
    public function testEverySheetWithARepresentativeAsksForTheirId(): void
    {
        $forms = dirname(__DIR__, 4) . '/assets/forms';
        $seen  = 0;

        foreach (glob($forms . '/protergia/*.json') ?: [] as $file) {
            $key    = basename($file, '.json');
            $map    = json_decode((string) file_get_contents($file), true);
            $fields = is_array($map) ? (array) ($map['fields'] ?? []) : [];

            // Το έντυπο της προωθητικής έχει μόνο όνομα, όχι ταυτότητα.
            if (! isset($fields['onomateponymo_ekprosopou']) || str_starts_with($key, 'protergia_promo_')) {
                continue;
            }

            $seen++;
            self::assertArrayHasKey('adt_ekprosopou', $fields, $key);
            self::assertArrayNotHasKey('adt_pelati', $fields, $key);
            self::assertArrayHasKey('rep_id', ProviderFormFields::forTemplate($key, $forms), $key);
            self::assertContains('adt', ProviderFormFields::mainFormInputsForTemplate($key, $forms), $key);
        }

        self::assertGreaterThanOrEqual(30, $seen);
    }
}
