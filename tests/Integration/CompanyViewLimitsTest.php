<?php

/**
 * (468) Τι βλέπει ένας Back office / Supervisor: κρυφοί συνεργάτες και
 * επιτρεπόμενοι πάροχοι, παντού (λίστα, καρτέλα, πελάτες), και ότι τα ορίζει
 * μόνο ο διαχειριστής.
 *
 * @kanonas K10
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use EnergyCRM\Access\Roles;
use EnergyCRM\Access\UserScope;
use EnergyCRM\Persistence\ContractRepository;
use EnergyCRM\Persistence\CustomerRepository;
use EnergyCRM\Persistence\HiddenOwnerRepository;
use EnergyCRM\Persistence\Tables;
use EnergyCRM\Providers\Persistence\ProviderGrantRepository;
use WP_REST_Request;
use WP_User;

final class CompanyViewLimitsTest extends IntegrationTestCase
{
    private int $partnerA;

    private int $partnerB;

    private int $supervisor;

    private int $providerOne;

    private int $providerTwo;

    /** @var array{a: int, b: int, c: int} */
    private array $contracts;

    protected function setUp(): void
    {
        parent::setUp();

        global $wpdb;

        $this->partnerA   = $this->makeCrmUser(Roles::PARTNER);
        $this->partnerB   = $this->makeCrmUser(Roles::PARTNER);
        $this->supervisor = $this->makeCrmUser(Roles::SUPERVISOR);

        $providers = Tables::name(Tables::PROVIDERS);
        $wpdb->insert($providers, ['slug' => 'vis-one-' . wp_rand(), 'name' => 'Πάροχος Ένα', 'active' => 1]);
        $this->providerOne = (int) $wpdb->insert_id;
        $wpdb->insert($providers, ['slug' => 'vis-two-' . wp_rand(), 'name' => 'Πάροχος Δύο', 'active' => 1]);
        $this->providerTwo = (int) $wpdb->insert_id;

        $make = function (int $owner, int $provider, string $afm): int {
            $customer = (new CustomerRepository())->create($this->customerData($afm));

            return (new ContractRepository())->create(
                ['status' => 'draft', 'customer_id' => $customer, 'provider_id' => $provider],
                UserScope::forSelf($owner)
            );
        };

        $this->contracts = [
            'a' => $make($this->partnerA, $this->providerOne, '090003373'),
            'b' => $make($this->partnerB, $this->providerOne, '094014201'),
            'c' => $make($this->partnerB, $this->providerTwo, '099999999'),
        ];
    }

    protected function tearDown(): void
    {
        wp_set_current_user(0);

        parent::tearDown();
    }

    public function testTheSupervisorRoleExistsAndSeesEveryoneWithoutLimits(): void
    {
        wp_set_current_user($this->supervisor);

        $ids = $this->listed();

        foreach ($this->contracts as $key => $id) {
            self::assertContains($id, $ids, 'Χωρίς περιορισμούς λείπει η ' . $key);
        }
    }

    public function testAHiddenPartnerDisappearsFromListCardAndCustomers(): void
    {
        (new HiddenOwnerRepository())->set($this->supervisor, [$this->partnerA]);
        wp_set_current_user($this->supervisor);

        $ids = $this->listed();
        self::assertNotContains($this->contracts['a'], $ids, 'Φάνηκε αίτηση κρυφού συνεργάτη.');
        self::assertContains($this->contracts['b'], $ids);
        self::assertContains($this->contracts['c'], $ids);

        $card = rest_do_request(new WP_REST_Request('GET', '/ecrm/v1/contracts/' . $this->contracts['a']));
        self::assertSame(404, $card->get_status(), 'Η καρτέλα κρυφής αίτησης άνοιξε.');

        $request = new WP_REST_Request('GET', '/ecrm/v1/customers');
        $request->set_param('scope', 'team');
        $shown = array_map('intval', array_column((array) (rest_do_request($request)->get_data()['rows'] ?? []), 'id'));

        self::assertNotContains(
            (int) $this->storedRow('contracts', $this->contracts['a'])['customer_id'],
            $shown,
            'Ο πελάτης του κρυφού συνεργάτη φάνηκε.'
        );
        self::assertContains((int) $this->storedRow('contracts', $this->contracts['b'])['customer_id'], $shown);
    }

    public function testOnlyTheChosenProvidersAreVisible(): void
    {
        (new ProviderGrantRepository(ProviderGrantRepository::VIEW_META))->set($this->supervisor, [$this->providerOne]);
        wp_set_current_user($this->supervisor);

        $ids = $this->listed();
        self::assertContains($this->contracts['a'], $ids);
        self::assertContains($this->contracts['b'], $ids);
        self::assertNotContains($this->contracts['c'], $ids, 'Φάνηκε αίτηση άλλου παρόχου.');

        $card = rest_do_request(new WP_REST_Request('GET', '/ecrm/v1/contracts/' . $this->contracts['c']));
        self::assertSame(404, $card->get_status());
    }

    /** Μια παλιά λίστα πώλησης (πρώην πωλητής) δεν κρύβει τίποτα από Back office. */
    public function testAnOldSalesListDoesNotLimitTheBackOffice(): void
    {
        (new ProviderGrantRepository())->set($this->supervisor, [$this->providerOne]);
        wp_set_current_user($this->supervisor);

        self::assertContains($this->contracts['c'], $this->listed());
    }

    public function testOnlyTheAdministratorSetsTheLimits(): void
    {
        wp_set_current_user($this->supervisor);

        $hide = new WP_REST_Request('POST', '/ecrm/v1/team/' . $this->supervisor . '/hidden');
        $hide->set_body_params(['user_id' => $this->partnerA, 'op' => 'hide']);
        self::assertSame(403, rest_do_request($hide)->get_status());

        wp_set_current_user($this->administrator());

        $response = rest_do_request($hide);
        self::assertSame(200, $response->get_status());
        self::assertSame([$this->partnerA], array_column($response->get_data()['hidden'], 'id'));
        self::assertNotContains($this->partnerA, array_column($response->get_data()['candidates'], 'id'));
        self::assertSame([$this->partnerA], (new HiddenOwnerRepository())->of($this->supervisor));

        $show = new WP_REST_Request('POST', '/ecrm/v1/team/' . $this->supervisor . '/hidden');
        $show->set_body_params(['user_id' => $this->partnerA, 'op' => 'show']);
        self::assertSame([], rest_do_request($show)->get_data()['hidden']);
    }

    public function testChoosingEveryProviderRemovesTheLimit(): void
    {
        wp_set_current_user($this->administrator());
        $view = new ProviderGrantRepository(ProviderGrantRepository::VIEW_META);

        $route = '/ecrm/v1/team/' . $this->supervisor . '/providers';
        $card  = rest_do_request(new WP_REST_Request('GET', $route))->get_data();
        self::assertTrue($card['company']);
        self::assertTrue($card['editable']);
        self::assertTrue($card['unrestricted']);

        $set = new WP_REST_Request('POST', '/ecrm/v1/team/' . $this->supervisor . '/providers');
        $set->set_body_params(['provider_ids' => [$this->providerOne]]);
        $data = rest_do_request($set)->get_data();
        self::assertTrue($data['ok']);
        self::assertFalse($data['unrestricted']);
        self::assertSame([$this->providerOne], $view->grantsOf($this->supervisor));

        $all = new WP_REST_Request('POST', '/ecrm/v1/team/' . $this->supervisor . '/providers');
        $all->set_body_params(['provider_ids' => array_column($card['providers'], 'id')]);
        self::assertTrue(rest_do_request($all)->get_data()['unrestricted']);
        self::assertFalse($view->has($this->supervisor), 'Το «Όλοι» πρέπει να σβήνει τη λίστα.');
    }

    /** @return list<int> */
    private function listed(): array
    {
        $request = new WP_REST_Request('GET', '/ecrm/v1/contracts');
        $request->set_param('scope', 'team');
        $request->set_param('per_page', 100);
        $response = rest_do_request($request);

        self::assertSame(200, $response->get_status());

        return array_map('intval', array_column($response->get_data()['rows'], 'id'));
    }

    private function administrator(): int
    {
        $userId = $this->makePartner();
        $user   = get_user_by('id', $userId);
        self::assertInstanceOf(WP_User::class, $user);
        $user->set_role('administrator');

        return $userId;
    }
}
