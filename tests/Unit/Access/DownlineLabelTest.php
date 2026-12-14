<?php

/**
 * (491) Στο «Κάτω δίκτυο» ο πωλητής λέγεται «Υποσυνεργάτης» (ιδιοκτήτης
 * 14/12/2026)· παντού αλλού ο ρόλος κρατά το όνομά του.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Access;

use EnergyCRM\Access\Roles;
use PHPUnit\Framework\TestCase;

final class DownlineLabelTest extends TestCase
{
    public function testASellerBelowSomeoneIsASubPartner(): void
    {
        self::assertSame('Υποσυνεργάτης', Roles::labelInDownline(Roles::SELLER));
    }

    public function testOtherRolesKeepTheirName(): void
    {
        self::assertSame('Συνεργάτης', Roles::labelInDownline(Roles::PARTNER));
        self::assertSame('', Roles::labelInDownline('subscriber'));
    }

    public function testTheRoleItselfIsNotRenamed(): void
    {
        self::assertSame('Πωλητής', Roles::matrix()[Roles::SELLER]['label']);
    }
}
