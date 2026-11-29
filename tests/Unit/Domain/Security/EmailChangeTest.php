<?php

/**
 * (459) Αλλαγή email από τον ίδιο: οι κανόνες.
 *
 * @kanonas K8
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Security;

use EnergyCRM\Domain\Security\EmailChange;
use PHPUnit\Framework\TestCase;

final class EmailChangeTest extends TestCase
{
    public function testWhatIsRefused(): void
    {
        self::assertSame('Γράψε το νέο email.', EmailChange::problem('  ', 'a@b.gr', false));
        self::assertSame('Το email δεν είναι σωστό.', EmailChange::problem('nikos@', 'a@b.gr', false));
        self::assertSame('Αυτό είναι ήδη το email σου.', EmailChange::problem('A@B.gr', 'a@b.gr', false));
        self::assertSame(
            'Το email χρησιμοποιείται από άλλον λογαριασμό.',
            EmailChange::problem('c@d.gr', 'a@b.gr', true)
        );
        self::assertNull(EmailChange::problem('nikos@merkouris.gr', 'test@gmail.com', false));
    }

    public function testTheLinkLastsADay(): void
    {
        self::assertFalse(EmailChange::expired(1000, 1000 + EmailChange::TTL));
        self::assertTrue(EmailChange::expired(1000, 1001 + EmailChange::TTL));
        self::assertTrue(EmailChange::expired(0, 5));
    }

    public function testOnlyTheExactKeyMatches(): void
    {
        $hash = EmailChange::hash('abc123');

        self::assertTrue(EmailChange::matches('abc123', $hash));
        self::assertFalse(EmailChange::matches('abc124', $hash));
        self::assertFalse(EmailChange::matches('', $hash));
        self::assertFalse(EmailChange::matches('abc123', ''));
        self::assertNotSame('abc123', $hash, 'η βάση κρατά αποτύπωμα, όχι το κλειδί');
    }
}
