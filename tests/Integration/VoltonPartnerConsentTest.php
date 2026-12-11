<?php

/**
 * (483) Οι νέες αιτήσεις Volton (ρεύμα και αέριο) έχουν το κουτί «Συναινώ στη
 * διαβίβαση … στις συνεργαζόμενες εταιρείες». Η Volton ζητά απάντηση ΝΑΙ/ΟΧΙ
 * σε κάθε νέα αίτηση από 9/12· η συναίνεση είναι προαιρετική, η απάντηση όχι.
 *
 * Ίδια πόρτα με την εγγύηση ΔΕΗ (DeiGuaranteeIsRequiredTest): έξοδος από το
 * πρόχειρο και αποστολή για υπογραφή.
 *
 * @kanonas K4
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use ECRM_FormFill;
use EnergyCRM\Access\Roles;
use EnergyCRM\Domain\Contract\ContractStatus;
use EnergyCRM\Infrastructure\DraftExitGate;
use EnergyCRM\Persistence\Tables;
use EnergyCRM\Providers\Persistence\ProviderGrantRepository;
use WP_REST_Request;
use WP_REST_Response;

final class VoltonPartnerConsentTest extends IntegrationTestCase
{
    private const ROUTE = '/ecrm/v1/contracts';

    private const VALID_AFM = '090003373';

    private int $volton = 0;

    private int $other = 0;

    protected function setUp(): void
    {
        global $wpdb;

        parent::setUp();

        $user = $this->makeCrmUser(Roles::SELLER);

        $wpdb->insert(Tables::name(Tables::PROVIDERS), ['slug' => 'ecrm-volton-consent', 'name' => 'VOLTON δοκιμή']);
        $this->volton = (int) $wpdb->insert_id;
        $wpdb->insert(Tables::name(Tables::PROVIDERS), ['slug' => 'ecrm-other-consent', 'name' => 'Άλλος πάροχος']);
        $this->other = (int) $wpdb->insert_id;

        (new ProviderGrantRepository())->set($user, [$this->volton, $this->other]);
        wp_set_current_user($user);
    }

    protected function tearDown(): void
    {
        wp_set_current_user(0);

        parent::tearDown();
    }

    public function testFinalisingAVoltonDraftWithoutAnAnswerIsRefused(): void
    {
        foreach (['power', 'gas'] as $energy) {
            $contractId = $this->makeDraft($this->volton, $energy, []);

            $response = $this->save(['contract_id' => $contractId, 'status' => ContractStatus::Presale->value]);

            self::assertSame(422, $response->get_status(), $energy);
            self::assertSame('partner_consent', $response->get_data()['field']);
            self::assertSame(DraftExitGate::MISSING_PARTNER_CONSENT, $response->get_data()['error']);
            self::assertSame(ContractStatus::Draft->value, $this->statusOf($contractId));
        }
    }

    /** ΟΧΙ είναι απάντηση: περνάει, και το κουτί μένει κενό. */
    public function testNoIsAnAnswer(): void
    {
        foreach (['yes' => 'X', 'no' => ''] as $answer => $box) {
            $contractId = $this->makeDraft($this->volton, 'power', []);

            $response = $this->save([
                'contract_id' => $contractId,
                'status'      => ContractStatus::Presale->value,
                'extra'       => ['partner_consent' => $answer],
            ]);

            self::assertSame(200, $response->get_status(), (string) ($response->get_data()['error'] ?? ''));

            $values = ECRM_FormFill::values(['extra_json' => (string) wp_json_encode(['partner_consent' => $answer])]);
            self::assertSame($box, $values['synainesi_synergaton']);
        }
    }

    public function testTheStatusScreenAndTheSignLinkAskTheSame(): void
    {
        $contractId = $this->makeDraft($this->volton, 'gas', []);

        $response = $this->changeStatus($contractId, ContractStatus::Presale->value);
        self::assertSame(422, $response->get_status());
        self::assertSame('partner_consent', $response->get_data()['field']);

        $response = $this->signLink($contractId);
        self::assertSame(422, $response->get_status());
        self::assertSame(DraftExitGate::MISSING_PARTNER_CONSENT, $response->get_data()['error'] ?? null);
    }

    public function testOtherProvidersAreNotAsked(): void
    {
        $contractId = $this->makeDraft($this->other, 'power', []);

        $response = $this->save(['contract_id' => $contractId, 'status' => ContractStatus::Presale->value]);

        self::assertSame(200, $response->get_status(), (string) ($response->get_data()['error'] ?? ''));
    }

    /** Υπογεγραμμένη πριν από το νέο χαρτί: το παλιό έντυπο, χωρίς ερώτηση (K1). */
    public function testWhatWasSignedOnTheOldPaperKeepsIt(): void
    {
        self::assertSame(
            ['volton_fa_v1'],
            ECRM_FormFill::template_keys([
                'provider_name' => 'Volton',
                'energy_type'   => 'gas',
                'signed_at'     => '2026-12-10 12:00:00',
            ])
        );
        self::assertSame(
            ['volton_fa'],
            ECRM_FormFill::template_keys(['provider_name' => 'Volton', 'energy_type' => 'gas'])
        );
    }

    // --- fixtures and helpers ------------------------------------------------

    /**
     * @param array<string, string> $extra
     */
    private function makeDraft(int $provider, string $energy, array $extra): int
    {
        global $wpdb;

        $wpdb->insert(Tables::name(Tables::PROGRAMS), [
            'provider_id' => $provider,
            'name'        => 'Πρόγραμμα ' . $energy,
            'energy_type' => $energy,
            'category'    => 'home',
            'price_type'  => 'fixed',
            'active'      => 1,
        ]);

        $payload = [
            'first_name'  => 'Συναίνεση',
            'last_name'   => 'Δοκιμή',
            'afm'         => self::VALID_AFM,
            'provider_id' => $provider,
            'program_id'  => (int) $wpdb->insert_id,
            'energy_type' => $energy,
            'status'      => ContractStatus::Draft->value,
        ];

        if ($extra !== []) {
            $payload['extra'] = $extra;
        }

        $response = $this->save($payload);
        $data     = $response->get_data();

        self::assertSame(200, $response->get_status(), (string) ($data['error'] ?? ''));

        return (int) $data['contract_id'];
    }

    private function statusOf(int $contractId): string
    {
        return (string) $this->storedRow('contracts', $contractId)['status'];
    }

    /**
     * @param array<string, mixed> $params
     */
    private function save(array $params): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', self::ROUTE);
        $request->set_body_params($params);

        return rest_do_request($request);
    }

    private function signLink(int $contractId): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', self::ROUTE . '/' . $contractId . '/sign-link');
        $request->set_param('confirm_resend', false);

        return rest_do_request($request);
    }

    private function changeStatus(int $contractId, string $status): WP_REST_Response
    {
        $request = new WP_REST_Request('POST', self::ROUTE . '/' . $contractId . '/status');
        $request->set_body_params(['status' => $status]);

        return rest_do_request($request);
    }
}
