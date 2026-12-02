<?php

/**
 * GET  /team/{id}/hidden  ποιων συνεργατών τις αιτήσεις δεν βλέπει ένας
 *                         Back office / Supervisor, και ποιους μπορεί να κρύψει
 * POST /team/{id}/hidden  {user_id, op: hide|show}
 *
 * (468) Μόνο ο διαχειριστής (απόφαση ιδιοκτήτη 02/12/2026). Κρύβεται μόνο ο
 * ίδιος ο συνεργάτης, όχι η ομάδα του. Το ΤΙ βλέπει τελικά ο θεατής το
 * αποφασίζει το `WordPressScopeResolver`· εδώ γράφεται μόνο η λίστα.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Http;

use EnergyCRM\Access\Capability;
use EnergyCRM\Access\Roles;
use EnergyCRM\Infrastructure\UserProfile;
use EnergyCRM\Persistence\HiddenOwnerRepository;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;

final class HiddenOwnersController implements Controller
{
    public function __construct(private readonly HiddenOwnerRepository $hidden)
    {
    }

    public function routes(): void
    {
        register_rest_route(Router::NAMESPACE, '/team/(?P<id>\d+)/hidden', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'show'],
                'permission_callback' => Guards::needs('manage_options'),
                'args'                => ['id' => ['type' => 'integer', 'required' => true]],
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'update'],
                'permission_callback' => Guards::needs('manage_options'),
                'args'                => [
                    'id'      => ['type' => 'integer', 'required' => true],
                    'user_id' => ['type' => 'integer', 'required' => true],
                    'op'      => ['type' => 'string', 'required' => true, 'enum' => ['hide', 'show']],
                ],
            ],
        ]);
    }

    public function show(WP_REST_Request $request): WP_REST_Response
    {
        $member = (int) $request['id'];

        if (! self::isCompanyWide($member)) {
            return new WP_REST_Response(['ok' => true, 'company' => false], 200);
        }

        return new WP_REST_Response(['ok' => true, 'company' => true] + $this->lists($member), 200);
    }

    public function update(WP_REST_Request $request): WP_REST_Response
    {
        $member = (int) $request['id'];
        $owner  = (int) $request['user_id'];

        if (! self::isCompanyWide($member)) {
            return new WP_REST_Response(
                ['ok' => false, 'error' => 'Μόνο σε Back office ή Supervisor.'],
                422
            );
        }

        $current = $this->hidden->of($member);

        if ($request['op'] === 'hide') {
            if (! self::isOwner($owner) || $owner === $member) {
                return new WP_REST_Response(['ok' => false, 'error' => 'Δεν βρέθηκε ο συνεργάτης.'], 422);
            }

            $current[] = $owner;
        } else {
            $current = array_values(array_diff($current, [$owner]));
        }

        $this->hidden->set($member, $current);

        return new WP_REST_Response(['ok' => true, 'company' => true] + $this->lists($member), 200);
    }

    /**
     * @return array{
     *   hidden: list<array{id: int, name: string, company: string, role_label: string, contracts: int}>,
     *   candidates: list<array{id: int, name: string, company: string, role_label: string}>
     * }
     */
    private function lists(int $member): array
    {
        $hiddenIds = $this->hidden->of($member);
        $counts    = $this->hidden->contractCounts($hiddenIds);
        $hidden    = [];
        $free      = [];

        foreach (get_users(['orderby' => 'display_name', 'fields' => 'all']) as $user) {
            if (! $user instanceof WP_User || (int) $user->ID === $member || ! self::isOwner((int) $user->ID)) {
                continue;
            }

            $id  = (int) $user->ID;
            $row = [
                'id'         => $id,
                'name'       => (string) $user->display_name,
                'company'    => UserProfile::company($id),
                'role_label' => self::roleLabel($user),
            ];

            if (in_array($id, $hiddenIds, true)) {
                $hidden[] = $row + ['contracts' => $counts[$id] ?? 0];
            } else {
                $free[] = $row;
            }
        }

        return ['hidden' => $hidden, 'candidates' => $free];
    }

    /**
     * Όποιος μπορεί να έχει αιτήσεις και δεν βλέπει ήδη όλη την εταιρεία:
     * συνεργάτες και πωλητές. Ο διαχειριστής και άλλοι Back office όχι.
     */
    private static function isOwner(int $userId): bool
    {
        return $userId > 0
            && user_can($userId, Capability::USE_CRM)
            && ! user_can($userId, 'manage_options')
            && ! user_can($userId, Capability::VIEW_ALL);
    }

    private static function isCompanyWide(int $userId): bool
    {
        return $userId > 0
            && get_userdata($userId) !== false
            && user_can($userId, Capability::VIEW_ALL)
            && ! user_can($userId, 'manage_options');
    }

    private static function roleLabel(WP_User $user): string
    {
        foreach ((array) $user->roles as $role) {
            if (isset(Roles::matrix()[$role])) {
                return Roles::matrix()[$role]['label'];
            }
        }

        return '';
    }
}
