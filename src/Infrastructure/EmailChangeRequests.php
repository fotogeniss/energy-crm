<?php

/**
 * (459) Αλλαγή email από τον ίδιο τον χρήστη: αίτημα με κωδικό, σύνδεσμος
 * επιβεβαίωσης στο νέο email, αλλαγή όταν πατηθεί. Κανόνες στο
 * `Domain\Security\EmailChange`.
 *
 * Ο σύνδεσμος ανοίγει στη σελίδα σύνδεσης (`wp-login.php?action=ecrm_email`)
 * και όχι σε REST ή στο wp-admin: δουλεύει και χωρίς να είναι συνδεδεμένος
 * ο χρήστης στη συσκευή όπου διαβάζει το email, και το wp-admin είναι
 * κλειστό στους μη διαχειριστές (414). Το αποτέλεσμα γράφεται πάνω από τη
 * φόρμα σύνδεσης.
 *
 * Στη βάση μένει μόνο το αποτύπωμα (sha256) του κλειδιού, όχι το ίδιο.
 * Οι λάθος κωδικοί μετρούν στο ίδιο όριο με την αλλαγή κωδικού
 * (`UserSessions`).
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Infrastructure;

use ECRM_Admin;
use EnergyCRM\Domain\Security\EmailChange;
use WP_User;

final class EmailChangeRequests
{
    public const META_KEY = 'ecrm_email_change';

    private const MESSAGES = [
        'ok'      => 'Το email σου άλλαξε. Συνδέσου με το νέο email ή με το όνομα χρήστη σου.',
        'expired' => 'Ο σύνδεσμος έληξε. Ζήτα ξανά την αλλαγή από το Προφίλ → Ασφάλεια.',
        'taken'   => 'Το email χρησιμοποιείται πια από άλλον λογαριασμό. Δεν έγινε αλλαγή.',
        'invalid' => 'Ο σύνδεσμος δεν ισχύει. Ζήτα ξανά την αλλαγή από το Προφίλ → Ασφάλεια.',
    ];

    public function register(): void
    {
        add_action('login_form_ecrm_email', [$this, 'confirmFromLink']);
        add_filter('login_message', [$this, 'loginMessage']);
    }

    /**
     * @return array{ok: bool, status?: int, error?: string, pending?: string}
     */
    public function request(WP_User $user, string $password, string $newEmail): array
    {
        if (UserSessions::tooManyFailures($user->ID)) {
            return ['ok' => false, 'status' => 429, 'error' => UserSessions::TOO_MANY];
        }

        if (! wp_check_password($password, $user->user_pass, $user->ID)) {
            UserSessions::recordFailure($user->ID);

            return ['ok' => false, 'status' => 400, 'error' => 'Ο κωδικός δεν είναι σωστός.'];
        }

        $email   = sanitize_email(trim($newEmail));
        $owner   = $email !== '' ? email_exists($email) : false;
        $problem = EmailChange::problem(
            $email !== '' ? $email : trim($newEmail),
            (string) $user->user_email,
            $owner !== false && (int) $owner !== (int) $user->ID
        );

        if ($problem !== null) {
            return ['ok' => false, 'status' => 400, 'error' => $problem];
        }

        UserSessions::clearFailures($user->ID);

        $token = wp_generate_password(40, false, false);

        update_user_meta($user->ID, self::META_KEY, [
            'email' => $email,
            'hash'  => EmailChange::hash($token),
            'at'    => time(),
        ]);

        if (! $this->sendLink($user, $email, $token)) {
            delete_user_meta($user->ID, self::META_KEY);

            return [
                'ok'     => false,
                'status' => 502,
                'error'  => 'Δεν στάλθηκε το email επιβεβαίωσης. Δοκίμασε ξανά αργότερα.',
            ];
        }

        return ['ok' => true, 'pending' => $email];
    }

    /** Το email που περιμένει επιβεβαίωση, ή ''. */
    public function pending(int $userId): string
    {
        $row = $this->row($userId);

        return $row !== null && ! EmailChange::expired($row['at'], time()) ? $row['email'] : '';
    }

    public function cancel(int $userId): void
    {
        delete_user_meta($userId, self::META_KEY);
    }

    /**
     * Ο σύνδεσμος από το email. Τελειώνει πάντα με ανακατεύθυνση στη σελίδα
     * σύνδεσης και ένα από τα MESSAGES.
     */
    public function confirmFromLink(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- το κλειδί του συνδέσμου είναι ο έλεγχος.
        $userId = isset($_GET['u']) ? absint(wp_unslash($_GET['u'])) : 0;
        $token  = isset($_GET['t']) ? sanitize_text_field(wp_unslash((string) $_GET['t'])) : '';
        // phpcs:enable

        $this->finish($this->confirm($userId, $token));
    }

    /**
     * Η ίδια η επιβεβαίωση, χωρίς ανακατεύθυνση (για τα τεστ).
     *
     * @return 'ok'|'expired'|'taken'|'invalid'
     */
    public function confirm(int $userId, string $token): string
    {
        $row = $this->row($userId);

        if ($row === null || ! EmailChange::matches($token, $row['hash'])) {
            return 'invalid';
        }

        if (EmailChange::expired($row['at'], time())) {
            $this->cancel($userId);

            return 'expired';
        }

        $owner = email_exists($row['email']);

        if ($owner !== false && (int) $owner !== $userId) {
            $this->cancel($userId);

            return 'taken';
        }

        // Το WordPress στέλνει μόνο του ειδοποίηση στο ΠΑΛΙΟ email
        // (send_email_change_email): αν δεν το ζήτησε ο ίδιος, το μαθαίνει.
        $result = wp_update_user(['ID' => $userId, 'user_email' => $row['email']]);
        $this->cancel($userId);

        return is_wp_error($result) ? 'invalid' : 'ok';
    }

    public function loginMessage(string $message): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- μόνο επιλογή μηνύματος.
        $key = isset($_GET['ecrm_email']) ? sanitize_key(wp_unslash((string) $_GET['ecrm_email'])) : '';

        if (! isset(self::MESSAGES[$key])) {
            return $message;
        }

        $class = $key === 'ok' ? 'message' : 'notice notice-error message';

        return $message . '<p class="' . esc_attr($class) . '">' . esc_html(self::MESSAGES[$key]) . '</p>';
    }

    /**
     * @return array{email: string, hash: string, at: int}|null
     */
    private function row(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $row = get_user_meta($userId, self::META_KEY, true);

        if (! is_array($row) || ! isset($row['email'], $row['hash'], $row['at'])) {
            return null;
        }

        return ['email' => (string) $row['email'], 'hash' => (string) $row['hash'], 'at' => (int) $row['at']];
    }

    private function sendLink(WP_User $user, string $email, string $token): bool
    {
        $link = add_query_arg(
            ['action' => 'ecrm_email', 'u' => (int) $user->ID, 't' => $token],
            site_url('wp-login.php', 'login')
        );

        $company = class_exists(ECRM_Admin::class)
            ? (string) ECRM_Admin::get('company_name', get_bloginfo('name'))
            : get_bloginfo('name');

        $subject = sprintf('Επιβεβαίωση νέου email — %s', $company);
        $body    = sprintf(
            "Γεια σου %s,\n\n"
                . "Ζήτησες να αλλάξει το email του λογαριασμού σου στο CRM σε αυτό εδώ.\n"
                . "Πάτησε τον σύνδεσμο για να ολοκληρωθεί (ισχύει 24 ώρες):\n%s\n\n"
                . "Αν δεν το ζήτησες εσύ, αγνόησε αυτό το μήνυμα: το email δεν αλλάζει.\n\n%s",
            $user->display_name,
            $link,
            $company
        );

        return wp_mail($email, $subject, $body);
    }

    /** @param 'ok'|'expired'|'taken'|'invalid' $result */
    private function finish(string $result): void
    {
        wp_safe_redirect(add_query_arg('ecrm_email', $result, wp_login_url()));
        exit;
    }
}
