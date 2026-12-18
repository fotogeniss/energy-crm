<?php

/**
 * (495) Ομάδες Supervisor: ποιους βλέπει ένας Supervisor.
 *
 * Πελάτης D-One, email 15/12/2026: «ο Supervisor θα βλέπει μόνο τους
 * πωλητές της ομάδας του» (μία ομάδα για το call center της εταιρείας, μία
 * για το D2D). Αποφάσεις ιδιοκτήτη 15/12:
 * - Οι ομάδες είναι ΞΕΧΩΡΙΣΤΕΣ από το δίκτυο. Το δίκτυο λέει ποιος παίρνει
 *   προμήθεια· η ομάδα λέει ποιος βλέπει. Ο υποσυνεργάτης μένει κάτω από τον
 *   συνεργάτη του και μπαίνει και σε ομάδα.
 * - Μέσα στην ομάδα του ο Supervisor κρατά όλες τις δυνατότητες του Back
 *   office· έξω από αυτήν δεν βλέπει τίποτα. Χωρίς ομάδα: μόνο τα δικά του.
 * - Τις ομάδες τις φτιάχνει και τις βλέπει μόνο ο διαχειριστής.
 *
 * Ένα μέλος ανήκει σε μία ομάδα· ένας Supervisor μπορεί να έχει πολλές.
 *
 * (496) Πάροχοι ανά ομάδα (ιδιοκτήτης 15/12: «ποιες εταιρείες μπορούν να
 * βλέπουν στο κάθε group»). Κενή λίστα = όλοι. Ισχύει για τα μέλη (βλέπουν
 * και πουλάνε μόνο αυτούς, σε τομή με ό,τι έχουν ήδη) και για τον Supervisor.
 *
 * (503) Ομάδα «δίκτυο» (ιδιοκτήτης 16/12: «ένα group για δίκτυο
 * συνεργατών», «όλο το δίκτυο αυτόματα»): `network = true` και τα μέλη δεν
 * διαλέγονται. Ο Supervisor της βλέπει όλους τους Συνεργάτες και όσους είναι
 * κάτω από αυτούς, όπως είναι το δίκτυο τη στιγμή της ερώτησης -- όποιος
 * προστεθεί αργότερα μπαίνει μόνος του. Τη λίστα τη δίνει ο καλών
 * (`$networkIds`): εδώ δεν υπάρχει βάση.
 *
 * Χωρίς WordPress, tested.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Domain\Team;

/**
 * @phpstan-type Group array{
 *   id: int, name: string, note: string, supervisors: list<int>, members: list<int>, providers: list<int>,
 *   network: bool, excluded: list<int>
 * }
 */
final class Groups
{
    public const NAME_MAX = 60;

    public const NOTE_MAX = 120;

    private function __construct()
    {
    }

    /**
     * Ό,τι κι αν διαβάστηκε από τη βάση, γίνεται καθαρή λίστα: θετικά ids,
     * χωρίς διπλά, κάθε μέλος σε μία ομάδα (κρατά την πρώτη), Supervisor όχι
     * και μέλος της ίδιας ομάδας.
     *
     * @return list<Group>
     */
    public static function normalize(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $out    = [];
        $seen   = [];
        $placed = [];

        foreach ($raw as $g) {
            if (! is_array($g)) {
                continue;
            }

            $id   = (int) ($g['id'] ?? 0);
            $name = self::clip((string) ($g['name'] ?? ''), self::NAME_MAX);

            if ($id <= 0 || $name === '' || isset($seen[$id])) {
                continue;
            }

            $seen[$id]   = true;
            $supervisors = self::ids($g['supervisors'] ?? []);
            $network     = ! empty($g['network']);
            $members     = [];

            // (511) Και η ομάδα «δίκτυο» κρατά μέλη: όσους πρόσθεσε κανείς με
            // το χέρι πέρα από το δίκτυο.
            foreach (self::ids($g['members'] ?? []) as $m) {
                if (isset($placed[$m]) || in_array($m, $supervisors, true)) {
                    continue;
                }

                $placed[$m] = true;
                $members[]  = $m;
            }

            $out[] = [
                'id'          => $id,
                'name'        => $name,
                'note'        => self::clip((string) ($g['note'] ?? ''), self::NOTE_MAX),
                'supervisors' => $supervisors,
                'members'     => $members,
                'providers'   => self::ids($g['providers'] ?? []),
                'network'     => $network,
                'excluded'    => $network ? array_values(array_diff(self::ids($g['excluded'] ?? []), $members)) : [],
            ];
        }

        return $out;
    }

    /**
     * (496) Οι πάροχοι της ομάδας του μέλους· null = χωρίς περιορισμό (καμία
     * ομάδα, ή ομάδα με όλους).
     *
     * @param list<Group> $groups
     * @return list<int>|null
     */
    public static function providersOfMember(array $groups, int $memberId): ?array
    {
        foreach ($groups as $g) {
            if (in_array($memberId, $g['members'], true)) {
                return $g['providers'] === [] ? null : $g['providers'];
            }
        }

        return null;
    }

    /**
     * (496) Οι πάροχοι που βλέπει ο Supervisor από τις ομάδες του: η ένωσή
     * τους. null = χωρίς περιορισμό (καμία ομάδα, ή μία ομάδα του με όλους).
     *
     * @param list<Group> $groups
     * @return list<int>|null
     */
    public static function providersOfSupervisor(array $groups, int $supervisorId): ?array
    {
        $led = self::ledBy($groups, $supervisorId);

        if ($led === []) {
            return null;
        }

        $ids = [];

        foreach ($led as $g) {
            if ($g['providers'] === []) {
                return null;
            }

            array_push($ids, ...$g['providers']);
        }

        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /**
     * Ποιους βλέπει αυτός ο Supervisor: τα μέλη και τους Supervisor κάθε
     * ομάδας του, και τον εαυτό του. Χωρίς ομάδα: μόνο τον εαυτό του.
     *
     * (503) Ομάδα «δίκτυο»: όλοι όσοι επιστρέφει το `$networkIds` (καλείται
     * μόνο αν χρειαστεί, μία φορά).
     *
     * @param list<Group>                $groups
     * @param (callable(): list<int>)|null $networkIds
     * @return non-empty-list<int>
     */
    public static function visibleTo(array $groups, int $supervisorId, ?callable $networkIds = null): array
    {
        $ids = [$supervisorId];

        foreach ($groups as $g) {
            if (! in_array($supervisorId, $g['supervisors'], true)) {
                continue;
            }

            array_push($ids, ...self::peopleOf($g, $networkIds));
        }

        return array_values(array_unique($ids));
    }

    /**
     * (503) Όλοι όσοι ανήκουν σε μία ομάδα: Supervisor και μέλη, ή -- σε
     * ομάδα «δίκτυο» -- Supervisor και όλο το δίκτυο συνεργατών.
     *
     * @param Group                        $group
     * @param (callable(): list<int>)|null $networkIds
     * @return list<int>
     */
    public static function peopleOf(array $group, ?callable $networkIds = null): array
    {
        $members = $group['members'];

        // (511) Δίκτυο: όλο το δίκτυο, συν όσους προστέθηκαν, μείον όσους
        // βγήκαν με το χέρι (δεν ξαναμπαίνουν αυτόματα).
        if ($group['network']) {
            $auto    = $networkIds === null ? [] : array_map('intval', $networkIds());
            $members = array_values(array_diff([...$auto, ...$members], $group['excluded']));
        }

        return array_values(array_unique([...$group['supervisors'], ...$members]));
    }

    /**
     * Οι ομάδες όπου είναι Supervisor.
     *
     * @param list<Group> $groups
     * @return list<Group>
     */
    public static function ledBy(array $groups, int $supervisorId): array
    {
        return array_values(array_filter(
            $groups,
            static fn (array $g): bool => in_array($supervisorId, $g['supervisors'], true)
        ));
    }

    /**
     * Σε ποια ομάδα ανήκει ένα μέλος (0 = σε καμία).
     *
     * @param list<Group> $groups
     */
    public static function groupOf(array $groups, int $memberId): int
    {
        foreach ($groups as $g) {
            if (in_array($memberId, $g['members'], true)) {
                return $g['id'];
            }
        }

        return 0;
    }

    /**
     * (517) Το όνομα της ομάδας κάθε ανθρώπου, για τις Εκκρεμότητες. Πρώτα οι
     * ομάδες με μέλη διαλεγμένα με το χέρι, μετά οι ομάδες «δίκτυο»: όποιος
     * είναι ρητά μέλος μιας ομάδας φαίνεται εκεί, όχι στο δίκτυο.
     *
     * @param list<Group>                  $groups
     * @param (callable(): list<int>)|null $networkIds
     * @return array<int, string>
     */
    public static function nameByPerson(array $groups, ?callable $networkIds = null): array
    {
        $out     = [];
        $ordered = [
            ...array_filter($groups, static fn (array $g): bool => ! $g['network']),
            ...array_filter($groups, static fn (array $g): bool => $g['network']),
        ];

        foreach ($ordered as $g) {
            foreach (self::peopleOf($g, $networkIds) as $person) {
                $out[$person] ??= $g['name'];
            }
        }

        return $out;
    }

    /**
     * Αποθήκευση μίας ομάδας (νέας με id 0). Τα μέλη της φεύγουν από όποια
     * άλλη ομάδα ήταν: η μεταφορά την έχει ήδη επιβεβαιώσει η οθόνη.
     *
     * @param list<Group> $groups
     * @param list<int>   $supervisors
     * @param list<int>   $members
     * @param list<int>   $providers κενή = όλοι οι πάροχοι
     * @param bool        $network   (503) όλο το δίκτυο αυτόματα
     * @param list<int>   $excluded  (511) όσοι του δικτύου βγήκαν με το χέρι
     * @return array{groups: list<Group>, id: int}
     */
    public static function save(
        array $groups,
        int $id,
        string $name,
        string $note,
        array $supervisors,
        array $members,
        array $providers = [],
        bool $network = false,
        array $excluded = [],
    ): array {
        $name = self::clip($name, self::NAME_MAX);

        if ($name === '') {
            throw new \InvalidArgumentException('Γράψτε όνομα ομάδας.');
        }

        $supervisors = self::ids($supervisors);
        $members     = array_values(array_diff(self::ids($members), $supervisors));
        $excluded    = $network ? array_values(array_diff(self::ids($excluded), $members, $supervisors)) : [];
        $providers   = self::ids($providers);
        sort($providers);

        if ($id <= 0) {
            $id = 1 + array_reduce($groups, static fn (int $max, array $g): int => max($max, $g['id']), 0);
        } elseif (self::find($groups, $id) === null) {
            throw new \InvalidArgumentException('Η ομάδα δεν βρέθηκε.');
        }

        $out   = [];
        $found = false;

        foreach ($groups as $g) {
            if ($g['id'] === $id) {
                $g     = ['id' => $id, 'name' => $name, 'note' => self::clip($note, self::NOTE_MAX),
                    'supervisors' => $supervisors, 'members' => $members, 'providers' => $providers,
                    'network' => $network, 'excluded' => $excluded];
                $found = true;
            } else {
                $g['members'] = array_values(array_diff($g['members'], $members));
            }

            $out[] = $g;
        }

        if (! $found) {
            $out[] = ['id' => $id, 'name' => $name, 'note' => self::clip($note, self::NOTE_MAX),
                'supervisors' => $supervisors, 'members' => $members, 'providers' => $providers,
                'network' => $network, 'excluded' => $excluded];
        }

        return ['groups' => $out, 'id' => $id];
    }

    /**
     * @param list<Group> $groups
     * @return list<Group>
     */
    public static function remove(array $groups, int $id): array
    {
        return array_values(array_filter($groups, static fn (array $g): bool => $g['id'] !== $id));
    }

    /**
     * @param list<Group> $groups
     * @return Group|null
     */
    public static function find(array $groups, int $id): ?array
    {
        foreach ($groups as $g) {
            if ($g['id'] === $id) {
                return $g;
            }
        }

        return null;
    }

    /** @return list<int> */
    private static function ids(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $ids = array_values(array_unique(array_filter(
            array_map('intval', $raw),
            static fn (int $id): bool => $id > 0
        )));

        return $ids;
    }

    private static function clip(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        return mb_substr($text, 0, $max);
    }
}
