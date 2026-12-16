<?php

/**
 * ScopeResolver backed by WordPress users and capabilities.
 *
 * The downline comes from NetworkRepository, which answers it with one prefix
 * query against the materialized path. Results are also memoised per request,
 * so a page that asks about the same actor repeatedly pays once.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Access;

use EnergyCRM\Domain\Team\Groups;
use EnergyCRM\Persistence\GroupRepository;
use EnergyCRM\Persistence\HiddenOwnerRepository;
use EnergyCRM\Persistence\NetworkRepository;
use EnergyCRM\Providers\Persistence\ProviderGrantRepository;

final class WordPressScopeResolver implements ScopeResolver
{
    /** @var array<int, UserScope> */
    private array $memo = [];

    public function __construct(
        private readonly NetworkRepository $network,
        private readonly ?HiddenOwnerRepository $hidden = null,
        private readonly ?ProviderGrantRepository $grants = null,
        private readonly ?GroupRepository $groups = null,
    ) {
    }

    public function forCurrentUser(): UserScope
    {
        $userId = get_current_user_id();

        if ($userId <= 0) {
            throw NotAuthenticated::noCurrentUser();
        }

        return $this->forUser($userId);
    }

    public function forUser(int $userId): UserScope
    {
        if ($userId <= 0) {
            throw NotAuthenticated::noCurrentUser();
        }

        return $this->memo[$userId] ??= $this->resolve($userId);
    }

    /**
     * @return list<int>
     */
    public function visibleUserIds(UserScope $scope): array
    {
        // Ο διαχειριστής δεν έχει «ομάδα»: έχει την εταιρεία. Η ιεραρχία
        // περιγράφει ποιος κερδίζει προμήθεια, όχι ποιος επιτρέπεται να δει.
        return $scope->isAdministrator()
            ? $this->network->allUserIds()
            : $scope->userIds();
    }

    private function resolve(int $userId): UserScope
    {
        // (318) Το Back office βλέπει ό,τι ο διαχειριστής: όλες τις αιτήσεις,
        // όχι ένα «δίκτυο». Μόνο η ορατότητα· τα χρήματα κρίνονται χωριστά από
        // το VIEW_COMMISSIONS, που το Back office δεν έχει.
        if (user_can($userId, 'manage_options')) {
            return UserScope::forAdministrator($userId);
        }

        // (495) Supervisor: μόνο η ομάδα (ή οι ομάδες) του, με όλα τα
        // δικαιώματα του Back office μέσα σε αυτήν. Χωρίς ομάδα: μόνο τα δικά του.
        if ($this->groups !== null && self::isSupervisor($userId)) {
            return $this->supervisor($userId);
        }

        if (user_can($userId, Capability::VIEW_ALL)) {
            return $this->companyWide($userId);
        }

        if (! user_can($userId, 'ecrm_manage_team')) {
            return UserScope::forSelf($userId);
        }

        return UserScope::forTeam($userId, $this->network->subtreeIds($userId));
    }

    /**
     * (495) Ο Supervisor βλέπει τα μέλη των ομάδων του, εκτός από όσους του
     * έκρυψε ο διαχειριστής (468), και μόνο τους παρόχους του αν έχουν οριστεί.
     */
    private function supervisor(int $userId): UserScope
    {
        $groups    = $this->groups?->all() ?? [];
        $hidden    = $this->hidden?->of($userId) ?? [];
        $providers = $this->grants !== null && $this->grants->has($userId) ? $this->grants->grantsOf($userId) : null;
        // (503) Ομάδα «δίκτυο»: όλο το δίκτυο συνεργατών, όπως είναι τώρα.
        $visible   = array_values(array_diff(
            Groups::visibleTo($groups, $userId, fn (): array => $this->network->partnerNetworkIds()),
            $hidden
        ));

        // (496) Και οι πάροχοι των ομάδων του: τομή με τη δική του λίστα.
        $ofGroups = Groups::providersOfSupervisor($groups, $userId);

        if ($ofGroups !== null) {
            $providers = $providers === null ? $ofGroups : array_values(array_intersect($providers, $ofGroups));
        }

        return UserScope::forCompanyWithLimits($userId, $visible, $providers);
    }

    private static function isSupervisor(int $userId): bool
    {
        $user = get_userdata($userId);

        return $user !== false && in_array(Roles::SUPERVISOR, (array) $user->roles, true);
    }

    /**
     * (468) Back office / Supervisor. Χωρίς περιορισμούς: όπως ο διαχειριστής
     * (318). Με κρυφούς συνεργάτες ή επιλεγμένους παρόχους: όλοι οι χρήστες
     * εκτός των κρυφών, και μόνο οι πάροχοί του. Χωρίς αποθηκευμένη λίστα
     * παρόχων = όλοι οι πάροχοι.
     */
    private function companyWide(int $userId): UserScope
    {
        $hidden    = $this->hidden?->of($userId) ?? [];
        $providers = $this->grants !== null && $this->grants->has($userId) ? $this->grants->grantsOf($userId) : null;

        if ($hidden === [] && $providers === null) {
            return UserScope::forAdministrator($userId);
        }

        $visible = array_values(array_diff($this->network->allUserIds(), $hidden));

        return UserScope::forCompanyWithLimits($userId, $visible, $providers);
    }
}
