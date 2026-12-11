<?php

/**
 * (481) ΔΕΗ Fiber: η ΔΕΗ πουλά και internet.
 *
 * Δύο πράγματα, και τα δύο ιδεμποτεντικά:
 *
 * 1. `providers.energy_types` της ΔΕΗ παίρνει το `internet` (χωρίς να χαθεί
 *    ό,τι είχε ήδη). Από αυτό η φόρμα δείχνει το chip «Internet».
 * 2. Τα έξι προγράμματα του `DeiFiber`, με `energy_type = 'internet'`, όσα δεν
 *    υπάρχουν ήδη (ταίριασμα με `code`).
 *
 * Laravel-ready: η λογική είναι στο DeiFiber· εδώ μόνο τα INSERT/UPDATE.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Persistence\Schema\Migrations;

use EnergyCRM\Domain\Forms\DeiCatalogue;
use EnergyCRM\Domain\Forms\DeiFiber;
use EnergyCRM\Persistence\Schema\Migration;
use EnergyCRM\Persistence\Schema\SchemaInspector;
use EnergyCRM\Persistence\Tables;

final class SeedDeiFiber implements Migration
{
    public function id(): string
    {
        return '0071_seed_dei_fiber';
    }

    public function description(): string
    {
        return 'ΔΕΗ: είδος Internet και τα έξι προγράμματα ΔΕΗ Fiber (481)';
    }

    public function apply(SchemaInspector $schema): void
    {
        global $wpdb;

        $providers = Tables::name(Tables::PROVIDERS);
        $programs  = Tables::name(Tables::PROGRAMS);

        if (
            ! $schema->hasTable($providers)
            || ! $schema->hasTable($programs)
            || ! $schema->hasColumn($programs, 'code')
        ) {
            return;
        }

        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT id, energy_types FROM %i WHERE slug = %s', $providers, DeiCatalogue::SLUG),
            ARRAY_A
        );

        if (! is_array($row) || (int) $row['id'] <= 0) {
            return;
        }

        $providerId = (int) $row['id'];

        $wpdb->update(
            $providers,
            ['energy_types' => self::withInternet((string) $row['energy_types'])],
            ['id' => $providerId]
        );

        foreach (DeiFiber::all() as $code => $plan) {
            $exists = (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(*) FROM %i WHERE provider_id = %d AND code = %s',
                    $programs,
                    $providerId,
                    $code
                )
            );

            if ($exists > 0) {
                // Σε νέα εγκατάσταση το backfill τα έβαλε ήδη, και η 0063
                // (RefreshDeiCatalogueNovember2026) απενεργοποιεί ό,τι δεν είναι
                // στο DeiCatalogue::offered() -- άρα και αυτά. Ξανά ενεργά, μία φορά.
                $wpdb->update(
                    $programs,
                    ['active' => 1, 'energy_type' => DeiFiber::ENERGY],
                    ['provider_id' => $providerId, 'code' => $code]
                );
                continue;
            }

            $wpdb->insert($programs, [
                'provider_id' => $providerId,
                'name'        => $plan['label'],
                'code'        => $code,
                'energy_type' => DeiFiber::ENERGY,
                'category'    => 'home',
                'price_type'  => 'fixed',
                'active'      => 1,
                'sort_order'  => 100 + $plan['sort'],
            ]);
        }
    }

    /** «power,gas» → «power,gas,internet»· ό,τι υπάρχει μένει, χωρίς διπλό. */
    public static function withInternet(string $types): string
    {
        $list = array_values(array_filter(
            array_map('trim', explode(',', $types)),
            static fn (string $t): bool => $t !== ''
        ));

        if (! in_array(DeiFiber::ENERGY, $list, true)) {
            $list[] = DeiFiber::ENERGY;
        }

        return implode(',', $list);
    }
}
