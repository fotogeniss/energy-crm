<?php

/**
 * (459) Ο χρήστης αλλάζει μόνος του το email του: κωδικός, σύνδεσμος στο
 * νέο email, αλλαγή μόνο όταν πατηθεί.
 *
 * @kanonas K8
 * @kanonas K10
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use EnergyCRM\Access\Roles;
use EnergyCRM\Domain\Security\EmailChange;
use EnergyCRM\Infrastructure\EmailChangeRequests;
use WP_REST_Request;
use WP_REST_Response;

final class EmailChangeTest extends IntegrationTestCase
{
    private const PASSWORD = 'Ena-Kalo-Kodiko-2026';

    private int $user;

    /** @var list<array<string, mixed>> */
    private array $mails = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->makeCrmUser(Roles::PARTNER);
        wp_set_password(self::PASSWORD, $this->user);
        wp_update_user(['ID' => $this->user, 'user_email' => 'old-' . $this->user . '@example.test']);
        wp_set_current_user($this->user);

        $this->mails = [];
        add_filter('pre_wp_mail', function ($return, array $atts): bool {
            $this->mails[] = $atts;

            return true;
        }, 10, 2);
    }

    protected function tearDown(): void
    {
        remove_all_filters('pre_wp_mail');
        parent::tearDown();
    }

    public function testAWrongPasswordChangesNothing(): void
    {
        $res = $this->ask('new-' . $this->user . '@example.test', 'λάθος');

        self::assertSame(400, $res->get_status());
        self::assertSame([], $this->mails);
        self::assertSame('', (new EmailChangeRequests())->pending($this->user));
    }

    public function testTheEmailChangesOnlyWhenTheLinkIsOpened(): void
    {
        $new = 'new-' . $this->user . '@example.test';
        $res = $this->ask($new, self::PASSWORD);

        self::assertSame(200, $res->get_status());
        self::assertSame($new, $res->get_data()['email_pending']);
        self::assertSame('old-' . $this->user . '@example.test', get_userdata($this->user)->user_email, 'όχι ακόμα');

        self::assertCount(1, $this->mails);
        self::assertSame($new, $this->mails[0]['to']);
        self::assertMatchesRegularExpression('/action=ecrm_email/', (string) $this->mails[0]['message']);

        $requests = new EmailChangeRequests();
        self::assertSame('invalid', $requests->confirm($this->user, 'λάθος-κλειδί'));
        self::assertSame('ok', $requests->confirm($this->user, $this->token()));
        self::assertSame($new, get_userdata($this->user)->user_email);
        self::assertSame('', $requests->pending($this->user));
        self::assertSame('invalid', $requests->confirm($this->user, $this->token()), 'ο σύνδεσμος δεν ξαναπιάνει');
    }

    public function testAnEmailOfAnotherAccountIsRefused(): void
    {
        $other = get_userdata($this->makeCrmUser(Roles::SELLER))->user_email;

        self::assertSame(400, $this->ask($other, self::PASSWORD)->get_status());
    }

    public function testAnOldLinkExpires(): void
    {
        $this->ask('late-' . $this->user . '@example.test', self::PASSWORD);
        $token = $this->token();

        $row       = get_user_meta($this->user, EmailChangeRequests::META_KEY, true);
        $row['at'] = time() - EmailChange::TTL - 60;
        update_user_meta($this->user, EmailChangeRequests::META_KEY, $row);

        self::assertSame('expired', (new EmailChangeRequests())->confirm($this->user, $token));
        self::assertSame('old-' . $this->user . '@example.test', get_userdata($this->user)->user_email);
    }

    public function testTheUserCanCancel(): void
    {
        $this->ask('cancel-' . $this->user . '@example.test', self::PASSWORD);
        $token = $this->token();

        $res = rest_do_request(new WP_REST_Request('DELETE', '/ecrm/v1/me/email'));
        self::assertSame(200, $res->get_status());
        self::assertSame('invalid', (new EmailChangeRequests())->confirm($this->user, $token));

        $security = rest_do_request(new WP_REST_Request('GET', '/ecrm/v1/me/security'))->get_data();
        self::assertSame('', $security['email_pending']);
    }

    private function ask(string $email, string $password): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', '/ecrm/v1/me/email');
        $request->set_body_params(['email' => $email, 'password' => $password]);

        return rest_do_request($request);
    }

    /**
     * Το κλειδί, από τον σύνδεσμο του τελευταίου email επιβεβαίωσης. Μετά την
     * αλλαγή το WordPress στέλνει και ειδοποίηση στο παλιό email, που δεν
     * έχει σύνδεσμο: γι' αυτό ψάχνουμε το email με τον σύνδεσμο, όχι το
     * τελευταίο.
     */
    private function token(): string
    {
        foreach (array_reverse($this->mails) as $mail) {
            if (preg_match('/action=ecrm_email[^\s]*[?&]t=([A-Za-z0-9]+)/', (string) $mail['message'], $m) === 1) {
                return $m[1];
            }
        }

        self::fail('Δεν βρέθηκε email με σύνδεσμο επιβεβαίωσης.');
    }
}
