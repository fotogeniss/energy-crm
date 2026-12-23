<?php

/**
 * (528) Τι αντίγραφα έχει πάρει το UpdraftPlus, για τη σελίδα «Υγεία».
 *
 * Ο έλεγχος ήξερε μόνο το δικό μας tools/backup.php, που στο live δεν υπάρχει:
 * έλεγε «ΚΑΝΕΝΑ αντίγραφο» πάνω από εκατό αντίγραφα βάσης, και δεν μπορούσε να
 * πει το πραγματικό πρόβλημα -- ότι τα έγγραφα των πελατών έμεναν έξω.
 *
 * Διαβάζει μόνο το ιστορικό που κρατά το ίδιο το plugin. Ένα σύνολο μετράει
 * αν τα αρχεία του υπάρχουν: το ιστορικό συνεχίζει να τα αναφέρει και αφού τα
 * σβήσει κάποιος από τον server. Με απομακρυσμένη αποθήκευση το τοπικό αρχείο
 * μπορεί σωστά να λείπει, οπότε εκεί αρκεί η καταγραφή.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Infrastructure;

final class UpdraftBackups
{
    private const HISTORY = 'updraft_backup_history';

    private const DIRECTORY = 'updraft_dir';

    private function __construct()
    {
    }

    /** @return array{db: int|null, uploads: int|null, remote: bool}|null null χωρίς κανένα αντίγραφο. */
    public static function current(): ?array
    {
        $dir = (string) get_option(self::DIRECTORY, '');
        $dir = $dir === '' ? 'updraft' : $dir;

        if (! str_starts_with($dir, '/') && preg_match('#^[A-Za-z]:#', $dir) !== 1) {
            $dir = WP_CONTENT_DIR . '/' . $dir;
        }

        return self::summary(
            get_option(self::HISTORY, []),
            static fn (string $file): bool => is_file(rtrim($dir, '/\\') . '/' . basename($file))
        );
    }

    /**
     * Χρόνος (unix) του νεότερου αντιγράφου βάσης και του νεότερου με έγγραφα,
     * και αν το νεότερο έφυγε και εκτός server.
     *
     * @param callable(string): bool $exists
     * @return array{db: int|null, uploads: int|null, remote: bool}|null
     */
    public static function summary(mixed $history, callable $exists): ?array
    {
        if (! is_array($history)) {
            return null;
        }

        krsort($history, SORT_NUMERIC);

        $db      = null;
        $uploads = null;
        $remote  = null;

        foreach ($history as $when => $set) {
            if (! is_numeric($when) || ! is_array($set)) {
                continue;
            }

            $away  = self::isRemote($set['service'] ?? null);
            $has   = static fn (string $part): bool => self::complete($set[$part] ?? null, $away, $exists);
            $hasDb = $has('db');
            $hasUp = $has('uploads');

            if ($hasDb || $hasUp) {
                $remote ??= $away;
            }

            $db      ??= $hasDb ? (int) $when : null;
            $uploads ??= $hasUp ? (int) $when : null;
        }

        return $db === null && $uploads === null
            ? null
            : ['db' => $db, 'uploads' => $uploads, 'remote' => (bool) $remote];
    }

    private static function isRemote(mixed $service): bool
    {
        $names = array_filter(
            array_map(static fn (mixed $s): string => is_string($s) ? $s : '', (array) $service),
            static fn (string $s): bool => $s !== '' && $s !== 'none' && $s !== 'email'
        );

        return $names !== [];
    }

    /** @param callable(string): bool $exists */
    private static function complete(mixed $files, bool $away, callable $exists): bool
    {
        $names = array_filter((array) $files, static fn (mixed $f): bool => is_string($f) && $f !== '');

        if ($names === []) {
            return false;
        }

        foreach ($names as $name) {
            if (! $away && ! $exists($name)) {
                return false;
            }
        }

        return true;
    }
}
