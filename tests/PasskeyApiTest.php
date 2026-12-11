<?php

namespace Tests;

use App\Models\User;
use App\Models\UserPasskey;
use App\Services\PasskeyService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use lbuchs\WebAuthn\WebAuthn;
use Mockery;

class PasskeyApiTest extends TestCase
{
    use DatabaseTransactions;

    const ORIGIN = 'https://app.example.test';
    const PASSWORD = 'Passw0rd!Test';
    const MASTER = 'master-test-only';

    private $wa;

    protected function setUp(): void
    {
        parent::setUp();
        config(['webauthn.rp_id' => 'app.example.test', 'webauthn.rp_name' => 'Canonizer', 'webauthn.origin' => self::ORIGIN]);
        putenv('PASSPORT_MASTER_PASSWORD=' . self::MASTER);
        $_ENV['PASSPORT_MASTER_PASSWORD'] = $_SERVER['PASSPORT_MASTER_PASSWORD'] = self::MASTER;
        [$id, $secret] = $this->passwordClient();
        config(['services.passport.password_client_id' => $id, 'services.passport.password_client_secret' => $secret]);

        $this->wa = Mockery::mock(WebAuthn::class);
        $service = Mockery::mock(PasskeyService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('webauthn')->andReturn($this->wa);
        $this->app->instance(PasskeyService::class, $service);
    }

    private function auth(User $user): array
    {
        return ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $user->createToken('t')->accessToken];
    }

    private function passwordClient(): array
    {
        $id = 990002;
        $secret = 'test-only-' . bin2hex(random_bytes(8));
        DB::table('oauth_clients')->updateOrInsert(['id' => $id], [
            'name' => 'Passkey test password client', 'secret' => \Illuminate\Support\Facades\Hash::make($secret), 'provider' => 'users',
            'redirect' => 'http://localhost', 'personal_access_client' => 0, 'password_client' => 1,
            'revoked' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return [$id, $secret];
    }

    private function user(array $attrs = []): User
    {
        return User::factory()->create(array_merge(['status' => 1, 'password' => Hash::make(self::PASSWORD)], $attrs));
    }

    private static function b64u(string $s): string
    {
        return PasskeyService::b64uEncode($s);
    }

    private function clientData(string $type, string $challenge, string $origin = self::ORIGIN): string
    {
        return self::b64u(json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $origin]));
    }

    private function storePasskey(User $user, string $credId = 'cred-1', int $count = 5): UserPasskey
    {
        return UserPasskey::create([
            'user_id' => $user->id, 'credential_id' => self::b64u($credId), 'public_key' => 'PEM',
            'sign_count' => $count, 'transports' => json_encode(['internal']), 'label' => 'Mac',
        ]);
    }

    private function registerOptions(User $user, array $h): array
    {
        return $this->postJson('/api/v3/auth/passkey/register-options', [], $h)->assertStatus(200)->json('data');
    }

    private function registerBody(string $challenge, array $extra = []): array
    {
        return array_replace_recursive(['credential' => ['id' => 'x', 'response' => [
            'clientDataJSON' => $this->clientData('webauthn.create', $challenge),
            'attestationObject' => self::b64u('att'), 'transports' => ['internal'],
        ]], 'label' => 'My key'], $extra);
    }

    private function fakeCreate(string $credId = 'new-cred')
    {
        $this->wa->shouldReceive('processCreate')->andReturn((object) [
            'credentialId' => $credId, 'credentialPublicKey' => 'PEM', 'signatureCounter' => 0, 'AAGUID' => "\x01\x02",
        ]);
    }

    private function loginOptions(): array
    {
        return $this->postJson('/api/v3/auth/passkey/login-options', [])->assertStatus(200)->json('data');
    }

    private function loginBody(array $opts, UserPasskey $pk, string $origin = self::ORIGIN): array
    {
        return ['challenge_id' => $opts['challenge_id'], 'credential' => ['id' => $pk->credential_id, 'response' => [
            'clientDataJSON' => $this->clientData('webauthn.get', $opts['options']['challenge'], $origin),
            'authenticatorData' => self::b64u('ad'), 'signature' => self::b64u('sig'),
            'userHandle' => self::b64u((string) $pk->user_id),
        ]]];
    }

    private function fakeGet(int $counter)
    {
        $this->wa->shouldReceive('processGet')->andReturn(true);
        $this->wa->shouldReceive('getSignatureCounter')->andReturn($counter);
    }

    public function testProtectedEndpointsRequireAuth()
    {
        $h = ['Accept' => 'application/json'];
        $this->postJson('/api/v3/auth/passkey/register-options', [], $h)->assertStatus(401);
        $this->postJson('/api/v3/auth/passkey/register-verify', [], $h)->assertStatus(401);
        $this->getJson('/api/v3/auth/passkeys', $h)->assertStatus(401);
        $this->deleteJson('/api/v3/auth/passkeys/1', [], $h)->assertStatus(401);
    }

    public function testRegisterOptionsReturnsCreationOptions()
    {
        $user = $this->user();
        $pk = $this->storePasskey($user);
        $d = $this->registerOptions($user, $this->auth($user));
        $this->assertSame('app.example.test', $d['rp']['id']);
        $this->assertNotEmpty($d['challenge']);
        $this->assertSame('required', $d['authenticatorSelection']['userVerification']);
        $this->assertSame([$pk->credential_id], array_column($d['excludeCredentials'], 'id'));
    }

    public function testRegisterVerifySuccessStoresPasskey()
    {
        $user = $this->user();
        $h = $this->auth($user);
        $this->fakeCreate('new-cred');
        $o = $this->registerOptions($user, $h);
        $res = $this->postJson('/api/v3/auth/passkey/register-verify', $this->registerBody($o['challenge']), $h)->assertStatus(200);
        $this->assertSame(['id', 'label', 'created_at', 'last_used_at'], array_keys($res->json('data')));
        $this->assertDatabaseHas('user_passkeys', [
            'user_id' => $user->id, 'credential_id_hash' => hash('sha256', self::b64u('new-cred')), 'aaguid' => '0102',
        ]);
    }

    public function testRegisterVerifyFailsWhenWebAuthnRejects()
    {
        $user = $this->user();
        $h = $this->auth($user);
        $this->wa->shouldReceive('processCreate')->andThrow(new \Exception('bad'));
        $o = $this->registerOptions($user, $h);
        $this->postJson('/api/v3/auth/passkey/register-verify', $this->registerBody($o['challenge']), $h)
            ->assertStatus(400)->assertJsonPath('message', trans('message.passkey.verification_failed'));
        $this->assertSame(0, UserPasskey::where('user_id', $user->id)->count());
    }

    public function testRegisterVerifyWithoutChallengeFails()
    {
        $user = $this->user();
        $this->postJson('/api/v3/auth/passkey/register-verify', $this->registerBody('nochallenge'), $this->auth($user))
            ->assertStatus(400)->assertJsonPath('message', trans('message.passkey.challenge_invalid'));
    }

    public function testRegisterVerifyValidatesBody()
    {
        $user = $this->user();
        $h = $this->auth($user);
        $body = $this->registerBody('c');
        unset($body['credential']['response']['attestationObject']);
        $this->postJson('/api/v3/auth/passkey/register-verify', $body, $h)->assertStatus(400);
        $this->postJson('/api/v3/auth/passkey/register-verify', $this->registerBody('c', ['credential' => ['response' => ['transports' => ['carrier-pigeon']]]]), $h)
            ->assertStatus(400);
    }

    public function testRegisteringSameCredentialTwiceReturns409()
    {
        $user = $this->user();
        $h = $this->auth($user);
        $this->storePasskey($user, 'dup');
        $this->fakeCreate('dup');
        $o = $this->registerOptions($user, $h);
        $this->postJson('/api/v3/auth/passkey/register-verify', $this->registerBody($o['challenge']), $h)->assertStatus(409);
    }

    public function testLoginOptionsHasEmptyAllowCredentials()
    {
        $user = $this->user();
        $this->storePasskey($user);
        $d = $this->postJson('/api/v3/auth/passkey/login-options', ['email' => $user->email])->assertStatus(200)->json('data');
        $this->assertNotEmpty($d['challenge_id']);
        $this->assertSame([], $d['options']['allowCredentials']);
    }

    public function testLoginVerifySuccessMatchesPasswordLoginShape()
    {
        $user = $this->user();
        $pk = $this->storePasskey($user);
        $this->fakeGet(6);
        $res = $this->postJson('/api/v3/auth/passkey/login-verify', $this->loginBody($this->loginOptions(), $pk))->assertStatus(200);
        $auth = $res->json('data.auth');
        foreach (['token_type', 'expires_in', 'access_token', 'refresh_token'] as $k) {
            $this->assertArrayHasKey($k, $auth);
        }
        $pw = $this->postJson('/api/v3/user/login', [
            'username' => $user->email, 'password' => self::PASSWORD,
            'client_id' => config('services.passport.password_client_id'), 'client_secret' => config('services.passport.password_client_secret'),
        ])->assertStatus(200);
        $this->assertSame(array_keys($pw->json('data.auth')), array_keys($auth));
        $this->assertSame(array_keys($pw->json('data.user')), array_keys($res->json('data.user')));
        $this->assertSame(array_keys($pw->json()), array_keys($res->json()));
        $this->assertNotNull($pk->fresh()->last_used_at);
        $this->assertSame(6, $pk->fresh()->sign_count);
    }

    public function testLoginVerifyFailsOnBadSignature()
    {
        $user = $this->user();
        $pk = $this->storePasskey($user);
        $this->wa->shouldReceive('processGet')->andThrow(new \Exception('bad sig'));
        $this->postJson('/api/v3/auth/passkey/login-verify', $this->loginBody($this->loginOptions(), $pk))->assertStatus(400);
        $this->assertSame(5, $pk->fresh()->sign_count);
    }

    public function testLoginRejectsReusedChallenge()
    {
        $user = $this->user();
        $pk = $this->storePasskey($user);
        $this->wa->shouldReceive('processGet')->andReturn(true);
        $this->wa->shouldReceive('getSignatureCounter')->andReturn(6, 7);
        $body = $this->loginBody($this->loginOptions(), $pk);
        $this->postJson('/api/v3/auth/passkey/login-verify', $body)->assertStatus(200);
        $this->postJson('/api/v3/auth/passkey/login-verify', $body)
            ->assertStatus(400)->assertJsonPath('message', trans('message.passkey.challenge_invalid'));
    }

    public function testLoginRejectsWrongOrigin()
    {
        $user = $this->user();
        $pk = $this->storePasskey($user);
        $this->fakeGet(6);
        $this->postJson('/api/v3/auth/passkey/login-verify', $this->loginBody($this->loginOptions(), $pk, 'https://evil.test'))
            ->assertStatus(400);
        $this->assertNull($pk->fresh()->last_used_at);
    }

    public function testUnknownCredentialGetsGeneric400()
    {
        $user = $this->user();
        $pk = $this->storePasskey($user);
        $body = $this->loginBody($this->loginOptions(), $pk);
        $body['credential']['id'] = self::b64u('nope');
        $this->postJson('/api/v3/auth/passkey/login-verify', $body)
            ->assertStatus(400)->assertJsonPath('message', trans('message.passkey.verification_failed'));
    }

    public function testCounterRegressionIsRejected()
    {
        $user = $this->user();
        $pk = $this->storePasskey($user, 'cred-1', 5);
        $this->fakeGet(5);
        $this->postJson('/api/v3/auth/passkey/login-verify', $this->loginBody($this->loginOptions(), $pk))->assertStatus(400);
    }

    public function testUnverifiedAccountGets402()
    {
        $user = $this->user(['status' => 0]);
        $pk = $this->storePasskey($user);
        $this->fakeGet(6);
        $this->postJson('/api/v3/auth/passkey/login-verify', $this->loginBody($this->loginOptions(), $pk))->assertStatus(402);
        $this->assertNull($pk->fresh()->last_used_at);
    }

    public function testInactiveBotCannotLogInWithPasskey()
    {
        $user = $this->user(['type' => 'bot', 'is_active' => 0]);
        $pk = $this->storePasskey($user);
        $this->fakeGet(6);
        $this->postJson('/api/v3/auth/passkey/login-verify', $this->loginBody($this->loginOptions(), $pk))->assertStatus(403);
        $this->assertNull($pk->fresh()->last_used_at);
    }

    public function testLoginVerifyValidatesBody()
    {
        $this->postJson('/api/v3/auth/passkey/login-verify', ['credential' => []])->assertStatus(400);
    }

    public function testListShowsOnlyOwnPasskeysWithoutPublicKey()
    {
        $a = $this->user();
        $b = $this->user();
        $mine = $this->storePasskey($a, 'a1');
        $this->storePasskey($b, 'b1');
        $res = $this->getJson('/api/v3/auth/passkeys', $this->auth($a))->assertStatus(200);
        $this->assertSame([$mine->id], array_column($res->json('data'), 'id'));
        $this->assertStringNotContainsString('public_key', $res->getContent());
    }

    public function testUserCannotDeleteAnotherUsersPasskey()
    {
        $a = $this->user();
        $b = $this->user();
        $theirs = $this->storePasskey($b, 'b1');
        $this->deleteJson('/api/v3/auth/passkeys/' . $theirs->id, [], $this->auth($a))->assertStatus(404);
        $this->assertNotNull($theirs->fresh());
        $mine = $this->storePasskey($a, 'a1');
        $this->deleteJson('/api/v3/auth/passkeys/' . $mine->id, [], $this->auth($a))->assertStatus(200);
        $this->assertNull($mine->fresh());
    }

    public function testLoginRoutesAreThrottled()
    {
        foreach (['login-options', 'login-verify'] as $r) {
            $route = app('router')->getRoutes()->match(\Illuminate\Http\Request::create('/api/v3/auth/passkey/' . $r, 'POST'));
            $this->assertContains('throttle:30,1', $route->gatherMiddleware());
        }
        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/v3/auth/passkey/login-options', [])->assertStatus(200);
        }
        $this->postJson('/api/v3/auth/passkey/login-options', [])->assertStatus(429);
    }

    public function testWebauthnEnvKeysAreReadOnlyInConfig()
    {
        $hits = trim((string) shell_exec('grep -rln "WEBAUTHN_" ' . escapeshellarg(base_path('app')) . ' ' . escapeshellarg(base_path('routes'))));
        $this->assertSame('', $hits);
        $this->assertStringContainsString("env('WEBAUTHN_RP_ID')", file_get_contents(config_path('webauthn.php')));
    }
}
