<?php

/**
 * Activation, deactivation and schema-upgrade lifecycle.
 *
 * Currently delegates to the legacy ECRM_* classes so behaviour is unchanged.
 * The migration runner that replaces `ECRM_DB::install()` will be introduced
 * here, behind the same three public methods, so callers never move.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM;

use ECRM_DB;
use ECRM_Files;
use ECRM_Notifications;
use ECRM_Providers;
use EnergyCRM\Infrastructure\DocumentProtection;
use EnergyCRM\Infrastructure\DocumentsSweep;
use EnergyCRM\Infrastructure\PiiBackfill;
use EnergyCRM\Infrastructure\Retention;
use EnergyCRM\Legacy\Loader as LegacyLoader;
use EnergyCRM\Persistence\Schema\MigrationList;
use EnergyCRM\Persistence\Schema\MigrationRunner;

final class Installer
{
    /** Option holding the schema version currently applied to the database. */
    public const VERSION_OPTION = 'ecrm_db_version';

    public static function activate(): void
    {
        LegacyLoader::loadFiles();

        self::setUp();

        ECRM_Notifications::schedule();
        flush_rewrite_rules();
    }

    public static function deactivate(): void
    {
        LegacyLoader::loadFiles();

        ECRM_Notifications::unschedule();
        Retention::unschedule();
        DocumentProtection::unschedule();
        DocumentsSweep::unschedule();
        PiiBackfill::unschedule();
        // Ο AutoProcess διαγράφηκε μαζί με την κατάσταση `signed` (07/09/2026).
        // Τα δύο ονόματα μένουν εδώ γραμμένα με το χέρι για να καθαρίσουν τα
        // προγραμματισμένα γεγονότα σε site που τα έχουν ήδη στημένα: χωρίς
        // αυτό, ένα cron χωρίς ακροατή θα χτυπούσε για πάντα στο κενό.
        wp_clear_scheduled_hook('ecrm_auto_process');
        wp_clear_scheduled_hook('ecrm_auto_process_sweep');
        flush_rewrite_rules();
    }

    /**
     * Apply pending schema changes when the stored version lags the code.
     * Cheap no-op on the vast majority of requests: one option read.
     */
    public static function maybeUpgrade(): void
    {
        LegacyLoader::loadFiles();

        // (525) Χωρίς αποθηκευμένη έκδοση δεν έχει στηθεί ποτέ (αρχεία που μπήκαν
        // χωρίς ενεργοποίηση): τα migrations θα «έτρεχαν» σε πίνακες που δεν
        // υπάρχουν και θα σημειώνονταν όλα ως έτοιμα.
        if (get_option(self::VERSION_OPTION) === false) {
            self::setUp();

            return;
        }

        // Migrations are cheap to check and independent of the schema version,
        // so a failed one retries on the next request instead of being stranded
        // behind a version number that already moved on.
        self::migrations()->run();

        if (get_option(self::VERSION_OPTION) === ECRM_DB::DB_VERSION) {
            return;
        }

        ECRM_DB::install();
        ECRM_DB::install_roles();
        ECRM_Providers::backfill();
        Services::network()->rebuildAll();

        update_option(self::VERSION_OPTION, ECRM_DB::DB_VERSION);
    }

    private static function setUp(): void
    {
        ECRM_DB::install();
        ECRM_Files::dir();
        ECRM_DB::install_roles();
        // (525) Τρέχουν, δεν σημειώνονται απλώς ως «έγιναν»: το install() στήνει
        // την παλιά μορφή των πινάκων, και στήλες, ευρετήρια, τιμές και
        // αποσύρσεις προγραμμάτων μπαίνουν μόνο από τα migrations. Θέλουν τους
        // παρόχους ήδη μέσα· τα αρχικά προγράμματα θέλουν τις νέες στήλες.
        $created = ECRM_Providers::seed();
        ECRM_Providers::backfill();
        self::migrations()->run();
        ECRM_Providers::seedPrograms($created);
        Services::network()->rebuildAll();

        update_option(self::VERSION_OPTION, ECRM_DB::DB_VERSION);
    }

    private static function migrations(): MigrationRunner
    {
        return new MigrationRunner(MigrationList::all());
    }
}
