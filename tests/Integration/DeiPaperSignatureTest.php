<?php

/**
 * (524) ΔΕΗ: χωρίς ηλεκτρονική υπογραφή, με «Υπογεγραμμένη αίτηση» στα χαρτιά.
 *
 * @kanonas K4
 * @package EnergyCRM
 */

declare(strict_types=1);

namespace EnergyCRM\Tests\Integration;

use ECRM_Docs;
use ECRM_Files;
use EnergyCRM\Access\Roles;
use EnergyCRM\Access\UserScope;
use EnergyCRM\Domain\Contract\PaperSignature;
use EnergyCRM\Persistence\ContractRepository;
use EnergyCRM\Persistence\Tables;
use EnergyCRM\Services;
use WP_REST_Request;

final class DeiPaperSignatureTest extends IntegrationTestCase
{
    private int $contractId;

    protected function setUp(): void
    {
        global $wpdb;

        parent::setUp();

        $user = $this->makeCrmUser(Roles::SELLER);
        wp_set_current_user($user);

        $this->contractId = (new ContractRepository())->create(
            ['status' => 'presale', 'supply_number' => '12345678901', 'energy_type' => 'power'],
            UserScope::forSelf($user)
        );
        self::assertGreaterThan(0, $this->contractId);

        $wpdb->update(
            Tables::name(Tables::CONTRACTS),
            ['status' => 'registration', 'activation_type' => 'change_provider', 'provider_id' => $this->dei()],
            ['id' => $this->contractId]
        );
    }

    protected function tearDown(): void
    {
        wp_set_current_user(0);

        parent::tearDown();
    }

    public function testNoSignatureLinkIsSent(): void
    {
        $request  = new WP_REST_Request('POST', '/ecrm/v1/contracts/' . $this->contractId . '/sign-link');
        $response = rest_do_request($request);

        self::assertSame(422, $response->get_status());
        self::assertSame(PaperSignature::REFUSED, $response->get_data()['error']);
        self::assertSame('registration', (string) $this->storedRow('contracts', $this->contractId)['status']);
    }

    public function testTheSignedFormTakesThePlaceOfTheSignature(): void
    {
        $this->attach('id_card');
        $this->attach('provider_bill');

        self::assertSame(
            ['Υπογεγραμμένη αίτηση'],
            ECRM_Docs::missing_labels($this->contractId, 'change_provider', 'power')
        );
        self::assertFalse(Services::lifecycle()->moveTo($this->contractId, 'finalisation'));

        $this->attach(PaperSignature::KIND);

        self::assertSame([], ECRM_Docs::missing_labels($this->contractId, 'change_provider', 'power'));
        self::assertTrue(Services::lifecycle()->moveTo($this->contractId, 'finalisation'));
    }

    private function attach(string $kind): void
    {
        $saved = ECRM_Files::put_bytes('fixture ' . wp_generate_password(8, false), 'jpg', 'image/jpeg', 'x.jpg');

        self::assertIsArray($saved);
        Services::files()->attach($this->contractId, $kind, $kind . '.jpg', 'image/jpeg', (string) $saved['path']);
    }

    private function dei(): int
    {
        global $wpdb;

        $table = Tables::name(Tables::PROVIDERS);
        $id    = (int) $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE slug = %s', $table, 'dei'));

        if ($id > 0) {
            return $id;
        }

        $wpdb->insert($table, ['slug' => 'dei', 'name' => 'ΔΕΗ']);

        return (int) $wpdb->insert_id;
    }
}
