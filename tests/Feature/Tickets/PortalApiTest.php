<?php

namespace Tests\Feature\Tickets;

use App\Events\Tickets\TicketReceived;
use App\Models\ApiClient;
use App\Models\PortalApiLog;
use App\Models\Ticket;
use App\Models\TicketFile;
use App\Services\Tickets\ApiKeyManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Tickets\Concerns\TicketFixtures;
use Tests\TestCase;

/**
 * API du Portail Clients, de bout en bout par HTTP
 * (contrat docs/api/portail-clients/openapi.yaml).
 */
class PortalApiTest extends TestCase
{

    use DatabaseTransactions;
    use TicketFixtures;

    private const BASE = '/api/v1/portal';

    private ApiClient $api;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTicketFixtures();
        Event::fake([TicketReceived::class]);
        Storage::fake(config('filesystems.default'));

        [$this->api, $this->key] = app(ApiKeyManager::class)->create('Portail Clients DC-KNOWING', [], $this->company->id);
    }

    // --- Authentification -------------------------------------------------

    public function test_sans_cle_la_reponse_est_401_au_format_du_contrat(): void
    {
        $response = $this->getJson(self::BASE . '/ping');

        $response->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
        $this->assertSame($response->headers->get('X-Request-Id'), $response->json('request_id'));
    }

    public function test_une_cle_inconnue_ou_mal_formee_est_refusee(): void
    {
        $this->getJson(self::BASE . '/ping', $this->auth('tfp_abcdefgh_' . str_repeat('x', 40)))->assertStatus(401);
        $this->getJson(self::BASE . '/ping', $this->auth('nimportequoi'))->assertStatus(401);
    }

    public function test_une_cle_revoquee_est_refusee_en_403(): void
    {
        app(ApiKeyManager::class)->revoke($this->api);

        $this->getJson(self::BASE . '/ping', $this->auth())
            ->assertStatus(403)
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    public function test_la_liste_blanche_d_ip_est_appliquee(): void
    {
        $this->api->forceFill(['allowed_ips' => ['10.0.0.0/8']])->save();
        $this->getJson(self::BASE . '/ping', $this->auth())->assertStatus(403);

        $this->api->forceFill(['allowed_ips' => ['10.0.0.0/8', '127.0.0.1']])->save();
        $this->getJson(self::BASE . '/ping', $this->auth())->assertOk();
    }

    public function test_les_echecs_d_authentification_repetes_sont_limites(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->getJson(self::BASE . '/ping', $this->auth('mauvaise-cle'))->assertStatus(401);
        }

        $response = $this->getJson(self::BASE . '/ping', $this->auth('mauvaise-cle'));

        $response->assertStatus(429)->assertJsonPath('error.code', 'RATE_LIMITED');
        $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
    }

    // --- Supervision et referentiels -------------------------------------

    public function test_ping_confirme_la_cle_et_met_a_jour_la_derniere_utilisation(): void
    {
        $response = $this->getJson(self::BASE . '/ping', $this->auth() + ['X-Request-Id' => 'portail-42']);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.api_version', '1.0')
            ->assertJsonPath('data.client', 'portail-clients-dc-knowing');
        $this->assertSame('portail-42', $response->headers->get('X-Client-Request-Id'));
        $this->assertNotNull($this->api->fresh()->last_used_at);
    }

    public function test_referentiels_renvoie_les_services_actifs_et_les_limites(): void
    {
        $actif = $this->service('compta', $this->department('Comptabilite'));
        $inactif = $this->service('archive', null);
        $inactif->forceFill(['is_active' => false])->save();

        $response = $this->getJson(self::BASE . '/referentiels', $this->auth())->assertOk();

        $codes = collect($response->json('data.services'))->pluck('code');
        $this->assertTrue($codes->contains($actif->code));
        $this->assertFalse($codes->contains($inactif->code));
        $this->assertNotEmpty($response->json('data.request_types'));
        $response->assertJsonPath('data.limits.max_attachments', 5)
            ->assertJsonPath('data.limits.max_file_size_bytes', 4194304)
            ->assertJsonPath('data.limits.max_total_size_bytes', 10485760);
    }

    // --- Creation d'une demande ------------------------------------------

    public function test_une_demande_valide_cree_un_ticket_en_201(): void
    {
        $payload = $this->payload(['description' => "Bonjour <b>équipe</b>,\nmerci."]);

        $response = $this->postJson(self::BASE . '/tickets', $payload, $this->auth());

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('duplicate', false)
            ->assertJsonPath('data.external_id', $payload['external_id'])
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.attachments_received', 0);
        $this->assertMatchesRegularExpression('/^TCK-\d{4}-\d{4,}$/', $response->json('data.reference'));
        $this->assertStringEndsWith(self::BASE . '/tickets/' . $payload['external_id'], $response->headers->get('Location'));

        $ticket = Ticket::withoutGlobalScopes()->where('reference', $response->json('data.reference'))->firstOrFail();
        $this->assertSame($this->api->id, $ticket->api_client_id);

        // Le filtre XSS global ne s'applique pas : le texte est conserve puis echappe a l'enregistrement.
        $this->assertStringContainsString('&lt;b&gt;équipe&lt;/b&gt;', $ticket->reply()->first()->message);
        Event::assertDispatched(TicketReceived::class);
    }

    public function test_l_application_concernee_est_enregistree_et_renvoyee(): void
    {
        $response = $this->postJson(self::BASE . '/tickets', $this->payload(['application' => '  TaxFlow ']), $this->auth());

        $response->assertStatus(201)->assertJsonPath('data.application', 'TaxFlow');
        $this->assertSame('TaxFlow', Ticket::withoutGlobalScopes()->where('reference', $response->json('data.reference'))->value('application'));

        $this->postJson(self::BASE . '/tickets', $this->payload(['application' => str_repeat('x', 151)]), $this->auth())
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['application']]]);
    }

    public function test_le_renvoi_d_une_meme_demande_est_idempotent(): void
    {
        $payload = $this->payload();

        $premier = $this->postJson(self::BASE . '/tickets', $payload, $this->auth())->assertStatus(201);
        $second = $this->postJson(self::BASE . '/tickets', $payload, $this->auth());

        $second->assertOk()
            ->assertJsonPath('duplicate', true)
            ->assertJsonPath('data.reference', $premier->json('data.reference'));
        $this->assertSame(1, Ticket::withoutGlobalScopes()->where('external_reference', $payload['external_id'])->count());
    }

    public function test_un_meme_external_id_pour_une_autre_demande_est_un_conflit(): void
    {
        $payload = $this->payload();
        $this->postJson(self::BASE . '/tickets', $payload, $this->auth())->assertStatus(201);

        $this->postJson(self::BASE . '/tickets', array_merge($payload, ['subject' => 'Autre sujet']), $this->auth())
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'IDEMPOTENCY_CONFLICT');
    }

    public function test_les_champs_inconnus_et_invalides_sont_refuses_en_422(): void
    {
        $response = $this->postJson(self::BASE . '/tickets', $this->payload([
            'priorite' => 'urgent',
            'client' => ['email' => 'pas-un-email'],
            'submitted_at' => '29/12/2026',
        ]), $this->auth());

        $response->assertStatus(422)->assertJsonPath('error.code', 'VALIDATION_ERROR');
        $details = $response->json('error.details');
        $this->assertArrayHasKey('priorite', $details);
        $this->assertArrayHasKey('client.email', $details);
        $this->assertArrayHasKey('submitted_at', $details);
        $this->assertSame(0, Ticket::withoutGlobalScopes()->where('api_client_id', $this->api->id)->count());
    }

    public function test_un_corps_non_json_est_refuse_en_415(): void
    {
        $this->call('POST', self::BASE . '/tickets', [], [], [], $this->server(['CONTENT_TYPE' => 'text/plain']), 'bonjour')
            ->assertStatus(415)
            ->assertJsonPath('error.code', 'UNSUPPORTED_MEDIA_TYPE');
    }

    public function test_un_json_invalide_est_refuse_en_422(): void
    {
        $this->call('POST', self::BASE . '/tickets', [], [], [], $this->server(['CONTENT_TYPE' => 'application/json']), '{"external_id": ')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    public function test_une_piece_jointe_valide_est_enregistree(): void
    {
        $payload = $this->payload(['attachments' => [[
            'filename' => 'devis.pdf',
            'mime_type' => 'application/pdf',
            'content_base64' => base64_encode("%PDF-1.4\n1 0 obj << >> endobj\n%%EOF"),
        ]]]);

        $response = $this->postJson(self::BASE . '/tickets', $payload, $this->auth());

        $response->assertStatus(201)->assertJsonPath('data.attachments_received', 1);
        $ticket = Ticket::withoutGlobalScopes()->where('reference', $response->json('data.reference'))->firstOrFail();
        $this->assertSame(1, TicketFile::whereIn('ticket_reply_id', $ticket->reply()->pluck('id'))->count());
    }

    public function test_une_piece_jointe_dont_le_contenu_ne_correspond_pas_au_type_est_refusee(): void
    {
        $payload = $this->payload(['attachments' => [[
            'filename' => 'photo.png',
            'mime_type' => 'image/png',
            'content_base64' => base64_encode("%PDF-1.4\n%%EOF"),
        ]]]);

        $this->postJson(self::BASE . '/tickets', $payload, $this->auth())
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    public function test_une_piece_jointe_trop_volumineuse_est_refusee_en_413(): void
    {
        $payload = $this->payload(['attachments' => [[
            'filename' => 'gros.pdf',
            'mime_type' => 'application/pdf',
            'content_base64' => base64_encode('%PDF-' . str_repeat('a', 4 * 1024 * 1024)),
        ]]]);

        $this->postJson(self::BASE . '/tickets', $payload, $this->auth())
            ->assertStatus(413)
            ->assertJsonPath('error.code', 'PAYLOAD_TOO_LARGE');
    }

    // --- Consultation -----------------------------------------------------

    public function test_la_consultation_renvoie_le_statut_de_la_demande(): void
    {
        $payload = $this->payload();
        $reference = $this->postJson(self::BASE . '/tickets', $payload, $this->auth())->json('data.reference');

        $this->getJson(self::BASE . '/tickets/' . $payload['external_id'], $this->auth())
            ->assertOk()
            ->assertJsonPath('data.reference', $reference)
            ->assertJsonPath('data.status_label', 'Ouvert');
    }

    public function test_une_demande_inconnue_ou_d_une_autre_cle_est_introuvable(): void
    {
        $payload = $this->payload();
        $this->postJson(self::BASE . '/tickets', $payload, $this->auth())->assertStatus(201);
        [, $autreCle] = app(ApiKeyManager::class)->create('Autre application', [], $this->company->id);

        $this->getJson(self::BASE . '/tickets/INCONNU-1', $this->auth())
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'NOT_FOUND');
        $this->getJson(self::BASE . '/tickets/' . $payload['external_id'], $this->auth($autreCle))->assertStatus(404);
    }

    public function test_une_route_inconnue_repond_avec_l_enveloppe_d_erreur(): void
    {
        $this->getJson(self::BASE . '/inconnue', $this->auth())
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    // --- Journal ----------------------------------------------------------

    public function test_chaque_appel_est_journalise_sans_le_corps_ni_la_cle(): void
    {
        $payload = $this->payload();
        $response = $this->postJson(self::BASE . '/tickets', $payload, $this->auth())->assertStatus(201);
        $this->getJson(self::BASE . '/ping', $this->auth('mauvaise-cle'))->assertStatus(401);

        $log = PortalApiLog::where('request_id', $response->headers->get('X-Request-Id'))->firstOrFail();
        $this->assertSame($this->api->id, $log->api_client_id);
        $this->assertSame('POST', $log->method);
        $this->assertSame('/api/v1/portal/tickets', $log->path);
        $this->assertSame($payload['external_id'], $log->external_id);
        $this->assertSame(201, (int) $log->http_status);
        $this->assertNotNull($log->ticket_id);

        $echec = PortalApiLog::where('path', '/api/v1/portal/ping')->latest('id')->firstOrFail();
        $this->assertSame(401, (int) $echec->http_status);
        $this->assertSame('UNAUTHENTICATED', $echec->error_code);
        $this->assertNull($echec->api_client_id);
    }

    // --- Commandes de gestion des cles -------------------------------------

    public function test_les_commandes_creent_et_revoquent_une_cle(): void
    {
        $this->artisan('tickets:api-key-create', ['name' => 'Portail recette', '--ip' => ['192.168.1.0/24'], '--company' => $this->company->id])
            ->expectsOutputToContain('Cle creee')
            ->assertSuccessful();

        $client = ApiClient::where('name', 'Portail recette')->firstOrFail();
        $this->assertSame(['192.168.1.0/24'], $client->allowed_ips);

        $this->artisan('tickets:api-key-create', ['name' => 'X', '--ip' => ['999.1.1.1']])->assertFailed();

        $this->artisan('tickets:api-key-revoke', ['prefix' => $client->key_prefix])->assertSuccessful();
        $this->assertTrue($client->fresh()->isRevoked());
    }

    // --- Outils -----------------------------------------------------------

    private function auth(?string $key = null): array
    {
        return ['Authorization' => 'Bearer ' . ($key ?? $this->key)];
    }

    private function server(array $extra): array
    {
        return array_merge(['HTTP_AUTHORIZATION' => 'Bearer ' . $this->key, 'HTTP_ACCEPT' => 'application/json'], $extra);
    }

    private function payload(array $overrides = []): array
    {
        return $this->portalPayload($overrides);
    }

}
