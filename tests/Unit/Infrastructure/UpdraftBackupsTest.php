<?php

/**
 * (528) Η «Υγεία» διαβάζει το ιστορικό του UpdraftPlus, και ξεχωρίζει το
 * αντίγραφο βάσης από το αντίγραφο με τα έγγραφα των πελατών.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Infrastructure;

use EnergyCRM\Infrastructure\HealthChecks;
use EnergyCRM\Infrastructure\UpdraftBackups;
use PHPUnit\Framework\TestCase;

final class UpdraftBackupsTest extends TestCase
{
    private const DAY = 86400;

    private const NOW = 1798000000;

    /** Όπως ήταν στο easyapply.gr στις 23/12: βάση κάθε μέρα, έγγραφα μία φορά. */
    public function testDatabaseOnlyBackupsDoNotCountAsDocuments(): void
    {
        $old  = self::NOW - 38 * self::DAY;
        $last = self::NOW - 3600;
        $got  = UpdraftBackups::summary([
            $old  => ['db' => 'a-db.gz', 'uploads' => ['a-uploads.zip'], 'service' => ['none']],
            $last => ['db' => 'b-db.gz', 'service' => 'none'],
        ], static fn (): bool => true);

        self::assertSame(['db' => $last, 'uploads' => $old, 'remote' => false], $got);
        self::assertSame([true, false, null], $this->verdicts($got));
    }

    public function testAFullRemoteBackupIsAllGreen(): void
    {
        $got = UpdraftBackups::summary([
            self::NOW - self::DAY => ['db' => 'a.gz', 'uploads' => ['u1.zip', 'u2.zip'], 'service' => ['googledrive']],
        ], static fn (): bool => false);

        self::assertNotNull($got);
        self::assertSame([true, true, true], $this->verdicts($got));
    }

    /** Το ιστορικό αναφέρει ακόμη ό,τι σβήστηκε από τον δίσκο (gdg-ts.gr, 21/12). */
    public function testASetWhoseFilesWereDeletedDoesNotCount(): void
    {
        $history = [self::NOW => ['db' => 'a.gz', 'uploads' => ['u1.zip', 'u2.zip'], 'service' => 'none']];

        self::assertNull(UpdraftBackups::summary($history, static fn (): bool => false));

        $half = UpdraftBackups::summary($history, static fn (string $f): bool => $f !== 'u2.zip');
        self::assertSame(['db' => self::NOW, 'uploads' => null, 'remote' => false], $half);
    }

    public function testNoHistoryIsNoBackup(): void
    {
        self::assertNull(UpdraftBackups::summary('', static fn (): bool => true));
        self::assertNull(UpdraftBackups::summary([], static fn (): bool => true));
        self::assertNull(UpdraftBackups::summary([self::NOW => ['plugins' => 'p.zip']], static fn (): bool => true));
    }

    /**
     * @param array{db: int|null, uploads: int|null, remote: bool} $summary
     * @return list<bool|null>
     */
    private function verdicts(array $summary): array
    {
        return array_column(HealthChecks::updraftRows($summary, 7, self::NOW), 'ok');
    }
}
