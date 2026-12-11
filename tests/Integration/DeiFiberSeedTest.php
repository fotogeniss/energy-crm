<?php

/**
 * (481) 0071: η ΔΕΗ πουλά internet -- έξι προγράμματα ΔΕΗ Fiber, ενεργά.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use EnergyCRM\Domain\Forms\DeiFiber;
use EnergyCRM\Persistence\Schema\Migrations\RefreshDeiCatalogueNovember2026;
use EnergyCRM\Persistence\Schema\Migrations\SeedDeiFiber;
use EnergyCRM\Persistence\Schema\SchemaInspector;
use EnergyCRM\Persistence\Tables;

final class DeiFiberSeedTest extends IntegrationTestCase
{
    /**
     * Και μετά την 0063, που απενεργοποιεί ό,τι δεν είναι στον κατάλογο ρεύματος/αερίου.
     */
    public function testTheSixPlansArriveActiveAndOnlyOnce(): void
    {
        global $wpdb;

        $provider  = $this->dei();
        $programs  = Tables::name(Tables::PROGRAMS);
        $providers = Tables::name(Tables::PROVIDERS);

        (new SeedDeiFiber())->apply(new SchemaInspector());
        (new RefreshDeiCatalogueNovember2026())->apply(new SchemaInspector());
        (new SeedDeiFiber())->apply(new SchemaInspector());

        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT code, active FROM %i WHERE provider_id = %d AND energy_type = %s ORDER BY sort_order',
            $programs,
            $provider,
            DeiFiber::ENERGY
        ), ARRAY_A);

        self::assertSame(array_keys(DeiFiber::all()), array_column($rows, 'code'));
        self::assertSame(['1'], array_values(array_unique(array_map('strval', array_column($rows, 'active')))));

        $types = (string) $wpdb->get_var(
            $wpdb->prepare('SELECT energy_types FROM %i WHERE id = %d', $providers, $provider)
        );
        self::assertContains('internet', explode(',', $types));
        self::assertSame(1, substr_count($types, 'internet'));
    }

    private function dei(): int
    {
        global $wpdb;

        $table = Tables::name(Tables::PROVIDERS);
        $id    = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE slug = %s', $table, 'dei'));

        if ($id > 0) {
            return $id;
        }

        $wpdb->insert($table, ['slug' => 'dei', 'name' => 'ΔΕΗ', 'energy_types' => 'power,gas']);

        return (int) $wpdb->insert_id;
    }
}
