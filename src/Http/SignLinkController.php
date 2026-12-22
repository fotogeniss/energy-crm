<?php

/**
 * POST /contracts/{id}/sign-link — send the customer away to sign.
 *
 * The link itself is the ordinary tracking URL: the customer follows their
 * application and signs from the same page, so there is no second token to
 * expire or leak. What this endpoint really does is move the contract to
 * "awaiting the customer's signature" and deliver the link.
 *
 * ## Το κανάλι, από 21/08 (B4)
 *
 * Μέχρι τότε ήταν ΜΟΝΟ email, με σκληρό `{ email: true }` από την οθόνη. Την
 * ίδια ώρα το `ECRM_Messaging` έστελνε Viber-με-πτώση-σε-SMS και είχε ήδη
 * γραμμένο πρότυπο για το `pending_signature` με τον σύνδεσμο μέσα — πρότυπο
 * που δεν είχε σταλεί ποτέ σε κανέναν, γιατί κανείς δεν το ζήτησε από εδώ.
 *
 * ## Και γιατί καταγράφεται
 *
 * Η κατάσταση προχωρούσε ακόμη κι όταν το email αποτύγχανε σιωπηλά: το
 * `emailed:false` έφτανε στον browser και πετιόταν. Το ιστορικό έλεγε
 * «Αποστολή για υπογραφή» χωρίς να πει πού, ούτε αν. Τώρα κάθε αποστολή
 * αφήνει γεγονός `sign_sent_*` ή `sign_failed_*` — και ο διάλογος της
 * επόμενης φοράς το διαβάζει, ώστε να μη στέλνεις δεύτερη φορά στα τυφλά.
 *
 * ## Ρόλος, από 04/09 (3β-Β)
 *
 * Ένα COMBO με δύο πρόσωπα χρειάζεται δύο συνδέσμους -- έναν ανά ρόλο
 * (`EnergyCRM\Domain\Contract\SignatureRoles`), κάθε έναν στη δική του
 * επαφή. Το `role` είναι προαιρετικό και προεπιλέγει σε `MOBILE`: κάθε
 * κλήση χωρίς αυτό συμπεριφέρεται ΑΚΡΙΒΩΣ όπως πριν, για κάθε σύμβαση που
 * χρειάζεται μία μόνο υπογραφή (η συντριπτική πλειοψηφία σήμερα).
 *
 * Δεν υπάρχει ακόμα οθόνη που να ζητά ρόλο -- αυτό είναι οπτική αλλαγή και
 * θέλει δική της μακέτα (§1.8). Ό,τι μπαίνει εδώ είναι η δυνατότητα του
 * API να το εξυπηρετήσει όταν η οθόνη υπάρξει, ίδιο μοτίβο με το
 * `AddProviderRefColumn` (η στήλη πριν από τη χρήση της).
 *
 * ## Από πρόχειρο, από 11/11/2026 (354)
 *
 * Ως τότε ένα πρόχειρο αρνιόταν («δεν μπορεί να σταλεί για υπογραφή από
 * εκεί»), γιατί από το πρόχειρο ο γράφος πήγαινε μόνο σε Presale. Τώρα το
 * πρόχειρο περνά πρώτα σε Καταχώρηση, με τον ΙΔΙΟ έλεγχο ΑΦΜ που κάνει η
 * «Οριστικοποίηση» (DraftExitGate), και μετά σε αναμονή υπογραφής. Δύο
 * γραμμές στο ιστορικό, ό,τι ακριβώς έγινε.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Http;

use ECRM_Admin;
use ECRM_Tracking;
use EnergyCRM\Access\NotAuthenticated;
use EnergyCRM\Access\ScopeResolver;
use EnergyCRM\Access\UserScope;
use EnergyCRM\Domain\Contract\ContractLifecycle;
use EnergyCRM\Domain\Contract\ContractStatus;
use EnergyCRM\Domain\Contract\PaperSignature;
use EnergyCRM\Domain\Contract\SignatureRoles;
use EnergyCRM\Infrastructure\DocumentQueue;
use EnergyCRM\Infrastructure\DraftExitGate;
use EnergyCRM\Infrastructure\SignatureState;
use EnergyCRM\Infrastructure\UserProfile;
use ECRM_Messaging;
use EnergyCRM\Persistence\ContractDetails;
use EnergyCRM\Persistence\EventRepository;
use WP_REST_Request;
use WP_REST_Response;

final class SignLinkController implements Controller
{
    private const TARGET_STATUS = 'awaiting_signature';

    public const CHANNEL_LINK = 'link';

    public const CHANNEL_EMAIL = 'email';

    public const CHANNEL_SMS = 'sms';

    public function __construct(
        private readonly ScopeResolver $scopes,
        private readonly ContractDetails $details,
        private readonly DocumentQueue $documents,
        private readonly ContractLifecycle $lifecycle,
        private readonly EventRepository $events,
        private readonly SignatureState $signatures,
        private readonly DraftExitGate $draftExit,
    ) {
    }

    public function routes(): void
    {
        register_rest_route(Router::NAMESPACE, '/contracts/(?P<id>\d+)/sign-link', [
            'methods'             => 'POST',
            'callback'            => [$this, 'create'],
            'permission_callback' => Guards::crmUser(),
            'args'                => [
                'id'             => ['type' => 'integer', 'required' => true],
                'channel'        => [
                    'type'    => 'string',
                    'enum'    => [self::CHANNEL_LINK, self::CHANNEL_EMAIL, self::CHANNEL_SMS],
                    'default' => self::CHANNEL_LINK,
                ],
                // Ποιος από τους δύο πιθανούς υπογράφοντες -- δες SignatureRoles.
                // Απών σε κάθε σημερινή κλήση, οπότε πέφτει πάντα στο MOBILE.
                'role'           => [
                    'type'    => 'string',
                    'enum'    => [SignatureRoles::MOBILE, SignatureRoles::ENERGY],
                    'default' => SignatureRoles::MOBILE,
                ],
                // Παλιά μορφή, από πριν υπάρξει επιλογή. Κρατιέται ώστε ένας
                // καλών που δεν ξέρει για κανάλια να μη σπάσει σιωπηλά — δες
                // resolveChannel(). Ο σύνδεσμος φτιάχνεται έτσι κι αλλιώς.
                'email'          => ['type' => 'boolean', 'default' => false],
                // 24/08: ρητή δεύτερη κλήση, όχι σιωπηλή επανάληψη. Η οθόνη
                // δείχνει «έχει ήδη υπογραφεί, να το ξαναστείλω;» και ΜΟΝΟ αν
                // ο χρήστης πει ναι ξαναφτάνει το αίτημα με αυτό true — δες
                // create() και ContractStatus::allowedNext() για το Signed.
                'confirm_resend' => ['type' => 'boolean', 'default' => false],
            ],
        ]);
    }

    public function create(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $scope = $this->scopes->forCurrentUser();
        } catch (NotAuthenticated) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Απαιτείται σύνδεση.'], 401);
        }

        $id       = (int) $request['id'];
        $contract = $this->details->findDetailed($id, $scope);

        if ($contract === null) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Δεν βρέθηκε η σύμβαση.'], 404);
        }

        // (524) ΔΕΗ: μόνο σε χαρτί. Πρώτα από κάθε άλλο έλεγχο.
        if (PaperSignature::appliesTo((string) ($contract['provider_slug'] ?? ''))) {
            return new WP_REST_Response(['ok' => false, 'error' => PaperSignature::REFUSED], 422);
        }

        $role  = (string) ($request['role'] ?? SignatureRoles::MOBILE);
        $state = $this->signatures->forContract($id, $contract);

        // Π.χ. ζητήθηκε ο ρόλος ENERGY σε μια σύμβαση που τελικά δεν είναι
        // COMBO, ή είναι COMBO αλλά "ίδιο πρόσωπο" -- δεν υπάρχει δεύτερος
        // υπογράφων να σταλεί σύνδεσμος.
        if (! in_array($role, $state['required'], true)) {
            return new WP_REST_Response([
                'ok'    => false,
                'error' => 'Αυτός ο ρόλος δεν χρειάζεται υπογραφή σε αυτή τη σύμβαση.',
            ], 422);
        }

        // (426) Ο πελάτης υπογράφει το έντυπο της ΔΕΗ όπως τυπώνεται: χωρίς
        // ποσό εγγύησης θα υπέγραφε κενό κουτί. Σε κάθε κατάσταση, όχι μόνο
        // στο πρόχειρο, γιατί εδώ φτιάχνεται το χαρτί που υπογράφεται.
        //
        // (427) Χωρίς το `signed_at`: ό,τι στέλνεται τώρα για υπογραφή τυπώνεται
        // στο έντυπο του σήμερα (K1). Μια παλιά υπογεγραμμένη που ξαναστέλνεται
        // χάνει το `signed_at` παρακάτω και τυπώνει το νέο πακέτο, με την εγγύηση.
        $missingGuarantee = $this->draftExit->missingGuarantee(['signed_at' => ''] + $contract)
            // (483) Και η συναίνεση συνεργατών της Volton: τυπώνεται στο ίδιο χαρτί.
            ?? $this->draftExit->missingPartnerConsent(['signed_at' => ''] + $contract);

        if ($missingGuarantee !== null) {
            return new WP_REST_Response(
                ['ok' => false, 'error' => $missingGuarantee, 'field' => DraftExitGate::fieldFor($missingGuarantee)],
                422
            );
        }

        $alreadySigned = in_array($role, $state['collected'], true);
        $confirmResend = (bool) $request['confirm_resend'];

        // A signed contract IS a legitimate resend case — the owner agreed a
        // second signature can genuinely be needed (a mistake caught right
        // after signing, a customer who wants to redo it). Refusing outright
        // hid exactly that case: it's what read as "two applications mixed
        // up" on 24/08, when really it was just this block, silent. So: ask
        // once, here, before the pipeline even runs. ContractStatus now
        // allows Signed -> PendingSignature (24/08) — this check is the
        // ONLY thing stopping a stray "στείλε" click from wiping a real
        // signature; nothing below it will ask again.
        //
        // Από 04/09: "already signed" είναι ανά ΡΟΛΟ, όχι ανά σύμβαση -- ένα
        // COMBO με δύο πρόσωπα μπορεί να έχει τον έναν υπογεγραμμένο και τον
        // άλλο όχι, και ο ένας δεν πρέπει να μπλοκάρει την πρώτη αποστολή
        // στον άλλον.
        if ($alreadySigned && ! $confirmResend) {
            return new WP_REST_Response([
                'ok'            => false,
                'error'         => $this->refusalReason($contract, $role, $state),
                'needs_confirm' => true,
                'reason'        => 'already_signed',
            ], 409);
        }

        $moveOptions = [
            'user_id' => $scope->actorId(),
            'message' => 'Αποστολή για υπογραφή — αναμονή υπογραφής πελάτη'
                . ($role === SignatureRoles::ENERGY ? ' (πελάτης ενέργειας)' : ''),
        ];

        if ($alreadySigned && $confirmResend) {
            // (417) Πριν σβηστεί οτιδήποτε. Πρώτα: αίτηση που έγινε ποτέ Ενεργή
            // δεν ξαναϋπογράφεται από πωλητή. Το σβήσιμο του signed_at την
            // έκανε διαγράψιμη και ξεκλείδωνε τα πεδία του 415 (έλεγχος 18/11,
            // εύρημα 1). Δεύτερο: αν η μετάβαση δεν επιτρέπεται (π.χ.
            // Ακυρωμένη), η υπογραφή χανόταν και μετά ερχόταν η άρνηση.
            $refusal = $this->refusalBeforeErasing($id, $contract);

            if ($refusal !== null) {
                return new WP_REST_Response(['ok' => false, 'error' => $refusal], 409);
            }

            // Σβήνει ΜΟΝΟ την υπογραφή αυτού του ρόλου -- η υπογραφή του
            // άλλου ρόλου (αν υπάρχει) μένει ανέπαφη. Δες
            // FileRepository::deleteKind().
            $this->signatures->clearRole($id, $role);

            // Αν η σύμβαση ήταν ΠΛΗΡΩΣ υπογεγραμμένη (signed_at -- δηλαδή
            // είχαν υπογράψει όλοι οι απαιτούμενοι ρόλοι), το σβήσιμο μίας
            // υπογραφής την ξανανοίγει: το signed_at πρέπει να ακολουθήσει,
            // αλλιώς θα έλεγε «υπέγραψαν όλοι» ενώ μόλις έπαψε να ισχύει.
            if (! empty($contract['signed_at'])) {
                $moveOptions['extra'] = ['signed_at' => null, 'signed_ip' => null];
            }

            $moveOptions['message'] = 'Αποστολή για νέα υπογραφή — η προηγούμενη υπογραφή '
                . ($role === SignatureRoles::ENERGY ? 'του πελάτη ενέργειας' : 'του πελάτη κινητής')
                . ' καταργήθηκε';
        }

        $registered = $this->registerDraft($id, $contract, $scope);

        if ($registered !== null) {
            return $registered;
        }

        $moved = $this->lifecycle->moveTo($id, self::TARGET_STATUS, $moveOptions);

        // The old handler ignored this and handed back a working signing link
        // for a contract the pipeline had refused to move — a cancelled one,
        // most obviously. A customer could then sign something already dead.
        //
        // The error used to be one generic sentence regardless of why —
        // 2026-08-24: the owner mistook a refused resend on an already-signed,
        // already-processing contract for the app confusing two DIFFERENT
        // applications that happened to share a customer's ΑΦΜ. It wasn't —
        // signed_at is keyed by contract id everywhere, verified end to end —
        // but a message that names the real reason is what would have made
        // that obvious in the moment, instead of needing a code investigation
        // to rule out data corruption.
        if (! $moved) {
            return new WP_REST_Response([
                'ok'    => false,
                'error' => $this->refusalReason($contract, $role, $state),
            ], 409);
        }

        // The one moment the stored document has to exist: the customer is
        // about to be sent to a page that shows it. Saving only schedules the
        // render, so this closes the window — and does nothing when the cron
        // already got there first.
        $this->documents->ensure($id);

        $url     = ECRM_Tracking::url($id, $role);
        $channel = $this->resolveChannel($request);

        $delivery = $this->deliver($channel, $id, $contract, $url, $role, $state['required']);

        // Καταγράφεται ΠΑΝΤΑ, και για τα τρία κανάλια — ακόμη και για το
        // «μόνο ο σύνδεσμος», που είναι κι αυτό απόφαση: κάποιος είπε «θα τον
        // στείλω εγώ». Χωρίς αυτό, το ιστορικό δεν ξεχωρίζει τον συνεργάτη που
        // έστειλε Viber από εκείνον που έκλεισε την καρτέλα και το ξέχασε.
        $this->events->record(
            $id,
            $scope->actorId(),
            ($delivery['ok'] ? 'sign_sent_' : 'sign_failed_') . $channel,
            ['message' => $this->historyLine($channel, $delivery, $role)]
        );

        return new WP_REST_Response([
            'ok'        => true,
            'url'       => $url,
            'channel'   => $channel,
            'delivered' => $delivery['ok'],
            'why'       => $delivery['error'] ?? null,
            // Παλιό όνομα, ίδιο νόημα: το κρατά ο,τιδήποτε δεν έμαθε για κανάλια.
            'emailed'   => $channel === self::CHANNEL_EMAIL && $delivery['ok'],
        ], 200);
    }

    /**
     * Το κανάλι που ζητήθηκε, με τη μία παλιά μορφή μεταφρασμένη.
     *
     * Το `email:true` σήμαινε ακριβώς «στείλ' το με email». Δεν αγνοείται και
     * δεν σβήνει επιλογή: μετράει μόνο όταν δεν δόθηκε ρητό κανάλι.
     */
    /**
     * Says WHY the pipeline refused, instead of one sentence for every reason.
     *
     * Checked in the order a person would ask: is it already signed (the
     * common real case — an agent re-clicking "στείλε" out of habit or
     * uncertainty), is it dead (cancelled/terminated), otherwise name the
     * status it is actually stuck in.
     *
     * Από 04/09: "already signed" έχει ΤΡΙΑ διαφορετικά μηνύματα, όχι ένα --
     * ο ρόλος αυτός υπέγραψε αλλά λείπει ο άλλος, ή υπέγραψαν όλοι και έχει
     * ήδη φύγει στον πάροχο, ή υπέγραψαν όλοι αλλά όχι ακόμα. Το πρώτο δεν
     * υπήρχε καθόλου πριν: μια σύμβαση COMBO με μισή υπογραφή έδειχνε σαν να
     * μην είχε υπογραφεί κανείς.
     *
     * @param array<string, mixed>                                            $contract
     * @param array{required:list<string>, collected:list<string>, complete:bool} $state
     */
    private function refusalReason(array $contract, string $role, array $state): string
    {
        $status = ContractStatus::tryFromSlug((string) ($contract['status'] ?? ''));

        if (in_array($role, $state['collected'], true)) {
            if (! $state['complete']) {
                $who   = $role === SignatureRoles::ENERGY ? 'Ο πελάτης ενέργειας' : 'Ο πελάτης κινητής';
                $other = $role === SignatureRoles::ENERGY ? 'του πελάτη κινητής' : 'του πελάτη ενέργειας';

                return $who . ' έχει ήδη υπογράψει· η αίτηση περιμένει ακόμα την υπογραφή ' . $other
                    . '. Νέα αποστολή σε αυτόν τον σύνδεσμο θα ακυρώσει τη δική του υπογραφή.';
            }

            // Το κείμενο αυτό γίνεται ΚΑΙ το ερώτημα επιβεβαίωσης στην οθόνη
            // («… Θέλεις να την ξαναστείλεις για υπογραφή;»), οπότε δεν λέει
            // «δεν χρειάζεται» — θα αντιφάσκε με την ερώτηση από δίπλα. Λέει τι
            // ισχύει, και για την πιο συχνή περίπτωση επιστροφής από πάροχο
            // («Στάλθηκε στον πάροχο») το λέει ρητά, γιατί εκεί ο συνεργάτης
            // θέλει να ξέρει ότι η αίτηση ΕΧΕΙ ήδη φύγει.
            if ($status === ContractStatus::Finalisation) {
                return 'Η αίτηση έχει ήδη υπογραφεί και έχει σταλεί στον πάροχο. '
                    . 'Νέα αποστολή θα ακυρώσει την υπάρχουσα υπογραφή.';
            }

            return 'Η αίτηση έχει ήδη υπογραφεί. Νέα αποστολή θα ακυρώσει την υπάρχουσα υπογραφή.';
        }

        if ($status !== null && $status->isTerminal()) {
            return 'Η αίτηση είναι «' . $status->label() . '» — δεν στέλνεται πια για υπογραφή.';
        }

        $label = $status?->label() ?? (string) ($contract['status'] ?? '');

        return 'Η αίτηση είναι σε κατάσταση «' . $label . '» και δεν μπορεί να σταλεί για υπογραφή από εκεί.';
    }

    /** (417) Αίτηση που έγινε ποτέ Ενεργή: νέα υπογραφή μόνο από τον διαχειριστή. */
    public const ACTIVE_RESIGN = 'Η αίτηση έχει γίνει Ενεργή, οπότε η υπογραφή του πελάτη δεν σβήνεται πια. '
        . 'Αν χρειάζεται νέα υπογραφή, μίλα με τον διαχειριστή.';

    /**
     * Ο λόγος που ΔΕΝ πρέπει να σβηστεί η υπογραφή, ή null.
     *
     * @param array<string, mixed> $contract
     */
    private function refusalBeforeErasing(int $id, array $contract): ?string
    {
        if (
            ! current_user_can('manage_options')
            && $this->events->hasReached($id, ContractStatus::Active->value)
        ) {
            return self::ACTIVE_RESIGN;
        }

        $from   = ContractStatus::tryFromSlug((string) ($contract['status'] ?? ''));
        $target = ContractStatus::AwaitingSignature;

        if ($from !== null && $from !== $target && ! $from->canMoveTo($target)) {
            return sprintf(
                'Η αίτηση είναι «%s», οπότε δεν ξαναστέλνεται για υπογραφή. Η υπογραφή δεν πειράχτηκε.',
                $from->label()
            );
        }

        $refusal = $this->lifecycle->refusalFor($id, $target);

        return $refusal !== null ? $refusal . ' Η υπογραφή δεν πειράχτηκε.' : null;
    }

    /**
     * (354) Πρόχειρο → Καταχώρηση, πριν από την αναμονή υπογραφής.
     *
     * Null σημαίνει «προχώρα» (δεν ήταν πρόχειρο, ή έγινε Καταχώρηση). Κάθε
     * άλλη τιμή είναι η άρνηση που επιστρέφεται αυτούσια: λείπει ΑΦΜ (ίδιο
     * μήνυμα με την «Οριστικοποίηση»), ή ο γράφος δεν το επέτρεψε.
     *
     * @param array<string, mixed> $contract
     */
    private function registerDraft(int $id, array $contract, UserScope $scope): ?WP_REST_Response
    {
        if ((string) ($contract['status'] ?? '') !== ContractStatus::Draft->value) {
            return null;
        }

        $missingAfm = $this->draftExit->refusalOnMove(
            ContractStatus::Draft,
            ContractStatus::Registration,
            (int) ($contract['customer_id'] ?? 0),
            $scope,
            (string) ($contract['afm'] ?? '')
        );

        if ($missingAfm !== null) {
            return new WP_REST_Response(['ok' => false, 'error' => $missingAfm], 422);
        }

        $moved = $this->lifecycle->moveTo($id, ContractStatus::Registration->value, [
            'user_id' => $scope->actorId(),
            'message' => 'Καταχώρηση από πρόχειρο, για αποστολή υπογραφής',
        ]);

        if (! $moved) {
            return new WP_REST_Response([
                'ok'    => false,
                'error' => 'Η αίτηση δεν μπόρεσε να περάσει από «Πρόχειρο» σε «Καταχώρηση».',
            ], 409);
        }

        return null;
    }

    private function resolveChannel(WP_REST_Request $request): string
    {
        $channel = (string) ($request['channel'] ?? self::CHANNEL_LINK);

        if ($channel === self::CHANNEL_LINK && (bool) $request['email']) {
            return self::CHANNEL_EMAIL;
        }

        return $channel;
    }

    /**
     * Παραδίδει τον σύνδεσμο από το κανάλι που ζητήθηκε, στην επαφή του
     * σωστού ρόλου.
     *
     * Το «μόνο σύνδεσμος» ΕΙΝΑΙ επιτυχία, όχι απουσία ενέργειας: ο συνεργάτης
     * τον αντιγράφει και τον στέλνει ο ίδιος. Το να επιστρέφει `false` θα
     * έγραφε «απέτυχε» για κάτι που πήγε ακριβώς όπως ζητήθηκε.
     *
     * SMS/Viber για τον ΔΕΥΤΕΡΕΥΟΝΤΑ ρόλο δεν υποστηρίζεται ακόμα -- το
     * `ECRM_Messaging::send_for_status()` διαβάζει πάντα το κινητό του
     * ΚΥΡΙΟΥ πελάτη (`customers.mobile`), ποτέ τη στήλη επαφής "του άλλου"
     * (combo_energy_mobile ή combo_mobile_mobile, ανάλογα ποιος είναι ο
     * δευτερεύων -- βλ. SignatureRoles::primaryRoleFor()), και δεν είναι
     * σωστό να το ξαναγράψω χωρίς να το δω πρώτα ολόκληρο (§6).
     * Email και «μόνο σύνδεσμος» δουλεύουν κανονικά και για τους δύο ρόλους.
     *
     * @param array<string, mixed> $contract
     * @param list<string>         $required Τι επεστρεψε το `SignatureState`
     *                                       -- κρινει ποιος ειναι ο κυριος.
     *
     * @return array{ok:bool, error?:string, channel?:string, to?:string}
     */
    private function deliver(
        string $channel,
        int $id,
        array $contract,
        string $url,
        string $role,
        array $required
    ): array {
        // Στάδιο 4 (05/09/2026): ο ΚΥΡΙΟΣ πελάτης της σύμβασης δεν είναι πάντα
        // ο πελάτης κινητής -- σε COMBO από αίτηση Volton είναι ο πελάτης
        // ενέργειας. Βλ. SignatureRoles::primaryRoleFor(). Πριν από αυτό εδώ
        // ήταν καρφωμένο `$role === ENERGY`, σωστό μόνο επειδή η αίτηση
        // ξεκινούσε πάντα από Orizon.
        $primaryRole = SignatureRoles::primaryRoleFor(
            (string) ($contract['energy_type'] ?? ''),
            $required
        );

        if ($channel === self::CHANNEL_SMS) {
            if ($role !== $primaryRole) {
                // Ίδιος κωδικός σφάλματος και για τους δύο δευτερεύοντες
                // ρόλους -- το `ecrm-view-detail.js` τον ξέρει ήδη ως γενικό
                // «δεν υποστηρίζεται εδώ», όχι ειδικά για το "ενέργειας".
                return ['ok' => false, 'error' => 'sms_energy_unsupported'];
            }

            // Το πρότυπο και ο σύνδεσμος υπάρχουν ήδη εκεί μέσα· εδώ δίνεται
            // μόνο η εντολή. Δες ECRM_Messaging::send_for_status().
            return class_exists(ECRM_Messaging::class)
                ? ECRM_Messaging::send_for_status($id, self::TARGET_STATUS)
                : ['ok' => false, 'error' => 'messaging_unavailable'];
        }

        if ($channel === self::CHANNEL_EMAIL) {
            if ($role === $primaryRole) {
                $to = (string) ($contract['email'] ?? '');
            } else {
                // Ο δευτερεύων ρόλος διαβάζει τη ΔΙΚΗ ΤΟΥ στήλη επαφής --
                // combo_energy_* όταν δευτερεύων είναι ο ENERGY (Orizon-origin,
                // όπως πάντα), combo_mobile_* όταν δευτερεύων είναι ο MOBILE
                // (Volton-origin, νέο).
                $column = $role === SignatureRoles::ENERGY ? 'combo_energy_email' : 'combo_mobile_email';
                $to     = (string) ($contract[$column] ?? '');
            }

            if (! is_email($to)) {
                return ['ok' => false, 'error' => 'no_email'];
            }

            return $this->email($contract, $url, $to)
                ? ['ok' => true, 'channel' => 'email', 'to' => $to]
                : ['ok' => false, 'error' => 'mail_failed'];
        }

        return ['ok' => true, 'channel' => 'link'];
    }

    /**
     * Η γραμμή που θα διαβάσει άνθρωπος στο ιστορικό, σε έξι μήνες.
     *
     * @param array{ok:bool, error?:string, channel?:string, to?:string} $delivery
     */
    private function historyLine(string $channel, array $delivery, string $role = SignatureRoles::MOBILE): string
    {
        $suffix = $role === SignatureRoles::ENERGY ? ' (πελάτης ενέργειας)' : '';

        if ($channel === self::CHANNEL_LINK) {
            return 'Σύνδεσμος υπογραφής — αντιγράφηκε για χειροκίνητη αποστολή' . $suffix;
        }

        $where = isset($delivery['to']) && $delivery['to'] !== ''
            ? ' προς ' . $delivery['to']
            : '';

        $name = $channel === self::CHANNEL_SMS
            ? ($delivery['channel'] ?? 'SMS')
            : 'email';

        if ($delivery['ok']) {
            return 'Σύνδεσμος υπογραφής στάλθηκε με ' . $name . $where . $suffix;
        }

        return 'Ο σύνδεσμος υπογραφής ΔΕΝ στάλθηκε με ' . $name . $where
            . ' — ' . self::reason($delivery['error'] ?? '') . $suffix;
    }

    /**
     * Ο λόγος στα ελληνικά. Ένας κωδικός στο ιστορικό είναι κωδικός που
     * κάποιος θα ψάξει στον κώδικα αντί να διαβάσει την οθόνη.
     */
    private static function reason(string $code): string
    {
        return match ($code) {
            'no_email'              => 'ο πελάτης δεν έχει email',
            'no_mobile'             => 'ο πελάτης δεν έχει κινητό',
            'mail_failed'           => 'ο διακομιστής email δεν το δέχτηκε',
            'messaging_disabled'    => 'δεν έχει ρυθμιστεί πάροχος μηνυμάτων',
            'messaging_unavailable' => 'δεν έχει ρυθμιστεί πάροχος μηνυμάτων',
            'no_template'           => 'λείπει το πρότυπο μηνύματος',
            'no_number'             => 'ο αριθμός δεν είναι έγκυρος για αποστολή',
            'sms_energy_unsupported' => 'SMS/Viber στον πελάτη ενέργειας δεν υποστηρίζεται ακόμα'
                . ' — χρησιμοποίησε Email ή Σύνδεσμο',
            default                 => $code !== '' ? $code : 'άγνωστη αιτία',
        };
    }

    /**
     * @param array<string, mixed> $contract Joined with the customer.
     */
    private function email(array $contract, string $url, ?string $to = null): bool
    {
        $to = $to ?? (string) ($contract['email'] ?? '');

        if (! is_email($to)) {
            return false;
        }

        $company = (string) ECRM_Admin::get('company_name', get_bloginfo('name'));
        // (379) Η «Υπογραφή στα email» του χρήστη που στέλνει, από «Το προφίλ μου».
        $signature = trim(UserProfile::prefs(get_current_user_id())['signature']);

        return wp_mail(
            $to,
            'Υπογραφή σύμβασης - ' . $company,
            sprintf(
                "Αγαπητέ/ή %s,\n\n"
                . "Παρακαλούμε υπογράψτε τη σύμβασή σας ηλεκτρονικά στον παρακάτω σύνδεσμο:\n%s\n\n"
                . "Με εκτίμηση,\n%s",
                $this->customerName($contract) ?: 'πελάτη',
                $url,
                $signature !== '' ? $signature : $company
            )
        );
    }

    /**
     * @param array<string, mixed> $contract
     */
    private function customerName(array $contract): string
    {
        $company = trim((string) ($contract['company_name'] ?? ''));

        if ($company !== '') {
            return $company;
        }

        return trim(
            (string) ($contract['first_name'] ?? '') . ' ' . (string) ($contract['last_name'] ?? '')
        );
    }
}
