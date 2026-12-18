<?php

/**
 * (341) GET /docs/required -- τα απαιτούμενα δικαιολογητικά για τον «Έλεγχο
 * πριν την αποστολή» της φόρμας (docs/UI-PRESEND-CHECK.html).
 *
 * Η ίδια λίστα με την καρτέλα αίτησης και την πύλη πληρωμής
 * (`ECRM_Docs::required_for()`), για να μη λέει η φόρμα κάτι άλλο από αυτό
 * που θα ζητήσει αργότερα η πύλη. Με `contract_id` (αίτηση που έχει ήδη
 * αποθηκευτεί) επιστρέφει και τα είδη που έχουν ήδη ανέβει -- μόνο αν η
 * αίτηση είναι μέσα στο scope του χρήστη.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Http;

use ECRM_Docs;
use EnergyCRM\Access\NotAuthenticated;
use EnergyCRM\Access\ScopeResolver;
use EnergyCRM\Domain\Document\DeiFiberDocs;
use EnergyCRM\Domain\Document\HeronDocs;
use EnergyCRM\Domain\Document\ProtergiaDocs;
use EnergyCRM\Domain\Forms\DeiCatalogue;
use EnergyCRM\Persistence\ContractRepository;
use EnergyCRM\Persistence\ProviderRepository;
use WP_REST_Request;
use WP_REST_Response;

/**
 * @phpstan-import-type DocList from ProtergiaDocs
 */
final class RequiredDocsController implements Controller
{
    public function __construct(
        private readonly ScopeResolver $scopes,
        private readonly ContractRepository $contracts,
        private readonly ?ProviderRepository $providers = null,
    ) {
    }

    public function routes(): void
    {
        register_rest_route(Router::NAMESPACE, '/docs/required', [
            'methods'             => 'GET',
            'callback'            => [$this, 'index'],
            'permission_callback' => Guards::crmUser(),
            'args'                => [
                'activation_type' => ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_key'],
                'energy_type'     => ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_key'],
                'contract_id'     => ['type' => 'integer', 'default' => 0],
                // (432) Protergia: ο δικός της πίνακας θέλει όσα η φόρμα ξέρει ήδη.
                'provider_id'     => ['type' => 'integer', 'default' => 0],
                'category'        => ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_key'],
                'customer_type'   => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_key',
                ],
                'company_type'    => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'agreed_power'    => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);
    }

    public function index(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $scope = $this->scopes->forCurrentUser();
        } catch (NotAuthenticated) {
            return new WP_REST_Response(['ok' => false, 'error' => 'Απαιτείται σύνδεση.'], 401);
        }

        $energy   = (string) $request['energy_type'];
        $required = ECRM_Docs::required_for((string) $request['activation_type'], $energy !== '' ? $energy : null);
        $present  = [];
        $id       = (int) $request['contract_id'];
        $contract = $id > 0 ? $this->contracts->find($id, $scope) : null;

        if ($contract !== null) {
            $present = ECRM_Docs::present_kinds($id);
        }

        // (432) Protergia: ίδιος πίνακας με την καρτέλα και την πύλη
        // (ECRM_Docs::checklist()), με τα στοιχεία όπως είναι τώρα στη φόρμα.
        $protergia = $this->protergia($request, $energy, (string) ($contract['created_at'] ?? ''));

        if ($protergia !== null) {
            return new WP_REST_Response([
                'ok'        => true,
                'required'  => array_map(
                    static fn (array $r): array => [
                        'kind'   => $r['kinds'][0],
                        'kinds'  => $r['kinds'],
                        'field'  => $r['field'],
                        'unless' => $r['unless'],
                        'label'  => $r['label'],
                    ],
                    $protergia['required']
                ),
                'reminders' => $protergia['reminders'],
                'present'   => array_values($present),
            ], 200);
        }

        return new WP_REST_Response([
            'ok'       => true,
            'required' => array_map(
                static fn (string $kind): array => ['kind' => $kind, 'label' => ECRM_Docs::label($kind)],
                array_values($required)
            ),
            // (489) ΔΕΗ Fiber επαγγελματικό: υπενθύμιση, όχι απαίτηση.
            // (516) ΗΡΩΝ: τα δικαιολογητικά του, επίσης υπενθύμιση.
            'remind'   => array_merge(
                DeiFiberDocs::lines(
                    $energy,
                    (string) $request['category'],
                    (string) $request['customer_type']
                ),
                HeronDocs::lines([
                    'slug'          => $this->slugOf((int) $request['provider_id']),
                    'energy'        => $energy,
                    'activation'    => (string) $request['activation_type'],
                    'category'      => (string) $request['category'],
                    'customer_type' => (string) $request['customer_type'],
                    'company_type'  => (string) $request['company_type'],
                ])
            ),
            'present'  => array_values($present),
        ], 200);
    }
    /** @return DocList|null */
    private function protergia(WP_REST_Request $request, string $energy, string $createdAt): ?array
    {
        $slug = $this->slugOf((int) $request['provider_id']);

        if ($slug === '' || ! ProtergiaDocs::applies($slug, $energy, $createdAt)) {
            return null;
        }

        return ProtergiaDocs::requirements([
            'activation'    => (string) $request['activation_type'],
            'energy'        => $energy,
            'category'      => (string) $request['category'],
            'customer_type' => (string) $request['customer_type'],
            'company_type'  => (string) $request['company_type'],
            'kva'           => DeiCatalogue::kva((string) $request['agreed_power']),
        ]);
    }

    private function slugOf(int $providerId): string
    {
        if ($this->providers === null || $providerId <= 0) {
            return '';
        }

        foreach ($this->providers->active() as $provider) {
            if ((int) $provider['id'] === $providerId) {
                return (string) $provider['slug'];
            }
        }

        return '';
    }
}
