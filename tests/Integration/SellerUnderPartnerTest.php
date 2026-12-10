<?php

/**
 * (474) Ο διαχειριστής φτιάχνει πωλητή κάτω από Συνεργάτη και αλλάζει τον
 * Συνεργάτη ενός πωλητή. Απόφαση ιδιοκτήτη 10/12/2026: μόνο ο διαχειριστής·
 * οι αιτήσεις και οι προμήθειες μένουν στον πωλητή.
 *
 * @package EnergyCRM
 * @kanonas K6
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use EnergyCRM\Access\Roles;
use EnergyCRM\Access\UserScope;
use EnergyCRM\Persistence\ContractRepository;
use EnergyCRM\Persistence\Tables;
use EnergyCRM\Persistence\TeamRepository;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;

final class SellerUnderPartnerTest extends IntegrationTestCase
{
    public function testTheAdministratorCreatesASellerUnderAPartner(): void
    {
        $admin   = $this->administrator();
        $partner = $this->makeCrmUser(Roles::PARTNER);
        wp_set_current_user($admin);
        $this->silenceMail();

        $under = $this->create('under-partner@example.test', $partner);
        $mine  = $this->create('under-admin@example.test', 0);

        self::assertSame(200, $under->get_status());
        self::assertSame(200, $mine->get_status());
        self::assertSame($partner, $this->parentOf((int) $under->get_data()['id']));
        self::assertSame($admin, $this->parentOf((int) $mine->get_data()['id']));
    }

    public function testOnlyUnderAnActivePartnerAndOnlyByTheAdministrator(): void
    {
        $admin    = $this->administrator();
        $partner  = $this->makeCrmUser(Roles::PARTNER);
        $other    = $this->makeCrmUser(Roles::PARTNER);
        $seller   = $this->makeCrmUser(Roles::SELLER);
        $disabled = $this->makeCrmUser(Roles::PARTNER);
        update_user_meta($disabled, TeamRepository::DISABLED_META, '1');
        $this->silenceMail();

        wp_set_current_user($admin);
        self::assertSame(422, $this->create('to-seller@example.test', $seller)->get_status());
        self::assertSame(422, $this->create('to-disabled@example.test', $disabled)->get_status());
        self::assertFalse(email_exists('to-seller@example.test'), 'Η άρνηση δεν αφήνει λογαριασμό πίσω της.');

        wp_set_current_user($partner);
        self::assertSame(403, $this->create('by-partner@example.test', $other)->get_status());
        self::assertFalse(email_exists('by-partner@example.test'));
    }

    public function testTheAdministratorMovesASellerToAnotherPartner(): void
    {
        $admin  = $this->administrator();
        $first  = $this->makeCrmUser(Roles::PARTNER);
        $second = $this->makeCrmUser(Roles::PARTNER);
        $seller = $this->makeCrmUser(Roles::SELLER);
        update_user_meta($seller, TeamRepository::PARENT_META, $first);
        $contract = $this->makeContract($seller);
        wp_set_current_user($admin);

        $moved = $this->move($seller, $second);
        self::assertSame(200, $moved->get_status());
        self::assertTrue($moved->get_data()['moved']);
        self::assertSame($second, $this->parentOf($seller));

        // Η αίτηση μένει στον πωλητή: αλλάζει μόνο η ομάδα του.
        global $wpdb;
        $owner = (int) $wpdb->get_var(
            $wpdb->prepare('SELECT partner_user_id FROM %i WHERE id = %d', Tables::name(Tables::CONTRACTS), $contract)
        );
        self::assertSame($seller, $owner);

        self::assertSame(200, $this->move($seller, 0)->get_status());
        self::assertSame($admin, $this->parentOf($seller), '0 = στην ομάδα του διαχειριστή.');
        self::assertFalse($this->move($seller, 0)->get_data()['moved']);
    }

    public function testNotUnderASellerNorUnderHisOwnTeam(): void
    {
        $admin   = $this->administrator();
        $boss    = $this->makeCrmUser(Roles::PARTNER);
        $below   = $this->makeCrmUser(Roles::PARTNER);
        $seller  = $this->makeCrmUser(Roles::SELLER);
        update_user_meta($below, TeamRepository::PARENT_META, $boss);
        update_user_meta($seller, TeamRepository::PARENT_META, $boss);
        wp_set_current_user($admin);

        self::assertSame(422, $this->move($boss, $below)->get_status(), 'Κύκλος στο δέντρο.');
        self::assertSame(422, $this->move($below, $seller)->get_status(), 'Μόνο κάτω από Συνεργάτη.');
        self::assertSame(404, $this->move($admin, $boss)->get_status(), 'Ο διαχειριστής δεν μετακινείται.');
        self::assertSame($boss, $this->parentOf($below));
    }

    public function testAPartnerCannotMoveAnyone(): void
    {
        $partner = $this->makeCrmUser(Roles::PARTNER);
        $other   = $this->makeCrmUser(Roles::PARTNER);
        $seller  = $this->makeCrmUser(Roles::SELLER);
        update_user_meta($seller, TeamRepository::PARENT_META, $partner);
        wp_set_current_user($partner);

        self::assertSame(403, $this->move($seller, $other)->get_status());
        self::assertSame($partner, $this->parentOf($seller));
    }

    public function testTheCardTellsTheAdministratorWhereHeBelongs(): void
    {
        $admin   = $this->administrator();
        $partner = $this->makeCrmUser(Roles::PARTNER);
        $seller  = $this->makeCrmUser(Roles::SELLER);
        update_user_meta($seller, TeamRepository::PARENT_META, $partner);

        wp_set_current_user($admin);
        $member = rest_do_request(new WP_REST_Request('GET', '/ecrm/v1/team/' . $seller))->get_data()['member'];
        self::assertSame($partner, $member['manager_id']);
        self::assertTrue($member['can_move']);
        self::assertContains($partner, array_column($member['managers'], 'id'));

        $team = rest_do_request(new WP_REST_Request('GET', '/ecrm/v1/team'))->get_data();
        self::assertContains($partner, array_column($team['managers'], 'id'));

        wp_set_current_user($partner);
        $member = rest_do_request(new WP_REST_Request('GET', '/ecrm/v1/team/' . $seller))->get_data()['member'];
        self::assertFalse($member['can_move']);
        self::assertSame([], $member['managers']);
        self::assertSame([], rest_do_request(new WP_REST_Request('GET', '/ecrm/v1/team'))->get_data()['managers']);
    }

    /** (476) «Κάτω δίκτυο»: ποιοι πωλητές προσφέρονται, και ο νέος συνεργάτης κάτω από συνεργάτη. */
    public function testThePartnerCardOffersTheSellersNotAlreadyBelowHim(): void
    {
        $admin    = $this->administrator();
        $partner  = $this->makeCrmUser(Roles::PARTNER);
        $other    = $this->makeCrmUser(Roles::PARTNER);
        $mine     = $this->makeCrmUser(Roles::SELLER);
        $elsewhere = $this->makeCrmUser(Roles::SELLER);
        $off      = $this->makeCrmUser(Roles::SELLER);
        update_user_meta($mine, TeamRepository::PARENT_META, $partner);
        update_user_meta($elsewhere, TeamRepository::PARENT_META, $other);
        update_user_meta($off, TeamRepository::DISABLED_META, '1');
        $this->silenceMail();

        wp_set_current_user($admin);
        $card    = rest_do_request(new WP_REST_Request('GET', '/ecrm/v1/team/' . $partner))->get_data();
        $offered = array_column($card['available_sellers'], 'id');

        self::assertTrue($card['member']['can_add_below']);
        self::assertContains($elsewhere, $offered);
        self::assertNotContains($mine, $offered, 'Είναι ήδη από κάτω του.');
        // (478) Και ο ανενεργός, με σήμανση: «δεν μου βγάζει όλους τους πωλητές».
        self::assertContains($off, $offered);
        $byId = array_column($card['available_sellers'], 'active', 'id');
        self::assertFalse($byId[$off]);
        self::assertTrue($byId[$elsewhere]);

        $seller = rest_do_request(new WP_REST_Request('GET', '/ecrm/v1/team/' . $elsewhere))->get_data();
        self::assertFalse($seller['member']['can_add_below'], 'Μόνο σε καρτέλα Συνεργάτη.');

        $request = new WP_REST_Request('POST', '/ecrm/v1/team');
        $request->set_body_params([
            'name' => 'Νέος Συνεργάτης', 'email' => 'new-partner-476@example.test',
            'role' => Roles::PARTNER, 'manager_id' => $partner,
        ]);
        $made = rest_do_request($request);
        self::assertSame(200, $made->get_status());
        self::assertSame($partner, $this->parentOf((int) $made->get_data()['id']));

        $network = rest_do_request(new WP_REST_Request('GET', '/ecrm/v1/network'))->get_data();
        self::assertContains($partner, array_column($network['managers'], 'id'));

        wp_set_current_user($partner);
        $own = rest_do_request(new WP_REST_Request('GET', '/ecrm/v1/team/' . $partner))->get_data();
        self::assertFalse($own['member']['can_add_below']);
        self::assertSame([], $own['available_sellers']);
        self::assertSame([], rest_do_request(new WP_REST_Request('GET', '/ecrm/v1/network'))->get_data()['managers']);
    }

    /** (480) Με κωδικό από αυτόν που το φτιάχνει: έτοιμος λογαριασμός, χωρίς email· αδύναμος = κανένας λογαριασμός. */
    public function testAChosenPasswordMakesTheAccountReadyWithoutAnInvite(): void
    {
        $partner = $this->makeCrmUser(Roles::PARTNER);
        $mails   = 0;
        add_filter('pre_wp_mail', static function () use (&$mails): bool {
            $mails++;

            return true;
        });
        wp_set_current_user($partner);

        $weak = new WP_REST_Request('POST', '/ecrm/v1/team');
        $weak->set_body_params(['name' => 'Αδύναμος', 'email' => 'weak-480@example.test', 'password' => 'short']);
        self::assertSame(422, rest_do_request($weak)->get_status());
        self::assertFalse(email_exists('weak-480@example.test'), 'Η άρνηση δεν αφήνει λογαριασμό (K10).');

        $request = new WP_REST_Request('POST', '/ecrm/v1/team');
        $request->set_body_params([
            'name' => 'Με Κωδικό', 'email' => 'pw-480@example.test', 'role' => Roles::SELLER,
            'password' => 'Brx7-kiwi-Lamp9',
        ]);
        $made = rest_do_request($request);
        $data = $made->get_data();

        self::assertSame(200, $made->get_status());
        self::assertTrue($data['password_set']);
        self::assertFalse($data['invited']);
        self::assertSame(0, $mails, 'Με δικό του κωδικό δεν φεύγει πρόσκληση.');
        self::assertArrayNotHasKey('password', $data, 'Ο κωδικός δεν επιστρέφεται.');

        $user = get_user_by('id', (int) $data['id']);
        self::assertInstanceOf(WP_User::class, $user);
        self::assertTrue(wp_check_password('Brx7-kiwi-Lamp9', $user->user_pass, $user->ID));
        self::assertSame($partner, $this->parentOf((int) $data['id']));
    }

    private function create(string $email, int $managerId): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', '/ecrm/v1/team');
        $request->set_body_params([
            'name'       => 'Νέος Πωλητής',
            'email'      => $email,
            'role'       => Roles::SELLER,
            'manager_id' => $managerId,
        ]);

        return rest_do_request($request);
    }

    private function move(int $member, int $managerId): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', '/ecrm/v1/team/' . $member . '/manager');
        $request->set_header('Content-Type', 'application/json');
        $request->set_body((string) wp_json_encode(['manager_id' => $managerId]));

        return rest_do_request($request);
    }

    private function makeContract(int $ownerId): int
    {
        $contractId = (new ContractRepository())->create(
            ['status' => 'presale', 'supply_number' => '12345678901', 'energy_type' => 'power'],
            UserScope::forSelf($ownerId)
        );
        self::assertGreaterThan(0, $contractId);

        return $contractId;
    }

    private function parentOf(int $userId): int
    {
        return (int) get_user_meta($userId, TeamRepository::PARENT_META, true);
    }

    private function silenceMail(): void
    {
        add_filter('pre_wp_mail', static fn (): bool => true);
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
