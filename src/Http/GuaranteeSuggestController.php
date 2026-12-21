<?php

/**
 * GET /guarantee/suggest — προτεινόμενο ποσό εγγύησης για τον τρέχοντα
 * συνδυασμό πάροχου/προγράμματος/κατηγορίας/ισχύος, δίπλα στο πεδίο της
 * φόρμας. Ίδιο σχήμα με το `/forms/fields` (ProviderFormController): ένα
 * resource, ρητό args schema, καμία εγγραφή στη βάση.
 *
 * Στάδιο 3 της μηχανής εγγυήσεων (CHANGELOG (210), (211)). Η επιλογή κανόνα
 * ζει στο `Domain\Guarantee\GuaranteeMatch` -- εδώ μένει μόνο η μετάφραση
 * αιτήματος→κλήση και η σειρά που ζήτησε ο ιδιοκτήτης: πρόταση δίπλα στο
 * πεδίο με κουμπί «Χρήση», ΠΟΤΕ αυτόματο γέμισμα. Το endpoint γι' αυτό δεν
 * γράφει ΠΟΥΘΕΝΑ -- ο πωλητής είναι αυτός που αποφασίζει αν θα χρησιμοποιήσει
 * την τιμή, με το ίδιο του το κλικ, όχι ο server.
 *
 * `amount: null` (καμία πρόταση) και `amount: 0` (πρόταση μηδέν) είναι δύο
 * διαφορετικές απαντήσεις σκόπιμα -- δες `GuaranteeMatch` για το γιατί.
 *
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Http;

use EnergyCRM\Domain\Forms\DeiCatalogue;
use EnergyCRM\Domain\Guarantee\GasMeterGuarantee;
use EnergyCRM\Domain\Guarantee\GuaranteeMatch;
use EnergyCRM\Domain\Guarantee\HeronGuarantee;
use EnergyCRM\Domain\Guarantee\PowerGuarantee;
use EnergyCRM\Persistence\GuaranteeRuleRepository;
use EnergyCRM\Persistence\ProviderRepository;
use WP_REST_Request;
use WP_REST_Response;

final class GuaranteeSuggestController implements Controller
{
    public function __construct(
        private GuaranteeRuleRepository $rules,
        private ?ProviderRepository $providers = null,
    ) {
    }

    public function routes(): void
    {
        register_rest_route(Router::NAMESPACE, '/guarantee/suggest', [
            'methods'             => 'GET',
            'callback'            => [$this, 'suggest'],
            'permission_callback' => Guards::crmUser(),
            'args'                => [
                'provider_id' => [
                    'type'    => 'integer',
                    'default' => 0,
                    'minimum' => 0,
                ],
                'program_id' => [
                    'type'    => 'integer',
                    'default' => 0,
                    'minimum' => 0,
                ],
                'energy_type' => [
                    'type'    => 'string',
                    'default' => 'power',
                    'enum'    => ['power', 'gas', 'mobile', 'internet'],
                ],
                'category' => [
                    'type'    => 'string',
                    'default' => 'home',
                    'enum'    => ['home', 'business', 'communal'],
                ],
                // Ελεύθερο κείμενο -- ό,τι έχει γράψει μέχρι στιγμής ο πωλητής
                // στο «Συμφωνημένη Ισχύς (kVA)». Ο μετατροπέας του GuaranteeMatch
                // διαβάζει «8», «8,5» και «8 kVA» το ίδιο· εδώ δεν χρειάζεται
                // αυστηρότερο σχήμα απ' αυτό.
                'agreed_power' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                // (329) Αέριο Protergia: ο πίνακας εγγυήσεων ΦΑ (v17) θέλει τύπο
                // μετρητή, τρόπο πληρωμής και είδος αίτησης.
                'meter_type' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
                'payment_method' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_key',
                ],
                'activation_type' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_key',
                ],
                // (431) Ρεύμα Protergia: ΚΟΤ / ευάλωτος έχει δική του εγγύηση.
                'special_category' => [
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_text_field',
                ],
            ],
        ]);
    }

    public function suggest(WP_REST_Request $request): WP_REST_Response
    {
        $contract = [
            'provider_id'  => (int) $request['provider_id'],
            'program_id'   => (int) $request['program_id'],
            'energy_type'  => (string) $request['energy_type'],
            'category'     => (string) $request['category'],
            'agreed_power' => (string) $request['agreed_power'],
        ];

        $gas = $this->gasTable($request, $contract);

        if ($gas !== null) {
            return new WP_REST_Response([
                'ok'     => true,
                'amount' => $gas['amount'],
                'reason' => $gas['reason'],
                'source' => GasMeterGuarantee::SOURCE,
            ], 200);
        }

        $power = $this->powerTable($request, $contract);

        if ($power !== null) {
            return new WP_REST_Response([
                'ok'     => true,
                'amount' => $power['amount'],
                'reason' => $power['reason'],
                'source' => PowerGuarantee::SOURCE,
            ], 200);
        }

        $heron = $this->heronTable($request, $contract);

        if ($heron !== null) {
            return new WP_REST_Response([
                'ok'     => true,
                'amount' => $heron['amount'],
                'reason' => $heron['reason'],
                'source' => HeronGuarantee::SOURCE,
            ], 200);
        }

        $amount = GuaranteeMatch::amountFor($this->rules->active(), $contract);

        return new WP_REST_Response([
            'ok'     => true,
            // null ξεχωριστό από 0.0 στο JSON -- η JS το βλέπει ως `null` έναντι `0`.
            'amount' => $amount,
        ], 200);
    }

    /**
     * (329) Ο πίνακας ΦΑ της Protergia, όταν ισχύει: αέριο, Protergia, γνωστός
     * τύπος μετρητή. Αλλιώς null και αποφασίζουν οι κανόνες των Ρυθμίσεων.
     *
     * Ο πίνακας κερδίζει τους κανόνες: είναι το έγγραφο της Protergia, ενώ ένας
     * κανόνας «αέριο → Χ €» στις Ρυθμίσεις γράφτηκε πριν υπάρξει τύπος μετρητή.
     *
     * @param array<string, int|string> $contract
     * @return array{amount: float|null, reason: string}|null
     */
    private function gasTable(WP_REST_Request $request, array $contract): ?array
    {
        if ($contract['energy_type'] !== 'gas' || ! $this->isProtergia((int) $contract['provider_id'])) {
            return null;
        }

        return GasMeterGuarantee::suggest(
            (string) $request['meter_type'],
            (string) $contract['category'],
            (string) $request['payment_method'],
            (string) $request['activation_type']
        );
    }
    /**
     * (431) Ο πίνακας ΗΕ της Protergia: ρεύμα, Protergia. Κερδίζει τους κανόνες
     * των Ρυθμίσεων για τον ίδιο λόγο με το αέριο. Ανανέωση και αλλαγή
     * προγράμματος δεν έχουν πρόταση από τον πίνακα: εκεί αποφασίζουν οι κανόνες.
     *
     * @param array<string, int|string> $contract
     * @return array{amount: float|null, reason: string}|null
     */
    private function powerTable(WP_REST_Request $request, array $contract): ?array
    {
        if ($contract['energy_type'] !== 'power' || ! $this->isProtergia((int) $contract['provider_id'])) {
            return null;
        }

        return PowerGuarantee::suggest(
            DeiCatalogue::kva((string) $contract['agreed_power']),
            (string) $contract['category'],
            (string) $request['payment_method'],
            (string) $request['activation_type'],
            (string) $request['special_category']
        );
    }

    /**
     * (516) Οι εγγυήσεις του ΗΡΩΝ: ρεύμα, ΗΡΩΝ. Κερδίζουν τους κανόνες των
     * Ρυθμίσεων για τον ίδιο λόγο με την Protergia.
     *
     * @param array<string, int|string> $contract
     * @return array{amount: float, reason: string}|null
     */
    private function heronTable(WP_REST_Request $request, array $contract): ?array
    {
        $heron = $this->slugOf((int) $contract['provider_id']) === HeronGuarantee::SLUG;

        if ($contract['energy_type'] !== 'power' || ! $heron) {
            return null;
        }

        return HeronGuarantee::suggest(
            DeiCatalogue::kva((string) $contract['agreed_power']),
            (string) $contract['category'],
            (string) $request['activation_type'],
            (string) $request['payment_method']
        );
    }

    private function isProtergia(int $providerId): bool
    {
        return $this->slugOf($providerId) === 'protergia';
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
