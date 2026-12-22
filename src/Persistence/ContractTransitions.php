<?php

/**
 * The rows behind a status change, and the sweep that finds what is due.
 *
 * Three methods, none of which takes a UserScope, and that is the property they
 * were grouped by. The policy that admits them — and the test any future
 * addition has to pass before it is let in — is in ARCHITECTURE.md under
 * «Αναγνώσεις χωρίς actor».
 *
 * In short, for these three: the transition is reached through
 * Domain\Contract\ContractLifecycle, whose callers have already resolved the
 * contract through a scoped read, and adding a second check here would not make
 * it safer — it would make the caller believe the check lives here. The sweep
 * runs from cron, on behalf of nobody, which is the whole point of it existing.
 *
 * Having them in a class named for that property is the guard. The argument used
 * to be a comment in the middle of a 930-line file, and a comment protects a
 * rule only for as long as people read it; a class answers "does this belong
 * here?" by which file you had to open.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Persistence;

final class ContractTransitions
{
    private string $table;

    public function __construct(?string $table = null)
    {
        $this->table = $table ?? Tables::name(Tables::CONTRACTS);
    }

    /** The status a contract is in right now; '' when there is no such row. */
    public function statusOf(int $contractId): string
    {
        global $wpdb;

        $status = $wpdb->get_var(
            $wpdb->prepare('SELECT status FROM %i WHERE id = %d', $this->table, $contractId)
        );

        return $status === null ? '' : (string) $status;
    }

    /**
     * (330) Είδος ενέργειας και διάρκεια -- για το `ActivationTerm`.
     *
     * @return array{energy_type: string, start_date: ?string, term_months: ?int, end_date: ?string,
     *                program_code: string}|null
     */
    public function termOf(int $contractId): ?array
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT c.energy_type, c.start_date, c.term_months, c.end_date,
                        ( SELECT p.code FROM %i p WHERE p.id = c.program_id ) AS program_code
                 FROM %i c WHERE c.id = %d',
                Tables::name(Tables::PROGRAMS),
                $this->table,
                $contractId
            ),
            ARRAY_A
        );

        if (! is_array($row)) {
            return null;
        }

        return [
            'energy_type'  => (string) ($row['energy_type'] ?? ''),
            'start_date'   => self::date($row['start_date'] ?? null),
            'term_months'  => (int) ($row['term_months'] ?? 0) > 0 ? (int) $row['term_months'] : null,
            'end_date'     => self::date($row['end_date'] ?? null),
            // (516) Για τη διάρκεια του προγράμματος, όταν η αίτηση δεν γράφει.
            'program_code' => (string) ($row['program_code'] ?? ''),
        ];
    }

    /**
     * (330) Γράφει έναρξη, διάρκεια και λήξη.
     *
     * @param array{start_date: string, term_months: int, end_date: string} $term
     */
    public function writeTerm(int $contractId, array $term): void
    {
        global $wpdb;

        $wpdb->update($this->table, $term, ['id' => $contractId]);
    }

    /** Η MySQL μπορεί να δώσει «0000-00-00» για κενή ημερομηνία. */
    private static function date(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' || str_starts_with($value, '0000') ? null : $value;
    }

    /**
     * Ποια λίστα καταστάσεων ισχύει για τη σύμβαση (`StatusTrack`), ή null
     * όταν δεν υπάρχει τέτοια σύμβαση.
     */
    public function trackOf(int $contractId): ?string
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT energy_type, extra_json FROM %i WHERE id = %d', $this->table, $contractId),
            ARRAY_A
        );

        return is_array($row) ? \EnergyCRM\Domain\Contract\StatusTrack::of($row) : null;
    }

    /**
     * (442) Η τωρινή κατάσταση και η παρτίδα εκκαθάρισης, για τη διαγραφή.
     *
     * @return array{status: string, payout_id: int}|null
     */
    public function deletionFactsOf(int $contractId): ?array
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare('SELECT status, payout_id FROM %i WHERE id = %d', $this->table, $contractId),
            ARRAY_A
        );

        if (! is_array($row)) {
            return null;
        }

        return ['status' => (string) ($row['status'] ?? ''), 'payout_id' => (int) ($row['payout_id'] ?? 0)];
    }

    /**
     * Τα τρία πεδία που χρειάζεται ο `PaperworkGate`, ή null όταν δεν υπάρχει
     * τέτοια σύμβαση.
     *
     * Ένα ερώτημα και όχι τρία, και σε αυτόν τον repository και όχι σε άλλον:
     * ο `ContractLifecycle` ήδη ζευγαρώνει με αυτή την κλάση για ακριβώς τον
     * λόγο που την κάνει κατάλληλη -- δεν δέχεται `UserScope`, επειδή οι
     * καλούντες έχουν ήδη λύσει τη σύμβαση μέσα από scoped ανάγνωση, και το
     * cron τρέχει για λογαριασμό κανενός (ARCHITECTURE.md, «Αναγνώσεις χωρίς
     * actor»). Μια πύλη που ελέγχει χαρτιά δεν αποφασίζει ποιος βλέπει τι.
     *
     * Οι τιμές γυρίζουν κανονικοποιημένες σε string: το `signed_at` είναι
     * NULL για κάθε ανυπόγραφη σύμβαση, και ο καλών ρωτά «κενό;», όχι
     * «null ή κενό;».
     *
     * @return array{
     *     activation_type: string, energy_type: string, signed_at: string, provider_slug: string
     * }|null
     */
    public function paperworkFieldsOf(int $contractId): ?array
    {
        global $wpdb;

        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT c.activation_type, c.energy_type, c.signed_at, p.slug AS provider_slug
                 FROM %i c LEFT JOIN %i p ON p.id = c.provider_id WHERE c.id = %d',
                $this->table,
                Tables::name(Tables::PROVIDERS),
                $contractId
            ),
            ARRAY_A
        );

        if (! is_array($row)) {
            return null;
        }

        return [
            'activation_type' => (string) ($row['activation_type'] ?? ''),
            'energy_type'     => (string) ($row['energy_type'] ?? ''),
            'signed_at'       => (string) ($row['signed_at'] ?? ''),
            'provider_slug'   => (string) ($row['provider_slug'] ?? ''),
        ];
    }

    /** (524) Έχει η αίτηση αρχείο αυτού του είδους; Χωρίς scope, όπως το paperworkFieldsOf(). */
    public function hasFileOfKind(int $contractId, string $kind): bool
    {
        global $wpdb;

        return (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i WHERE contract_id = %d AND doc_kind = %s',
                Tables::name(Tables::FILES),
                $contractId,
                $kind
            )
        ) > 0;
    }

    /**
     * Write the new status, and whatever columns come with it.
     *
     * AUDIT 30/08: αυτή η εγγραφή ήταν σκέτο `$wpdb->update(..., ['id' =>
     * $contractId])` -- χωρίς όρο πάνω στην κατάσταση από την οποία ξεκινάει.
     * `ContractLifecycle::moveTo()` διαβάζει το `$from` μία φορά, νωρίτερα,
     * με ξεχωριστό ερώτημα (`statusOf()`) -- ανάμεσα σε αυτό το διάβασμα και
     * αυτή τη γραφή δεν υπήρχε καμία εγγύηση ότι η σύμβαση έμεινε εκεί. Δύο
     * ταυτόχρονες κλήσεις moveTo() πάνω στην ίδια σύμβαση (π.χ. το cron sweep
     * προς 'active' και μια μαζική ενέργεια προς 'cancelled' -- ή ένα διπλό
     * κλικ) θα έγραφαν και οι δύο, η δεύτερη σιωπηλά πάνω από την πρώτη, χωρίς
     * κανένα σφάλμα και χωρίς loser.
     *
     * Η λύση είναι το ίδιο σχήμα που ήδη χρησιμοποιεί το PayoutRepository
     * (deletePending()/markPaid()) και το UnprotectedDocuments::flagProtected():
     * μια δεσμευμένη (guarded) UPDATE με τον όρο `WHERE status = $expectedFrom`
     * μέσα στο ίδιο ερώτημα.
     *
     * Η νίκη κρίνεται με ΔΥΟ διαφορετικούς τρόπους ανάλογα με το αν η τιμή
     * αλλάζει, γιατί ένας μόνο τρόπος αποδείχτηκε λάθος και στις δύο άκρες:
     *
     * - `$status !== $expectedFrom` (κανονική μετάβαση): οι επηρεασμένες
     *   γραμμές του `$wpdb->update()` είναι αξιόπιστο σήμα -- η τιμή αλλάζει
     *   πάντα όταν ο όρος ταιριάξει, άρα >0 σημαίνει σίγουρη νίκη. Πρώτη
     *   μορφή αυτής της μεθόδου δοκίμασε αντ' αυτού «ξαναδιάβασε το status
     *   μετά τη γραφή και σύγκρινε με το target» -- έσπασε στο εξής σενάριο,
     *   πιασμένο από `ContractLifecycleMoveToRaceTest`: δύο κλήσεις θέλουν
     *   τον ΙΔΙΟ στόχο, η μία κερδίζει, η δεύτερη χάνει το guard (0 γραμμές)
     *   αλλά το ξαναδιάβασμα βλέπει τη σωστή τελική κατάσταση ΕΤΣΙ Κ' ΕΤΣΙ --
     *   και θα ανέφερε ψευδώς νίκη στη χαμένη, διπλασιάζοντας το event log
     *   και τις ειδοποιήσεις στη `moveTo()`.
     * - `$status === $expectedFrom` (`force => true` χωρίς πραγματική αλλαγή):
     *   εδώ δεν υπάρχει ανταγωνισμός ανάμεσα σε δύο ΔΙΑΦΟΡΕΤΙΚΕΣ τιμές, οπότε
     *   το ξαναδιάβασμα είναι ασφαλές -- ρωτάει απλώς αν η γραμμή είναι ΤΩΡΑ
     *   σε αυτή την κατάσταση, που είναι ό,τι ζητά το force. Οι επηρεασμένες
     *   γραμμές ΔΕΝ θα βοηθούσαν εδώ, γιατί η MySQL μπορεί να αναφέρει 0
     *   ΑΚΟΜΑ ΚΑΙ όταν ο όρος ταίριαξε, αφού η τιμή δεν άλλαξε.
     *
     * `updated_at` παραμένει σε δεύτερο, ξεχωριστό ερώτημα -- για τον ίδιο λόγο
     * που ίσχυε ήδη πριν (βλ. ContractUpdatedAtTest): η βάση γράφει με NOW(),
     * όχι η PHP με current_time('mysql'). Τώρα φέρει και αυτό τον ίδιο όρο
     * κατάστασης, ώστε να μην ανανεώνεται το ρολόι μιας γραμμής που τελικά δεν
     * έφτασε στη στοχευμένη κατάσταση -- και δεν εκτελείται καθόλου όταν η
     * πρώτη γραφή χάθηκε.
     *
     * The extra columns pass through the writable filter, which the old inline
     * version did not do: they are internal today (`signed_at`, `signed_ip`),
     * but "internal" is a property of the callers, and callers change. That
     * filter is now WritableColumns, shared with the save path rather than
     * copied — two lists that agree today are one column away from disagreeing.
     *
     * @param string|null $expectedFrom Guard value, or null when the caller
     *                                    genuinely does not know the previous
     *                                    status (unconditional write, no race
     *                                    guard -- see above).
     * @param array<string, mixed> $extraColumns
     *
     * @return bool True when the contract is now in $status -- because this
     *              call put it there, or because it already was. False when
     *              a concurrent transition won and left it somewhere else.
     */
    public function applyTransition(
        int $contractId,
        string $status,
        ?string $expectedFrom,
        array $extraColumns = []
    ): bool {
        global $wpdb;

        if ($contractId <= 0) {
            return false;
        }

        if ($expectedFrom === null) {
            // Ο καλών δηλώνει ρητά ότι δεν ξέρει την προηγούμενη κατάσταση
            // (`from => null` στη moveTo() -- π.χ. οι διαδρομές υπογραφής,
            // βλ. docblock εκεί). Ο γράφος μεταβάσεων έχει ήδη παρακαμφθεί για
            // αυτή την κλήση (κανένα `canMoveTo()`/`CancellationGate` δεν
            // έτρεξε), άρα δεν υπάρχει τιμή να δεσμεύσουμε τη γραφή πάνω της --
            // δεσμεύοντας σε άδεια συμβολοσειρά θα απέτυχε ΠΑΝΤΑ, αφού καμία
            // πραγματική σύμβαση δεν έχει status=''. Ίδια συμπεριφορά με πριν
            // τη διόρθωση: άνευ όρων εγγραφή, καμία προστασία race εδώ.
            $wpdb->update(
                $this->table,
                ['status' => $status] + WritableColumns::filter($extraColumns),
                ['id' => $contractId]
            );

            $wpdb->query($wpdb->prepare(
                'UPDATE %i SET updated_at = NOW() WHERE id = %d',
                $this->table,
                $contractId
            ));

            return true;
        }

        $updated = $wpdb->update(
            $this->table,
            ['status' => $status] + WritableColumns::filter($extraColumns),
            ['id' => $contractId, 'status' => $expectedFrom]
        );

        if ($status === $expectedFrom) {
            // Force-χωρίς-αλλαγή: η τιμή μένει ίδια, οπότε οι επηρεασμένες
            // γραμμές του update() παραπάνω μπορεί να είναι 0 ΑΚΟΜΑ ΚΑΙ όταν ο
            // όρος ταίριαξε -- δεν υπάρχει εδώ πραγματικός ανταγωνισμός ανάμεσα
            // σε δύο ΔΙΑΦΟΡΕΤΙΚΕΣ τιμές. Το μόνο που ρωτάμε είναι αν η γραμμή
            // είναι ΤΩΡΑ σε αυτή την κατάσταση.
            $applied = $this->statusOf($contractId) === $status;
        } else {
            // Εδώ η νέα τιμή είναι πάντα διαφορετική από το $expectedFrom, άρα
            // οι επηρεασμένες γραμμές είναι αξιόπιστο σήμα: >0 σημαίνει ότι ο
            // όρος ταίριαξε ΚΑΙ η τιμή άλλαξε πραγματικά -- δική μας νίκη.
            // 0 σημαίνει ότι κάποιος άλλος είχε ήδη μετακινήσει τη σύμβαση
            // αλλού -- ΑΝΕΞΑΡΤΗΤΑ αν το τελικό status τυχαίνει να συμπίπτει με
            // το δικό μας target (statusOf() εδώ θα έδινε ψευδώς θετικό στην
            // περίπτωση όπου κάποιος άλλος moveTo() κέρδισε τον ΙΔΙΟ στόχο --
            // η moveTo() το ξαναελέγχει η ίδια, ρητά, όταν applyTransition()
            // επιστρέψει false, ώστε αυτή η μέθοδος να μην κρύψει την ήττα).
            $applied = ((int) $updated) > 0;
        }

        if (! $applied) {
            return false;
        }

        $wpdb->query($wpdb->prepare(
            'UPDATE %i SET updated_at = NOW() WHERE id = %d AND status = %s',
            $this->table,
            $contractId,
            $status
        ));

        return true;
    }
}
