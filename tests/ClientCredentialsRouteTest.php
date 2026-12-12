<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;

use Laravel\Passport\ClientRepository;

/**
 * Guard for the Passport 12 -> 13 upgrade (milestone 15): the 'client'
 * middleware is bypassed in every other test (phpunit.xml), so this file
 * turns the bypass off and drives the real client-credentials flow.
 */
class ClientCredentialsRouteTest extends TestCase
{
    use DatabaseTransactions;

    private $previousBypass;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousBypass = $_SERVER['PASSPORT_BYPASS_CLIENT_CREDENTIALS'] ?? null;
        $_SERVER['PASSPORT_BYPASS_CLIENT_CREDENTIALS'] = 'false';
        $_ENV['PASSPORT_BYPASS_CLIENT_CREDENTIALS'] = 'false';
        putenv('PASSPORT_BYPASS_CLIENT_CREDENTIALS=false');
        // M16: the middleware reads the flag from config (D-003), loaded before this setUp runs.
        config(['services.passport.bypass_client_credentials' => false]);
    }

    protected function tearDown(): void
    {
        $value = $this->previousBypass ?? 'true';
        $_SERVER['PASSPORT_BYPASS_CLIENT_CREDENTIALS'] = $value;
        $_ENV['PASSPORT_BYPASS_CLIENT_CREDENTIALS'] = $value;
        putenv('PASSPORT_BYPASS_CLIENT_CREDENTIALS=' . $value);
        parent::tearDown();
    }

    private function makeClient(): array
    {
        $repo = app(ClientRepository::class);
        $client = method_exists($repo, 'createClientCredentialsGrantClient')
            ? $repo->createClientCredentialsGrantClient('Guard CC Client')
            : $repo->create(null, 'Guard CC Client', '');

        return [$client->getKey(), $client->plainSecret];
    }

    public function test_client_token_then_protected_route_succeeds()
    {
        [$id, $secret] = $this->makeClient();

        $tokenResponse = $this->postJson('/api/v3/client-token', [
            'client_id' => $id,
            'client_secret' => $secret,
        ]);
        $tokenResponse->assertStatus(200);
        $token = $tokenResponse->json('data.access_token');
        $this->assertNotEmpty($token);

        $response = $this->withHeader('Authorization', 'Bearer ' . $token)
            ->getJson('/api/v3/get-all-namespaces');
        $response->assertStatus(200);
        $response->assertJsonStructure(['status_code', 'message', 'error', 'data']);
    }

    public function test_protected_route_rejects_bad_token()
    {
        $response = $this->withHeader('Authorization', 'Bearer not-a-real-token')
            ->getJson('/api/v3/get-all-namespaces');
        $response->assertStatus(403);
        $response->assertJsonPath('error', 'Invalid token or expired token');
    }

    public function test_missing_bearer_header_rejected()
    {
        $response = $this->getJson('/api/v3/get-all-namespaces');
        $response->assertStatus(403);
        $response->assertJsonPath('message', 'Invalid authorization header');
    }
}
