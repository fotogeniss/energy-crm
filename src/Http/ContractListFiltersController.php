<?php

/**
 * GET /contracts/filters  οι επιλογές των φίλτρων της λίστας Αιτήσεων.
 *
 * (503) Ιδιοκτήτης 16/12/2026: «φίλτρα στις αιτήσεις: ομάδα, συνεργάτης,
 * πωλητής» και, μετά τη μακέτα, «βάλε και τα άλλα δύο» (Πάροχος, Διάστημα).
 * Αποφάσεις:
 * - Τα βλέπουν ο διαχειριστής, ο Back office και ο Supervisor.
 * - «Συνεργάτης» = οι αιτήσεις του ΚΑΙ όλου του δικτύου του· «Πωλητής» = μόνο
 *   του ίδιου.
 *
 * Οι επιλογές είναι μόνο όσοι ήδη φαίνονται στο scope του χρήστη (K8): ο
 * Supervisor βλέπει μόνο τις ομάδες του και τους ανθρώπους τους. Το ίδιο το
 * φίλτρο στενεύει το scope (`ListFilter`), δεν το ανοίγει ποτέ.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Http;

use EnergyCRM\Access\Capability;
use EnergyCRM\Access\ListFilter;
use EnergyCRM\Access\NetworkPath;
use EnergyCRM\Access\ProviderVisibility;
use EnergyCRM\Access\Roles;
use EnergyCRM\Access\ScopeResolver;
use EnergyCRM\Access\UserScope;
use EnergyCRM\Domain\Team\Groups;
use EnergyCRM\Persistence\GroupRepository;
use EnergyCRM\Persistence\NetworkRepository;
use EnergyCRM\Persistence\ProviderRepository;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;

final class ContractListFiltersController implements Controller
{
    public function __construct(
        private readonly ScopeResolver $scopes,
        private readonly GroupRepository $groups,
        private readonly NetworkRepository $network,
        private readonly ProviderRepository $providers,
        private readonly ?ProviderVisibility $access = null,
    ) {
    }

    /** @var array<int, list<int>|null> Οι πάροχοι κάθε ανθρώπου, μία φορά ανά αίτημα. */
    private array $reach = [];

    public function routes(): void
    {
        register_rest_route(Router::NAMESPACE, '/contracts/filters', [
            'methods'             => 'GET',
            'callback'            => [$this, 'index'],
            'permission_callback' => Guards::crmUser(),
        ]);
    }

    /** Ποιοι βλέπουν τα φίλτρα: διαχειριστής, Back office, Supervisor. */
    public static function allowed(): bool
    {
        $user = wp_get_current_user();

        return current_user_can('manage_options')
            || current_user_can(Capability::VIEW_ALL)
            || in_array(Roles::SUPERVISOR, (array) $user->roles, true);
    }

    public function index(): WP_REST_Response
    {
        if (! self::allowed()) {
            return new WP_REST_Response(['ok' => true, 'allowed' => false], 200);
        }

        $scope    = $this->scopes->forCurrentUser();
        $partner  = [];
        $sellers  = [];
        $partners = $this->network->partnerIds();

        foreach (get_users(['orderby' => 'display_name', 'fields' => 'all']) as $user) {
            if (! $user instanceof WP_User || ! $scope->includes((int) $user->ID)) {
                continue;
            }

            $roles = (array) $user->roles;
            $id    = (int) $user->ID;

            if (in_array(Roles::PARTNER, $roles, true)) {
                $path      = $this->network->pathFor($id);
                $above     = array_diff(NetworkPath::ids($path), [$id]);
                $partner[] = [
                    'id'    => $id,
                    'name'  => (string) $user->display_name,
                    // Πόσοι συνεργάτες είναι πάνω του: 0 = συνεργάτης, 1+ = υποσυνεργάτης.
                    'depth' => count(array_intersect($above, $partners)),
                    'path'  => $path,
                    'net'   => $this->networkOf($id),
                ];
            } elseif (in_array(Roles::SELLER, $roles, true)) {
                $sellers[] = ['id' => $id, 'name' => (string) $user->display_name, 'providers' => $this->reachOf($id)];
            }
        }

        // Οι υποσυνεργάτες κάτω από τον συνεργάτη τους, όπως στο δίκτυο.
        usort($partner, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));

        // (506) Οι άνθρωποι κάθε ομάδας και το δίκτυο κάθε συνεργάτη, μόνο όσοι
        // φαίνονται: με αυτά η οθόνη δείχνει μόνο επιλογές που βγάζουν κάτι
        // (ομάδα Call center -> μόνο συνεργάτες και πωλητές του Call center).
        $seen = static fn (array $ids): array => array_values(array_filter(
            array_map('intval', $ids),
            static fn (int $id): bool => $scope->includes($id)
        ));

        return new WP_REST_Response([
            'ok'        => true,
            'allowed'   => true,
            'groups'    => array_map(
                function (array $g) use ($seen): array {
                    $people = $seen(Groups::peopleOf($g, fn (): array => $this->network->partnerNetworkIds()));

                    return [
                        'id'        => $g['id'],
                        'name'      => $g['name'],
                        'network'   => $g['network'],
                        'people'    => $people,
                        'providers' => $this->reachOfAll($people),
                    ];
                },
                $this->visibleGroups()
            ),
            'partners'  => array_map(
                fn (array $p): array => [
                    'id'      => $p['id'],
                    'name'    => $p['name'],
                    'depth'   => $p['depth'],
                    'team'    => max(0, count($p['net']) - 1),
                    'network'   => $seen($p['net']),
                    'providers' => $this->reachOf($p['id']),
                ],
                $partner
            ),
            'sellers'   => $sellers,
            'providers' => array_map(
                // (509) Με το λογότυπο: η λίστα των φίλτρων το δείχνει.
                static fn (array $p): array => [
                    'id'   => (int) $p['id'],
                    'name' => (string) $p['name'],
                    'logo' => (string) ($p['logo_url'] ?? ''),
                ],
                $this->visibleProviders($scope)
            ),
        ], 200);
    }

    /**
     * (510) Οι πάροχοι με τους οποίους είναι συνδεδεμένος κάποιος (ό,τι του
     * έδωσε ο από πάνω του, η ομάδα του· `ProviderVisibility`). null = όλοι.
     * Ιδιοκτήτης 16/12: «να εμφανίζει μόνο τις εταιρείες με τις οποίες είναι
     * συνδεδεμένος ο χρήστης».
     *
     * @return list<int>|null
     */
    private function reachOf(int $userId): ?array
    {
        if ($this->access === null) {
            return null;
        }

        if (! array_key_exists($userId, $this->reach)) {
            $this->reach[$userId] = $this->access->forUser($userId)->ids();
        }

        return $this->reach[$userId];
    }

    /**
     * Ένωση για πολλούς (ομάδα): όποιος δουλεύει με έναν πάροχο τον φέρνει
     * στην ομάδα. Κάποιος χωρίς περιορισμό = όλοι· κανένας άνθρωπος = κανένας.
     *
     * @param array<mixed> $userIds
     * @return list<int>|null
     */
    private function reachOfAll(array $userIds): ?array
    {
        $all = [];

        foreach ($userIds as $id) {
            $ids = $this->reachOf((int) $id);

            if ($ids === null) {
                return null;
            }

            $all = array_merge($all, $ids);
        }

        return array_values(array_unique($all));
    }

    /**
     * Το φίλτρο της λίστας από τα ορίσματα του αιτήματος. Όποιος δεν έχει
     * φίλτρα παίρνει «κανένα»· ομάδα που δεν του φαίνεται = καμία αίτηση.
     */
    public function fromRequest(WP_REST_Request $request): ListFilter
    {
        if (! self::allowed()) {
            return ListFilter::none();
        }

        $sets = [];

        $groupId = (int) $request['group'];
        if ($groupId > 0) {
            $group  = null;
            foreach ($this->visibleGroups() as $g) {
                if ($g['id'] === $groupId) {
                    $group = $g;
                }
            }
            $sets[] = $group === null
                ? []
                : Groups::peopleOf($group, fn (): array => $this->network->partnerNetworkIds());
        }

        $partnerId = (int) $request['partner'];
        if ($partnerId > 0) {
            $sets[] = $this->networkOf($partnerId);
        }

        $sellerId = (int) $request['seller'];
        if ($sellerId > 0) {
            $sets[] = [$sellerId];
        }

        return ListFilter::of(
            $sets,
            (int) $request['provider'],
            (string) $request['from'],
            (string) $request['to'],
            (string) $request['basis'] === 'changed'
        );
    }

    /**
     * Ο συνεργάτης και το δίκτυό του, όπως τα βλέπει ο ίδιος: από τον
     * resolver (μία πολιτική ορατότητας), όχι από το δέντρο απευθείας.
     *
     * @return list<int>
     */
    private function networkOf(int $partnerId): array
    {
        return $this->scopes->visibleUserIds($this->scopes->forUser($partnerId));
    }

    /**
     * Οι ομάδες που φαίνονται: όλες στον διαχειριστή και τον Back office,
     * μόνο οι δικές του στον Supervisor.
     *
     * @return list<array{id: int, name: string, note: string, supervisors: list<int>, members: list<int>,
     *   providers: list<int>, network: bool, excluded: list<int>}>
     */
    private function visibleGroups(): array
    {
        $all = $this->groups->all();

        if (current_user_can('manage_options') || current_user_can(Capability::VIEW_ALL)) {
            return $all;
        }

        return Groups::ledBy($all, get_current_user_id());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function visibleProviders(UserScope $scope): array
    {
        $allowed = $scope->providerIds();

        return array_values(array_filter(
            $this->providers->active(),
            static fn (array $p): bool => $allowed === null || in_array((int) $p['id'], $allowed, true)
        ));
    }
}
