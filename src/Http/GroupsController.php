<?php

/**
 * GET    /groups       οι ομάδες Supervisor, με μέλη και νούμερα, και ποιοι
 *                      μπορούν να μπουν (Supervisor, συνεργάτες, πωλητές)
 * POST   /groups       {id?, name, note, supervisors[], members[]} νέα ή αλλαγή
 * DELETE /groups/{id}
 *
 * (495) Μόνο ο διαχειριστής (ιδιοκτήτης 15/12/2026: «αυτό θα το βλέπει ο
 * admin, ο Supervisor θα βλέπει μόνο το δικό του group»). Τι βλέπει τελικά ο
 * Supervisor το αποφασίζει το `WordPressScopeResolver`· εδώ γράφεται μόνο η
 * λίστα. Docs: mockup «Ομάδες Supervisor», εγκρίθηκε 15/12.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Http;

use EnergyCRM\Access\Capability;
use EnergyCRM\Access\Roles;
use EnergyCRM\Domain\Team\Groups;
use EnergyCRM\Infrastructure\UserProfile;
use EnergyCRM\Persistence\GroupRepository;
use EnergyCRM\Persistence\NetworkRepository;
use EnergyCRM\Persistence\ProviderRepository;
use InvalidArgumentException;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;

/**
 * @phpstan-import-type Group from Groups
 */
final class GroupsController implements Controller
{
    public function __construct(
        private readonly GroupRepository $groups,
        private readonly ?ProviderRepository $providers = null,
        private readonly ?NetworkRepository $network = null,
    ) {
    }

    public function routes(): void
    {
        $admin = Guards::needs('manage_options');

        register_rest_route(Router::NAMESPACE, '/groups', [
            [
                'methods'             => 'GET',
                'callback'            => [$this, 'index'],
                'permission_callback' => $admin,
            ],
            [
                'methods'             => 'POST',
                'callback'            => [$this, 'save'],
                'permission_callback' => $admin,
                'args'                => [
                    'id'          => ['type' => 'integer', 'default' => 0],
                    'name'        => ['type' => 'string', 'required' => true],
                    'note'        => ['type' => 'string', 'default' => ''],
                    'supervisors' => ['type' => 'array', 'default' => [], 'items' => ['type' => 'integer']],
                    'members'     => ['type' => 'array', 'default' => [], 'items' => ['type' => 'integer']],
                    // (496) Πάροχοι της ομάδας· κενό = όλοι.
                    'providers'   => ['type' => 'array', 'default' => [], 'items' => ['type' => 'integer']],
                    // (503) Όλο το δίκτυο συνεργατών αυτόματα· τα μέλη αγνοούνται.
                    'network'     => ['type' => 'boolean', 'default' => false],
                    'excluded'    => ['type' => 'array', 'default' => [], 'items' => ['type' => 'integer']],
                ],
            ],
        ]);

        register_rest_route(Router::NAMESPACE, '/groups/(?P<id>\d+)', [
            'methods'             => 'DELETE',
            'callback'            => [$this, 'delete'],
            'permission_callback' => $admin,
            'args'                => ['id' => ['type' => 'integer', 'required' => true]],
        ]);
    }

    public function index(): WP_REST_Response
    {
        return new WP_REST_Response(['ok' => true] + $this->payload(), 200);
    }

    public function save(WP_REST_Request $request): WP_REST_Response
    {
        $supervisors = array_map('intval', (array) $request['supervisors']);
        $network     = (bool) $request['network'];
        // (511) Και στο δίκτυο: μέλη = όσοι προστέθηκαν με το χέρι.
        $members     = array_map('intval', (array) $request['members']);
        $excluded    = $network ? array_map('intval', (array) $request['excluded']) : [];

        foreach ($supervisors as $id) {
            if (! self::isSupervisor($id)) {
                return self::error('Ο Supervisor πρέπει να έχει ρόλο «Supervisor».');
            }
        }

        foreach ($members as $id) {
            if (! self::isMember($id)) {
                return self::error('Μέλος ομάδας γίνεται μόνο συνεργάτης ή πωλητής.');
            }
        }

        try {
            $result = Groups::save(
                $this->groups->all(),
                (int) $request['id'],
                (string) $request['name'],
                (string) $request['note'],
                $supervisors,
                $members,
                $this->knownProviders(array_map('intval', (array) $request['providers'])),
                $network,
                $excluded
            );
        } catch (InvalidArgumentException $e) {
            return self::error($e->getMessage());
        }

        $this->groups->replace($result['groups']);

        return new WP_REST_Response(['ok' => true, 'id' => $result['id']] + $this->payload(), 200);
    }

    public function delete(WP_REST_Request $request): WP_REST_Response
    {
        $this->groups->replace(Groups::remove($this->groups->all(), (int) $request['id']));

        return new WP_REST_Response(['ok' => true] + $this->payload(), 200);
    }

    /**
     * @return array{
     *   groups: list<array<string, mixed>>,
     *   people: list<array<string, mixed>>,
     *   supervisors: list<array<string, mixed>>,
     *   providers: list<array{id: int, name: string, logo: string}>
     * }
     */
    private function payload(): array
    {
        $all    = $this->groups->all();
        $people = [];
        $sups   = [];
        $names  = [];

        foreach (get_users(['orderby' => 'display_name', 'fields' => 'all']) as $user) {
            if (! $user instanceof WP_User) {
                continue;
            }

            $id         = (int) $user->ID;
            $names[$id] = (string) $user->display_name;

            if (self::isSupervisor($id)) {
                $sups[] = ['id' => $id, 'name' => (string) $user->display_name];
            } elseif (self::isMember($id)) {
                $people[] = [
                    'id'         => $id,
                    'name'       => (string) $user->display_name,
                    'company'    => UserProfile::company($id),
                    'role_label' => self::roleLabel($user),
                    'partner'    => in_array(Roles::PARTNER, (array) $user->roles, true),
                    'group'      => Groups::groupOf($all, $id),
                ];
            }
        }

        // (503) Η ομάδα «δίκτυο» δείχνει όλο το δίκτυο συνεργατών όπως είναι τώρα.
        $networkIds = null;
        $netIds     = function () use (&$networkIds): array {
            return $networkIds ??= $this->network?->partnerNetworkIds() ?? [];
        };
        // (511) Ένας κανόνας για το ποιος είναι μέσα: Groups::peopleOf().
        $peopleOf   = static fn (array $g): array => array_values(array_diff(
            Groups::peopleOf($g, $netIds),
            $g['supervisors']
        ));

        $memberIds = [];
        foreach ($all as $g) {
            array_push($memberIds, ...$peopleOf($g));
        }
        $stats  = $this->groups->stats(array_values(array_unique($memberIds)), (string) wp_date('Y-m-01 00:00:00'));
        $groups = [];

        foreach ($all as $g) {
            $month   = 0;
            $active  = 0;
            $inGroup = $peopleOf($g);

            foreach ($inGroup as $m) {
                $month  += $stats[$m]['month'] ?? 0;
                $active += $stats[$m]['active'] ?? 0;
            }

            $groups[] = [
                'id'          => $g['id'],
                'name'        => $g['name'],
                'note'        => $g['note'],
                'supervisors' => array_map(
                    static fn (int $id): array => ['id' => $id, 'name' => $names[$id] ?? '#' . $id],
                    $g['supervisors']
                ),
                'members'     => array_map(
                    static fn (int $id): array => [
                        'id'    => $id,
                        'name'  => $names[$id] ?? '#' . $id,
                        'month' => $stats[$id]['month'] ?? 0,
                        // (511) Μπήκε από το δίκτυο, όχι με το χέρι.
                        'auto'  => $g['network'] && ! in_array($id, $g['members'], true),
                    ],
                    $inGroup
                ),
                'extra'       => $g['network'] ? $g['members'] : [],
                'excluded'    => array_map(
                    static fn (int $id): array => ['id' => $id, 'name' => $names[$id] ?? '#' . $id],
                    $g['excluded']
                ),
                'month'       => $month,
                'active'      => $active,
                'providers'   => $g['providers'],
                'network'     => $g['network'],
            ];
        }

        $catalogue = array_map(
            static fn (array $p): array => [
                'id'   => (int) $p['id'],
                'name' => (string) $p['name'],
                'logo' => (string) ($p['logo_url'] ?? ''),
            ],
            $this->providers?->active() ?? []
        );

        return ['groups' => $groups, 'people' => $people, 'supervisors' => $sups, 'providers' => $catalogue];
    }

    /**
     * Μόνο ενεργοί πάροχοι· όλοι μαζί = κανένας περιορισμός (κενή λίστα), ώστε
     * ένας νέος πάροχος αύριο να φαίνεται και σε ομάδα που «είχε όλους».
     *
     * @param list<int> $requested
     * @return list<int>
     */
    private function knownProviders(array $requested): array
    {
        $active = array_map(static fn (array $p): int => (int) $p['id'], $this->providers?->active() ?? []);
        $chosen = array_values(array_intersect($requested, $active));

        return $active !== [] && array_diff($active, $chosen) === [] ? [] : $chosen;
    }

    private static function isSupervisor(int $userId): bool
    {
        $user = get_userdata($userId);

        return $user !== false && in_array(Roles::SUPERVISOR, (array) $user->roles, true);
    }

    /** Συνεργάτες και πωλητές: όσοι έχουν αιτήσεις και δεν βλέπουν ήδη όλη την εταιρεία. */
    private static function isMember(int $userId): bool
    {
        return $userId > 0
            && user_can($userId, Capability::USE_CRM)
            && ! user_can($userId, 'manage_options')
            && ! user_can($userId, Capability::VIEW_ALL);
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

    private static function error(string $message): WP_REST_Response
    {
        return new WP_REST_Response(['ok' => false, 'error' => $message], 422);
    }
}
