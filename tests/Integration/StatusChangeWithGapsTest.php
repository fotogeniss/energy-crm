<?php

/**
 * (469) Διαχειριστής, Back office, Supervisor αλλάζουν κατάσταση ακόμη κι
 * όταν λείπει κάτι (ΑΦΜ, δικαιολογητικά, υπογραφή) ή εκτός σειράς, σε δύο
 * βήματα: πρώτα ο server λέει τι λείπει, μετά με `override` γίνεται, και οι
 * ελλείψεις γράφονται στο ιστορικό. Ο πωλητής μένει όπως πριν.
 *
 * @kanonas K4
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use EnergyCRM\Access\Roles;
use EnergyCRM\Access\UserScope;
use EnergyCRM\Persistence\ContractRepository;
use EnergyCRM\Persistence\CustomerRepository;
use EnergyCRM\Persistence\Tables;
use EnergyCRM\Services;
use WP_REST_Request;

final class StatusChangeWithGapsTest extends IntegrationTestCase
{
    private int $seller;

    private int $contract;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seller = $this->makeCrmUser(Roles::SELLER);
        $customer     = (new CustomerRepository())->create(['afm' => ''] + $this->customerData());

        $this->contract = (new ContractRepository())->create(
            ['status' => 'draft', 'customer_id' => $customer, 'energy_type' => 'power'],
            UserScope::forSelf($this->seller)
        );
    }

    protected function tearDown(): void
    {
        wp_set_current_user(0);

        parent::tearDown();
    }

    public function testTheSellerIsStillRefused(): void
    {
        wp_set_current_user($this->seller);

        $response = $this->move('active', false);

        self::assertSame(409, $response->get_status());
        self::assertArrayNotHasKey('override', $response->get_data());
        self::assertSame('draft', $this->storedStatus());
    }

    public function testTheSupervisorIsWarnedThenMayGoAhead(): void
    {
        wp_set_current_user($this->supervisorOfTheSeller());

        $first = $this->move('active', false);
        self::assertSame(422, $first->get_status());
        self::assertTrue($first->get_data()['override']);
        self::assertNotEmpty($first->get_data()['warnings']);
        self::assertStringContainsString('Εκτός σειράς', implode(' ', $first->get_data()['warnings']));
        self::assertSame('draft', $this->storedStatus(), 'Η πρώτη κλήση δεν αλλάζει τίποτα.');

        $second = $this->move('active', true);
        self::assertSame(200, $second->get_status(), (string) ($second->get_data()['error'] ?? ''));
        self::assertSame('active', $this->storedStatus());

        global $wpdb;
        $message = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT message FROM %i WHERE contract_id = %d AND type = 'status_change' ORDER BY id DESC LIMIT 1",
            Tables::name(Tables::EVENTS),
            $this->contract
        ));
        self::assertStringContainsString('Αλλαγή με ελλείψεις', $message);
    }

    public function testTheBackOfficeAndTheAdministratorToo(): void
    {
        wp_set_current_user($this->makeCrmUser(Roles::BACKOFFICE));
        self::assertTrue($this->move('registration', false)->get_data()['override'] ?? false);

        $admin = $this->makePartner();
        $user  = get_user_by('id', $admin);
        self::assertInstanceOf(\WP_User::class, $user);
        $user->set_role('administrator');
        wp_set_current_user($admin);
        self::assertSame(200, $this->move('active', true)->get_status());
    }

    public function testTheListOffersEveryStatusOfTheTrack(): void
    {
        wp_set_current_user($this->supervisorOfTheSeller());

        $route = '/ecrm/v1/contracts/' . $this->contract;
        $next  = $this->dispatch(new WP_REST_Request('GET', $route))['allowed_next'];

        self::assertContains('active', $next);
        self::assertNotContains('draft', $next, 'Όχι η τωρινή.');
        self::assertNotContains('awaiting_sim', $next, 'Όχι κατάσταση κινητής σε αίτηση ρεύματος.');
    }

    public function testAnotherKindOfApplicationIsNeverOverridden(): void
    {
        wp_set_current_user($this->supervisorOfTheSeller());

        $response = $this->move('awaiting_sim', true);

        self::assertSame(422, $response->get_status());
        self::assertArrayNotHasKey('override', $response->get_data());
        self::assertSame('draft', $this->storedStatus());
    }

    /** (495) Ο Supervisor βλέπει μόνο την ομάδα του: ο πωλητής μπαίνει σε αυτήν. */
    private function supervisorOfTheSeller(): int
    {
        $supervisor = $this->makeCrmUser(Roles::SUPERVISOR);
        Services::groups()->replace([
            ['id' => 1, 'name' => 'Ομάδα', 'note' => '', 'supervisors' => [$supervisor], 'members' => [$this->seller]],
        ]);

        return $supervisor;
    }

    private function move(string $to, bool $override): \WP_REST_Response
    {
        $request = new WP_REST_Request('POST', '/ecrm/v1/contracts/' . $this->contract . '/status');
        $request->set_body_params(['status' => $to, 'override' => $override]);

        return rest_do_request($request);
    }

    private function storedStatus(): string
    {
        return (string) $this->storedRow('contracts', $this->contract)['status'];
    }

    /** @return array<string, mixed> */
    private function dispatch(WP_REST_Request $request): array
    {
        $response = rest_do_request($request);
        self::assertSame(200, $response->get_status());

        /** @var array<string, mixed> $data */
        $data = $response->get_data();

        return $data;
    }
}
