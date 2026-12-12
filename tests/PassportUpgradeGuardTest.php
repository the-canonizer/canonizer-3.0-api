<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;

/**
 * Build 2 M5 guards: Laravel 13 + Passport 13.
 */
class PassportUpgradeGuardTest extends TestCase
{
    use DatabaseTransactions;

    public function test_framework_is_laravel_13()
    {
        $this->assertStringStartsWith('13.', app()->version());
    }

    public function test_user_implements_oauthenticatable()
    {
        $this->assertTrue(interface_exists(\Laravel\Passport\Contracts\OAuthenticatable::class));
        $this->assertInstanceOf(\Laravel\Passport\Contracts\OAuthenticatable::class, new User());
    }

    public function test_password_grant_login_with_hashed_client_secret()
    {
        $secret = Str::random(40);
        $clientId = trans('testSample.user_ids.normal_user.user_3.client_id');
        DB::table('oauth_clients')->updateOrInsert(['id' => $clientId], [
            'name' => 'Hashed Password Client', 'secret' => Hash::make($secret),
            'provider' => 'users', 'redirect' => 'http://localhost',
            'personal_access_client' => 0, 'password_client' => 1, 'revoked' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        // Build 2 M6: seed user_3 instead of relying on a leftover row (rolled back by DatabaseTransactions).
        $email = trans('testSample.user_ids.normal_user.user_3.email');
        User::where('email', $email)->exists() || User::factory()->create([
            'email' => $email, 'password' => Hash::make(trans('testSample.user_ids.normal_user.user_3.password')), 'status' => 1,
        ]);

        $response = $this->post('/api/v3/user/login?from_test_case=1', [
            'client_id' => $clientId,
            'client_secret' => $secret,
            'username' => trans('testSample.user_ids.normal_user.user_3.email'),
            'password' => trans('testSample.user_ids.normal_user.user_3.password'),
        ], ['Accept' => 'application/json']);

        $response->assertStatus(200);
        $this->assertNotEmpty($response->json('data.auth.access_token'));
    }

    /** Passport issue #1912: integer client ids can collide with user ids. */
    public function test_client_credentials_token_not_resolved_as_user_with_same_id()
    {
        $secret = Str::random(40);
        $client = new Client();
        $client->forceFill([
            'name' => 'CC guard client', 'secret' => $secret, 'provider' => null,
            'redirect' => 'http://localhost', 'personal_access_client' => 0,
            'password_client' => 0, 'revoked' => 0,
        ])->save();
        if (! User::find($client->id)) {
            User::factory()->create(['id' => $client->id]);
        }

        $tokenResponse = $this->post('/oauth/token', [
            'grant_type' => 'client_credentials',
            'client_id' => (string) $client->id,
            'client_secret' => $secret,
        ]);
        $tokenResponse->assertStatus(200);

        $this->getJson('/api/v3/user/profile', [
            'Authorization' => 'Bearer ' . $tokenResponse->json('access_token'),
        ])->assertStatus(401);

        $client->forceFill(['revoked' => true])->save();
    }

    /** The additive oauth_clients migration must not break Passport's own client creation. */
    public function test_oauth_clients_has_passport_13_columns_and_clients_can_be_created()
    {
        foreach (['owner_type', 'owner_id', 'redirect_uris', 'grant_types', 'redirect', 'password_client', 'personal_access_client'] as $column) {
            $this->assertTrue(Schema::hasColumn('oauth_clients', $column), $column);
        }
        $repo = app(ClientRepository::class);
        $password = $repo->createPasswordGrantClient('M5 password client', 'users');
        $this->assertTrue($password->fresh()->hasGrantType('password'));
        $pac = $repo->createPersonalAccessGrantClient('M5 personal access client', 'users');
        $this->assertTrue($pac->fresh()->hasGrantType('personal_access'));

        $pac->forceFill(['revoked' => true])->save();
        $password->forceFill(['revoked' => true])->save();
    }

    /** Passport 13 finds the personal access client by grant type, not via oauth_personal_access_clients. */
    public function test_personal_access_client_resolves_without_pivot_table()
    {
        $client = app(ClientRepository::class)->personalAccessClient('users');
        $this->assertInstanceOf(Client::class, $client);
        $this->assertTrue($client->hasGrantType('personal_access'));
    }

    /** The additive migration keeps the legacy table. */
    public function test_legacy_personal_access_clients_table_kept()
    {
        $this->assertTrue(Schema::hasTable('oauth_personal_access_clients'));
    }
}
