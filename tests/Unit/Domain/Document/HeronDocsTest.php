<?php

/**
 * (516) Τα δικαιολογητικά του ΗΡΩΝ ανά είδος αίτησης, ως υπενθύμιση.
 *
 * @kanonas K7
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Unit\Domain\Document;

use EnergyCRM\Domain\Document\HeronDocs;
use PHPUnit\Framework\TestCase;

final class HeronDocsTest extends TestCase
{
    public function testOnlyHeronPower(): void
    {
        $other = ['slug' => 'protergia', 'energy' => 'power', 'activation' => 'succession'];

        self::assertSame([], HeronDocs::lines($other));
        self::assertSame([], HeronDocs::lines(['slug' => 'heron', 'energy' => 'gas', 'activation' => 'succession']));
        self::assertSame([], HeronDocs::lines(['slug' => 'heron', 'energy' => 'power', 'activation' => 'renewal']));
    }

    public function testSupplierChangeForAHousehold(): void
    {
        $lines = HeronDocs::lines(['slug' => 'heron', 'energy' => 'power', 'activation' => 'change_provider',
            'category' => 'home', 'customer_type' => 'individual']);

        self::assertCount(4, $lines);
        self::assertSame(['id_card'], $lines[0]['kinds']);
        self::assertSame(['provider_bill', 'lease', 'e9'], $lines[1]['kinds']);
        self::assertSame(['payment_proof', 'installments'], $lines[2]['kinds']);
        self::assertSame('day_indication', $lines[3]['field']);
    }

    public function testFreelancerAddsTheStartAndACompanyTheGemi(): void
    {
        $base = ['slug' => 'heron', 'energy' => 'power', 'activation' => 'change_provider'];

        self::assertSame(['kad'], $this->last($base + ['customer_type' => 'sole_prop']));
        self::assertSame(['kad'], $this->last($base + ['customer_type' => 'individual', 'category' => 'business']));
        self::assertSame(['gemi'], $this->last($base + ['customer_type' => 'company', 'company_type' => 'Α.Ε.']));
        self::assertSame(['kad'], $this->last($base + ['customer_type' => 'company', 'company_type' => 'Ατομική']));
        self::assertCount(6, HeronDocs::lines($base + ['customer_type' => 'company']));
    }

    public function testTheOtherRequests(): void
    {
        $kinds = static fn (string $a): array => array_column(
            HeronDocs::lines(['slug' => 'heron', 'energy' => 'power', 'activation' => $a]),
            'kinds'
        );

        self::assertSame([['id_card'], ['e9', 'lease']], $kinds('succession'));
        self::assertSame([['id_card'], ['e9', 'lease'], ['meter_photo', 'provider_bill']], $kinds('reconnection'));
        self::assertSame([['id_card'], ['connection_contract']], $kinds('new_connection'));
    }

    public function testRemindersLeaveWhenTheDocumentOrTheReadingIsThere(): void
    {
        $c = ['slug' => 'heron', 'energy' => 'power', 'activation' => 'change_provider', 'category' => 'home'];

        self::assertCount(4, HeronDocs::reminders($c, []));
        self::assertCount(2, HeronDocs::reminders($c, ['id_card', 'lease']));
        self::assertCount(1, HeronDocs::reminders($c, ['id_card', 'lease'], 'day_indication'));
    }

    /**
     * @param array{slug: string, energy: string, activation: string, category?: string,
     *              customer_type?: string, company_type?: string} $c
     * @return list<string>
     */
    private function last(array $c): array
    {
        $lines = HeronDocs::lines($c);

        return $lines[count($lines) - 1]['kinds'];
    }
}
