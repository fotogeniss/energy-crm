<?php

/**
 * POST   /contracts/{id}/status  move a contract along the pipeline
 * DELETE /contracts/{id}         remove it, documents included
 *
 * The transition itself belongs to ContractLifecycle, which owns the event log,
 * the in-app notification and the SMS. This controller decides whether the
 * caller may ask; the lifecycle decides what asking means.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Http;

use ECRM_Docs;
use EnergyCRM\Access\Capability;
use EnergyCRM\Access\ScopeResolver;
use EnergyCRM\Domain\Contract\CloseReason;
use EnergyCRM\Domain\Contract\ContractLifecycle;
use EnergyCRM\Domain\Contract\DeletionGate;
use EnergyCRM\Domain\Contract\ContractStatus;
use EnergyCRM\Infrastructure\DraftExitGate;
use EnergyCRM\Persistence\ContractRepository;
use EnergyCRM\Persistence\DeletionLogRepository;
use EnergyCRM\Persistence\FileRepository;
use WP_REST_Request;
use WP_REST_Response;

final class ContractStatusController implements Controller
{
    public function __construct(
        private readonly ScopeResolver $scopes,
        private readonly ContractRepository $contracts,
        private readonly FileRepository $files,
        private readonly ContractLifecycle $lifecycle,
        private readonly DraftExitGate $draftExit,
        private readonly DeletionGate $deletion,
        private readonly DeletionLogRepository $deletionLog,
    ) {
    }

    public function routes(): void
    {
        register_rest_route(Router::NAMESPACE, '/contracts/(?P<id>\d+)/status', [
            'methods'             => 'POST',
            'callback'            => [$this, 'change'],
            'permission_callback' => Guards::needs(Capability::CHANGE_STATUS),
            'args'                => [
                'id'     => ['type' => 'integer', 'required' => true],
                'status' => [
                    'type'     => 'string',
                    'required' => true,
                    'enum'     => array_column(ContractStatus::cases(), 'value'),
                ],
                'message' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_textarea_field',
                ],
                // (342) Λόγος απόρριψης/ακύρωσης -- υποχρεωτικός εκεί (CloseReason).
                'reason' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_key',
                ],
            ],
        ]);

        register_rest_route(Router::NAMESPACE, '/contracts/(?P<id>\d+)', [
            'methods'             => 'DELETE',
            'callback'            => [$this, 'destroy'],
            'permission_callback' => Guards::needs(Capability::DELETE_CONTRACT),
            'args'                => ['id' => ['type' => 'integer', 'required' => true]],
        ]);

        /*
         * «Ειδική πύλη» admin (build queue #15, docs/CHANGELOG.md 127) --
         * ξεχωριστό route, όχι επέκταση του παραπάνω: δύο handlers στο ίδιο
         * DELETE /contracts/{id} δεν γίνεται, και το κανονικό destroy() δεν
         * πρέπει να αλλάξει καθόλου συμπεριφορά για partner/seller.
         * manage_options -- ίδιο πρότυπο admin-gate με FormCalibrator,
         * HealthPage, class-ecrm-app.php· καμία νέα ecrm_* capability.
         */
        register_rest_route(Router::NAMESPACE, '/contracts/(?P<id>\d+)/force', [
            'methods'             => 'DELETE',
            'callback'            => [$this, 'forceDestroy'],
            'permission_callback' => Guards::needs('manage_options'),
            'args'                => [
                'id'     => ['type' => 'integer', 'required' => true],
                'reason' => [
                    'type'              => 'string',
                    'required'          => true,
                    'sanitize_callback' => 'sanitize_textarea_field',
                ],
            ],
        ]);
    }

    public function change(WP_REST_Request $request): WP_REST_Response
    {
        $scope   = $this->scopes->forCurrentUser();
        $id      = (int) $request['id'];
        $target  = ContractStatus::from((string) $request['status']);
        $current = $this->contracts->find($id, $scope);

        if ($current === null) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Δεν βρέθηκε η σύμβαση.'], 404);
        }

        $from = (string) $current['status'];

        if ($from === $target->value) {
            return new WP_REST_Response(['ok' => true, 'status' => $target->value], 200);
        }

        $source = ContractStatus::tryFromSlug($from);

        // (469) Διαχειριστής, Back office, Supervisor: ό,τι λείπει (και η
        // σειρά των καταστάσεων) γίνεται προειδοποίηση αντί για άρνηση. Πρώτη
        // κλήση: ο server λέει τι λείπει (`override: true`)· δεύτερη, με
        // `override`, γίνεται η αλλαγή και οι ελλείψεις γράφονται στο ιστορικό.
        $canOverride = StatusOverride::allowed();
        $override    = $canOverride && filter_var($request['override'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $warnings    = [];

        if ($source !== null && ! $source->canMoveTo($target)) {
            if (! $canOverride) {
                return new WP_REST_Response([
                    'ok'      => false,
                    'error'   => sprintf(
                        'Δεν επιτρέπεται μετάβαση από «%s» σε «%s».',
                        $source->label(),
                        $target->label()
                    ),
                    'allowed' => array_map(
                        static fn (ContractStatus $s): array => ['status' => $s->value, 'label' => $s->label()],
                        $source->allowedNext()
                    ),
                ], 409);
            }

            $warnings[] = sprintf('Εκτός σειράς: από «%s» σε «%s».', $source->label(), $target->label());
        }

        // Το είδος αίτησης δεν είναι έλλειψη: δεν παρακάμπτεται ποτέ.
        $wrongTrack = $this->lifecycle->trackRefusal($id, $target);

        if ($wrongTrack !== null) {
            return new WP_REST_Response(['ok' => false, 'error' => $wrongTrack], 422);
        }

        // Ο ειδικός φύλακας για ψεύτικο «Υπογράφηκε» που ζούσε εδώ από τις
        // 2026-08-24 αφαιρέθηκε στις 07/09: η κατάσταση `signed` δεν υπάρχει
        // πια. Τη φυλάει τώρα η `PaperworkGate` (`entryRefusal()` παρακάτω).
        // Η δεύτερη πόρτα έξω από το πρόχειρο ρωτά ό,τι και η αποθήκευση:
        // χωρίς ΑΦΜ το έντυπο του παρόχου τυπώνεται με άδειο κουτί.
        $missingAfm = $source === null ? null : $this->draftExit->refusalOnMove(
            $source,
            $target,
            (int) ($current['customer_id'] ?? 0),
            $scope
        );

        if ($missingAfm !== null) {
            if (! $canOverride) {
                return new WP_REST_Response(['ok' => false, 'error' => $missingAfm, 'field' => 'afm'], 422);
            }

            $warnings[] = $missingAfm;
        }

        // (426) Η εγγύηση της ΔΕΗ, στην ίδια πόρτα και με τον ίδιο κανόνα.
        $missingGuarantee = $this->draftExit->guaranteeOnMove($source, $target, $current);

        if ($missingGuarantee !== null) {
            if (! $canOverride) {
                return new WP_REST_Response([
                    'ok'    => false,
                    'error' => $missingGuarantee,
                    'field' => DraftExitGate::fieldFor($missingGuarantee),
                ], 422);
            }

            $warnings[] = $missingGuarantee;
        }

        // Documents gate: some statuses may not be entered with paperwork missing.
        if (in_array($target->value, ECRM_Docs::gate_statuses(), true)) {
            $missing = ECRM_Docs::missing_labels(
                $id,
                (string) ($current['activation_type'] ?? ''),
                (string) ($current['energy_type'] ?? '')
            );

            if ($missing) {
                if (! $canOverride) {
                    return new WP_REST_Response([
                        'ok'      => false,
                        'error'   => 'Λείπουν δικαιολογητικά: ' . implode(', ', $missing),
                        'missing' => $missing,
                    ], 422);
                }

                $warnings[] = 'Λείπουν δικαιολογητικά: ' . implode(', ', $missing);
            }

            // Παρόν δεν σημαίνει έγκυρο -- μια ληγμένη ταυτότητα περνούσε το
            // missing_labels() παραπάνω αφού το είδος υπάρχει, απλά έχει
            // λήξει η ημερομηνία τυπωμένη πάνω της (ECRM_Docs::expired_docs()).
            $expired = ECRM_Docs::expired_docs($id);

            if ($expired) {
                $labels = array_map(static fn (array $e): string => $e['label'], $expired);

                if (! $canOverride) {
                    return new WP_REST_Response([
                        'ok'      => false,
                        'error'   => 'Έχει λήξει: ' . implode(', ', $labels),
                        'expired' => $expired,
                    ], 422);
                }

                $warnings[] = 'Έχει λήξει: ' . implode(', ', $labels);
            }
        }

        // (342) Απόρριψη/ακύρωση: λόγος από τη λίστα, «Άλλο» με σημείωση.
        // Δεν είναι έλλειψη της αίτησης, είναι κάτι που δίνει ο χρήστης τώρα.
        $reason  = (string) $request['reason'];
        $problem = CloseReason::problem($target->value, $reason, (string) $request['message'], $from);

        if ($problem !== null) {
            return new WP_REST_Response([
                'ok'      => false,
                'error'   => $problem,
                'reasons' => CloseReason::for($target->value),
            ], 422);
        }

        // (403) Χαρτιά και υπογραφή: ό,τι θα αρνιόταν σιωπηλά το moveTo().
        $refusal = $this->lifecycle->entryRefusal($id, $target);

        if ($refusal !== null) {
            if (! $canOverride) {
                return new WP_REST_Response(['ok' => false, 'error' => $refusal], 422);
            }

            $warnings[] = $refusal;
        }

        $warnings = array_values(array_unique($warnings));

        if ($warnings !== [] && ! $override) {
            return new WP_REST_Response([
                'ok'       => false,
                'override' => true,
                'error'    => 'Λείπουν στοιχεία για αυτή την αλλαγή: ' . implode(' · ', $warnings),
                'warnings' => $warnings,
            ], 422);
        }

        $message = (string) $request['message'];

        if ($warnings !== []) {
            $message = trim('Αλλαγή με ελλείψεις: ' . implode(' · ', $warnings) . "\n" . $message);
        }

        $moved = $this->lifecycle->moveTo($id, $target->value, [
            'user_id'  => $scope->actorId(),
            'from'     => $from,
            'message'  => $message ?: null,
            'override' => $warnings !== [],
            'reason'   => CloseReason::required($target->value, $from) ? $reason : null,
        ]);

        // (403) Πριν απαντούσαμε «ΟΚ» με τη νέα κατάσταση χωρίς να κοιτάξουμε
        // αν έγινε· η λίστα έδειχνε κατάσταση που η βάση δεν είχε.
        if (! $moved) {
            return new WP_REST_Response(['ok' => false, 'error' => ContractLifecycle::CHANGED_MEANWHILE], 409);
        }

        // (384) Η λίστα αλλάζει τη γραμμή επιτόπου: χρειάζεται τις επόμενες.
        return new WP_REST_Response([
            'ok'           => true,
            'status'       => $target->value,
            'allowed_next' => StatusOverride::nextSlugsFor(['status' => $target->value] + $current),
        ], 200);
    }

    public function destroy(WP_REST_Request $request): WP_REST_Response
    {
        $scope = $this->scopes->forCurrentUser();
        $id    = (int) $request['id'];

        if (! $this->contracts->exists($id, $scope)) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Δεν βρέθηκε η σύμβαση.'], 404);
        }

        // build queue 15: μια υπογεγραμμένη σύμβαση δεν διαγράφεται ποτέ — θα
        // παρέσερνε και τον φάκελο υπογραφής μέσω του foreign key. Δες
        // DeletionGate.
        $refusal = $this->deletion->refusalOnDelete($id);

        if ($refusal !== null) {
            // 'code' μηχαναγνώσιμο δίπλα στο ελληνικό 'error': το frontend
            // δεν πρέπει να ταιριάζει ελληνικό κείμενο για να αποφασίσει αν
            // θα προσφέρει την «ειδική πύλη» admin.
            return new WP_REST_Response(['ok' => false, 'error' => $refusal, 'code' => 'was_signed'], 409);
        }

        /*
         * Τρία βήματα, όχι δύο -- ίδια σειρά με τη μαζική διαγραφή.
         *
         * Η σειρά «bytes πρώτα» που υπήρχε εδώ έλυνε ένα πραγματικό ρίσκο: το
         * `files.contract_id` είναι `ON DELETE CASCADE`, οπότε αν έφευγε πρώτη
         * η σύμβαση, οι γραμμές εξαφανίζονταν χωρίς να αγγιχτεί ο δίσκος και
         * τα αρχεία έμεναν ορφανά (81 τέτοια μετρήθηκαν κάποτε -- δες
         * `ContractDeleteBytesTest`).
         *
         * Έλυνε όμως το ένα ρίσκο δημιουργώντας το αντίθετο: αν αποτύγχανε η
         * διαγραφή της σύμβασης, τα σαρωμένα δελτία ταυτότητας ήταν **ήδη
         * σβησμένα, οριστικά**, για σύμβαση που επέζησε. Το πρωτότυπο δεν
         * υπήρξε ποτέ αλλού.
         *
         * Η μαζική διαδρομή το διόρθωσε στις 18/08 (CHANGELOG (31), εύρημα 19)
         * με τρία βήματα -- **η μονή διαδρομή έμεινε πίσω** και κρατούσε το
         * παλιό σφάλμα δέκα μέρες. Στιγμιότυπο, διαγραφή, bytes μετά.
         */
        $doomed = $this->files->recordsForContracts([$id]);

        if (! $this->contracts->delete($id, $scope)) {
            return new WP_REST_Response(
                ['ok' => false, 'error' => 'Η διαγραφή απέτυχε· τα έγγραφα δεν πειράχτηκαν.'],
                500
            );
        }

        // Οι γραμμές έφυγαν με το CASCADE -- αν το foreign key υπάρχει. Αν δεν
        // εφαρμόστηκε ποτέ (το AddForeignKeys καταγράφει και προσπερνά), αυτό
        // τις καθαρίζει. Και στις δύο περιπτώσεις τα bytes φεύγουν παρακάτω.
        $this->files->purgeForContracts([$id]);
        $this->files->forgetBytes($doomed);

        return new WP_REST_Response(['ok' => true], 200);
    }

    /**
     * «Ειδική πύλη» admin: διαγράφει ΚΑΙ μια σύμβαση που υπογράφηκε ποτέ,
     * μόνο για manage_options (permission_callback στο routes()), και μόνο
     * αφού καταγραφεί μόνιμα ποιος/πότε/γιατί στο deletion_log -- βλ.
     * DeletionLogRepository για το γιατί ΔΕΝ ζει αυτό στο events.
     */
    public function forceDestroy(WP_REST_Request $request): WP_REST_Response
    {
        $scope  = $this->scopes->forCurrentUser();
        $id     = (int) $request['id'];
        $reason = trim((string) $request['reason']);

        $current = $this->contracts->find($id, $scope);

        if ($current === null) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Δεν βρέθηκε η σύμβαση.'], 404);
        }

        if ($reason === '') {
            return new WP_REST_Response(['ok' => false, 'error' => 'Χρειάζεται αιτιολογία.'], 422);
        }

        // Η πύλη αυτή υπάρχει ΓΙΑ την περίπτωση που το DeletionGate αρνείται.
        // Αν δεν αρνείται (δεν υπογράφηκε ποτέ), δεν γίνεται σιωπηρή
        // συντόμευση για συνηθισμένη διαγραφή -- υπάρχει ήδη το κανονικό
        // DELETE /contracts/{id} γι' αυτό, με το δικό του scope/capability.
        if ($this->deletion->refusalOnDelete($id) === null) {
            return new WP_REST_Response(
                [
                    'ok'    => false,
                    'error' => 'Αυτή η σύμβαση δεν έχει υπογραφεί ποτέ -- χρησιμοποίησε την κανονική διαγραφή.',
                ],
                409
            );
        }

        $actor = wp_get_current_user();

        // Στιγμιότυπο ΠΡΙΝ φύγει οτιδήποτε -- βλ. DeletionLogRepository.
        $this->deletionLog->record(
            $id,
            (string) ($current['code'] ?? ''),
            (string) ($current['status'] ?? ''),
            $reason,
            $scope->actorId(),
            (string) $actor->display_name
        );

        // Ίδια τριβηματη σειρά με το destroy() -- δες το σχόλιο εκεί.
        $doomed = $this->files->recordsForContracts([$id]);

        if (! $this->contracts->delete($id, $scope)) {
            return new WP_REST_Response(
                ['ok' => false, 'error' => 'Η διαγραφή απέτυχε· τα έγγραφα δεν πειράχτηκαν.'],
                500
            );
        }

        $this->files->purgeForContracts([$id]);
        $this->files->forgetBytes($doomed);

        return new WP_REST_Response(['ok' => true], 200);
    }
}
