<?php

/**
 * (525) Η ενεργοποίηση σε καθαρή βάση σημείωνε όλα τα migrations ως «έγιναν»
 * χωρίς να τα τρέξει: έλειπαν στήλες και δεν έμπαινε κανένα πρόγραμμα παρόχου.
 * Το ίδιο πάθαινε κι όποιος έβαζε τα αρχεία χωρίς ενεργοποίηση -- όπως αυτή η
 * σουίτα σε άδεια βάση, που γέμιζε με αποτυχίες στο πρώτο της τρέξιμο.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use ECRM_Providers;
use EnergyCRM\Domain\Forms\VoltonPlans;
use EnergyCRM\Persistence\Tables;

final class FreshInstallRunsMigrationsTest extends IntegrationTestCase
{
    public function testActivationRunsTheMigrationsBetweenProvidersAndStarterPrograms(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/src/Installer.php');
        $body   = substr($source, (int) strpos($source, 'function setUp('));

        $providers = strpos($body, 'ECRM_Providers::seed()');
        $run       = strpos($body, 'self::migrations()->run()');
        $programs  = strpos($body, 'ECRM_Providers::seedPrograms(');

        self::assertSame(2, substr_count($source, 'self::setUp();'), 'Ενεργοποίηση και πρώτο φόρτωμα στήνουν το ίδιο.');
        self::assertIsInt($providers);
        self::assertIsInt($run, 'Τα migrations πρέπει να τρέχουν, όχι να σημειώνονται ως «έγιναν».');
        self::assertIsInt($programs);
        self::assertLessThan($run, $providers, 'Τα migrations βάζουν προγράμματα σε υπάρχοντες παρόχους.');
        self::assertLessThan($programs, $run, 'Τα αρχικά προγράμματα θέλουν τις στήλες των migrations.');
    }

    public function testTheProgramsTableHasTheColumnsTheMigrationsAdd(): void
    {
        global $wpdb;

        $columns = $wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i', Tables::name(Tables::PROGRAMS)));

        self::assertContains('fixed_charge', $columns);
        self::assertContains('price_kwh', $columns);
    }

    public function testANewProviderGetsItsProgramsOnceAndOnlyWhenItHasNone(): void
    {
        global $wpdb;

        $slug = 'ecrm-fi-' . strtolower(wp_generate_password(6, false));
        $wpdb->insert(Tables::name(Tables::PROVIDERS), [
            'slug'       => $slug,
            'name'       => 'Πάροχος ' . $slug,
            'active'     => 1,
            'sort_order' => 0,
        ]);
        $id = (int) $wpdb->insert_id;
        self::assertGreaterThan(0, $id);

        $created = [$id => ['slug' => 'volton', 'energy_types' => 'power,gas']];
        ECRM_Providers::seedPrograms($created);
        self::assertSame(count(VoltonPlans::all()), $this->programsOf($id));

        ECRM_Providers::seedPrograms($created);
        self::assertSame(count(VoltonPlans::all()), $this->programsOf($id), 'Δεύτερη φορά δεν διπλασιάζει.');
    }

    private function programsOf(int $providerId): int
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE provider_id = %d',
            Tables::name(Tables::PROGRAMS),
            $providerId
        ));
    }
}
