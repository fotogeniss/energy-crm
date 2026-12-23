<?php

/**
 * Τι πρέπει να ισχύει για να δουλεύει σωστά το CRM, ελεγμένο αντί για δηλωμένο.
 *
 * Οι περισσότερες ρυθμίσεις εδώ αποτυγχάνουν σιωπηλά: ένα .htaccess που δεν το
 * διαβάζει ο nginx, ένα cron που ξεχάστηκε, ένα migration που κόλλησε. Τίποτα
 * δεν σπάει — απλώς κάτι δεν γίνεται, και φαίνεται μήνες αργότερα.
 *
 * Κάθε έλεγχος επιστρέφει ok=true (εντάξει), false (πρόβλημα) ή null (δεν
 * μπόρεσε να απαντήσει). Το null ΔΕΝ είναι εντάξει: «δεν ξέρω» και «μια χαρά»
 * είναι διαφορετικές απαντήσεις και η οθόνη τις δείχνει διαφορετικά.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Infrastructure;

use EnergyCRM\Persistence\CustomerFields;
use EnergyCRM\Persistence\Schema\Migration;
use EnergyCRM\Persistence\Schema\MigrationList;
use EnergyCRM\Persistence\Schema\MigrationRunner;
use EnergyCRM\Persistence\Schema\Migrations\RevokeApplicationPasswords;
use EnergyCRM\Persistence\Tables;

final class HealthChecks
{
    /** Το αρχείο που δοκιμάζει αν ο φάκελος εγγράφων είναι όντως κλειστός. */
    private const PROBE = 'ecrm-probe.txt';

    /**
     * @return list<array{group: string, label: string, ok: bool|null, detail: string}>
     */
    public function all(): array
    {
        return array_merge(
            $this->secrets(),
            $this->security(),
            $this->encryption(),
            $this->documents(),
            $this->schema(),
            $this->commissions(),
            $this->backups(),
            $this->scheduled(),
            $this->platform()
        );
    }

    /**
     * Πού ζουν τα διαπιστευτήρια, και πόσο εκτεθειμένο είναι το αρχείο που τα κρατά.
     *
     * @return list<array{group: string, label: string, ok: bool|null, detail: string}>
     */
    private function secrets(): array
    {
        $pinned = \EnergyCRM\Services::secrets()->isPinned('claude_api_key');
        $set    = \EnergyCRM\Services::secrets()->get('claude_api_key') !== '';

        $out = [
            self::row('Μυστικά', 'Κλειδί Claude', $set ? $pinned : null, match (true) {
                ! $set  => 'Δεν έχει οριστεί. Η ανάγνωση λογαριασμών και η βάση γνώσης δεν δουλεύουν.',
                $pinned => 'Καρφωμένο εκτός βάσης (σταθερά ή μεταβλητή περιβάλλοντος). Σωστό.',
                default => 'Αποθηκευμένο κρυπτογραφημένο στη ΒΑΣΗ. Δουλεύει, αλλά ένα dump μαζί '
                    . 'με τα salts του wp-config το ανοίγει. Προτίμησε σταθερά στο wp-config.php.',
            }),
        ];

        // (327) Οι ειδικοί κωδικοί της ΑΑΔΕ για την αναζήτηση ΑΦΜ. Χωρίς αυτούς
        // δεν σπάει τίποτα: η αναζήτηση πέφτει στο VIES (επωνυμία, διεύθυνση).
        $aade = \EnergyCRM\Services::aade();
        $calls = $aade->callsThisMonth() . ' αναζητήσεις αυτόν τον μήνα.';
        $state = $aade->configured() ? $aade->isPinned() : null;
        $out[] = self::row('Μυστικά', 'Κωδικοί ΑΑΔΕ (αναζήτηση μητρώου)', $state, match (true) {
            ! $aade->configured() => 'Λείπουν. Η αναζήτηση ΑΦΜ χρησιμοποιεί μόνο το VIES (επωνυμία, διεύθυνση). '
                . 'Βάλε ECRM_AADE_USERNAME / ECRM_AADE_PASSWORD (ειδικοί κωδικοί ΑΑΔΕ) στο wp-config.php.',
            $aade->isPinned()     => 'Καρφωμένοι εκτός βάσης. ' . $calls,
            default               => 'Αποθηκευμένοι κρυπτογραφημένοι στη ΒΑΣΗ. Προτίμησε σταθερές στο wp-config.php. '
                . $calls,
        });

        // Το wp-config μπορεί να ζει ένα επίπεδο πάνω από τον web root· το
        // WordPress το ψάχνει και εκεί. Τότε δεν το σερβίρει ποτέ ο server.
        $inRoot = file_exists(ABSPATH . 'wp-config.php');
        $above  = file_exists(dirname(rtrim(ABSPATH, '/\\')) . '/wp-config.php');

        $out[] = self::row('Μυστικά', 'Θέση wp-config.php', $above ? true : null, $above
            ? 'Πάνω από τον web root. Ο server δεν μπορεί να το σερβίρει.'
            : ($inRoot
                ? 'Μέσα στον web root. Δουλεύει και είναι το συνηθισμένο, αλλά αν κάποια '
                  . 'στιγμή σπάσει η PHP, το αρχείο σερβίρεται ως κείμενο με όλα μέσα. '
                  . 'Μετακίνησέ το ένα επίπεδο πάνω αν το επιτρέπει ο host.'
                : 'Δεν βρέθηκε στα συνήθη σημεία.'));

        $config = $inRoot ? ABSPATH . 'wp-config.php' : dirname(rtrim(ABSPATH, '/\\')) . '/wp-config.php';

        if (file_exists($config)) {
            // Σε Windows το fileperms() επιστρέφει σταθερά 0666: δεν υπάρχουν
            // δικαιώματα POSIX να διαβαστούν. Φύλακας που φωνάζει σε κάθε
            // μηχάνημα ανάπτυξης παύει να διαβάζεται.
            if (PHP_OS_FAMILY === 'Windows') {
                $out[] = self::row(
                    'Μυστικά',
                    'Δικαιώματα wp-config.php',
                    null,
                    'Δεν ελέγχεται σε Windows. Στον server της παραγωγής θέλει 0640 ή 0600.'
                );
            } else {
                $perms = fileperms($config);
                $loose = $perms !== false && self::configTooOpen($perms);

                $out[] = self::row('Μυστικά', 'Δικαιώματα wp-config.php', ! $loose, $loose
                    ? sprintf('%04o — το διαβάζουν και άλλοι χρήστες του server. Βάλε 0640 ή 0600.', $perms & 0o777)
                    : sprintf('%04o', $perms === false ? 0 : $perms & 0o777));
            }
        }

        return $out;
    }

    /**
     * (398) Τι σημαίνει «ανοιχτό» για το wp-config.php: να το διαβάζουν οι
     * ΑΛΛΟΙ χρήστες του server, ή να γράφει η ομάδα. Το 0640 είναι σωστό
     * (η ομάδα του web server διαβάζει) — το μήνυμα το έλεγε, ο έλεγχος όχι:
     * κοκκίνιζε και το 0640 (μάσκα 0o044, βρέθηκε στο live 15/11).
     */
    public static function configTooOpen(int $mode): bool
    {
        return ($mode & 0o027) !== 0;
    }

    /**
     * @return list<array{group: string, label: string, ok: bool|null, detail: string}>
     */
    private function encryption(): array
    {
        $on          = CustomerFields::isEnabled();
        $fingerprint = KeyFingerprint::default();

        $out = [
            self::row('Κρυπτογράφηση', 'Κρυπτογράφηση PII', $on, $on
                ? 'Ενεργή. Οι στήλες ΑΦΜ, ΑΔΤ και διεύθυνση γράφονται κρυπτογραφημένες.'
                : 'Κλειστή. Βάλε ECRM_ENCRYPT_PII στο wp-config.php πριν το go-live.'),
        ];

        // Τα salts. Αν λείπουν από το wp-config, το WordPress παράγει δικά του
        // και τα βάζει στη βάση — δίπλα στο κρυπτογράφημα που ανοίγουν.
        foreach (['SECURE_AUTH_KEY', 'SECURE_AUTH_SALT'] as $constant) {
            $real = defined($constant)
                && is_string(constant($constant))
                && strlen((string) constant($constant)) >= 32
                && ! str_contains((string) constant($constant), 'put your unique phrase here');

            $out[] = self::row('Κρυπτογράφηση', $constant, $real, $real
                ? 'Ορισμένο στο wp-config.php.'
                : 'ΛΕΙΠΕΙ. Το WordPress θα φτιάξει δικό του και θα το αποθηκεύσει στη βάση, '
                  . 'δίπλα στα δεδομένα που ξεκλειδώνει. Βάλε πραγματικά από api.wordpress.org.');
        }

        if ($on) {
            $matches = $fingerprint->isRecorded() ? $fingerprint->matches() : null;

            $out[] = self::row('Κρυπτογράφηση', 'Αποτύπωμα κλειδιού', $matches, match (true) {
                $matches === true  => 'Το κλειδί είναι το ίδιο που έγραψε τα δεδομένα.',
                $matches === false => 'ΑΛΛΑΞΕ. Ό,τι γράφτηκε με το παλιό δεν διαβάζεται, '
                    . 'και η πρώτη αποθήκευση θα γράψει κενό από πάνω του. Μη σώσεις τίποτα.',
                default            => 'Δεν έχει καταγραφεί ακόμη.',
            });
        }

        return $out;
    }

    /**
     * @return list<array{group: string, label: string, ok: bool|null, detail: string}>
     */
    private function documents(): array
    {
        $dir = \ECRM_Files::dir();

        $out = [
            self::row('Έγγραφα', 'Φάκελος', is_dir($dir), is_dir($dir) ? $dir : 'Δεν υπάρχει.'),
        ];

        $reachable = self::documentsAreExposed();

        $out[] = self::row(
            'Έγγραφα',
            'Απευθείας πρόσβαση από το web',
            $reachable === null ? null : ! $reachable,
            match ($reachable) {
                true  => 'ΑΝΟΙΧΤΟΣ. Το .htaccess ισχύει μόνο σε Apache. Σε nginx βάλε στη ρύθμιση '
                    . 'του server: location ^~ /wp-content/uploads/ecrm-secure/ { deny all; return 404; } '
                    . '— το ^~ είναι απαραίτητο, αλλιώς ο κανόνας για τις εικόνες πιάνει πρώτος '
                    . 'ένα doc_XXXX.jpg και το σερβίρει.',
                false => 'Κλειστός. Ο server αρνείται το αρχείο δοκιμής.',
                null  => 'Δεν απαντήθηκε — το site δεν φτάνει τον εαυτό του. Έλεγξέ το με το χέρι.',
            }
        );

        return $out;
    }

    /**
     * Γράφει ένα αβλαβές αρχείο και ζητά το URL του.
     *
     * Η μόνη απάντηση που μετράει: αν έρθει 200, ο φάκελος σερβίρεται.
     *
     * Δημόσια και στατική επίτηδες -- η ίδια δοκιμή τη χρειάζεται και η οθόνη
     * Υγεία (κατ' αίτημα, όταν κάποιος ανοίξει τη σελίδα) και η
     * DocumentExposureCheck (προγραμματισμένα, ημερήσια). Δεύτερη υλοποίηση
     * θα σήμαινε ότι κάποια μέρα οι δύο θα απαντούσαν διαφορετικά για το ίδιο
     * ερώτημα -- ίδιο σκεπτικό με το DocumentStorage.
     */
    public static function documentsAreExposed(): ?bool
    {
        $dir  = \ECRM_Files::dir();
        $path = trailingslashit($dir) . self::PROBE;

        if (! file_exists($path)) {
            file_put_contents($path, "ok\n"); // phpcs:ignore
        }

        $uploads = wp_upload_dir();
        $url     = trailingslashit($uploads['baseurl']) . 'ecrm-secure/' . self::PROBE;

        $response = wp_remote_get($url, ['timeout' => 5, 'sslverify' => false, 'redirection' => 0]);

        if (is_wp_error($response)) {
            return null;
        }

        return wp_remote_retrieve_response_code($response) === 200;
    }

    /**
     * @return list<array{group: string, label: string, ok: bool|null, detail: string}>
     */
    private function schema(): array
    {
        global $wpdb;

        $pending = (new MigrationRunner(MigrationList::all()))->pending();
        $missing = [];

        foreach (Tables::all() as $table) {
            $name = Tables::name($table);

            // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off admin health-check probe, not a hot path.
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $name)) !== $name) {
                $missing[] = $table;
            }
        }

        return [
            self::row('Βάση', 'Πίνακες', $missing === [], $missing === []
                ? count(Tables::all()) . ' πίνακες στη θέση τους.'
                : 'Λείπουν: ' . implode(', ', $missing)),

            self::row('Βάση', 'Migrations', $pending === [], $pending === []
                ? 'Όλα εφαρμοσμένα.'
                : count($pending) . ' εκκρεμούν: ' . implode(', ', array_map(
                    static fn (Migration $m): string => $m->id(),
                    $pending
                )) . '. Αν μένουν εκκρεμή, κάποιο αποτυγχάνει — δες το log.'),
        ];
    }

    /**
     * Υπάρχει έστω ένας κανόνας που να δίνει ποσό;
     *
     * Ο πιο αθόρυβος τρόπος να αποτύχει αυτό το σύστημα. Η
     * `ECRM_Commissions::amount_for()` περνά κάθε σύμβαση από τον `RuleMatch`
     * πάνω σε όσους κανόνες είναι `active = 1`. Με άδειο πίνακα κανένας δεν
     * ταιριάζει και η απάντηση είναι **0** — για κάθε σύμβαση, κάθε συνεργάτη,
     * κάθε εκκαθάριση.
     *
     * Και δεν φαίνεται πουθενά ως βλάβη. Η οθόνη Προμήθειες δείχνει 0,00 € σε
     * κάθε γραμμή, η κατάταξη της ομάδας είναι όλο μηδενικά, η εκκαθάριση
     * δημιουργείται κανονικά με `amount = 0` και η βεβαίωση τυπώνεται. Όλα
     * δουλεύουν· απλώς δεν πληρώνεται κανείς.
     *
     * Ο έλεγχος γράφτηκε επειδή στις 18/08/2026 ο πίνακας ήταν **όντως άδειος**
     * και οι δεκαεπτά υπόλοιποι έλεγχοι αυτής της οθόνης ήταν πράσινοι.
     *
     * @return list<array{group: string, label: string, ok: bool|null, detail: string}>
     */
    private function commissions(): array
    {
        global $wpdb;

        $table = Tables::name(Tables::COMMISSION_RULES);

        // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off admin health-check probe, not a hot path.
        $active = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE active = 1', $table));

        return [
            self::row('Προμήθειες', 'Ενεργοί κανόνες', $active > 0, $active > 0
                ? $active . ' ενεργοί. Οι υπολογισμοί έχουν πάνω σε τι να πέσουν.'
                : 'ΚΑΝΕΝΑΣ. Κάθε προμήθεια υπολογίζεται 0 € — σε κάθε οθόνη, σε κάθε '
                  . 'εκκαθάριση, σε κάθε βεβαίωση. Τίποτα δεν σπάει και κανείς δεν '
                  . 'πληρώνεται. Πρόσθεσε κανόνες στη σελίδα «Προμήθειες».'),
        ];
    }

    /**
     * Το tools/backup.php δεν γράφεται από κανένα scheduled task -- είναι
     * χειροκίνητο, όπως και όλα τα αντίγραφα στο go-live αυτού του site μέχρι
     * σήμερα. Χωρίς αυτό, ένα site μπορεί να μείνει μήνες χωρίς αντίγραφο και
     * κάθε άλλη ένδειξη εδώ να είναι πράσινη -- ίδιο σχήμα με τους κανόνες
     * προμήθειας πιο πάνω.
     *
     * @return list<array{group: string, label: string, ok: bool|null, detail: string}>
     */
    private function backups(): array
    {
        $limit   = max(1, (int) apply_filters('ecrm_backup_max_age_days', 7));
        $updraft = UpdraftBackups::current();
        $own     = BackupState::daysSinceLast();

        // (528) Στα live τα αντίγραφα τα παίρνει το UpdraftPlus. Το δικό μας
        // εργαλείο κερδίζει μόνο αν έχει τρέξει πρόσφατα.
        if ($updraft !== null && ($own === null || $own > $limit)) {
            return self::updraftRows($updraft, $limit, time());
        }

        $last = BackupState::last();

        if ($last === null) {
            return [
                self::row(
                    'Αντίγραφα',
                    'Τελευταίο αντίγραφο',
                    false,
                    'ΚΑΝΕΝΑ αντίγραφο δεν έχει καταγραφεί ακόμη. '
                    . 'Πάρε ένα με το UpdraftPlus (βάση ΚΑΙ Uploads).'
                ),
            ];
        }

        $days = BackupState::daysSinceLast();

        $threshold = $limit;

        $keyMatches = $last['key_fingerprint'] === ''
            ? null
            : hash_equals($last['key_fingerprint'], KeyFingerprint::default()->current());

        $out = [
            self::row(
                'Αντίγραφα',
                'Τελευταίο αντίγραφο',
                $days !== null && $days <= $threshold,
                $days === null
                    ? 'Ημερομηνία μη αναγνώσιμη στην καταγραφή.'
                    : sprintf(
                        'Πριν %d %s (%s).',
                        $days,
                        $days === 1 ? 'μέρα' : 'μέρες',
                        $days <= $threshold ? 'εντός ορίου' : 'ΠΑΛΙΟ -- πάρε νέο'
                    )
            ),
            self::row(
                'Αντίγραφα',
                'Κλειδί αντιγράφου',
                $keyMatches,
                match ($keyMatches) {
                    null  => 'Χωρίς αποτύπωμα -- αντίγραφο από παλιά έκδοση του εργαλείου.',
                    true  => 'Ταιριάζει με το τρέχον κλειδί. Η επαναφορά θα διαβάσει τα δεδομένα.',
                    false => 'ΔΕΝ ΤΑΙΡΙΑΖΕΙ με το τρέχον κλειδί. Αυτό το αντίγραφο, αν επαναφερθεί, '
                        . 'θα γράψει κενά πάνω σε ΑΦΜ/ΑΔΤ/διεύθυνση κατά την πρώτη αποθήκευση. Πάρε νέο.',
                }
            ),
            self::row(
                'Αντίγραφα',
                'Έγγραφα στο αντίγραφο',
                $last['uploads_included'] ? true : null,
                $last['uploads_included']
                    ? 'Περιλαμβάνονταν (--with-uploads).'
                    : 'ΔΕΝ περιλαμβάνονταν. Χωρίς αυτά η επαναφορά δίνει συμβάσεις με σπασμένους '
                      . 'συνδέσμους -- ταυτότητες, λογαριασμοί, υπογραφές. Δες docs/BACKUP.md.'
            ),
        ];

        return $out;
    }

    /**
     * (528) Τρεις ερωτήσεις: πρόσφατη βάση, πρόσφατα έγγραφα, εκτός server.
     *
     * @param array{db: int|null, uploads: int|null, remote: bool} $updraft
     * @return list<array{group: string, label: string, ok: bool|null, detail: string}>
     */
    public static function updraftRows(array $updraft, int $limit, int $now): array
    {
        $age = static fn (?int $when): ?int => $when === null
            ? null
            : (int) max(0, floor(($now - $when) / 86400));
        $say = static fn (int $days): string => match ($days) {
            0       => 'Πριν λιγότερο από μία μέρα.',
            1       => 'Πριν 1 μέρα.',
            default => 'Πριν ' . $days . ' μέρες.',
        };

        $db      = $age($updraft['db']);
        $uploads = $age($updraft['uploads']);

        return [
            self::row(
                'Αντίγραφα',
                'Βάση (UpdraftPlus)',
                $db !== null && $db <= $limit,
                $db === null
                    ? 'ΚΑΝΕΝΑ αντίγραφο βάσης.'
                    : $say($db) . ($db <= $limit ? '' : ' ΠΑΛΙΟ -- πάρε νέο.')
            ),
            self::row(
                'Αντίγραφα',
                'Έγγραφα πελατών (UpdraftPlus)',
                $uploads !== null && $uploads <= $limit,
                ($uploads === null ? 'ΔΕΝ υπάρχει αντίγραφο με έγγραφα.' : $say($uploads))
                . ($uploads !== null && $uploads <= $limit ? '' : ' Ταυτότητες, λογαριασμοί και υπογεγραμμένες '
                    . 'αιτήσεις μένουν έξω. UpdraftPlus → Settings → τσέκαρε «Uploads».')
            ),
            self::row(
                'Αντίγραφα',
                'Εκτός server (UpdraftPlus)',
                $updraft['remote'] ? true : null,
                $updraft['remote']
                    ? 'Το τελευταίο στάλθηκε και σε εξωτερική αποθήκευση.'
                    : 'Τα αντίγραφα μένουν στον ίδιο server: αν χαθεί, χάνονται κι αυτά. Σύνδεσε Google Drive '
                      . 'ή άλλη αποθήκευση στο UpdraftPlus → Settings.'
            ),
        ];
    }

    /**
     * @return list<array{group: string, label: string, ok: bool|null, detail: string}>
     */
    private function scheduled(): array
    {
        $jobs = [
            Retention::HOOK              => ['Διαγραφή παλιών δεδομένων εξαγωγής', DAY_IN_SECONDS],
            DocumentProtection::HOOK     => ['Μεταφορά ανασφάλιστων εγγράφων', HOUR_IN_SECONDS],
            PiiBackfill::HOOK            => ['Κρυπτογράφηση παλιών γραμμών', HOUR_IN_SECONDS],
            \ECRM_Notifications::CRON_HOOK => ['Ημερήσιες υπενθυμίσεις', DAY_IN_SECONDS],
        ];

        $out = [];

        foreach ($jobs as $hook => [$label, $interval]) {
            $next = wp_next_scheduled($hook);

            $out[] = self::row('Προγραμματισμένα', $label, $next !== false, $next !== false
                ? 'Επόμενο: ' . gmdate('d/m/Y H:i', (int) $next) . ' UTC'
                : 'ΔΕΝ ΕΙΝΑΙ ΠΡΟΓΡΑΜΜΑΤΙΣΜΕΝΟ. Απενεργοποίησε και ενεργοποίησε ξανά το plugin.');

            $out[] = self::heartbeatRow($label, $hook, $interval);
        }

        if (defined('DISABLE_WP_CRON') && constant('DISABLE_WP_CRON') === true) {
            $out[] = self::row(
                'Προγραμματισμένα',
                'WP-Cron',
                null,
                'Το DISABLE_WP_CRON είναι true. Σωστό, αν ο server τρέχει το wp-cron.php '
                . 'μόνος του. Αν όχι, τίποτα από τα παραπάνω δεν τρέχει ποτέ.'
            );
        }

        return $out;
    }

    /**
     * «Προγραμματισμένο» δεν σημαίνει «τρέχει» -- το WP-Cron είναι ψευδο-cron,
     * ενεργοποιείται από επισκέψεις. Σε site χωρίς επισκεψιμότητα ο παραπάνω
     * έλεγχος μένει πράσινος επ' άπειρον ενώ καμία από τις τέσσερις εργασίες
     * δεν εκτελείται ποτέ πραγματικά -- ΜΕΤΡΗΜΕΝΟ κενό, όχι εικασία: γραμμένο
     * ρητά στο docs/AUDIT-OPERATIONS.md ως αυτό που «κρύβεται» τύπου εύρημα 3.
     *
     * Ανοχή διπλάσια του διαστήματος πριν γίνει κόκκινο -- η πρώτη ενεργοποίηση
     * ενός site δεν πρέπει να δείξει αποτυχία απλώς επειδή δεν πέρασε ακόμα μία
     * πλήρης ώρα/μέρα, και μια φυσιολογική καθυστέρηση WP-Cron δεν είναι βλάβη.
     *
     * @return array{group: string, label: string, ok: bool|null, detail: string}
     */
    private static function heartbeatRow(string $label, string $hook, int $interval): array
    {
        $last = Heartbeat::lastRun($hook);

        if ($last === null) {
            return self::row(
                'Προγραμματισμένα',
                $label . ' — τελευταία εκτέλεση',
                null,
                'Δεν έχει καταγραφεί ακόμη. Θα φανεί μετά το πρώτο πέρασμα.'
            );
        }

        $age    = time() - $last;
        $stale  = $age > ($interval * 2);
        $hours  = (int) floor($age / HOUR_IN_SECONDS);

        return self::row(
            'Προγραμματισμένα',
            $label . ' — τελευταία εκτέλεση',
            ! $stale,
            $stale
                ? sprintf(
                    'ΔΕΝ ΕΤΡΕΞΕ ΠΡΟΣΦΑΤΑ — πριν %d %s. Προγραμματισμένο δεν σημαίνει ότι τρέχει: '
                    . 'πιθανό αίτιο μηδενική επισκεψιμότητα στο site, ή DISABLE_WP_CRON χωρίς '
                    . 'πραγματικό cron από πίσω.',
                    $hours,
                    $hours === 1 ? 'ώρα' : 'ώρες'
                )
                : ($hours < 1
                    ? 'Πριν λιγότερο από μία ώρα.'
                    : sprintf('Πριν %d %s.', $hours, $hours === 1 ? 'ώρα' : 'ώρες'))
        );
    }

    /**
     * @return list<array{group: string, label: string, ok: bool|null, detail: string}>
     */
    private function platform(): array
    {
        return [
            self::row('Περιβάλλον', 'libsodium', FieldCipher::isAvailable(), FieldCipher::isAvailable()
                ? 'Διαθέσιμο.'
                : 'ΛΕΙΠΕΙ. Χωρίς αυτό η κρυπτογράφηση αρνείται να γράψει, και οι αποθηκεύσεις σκάνε.'),

            self::row('Περιβάλλον', 'ZipArchive', class_exists('ZipArchive'), class_exists('ZipArchive')
                ? 'Διαθέσιμο.'
                : 'ΛΕΙΠΕΙ. Οι εξαγωγές Excel δεν δουλεύουν.'),

            self::row(
                'Περιβάλλον',
                'Έμπιστοι proxy',
                RequestIp::trustedProxies() !== [] ? true : null,
                RequestIp::trustedProxies() !== []
                    ? count(RequestIp::trustedProxies()) . ' δηλωμένοι.'
                    : 'Κανένας. Σωστό αν το site δεν είναι πίσω από Cloudflare ή load balancer. '
                . 'Αν είναι, τα consent_ip και signed_ip καταγράφουν τον proxy αντί του πελάτη.'
            ),

            self::row('Περιβάλλον', 'Έκδοση PHP', version_compare(PHP_VERSION, '8.2', '>='), PHP_VERSION),

            $this->clocks(),

            self::timezone(wp_timezone_string()),
        ];
    }

    /**
     * (409) Τα δύο σημάδια του spam της 17/11 (claude/energy-crm-incident-1711.md).
     *
     * Το CRM δεν γράφει άρθρα και δεν χρησιμοποιεί κωδικούς εφαρμογής. Αν
     * εμφανιστεί έστω ένα από τα δύο, κάποιος άλλος γράφει στο site.
     *
     * @return list<array{group: string, label: string, ok: bool|null, detail: string}>
     */
    private function security(): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin health-check probe, not a hot path.
        $posts = (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE post_type = %s AND post_status IN (%s, %s, %s)',
                $wpdb->posts,
                'post',
                'publish',
                'future',
                'private'
            )
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin health-check probe, not a hot path.
        $keys = (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE meta_key = %s AND meta_value NOT IN (%s, %s)',
                $wpdb->usermeta,
                RevokeApplicationPasswords::META_KEY,
                '',
                'a:0:{}'
            )
        );

        return [
            self::row(
                'Ασφάλεια',
                'Άρθρα WordPress',
                $posts === 0,
                $posts === 0
                    ? 'Κανένα. Το CRM δεν γράφει άρθρα.'
                    : $posts . ' άρθρα. Το CRM δεν γράφει άρθρα: πιθανό spam από παραβιασμένο λογαριασμό. '
                    . 'Δες Άρθρα στο wp-admin και άλλαξε κωδικούς.'
            ),
            self::row(
                'Ασφάλεια',
                'Κωδικοί εφαρμογής',
                $keys === 0,
                $keys === 0
                    ? 'Κανένας. Είναι κλειστοί για όλους.'
                    : $keys . ' χρήστες έχουν κωδικούς εφαρμογής. Το CRM δεν τους χρησιμοποιεί: '
                    . 'σβήσ\' τους από το προφίλ του χρήστη στο wp-admin.'
            ),
        ];
    }

    /**
     * (403) Η ώρα της βάσης και η ώρα του WordPress συμφωνούν;
     *
     * Οι αιτήσεις παίρνουν `created_at` από το ρολόι της ΒΑΣΗΣ (DEFAULT
     * CURRENT_TIMESTAMP)· η Αρχική ορίζει «σήμερα» και «αυτόν τον μήνα» με
     * την ώρα του WORDPRESS, το Κατάστημα με της βάσης. Αν διαφέρουν, γύρω
     * από τα μεσάνυχτα και την αλλαγή του μήνα οι δύο οθόνες μετρούν άλλα.
     *
     * @return array{group: string, label: string, ok: bool|null, detail: string}
     */
    private function clocks(): array
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off admin health-check probe, not a hot path.
        $db    = (string) $wpdb->get_var('SELECT NOW()');
        $wp    = current_time('mysql');
        $drift = self::clockDriftMinutes($db, $wp);

        if ($drift === null) {
            return self::row('Περιβάλλον', 'Ώρα βάσης και WordPress', null, 'Δεν διαβάστηκε η ώρα της βάσης.');
        }

        $times = sprintf('βάση %s, WordPress %s', substr($db, 11, 5), substr($wp, 11, 5));

        return self::row('Περιβάλλον', 'Ώρα βάσης και WordPress', $drift <= 5, $drift <= 5
            ? 'Ίδια (' . $times . ').'
            : sprintf(
                'Διαφέρουν κατά %d λεπτά (%s). Οι αιτήσεις γράφουν ώρα βάσης, η Αρχική μετρά με ώρα WordPress: '
                . 'γύρω από τα μεσάνυχτα και την αλλαγή του μήνα, «σήμερα» και «μήνας» δεν συμφωνούν με το Κατάστημα. '
                . 'Ζήτα από τον host ζώνη ώρας MySQL Europe/Athens, ή ρύθμισε την ίδια ζώνη στο WordPress.',
                $drift,
                $times
            ));
    }

    /**
     * (416) Η ώρα του WordPress σε Ελλάδα.
     *
     * Ο έλεγχος «βάση και WordPress» πιο πάνω πιάνει βάση σε UTC μόνο αν το
     * WordPress είναι σε ώρα Ελλάδας. Αν στον νέο host μείνουν και τα δύο σε
     * UTC, συμφωνούν μεταξύ τους αλλά όχι με τα κινητά: η ειδοποίηση της
     * Αρχικής δεν βγαίνει ποτέ και τα «πριν από…» πάνε 2-3 ώρες πίσω.
     *
     * @return array{group: string, label: string, ok: bool|null, detail: string}
     */
    public static function timezone(string $zone): array
    {
        $ok = $zone === 'Europe/Athens';

        return self::row('Περιβάλλον', 'Ζώνη ώρας', $ok, $ok
            ? 'Europe/Athens.'
            : sprintf(
                '%s. Ρυθμίσεις → Γενικές → Ζώνη ώρας: «Αθήνα», και ζήτα από τον host MySQL στην ίδια ζώνη.',
                $zone !== '' ? $zone : 'Δεν έχει οριστεί'
            ));
    }

    /**
     * Απόσταση σε λεπτά ανάμεσα σε δύο ώρες «Y-m-d H:i:s», ή null αν κάποια
     * δεν διαβάζεται. Καθαρή συνάρτηση, για να ελέγχεται χωρίς βάση.
     */
    public static function clockDriftMinutes(string $a, string $b): ?int
    {
        $x = strtotime($a . ' UTC');
        $y = strtotime($b . ' UTC');

        if ($a === '' || $b === '' || $x === false || $y === false) {
            return null;
        }

        return (int) round(abs($x - $y) / 60);
    }

    /**
     * @return array{group: string, label: string, ok: bool|null, detail: string}
     */
    private static function row(string $group, string $label, ?bool $ok, string $detail): array
    {
        return ['group' => $group, 'label' => $label, 'ok' => $ok, 'detail' => $detail];
    }
}
