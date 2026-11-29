<?php

/**
 * (458) Η επωνυμία ενός μέλους.
 *
 * Απόφαση ιδιοκτήτη 29/11/2026: ο ίδιος την αλλάζει από το προφίλ του, και
 * από όλα τα άλλα σημεία μόνο ο διαχειριστής. Φαίνεται στην ομάδα, στους
 * συνεργάτες, στην καρτέλα και στις αιτήσεις.
 *
 * @kanonas K8
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use EnergyCRM\Access\Roles;
use EnergyCRM\Infrastructure\UserProfile;
use WP_REST_Request;
use WP_REST_Response;

final class MemberCompanyTest extends IntegrationTestCase
{
    private const COMPANY = 'ΑΦΟΙ ΜΕΡΚΟΥΡΗ & ΣΙΑ ΟΕ';

    protected function setUp(): void
    {
        parent::setUp();
        add_filter('pre_wp_mail', static fn (): bool => true);
    }

    protected function tearDown(): void
    {
        remove_all_filters('pre_wp_mail');
        parent::tearDown();
    }

    public function testTheAdministratorCreatesAPartnerWithItsCompany(): void
    {
        wp_set_current_user($this->makeAdministrator());

        $res = $this->post('/ecrm/v1/team', [
            'name'    => 'Νίκος Μερκούρης',
            'email'   => 'merkouris-' . wp_rand(1000, 9999) . '@example.test',
            'role'    => Roles::PARTNER,
            'company' => self::COMPANY,
        ]);

        self::assertSame(200, $res->get_status());
        $id = (int) $res->get_data()['id'];
        self::assertSame(self::COMPANY, UserProfile::company($id));

        $network = $this->get('/ecrm/v1/network');
        $mine    = array_values(array_filter(
            $network['partners'],
            static fn (array $p): bool => (int) $p['id'] === $id
        ));
        self::assertSame(self::COMPANY, $mine[0]['company']);
        self::assertTrue($network['can_company']);

        self::assertSame(self::COMPANY, $this->get('/ecrm/v1/team/' . $id)['member']['company']);
    }

    /** Ο συνεργάτης φτιάχνει πωλητή, αλλά επωνυμία δεν του βάζει. */
    public function testAPartnerCannotSetTheCompanyOfHisSeller(): void
    {
        wp_set_current_user($this->makeCrmUser(Roles::PARTNER));

        $res = $this->post('/ecrm/v1/team', [
            'name'    => 'Πωλητής',
            'email'   => 'seller-' . wp_rand(1000, 9999) . '@example.test',
            'company' => 'Κάτι',
        ]);

        self::assertSame(200, $res->get_status());
        self::assertSame('', UserProfile::company((int) $res->get_data()['id']));
        self::assertFalse($this->get('/ecrm/v1/team')['can_company']);

        $edit = $this->post('/ecrm/v1/team/' . (int) $res->get_data()['id'] . '/company', ['company' => 'Κάτι']);
        self::assertSame(403, $edit->get_status());
    }

    public function testTheAdministratorChangesAndClearsItFromTheCard(): void
    {
        $member = $this->makeCrmUser(Roles::PARTNER);
        wp_set_current_user($this->makeAdministrator());

        $res = $this->post('/ecrm/v1/team/' . $member . '/company', ['company' => self::COMPANY]);
        self::assertSame(200, $res->get_status());
        self::assertSame(self::COMPANY, UserProfile::company($member));

        $this->post('/ecrm/v1/team/' . $member . '/company', ['company' => '']);
        self::assertSame('', UserProfile::company($member));

        self::assertSame(404, $this->post('/ecrm/v1/team/999999/company', ['company' => 'x'])->get_status());
    }

    /** Ο ίδιος από το προφίλ του· τα άλλα στοιχεία του προφίλ μένουν. */
    public function testTheMemberSetsHisOwnFromTheProfile(): void
    {
        $member = $this->makeCrmUser(Roles::SELLER);
        wp_set_current_user($member);
        UserProfile::save($member, ['phone' => '6900000000']);

        $request = new WP_REST_Request('POST', '/ecrm/v1/me/profile');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) wp_json_encode(['company' => self::COMPANY]));
        $res = rest_do_request($request);

        self::assertSame(200, $res->get_status());
        self::assertSame(self::COMPANY, $res->get_data()['profile']['company']);
        self::assertSame('6900000000', UserProfile::prefs($member)['phone']);
    }

    /** @param array<string, mixed> $params */
    private function post(string $route, array $params): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', $route);
        $request->set_body_params($params);

        return rest_do_request($request);
    }

    /** @return array<string, mixed> */
    private function get(string $route): array
    {
        $res = rest_do_request(new WP_REST_Request('GET', $route));
        self::assertSame(200, $res->get_status(), $route);

        /** @var array<string, mixed> $data */
        $data = $res->get_data();

        return $data;
    }

    private function makeAdministrator(): int
    {
        $userId = $this->makePartner();
        $user   = get_user_by('id', $userId);
        self::assertNotFalse($user);
        $user->set_role('administrator');

        return $userId;
    }
}
