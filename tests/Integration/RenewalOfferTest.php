<?php

/**
 * (335) Λήξεις: πρόταση φθηνότερου προγράμματος, κατανάλωση, ανανέωση με αυτό.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use EnergyCRM\Access\UserScope;
use EnergyCRM\Persistence\ContractRepository;
use EnergyCRM\Persistence\CustomerRepository;
use EnergyCRM\Persistence\Tables;
use EnergyCRM\Providers\Persistence\ProviderGrantRepository;
use WP_REST_Request;

final class RenewalOfferTest extends IntegrationTestCase
{
    public function testTheExpiringContractGetsACheaperProgramAndRenewsOnIt(): void
    {
        global $wpdb;

        $partner = $this->makeCrmUser();
        $wpdb->insert(Tables::name(Tables::PROVIDERS), ['slug' => 'ecrm-renew-offer', 'name' => 'Ανανέωση']);
        $provider = (int) $wpdb->insert_id;
        $dear     = $this->program($provider, 'Ακριβό', 0.20);
        $cheap    = $this->program($provider, 'Φθηνό', 0.12);

        (new ProviderGrantRepository())->set($partner, [$provider]);
        wp_set_current_user($partner);

        $customer = (new CustomerRepository())->create($this->customerData());
        $contract = (new ContractRepository())->create([
            'status' => 'active', 'energy_type' => 'power', 'category' => 'home', 'customer_id' => $customer,
            'provider_id' => $provider, 'program_id' => $dear,
            'start_date' => gmdate('Y-m-d', strtotime('-11 months')),
            'end_date'   => gmdate('Y-m-d', strtotime('+20 days')),
            'term_months' => 12,
        ], UserScope::forSelf($partner));

        self::assertNull($this->row($contract)['annual_kwh']);

        $kwh = new WP_REST_Request('POST', '/ecrm/v1/contracts/' . $contract . '/annual-kwh');
        $kwh->set_body_params(['kwh' => 3000]);
        self::assertSame(200, rest_do_request($kwh)->get_status());

        $row = $this->row($contract);
        self::assertSame(3000.0, $row['annual_kwh']);
        self::assertArrayNotHasKey('extra_json', $row);
        self::assertSame('cheaper', $row['offer']['state']);
        self::assertSame($cheap, $row['offer']['best']['id']);
        self::assertSame(240.0, $row['offer']['saving']);

        $renew = new WP_REST_Request('POST', '/ecrm/v1/contracts/' . $contract . '/renew');
        $renew->set_body_params(['program_id' => $cheap]);
        $made = rest_do_request($renew)->get_data();
        self::assertTrue($made['ok']);

        $draft = (new ContractRepository())->find((int) $made['contract_id'], UserScope::forSelf($partner));
        self::assertSame($cheap, (int) $draft['program_id']);
        // (461) Άλλο πρόγραμμα του ίδιου παρόχου.
        self::assertSame('program_change', (string) $draft['activation_type']);
    }

    /**
     * (461) Η φθηνότερη προσφορά σε ΑΛΛΟ πάροχο: «Αλλαγή παρόχου», χωρίς την
     * εγγύηση του παλιού, με «Τελευταίος προμηθευτής» τον παλιό. Και χωρίς
     * προσφορά, «Ανανέωση» με την εγγύηση όπως ήταν.
     *
     * @kanonas K7
     */
    public function testAnOfferAtAnotherProviderIsAChangeOfProvider(): void
    {
        global $wpdb;

        $partner = $this->makeCrmUser();
        $wpdb->insert(Tables::name(Tables::PROVIDERS), ['slug' => 'ecrm-renew-old', 'name' => 'Παλιός Πάροχος']);
        $old = (int) $wpdb->insert_id;
        $wpdb->insert(Tables::name(Tables::PROVIDERS), ['slug' => 'ecrm-renew-new', 'name' => 'Νέος Πάροχος']);
        $new     = (int) $wpdb->insert_id;
        $current = $this->program($old, 'Τωρινό', 0.20);
        $offer   = $this->program($new, 'Προσφορά', 0.12);

        (new ProviderGrantRepository())->set($partner, [$old, $new]);
        wp_set_current_user($partner);

        $make = function () use ($partner, $old, $current): int {
            $customer = (new CustomerRepository())->create($this->customerData());

            return (new ContractRepository())->create([
                'status' => 'active', 'energy_type' => 'power', 'category' => 'home', 'customer_id' => $customer,
                'provider_id' => $old, 'program_id' => $current,
                'start_date' => gmdate('Y-m-d', strtotime('-11 months')),
                'end_date'   => gmdate('Y-m-d', strtotime('+20 days')),
                'term_months' => 12,
                'extra_json' => (string) wp_json_encode(['guarantee' => '150', 'kad' => '47.11']),
            ], UserScope::forSelf($partner));
        };

        $renew = new WP_REST_Request('POST', '/ecrm/v1/contracts/' . $make() . '/renew');
        $renew->set_body_params(['program_id' => $offer]);
        $made  = rest_do_request($renew)->get_data();
        $draft = (new ContractRepository())->find((int) $made['contract_id'], UserScope::forSelf($partner));
        $extra = json_decode((string) $draft['extra_json'], true);

        self::assertSame('change_provider', (string) $draft['activation_type']);
        self::assertSame($new, (int) $draft['provider_id']);
        self::assertArrayNotHasKey('guarantee', $extra);
        self::assertSame('Παλιός Πάροχος', $extra['previous_provider']);
        self::assertSame('47.11', $extra['kad'], 'τα υπόλοιπα στοιχεία μένουν');

        $plain = rest_do_request(new WP_REST_Request('POST', '/ecrm/v1/contracts/' . $make() . '/renew'))->get_data();
        $same  = (new ContractRepository())->find((int) $plain['contract_id'], UserScope::forSelf($partner));

        self::assertSame('renewal', (string) $same['activation_type']);
        self::assertSame('150', json_decode((string) $same['extra_json'], true)['guarantee']);
    }

    private function program(int $provider, string $name, float $price): int
    {
        global $wpdb;

        $wpdb->insert(Tables::name(Tables::PROGRAMS), [
            'provider_id' => $provider, 'name' => $name, 'energy_type' => 'power', 'category' => 'home',
            'price_type' => 'fixed', 'price_kwh' => $price, 'fixed_charge' => 5, 'active' => 1,
            'price_updated' => gmdate('Y-m-d'),
        ]);

        return (int) $wpdb->insert_id;
    }

    /** @return array<string, mixed> */
    private function row(int $contract): array
    {
        $request = new WP_REST_Request('GET', '/ecrm/v1/renewals');
        $request->set_query_params(['days' => 60]);
        $rows = rest_do_request($request)->get_data()['rows'];

        return array_values(array_filter($rows, static fn ($r) => (int) $r['id'] === $contract))[0];
    }
}
