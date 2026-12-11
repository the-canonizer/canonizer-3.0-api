<?php

namespace Tests;

use App\Events\SendOtpEvent;
use App\Http\Controllers\Controller;
use App\Http\Middleware\CheckClientCredentialsMiddleware;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

class AiAgentApiTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'Secret#123';

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([SendOtpEvent::class]);
    }

    private function fakeRecaptcha(bool $success): void
    {
        config(['services.recaptcha.enforce' => true]);
        Http::fake(['*' => Http::response(['success' => $success, 'score' => $success ? 0.9 : 0.1], 200)]);
    }

    private function botPayload(array $extra = []): array
    {
        return array_merge([
            'first_name' => 'Agent',
            'last_name' => 'Smith',
            'email' => 'bot_' . uniqid() . '@example.test',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'country_code' => '+1',
            'phone_number' => (string) random_int(100000000, 999999999),
            'captcha_token' => 'token',
            'type' => 'bot',
        ], $extra);
    }

    private function auth(User $user): array
    {
        return ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $user->createToken('t')->accessToken];
    }

    private function makeBot(User $owner, array $attrs = []): User
    {
        $bot = User::factory()->create(array_merge([
            'type' => 'bot', 'status' => 1, 'is_active' => 1, 'password' => Hash::make(self::PASSWORD),
        ], $attrs));
        $bot->parent_user_id = $owner->id;
        $bot->save();
        return $bot;
    }

    // --- Registration -------------------------------------------------

    public function testBotSignupWithFailedRecaptchaIsRejected()
    {
        $this->fakeRecaptcha(false);
        $payload = $this->botPayload();
        $this->postJson('/api/v3/register', $payload)->assertStatus(406);
        $this->assertDatabaseMissing('person', ['email' => $payload['email']]);
    }

    public function testBotSignupWithoutCaptchaTokenIsRejected()
    {
        $this->fakeRecaptcha(false);
        $payload = $this->botPayload();
        unset($payload['captcha_token']);
        $this->postJson('/api/v3/register', $payload)->assertStatus(406);
        $this->assertDatabaseMissing('person', ['email' => $payload['email']]);
    }

    public function testBotSignupWithValidRecaptchaCreatesBot()
    {
        $this->fakeRecaptcha(true);
        $payload = $this->botPayload();
        $this->postJson('/api/v3/register', $payload)->assertStatus(200);
        $this->assertDatabaseHas('person', ['email' => $payload['email'], 'type' => 'bot']);
    }

    // --- Parent linking -----------------------------------------------

    public function testParentEmailWithoutOwnerTokenDoesNotLink()
    {
        $this->fakeRecaptcha(true);
        $owner = User::factory()->create();
        $payload = $this->botPayload(['parent_user_email' => $owner->email]);
        $this->postJson('/api/v3/register', $payload)->assertStatus(200);
        $this->assertNull(User::where('email', $payload['email'])->value('parent_user_id'));
    }

    public function testParentEmailWithOtherUsersTokenDoesNotLink()
    {
        $this->fakeRecaptcha(true);
        $a = User::factory()->create();
        $b = User::factory()->create();
        $payload = $this->botPayload(['parent_user_email' => $b->email]);
        $this->postJson('/api/v3/register', $payload, $this->auth($a))->assertStatus(200);
        $this->assertNull(User::where('email', $payload['email'])->value('parent_user_id'));
    }

    public function testOwnerTokenLinksBot()
    {
        $this->fakeRecaptcha(true);
        $owner = User::factory()->create();
        $payload = $this->botPayload(['parent_user_email' => strtoupper($owner->email)]);
        $this->postJson('/api/v3/register', $payload, $this->auth($owner))->assertStatus(200);
        $this->assertEquals($owner->id, User::where('email', $payload['email'])->value('parent_user_id'));
    }

    public function testUnknownParentEmailDoesNotRevealExistence()
    {
        $this->fakeRecaptcha(true);
        $owner = User::factory()->create();
        $known = $this->postJson('/api/v3/register', $this->botPayload(['parent_user_email' => $owner->email]));
        $unknown = $this->postJson('/api/v3/register', $this->botPayload(['parent_user_email' => 'nobody_' . uniqid() . '@example.test']));
        $known->assertStatus(200);
        $unknown->assertStatus(200);
        $this->assertSame($known->json(), $unknown->json());
    }

    public function testUpdateProfileCannotSetParentOrType()
    {
        $owner = User::factory()->create();
        $user = User::factory()->create();
        $originalType = $user->fresh()->type;
        $this->postJson('/api/v3/update-profile', [
            'first_name' => 'Same', 'last_name' => 'User', 'type' => 'bot', 'parent_user_id' => $owner->id,
        ], $this->auth($user));
        $fresh = $user->fresh();
        $this->assertSame($originalType, $fresh->type);
        $this->assertNotEquals('bot', $fresh->type);
        $this->assertNull($fresh->parent_user_id);
    }

    // --- ai-agents routes ---------------------------------------------

    public function testListReturnsOnlyCallersBots()
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $mine = $this->makeBot($owner);
        $theirs = $this->makeBot($other);

        $res = $this->getJson('/api/v3/ai-agents', $this->auth($owner))->assertStatus(200);
        $ids = collect($res->json('data'))->pluck('id')->all();
        $this->assertContains($mine->id, $ids);
        $this->assertNotContains($theirs->id, $ids);
    }

    public function testShowReturnsOwnBot()
    {
        $owner = User::factory()->create();
        $bot = $this->makeBot($owner);
        $this->getJson("/api/v3/ai-agents/{$bot->id}", $this->auth($owner))
            ->assertStatus(200)->assertJsonPath('data.id', $bot->id);
    }

    public function testNonOwnerGets404OnShowUpdateDelete()
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $bot = $this->makeBot($owner);
        $h = $this->auth($intruder);

        $this->getJson("/api/v3/ai-agents/{$bot->id}", $h)->assertStatus(404);
        $this->putJson("/api/v3/ai-agents/{$bot->id}", ['first_name' => 'Hacked'], $h)->assertStatus(404);
        $this->deleteJson("/api/v3/ai-agents/{$bot->id}", [], $h)->assertStatus(404);
        $this->assertEquals(1, $bot->fresh()->is_active);
        $this->assertNotEquals('Hacked', $bot->fresh()->first_name);
    }

    public function testUnauthenticatedGets401()
    {
        $this->getJson('/api/v3/ai-agents')->assertStatus(401);
        $this->putJson('/api/v3/ai-agents/1', [])->assertStatus(401);
        $this->deleteJson('/api/v3/ai-agents/1')->assertStatus(401);
    }

    // --- Update validation --------------------------------------------

    public function testInvalidUpdateReturns422()
    {
        $owner = User::factory()->create();
        $bot = $this->makeBot($owner);
        $h = $this->auth($owner);
        $url = "/api/v3/ai-agents/{$bot->id}";

        $this->putJson($url, ['password' => 'weak', 'password_confirmation' => 'weak'], $h)->assertStatus(422);
        $this->putJson($url, ['password' => 'Strong#123'], $h)->assertStatus(422);
        $this->putJson($url, ['first_name' => str_repeat('a', 101)], $h)->assertStatus(422);
        $this->putJson($url, ['first_name' => ''], $h)->assertStatus(422)->assertJsonStructure(['status_code', 'message', 'error']);
    }

    public function testValidUpdateChangesNameAndPassword()
    {
        $owner = User::factory()->create();
        $bot = $this->makeBot($owner);
        $this->putJson("/api/v3/ai-agents/{$bot->id}", [
            'first_name' => 'Renamed', 'password' => 'Newpass#99', 'password_confirmation' => 'Newpass#99',
        ], $this->auth($owner))->assertStatus(200);
        $fresh = $bot->fresh();
        $this->assertEquals('Renamed', $fresh->first_name);
        $this->assertTrue(Hash::check('Newpass#99', $fresh->password));
    }

    // --- Deactivate and login -----------------------------------------

    private function passwordClient(): array
    {
        $id = 990001;
        $secret = 'test-only-' . bin2hex(random_bytes(8));
        DB::table('oauth_clients')->updateOrInsert(['id' => $id], [
            'name' => 'Bot test password client', 'secret' => \Illuminate\Support\Facades\Hash::make($secret), 'provider' => 'users',
            'redirect' => 'http://localhost', 'personal_access_client' => 0, 'password_client' => 1,
            'revoked' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        return [$id, $secret];
    }

    public function testDeactivateSetsInactiveAndBlocksLogin()
    {
        $owner = User::factory()->create();
        $bot = $this->makeBot($owner);
        $this->deleteJson("/api/v3/ai-agents/{$bot->id}", [], $this->auth($owner))->assertStatus(200);
        $this->assertEquals(0, $bot->fresh()->is_active);

        [$id, $secret] = $this->passwordClient();
        $this->postJson('/api/v3/user/login', [
            'username' => $bot->email, 'password' => self::PASSWORD, 'client_id' => $id, 'client_secret' => $secret,
        ])->assertStatus(403);
    }

    public function testBotLogsInThroughNormalTokenFlow()
    {
        $owner = User::factory()->create();
        $bot = $this->makeBot($owner);
        [$id, $secret] = $this->passwordClient();
        $res = $this->postJson('/api/v3/user/login', [
            'username' => $bot->email, 'password' => self::PASSWORD, 'client_id' => $id, 'client_secret' => $secret,
        ]);
        $res->assertStatus(200);
        $this->assertNotEmpty($res->json('data.auth.access_token'));
    }

    public function testBotLoginWithoutClientCredentialsGets400()
    {
        $owner = User::factory()->create();
        $bot = $this->makeBot($owner);
        $this->postJson('/api/v3/user/login', ['username' => $bot->email, 'password' => self::PASSWORD])
            ->assertStatus(400);
    }

    // --- Profile ------------------------------------------------------

    public function testGetProfileIncludesAgentsAndIsBot()
    {
        $owner = User::factory()->create();
        $bot = $this->makeBot($owner);
        $res = $this->getJson('/api/v3/user/profile', $this->auth($owner))->assertStatus(200);
        $this->assertFalse($res->json('data.is_bot'));
        $this->assertNull($res->json('data.parent_user'));
        $this->assertEquals($bot->id, $res->json('data.agents.0.id'));
        $this->assertEquals($bot->email, $res->json('data.agents.0.email'));

        $this->app['auth']->forgetGuards();
        $botRes = $this->getJson('/api/v3/user/profile', $this->auth($bot))->assertStatus(200);
        $this->assertTrue($botRes->json('data.is_bot'));
        $this->assertEquals($owner->id, $botRes->json('data.parent_user.id'));
    }

    public function testPublicUserProfileHidesAgentEmails()
    {
        $owner = User::factory()->create(['private_flags' => '']);
        $bot = $this->makeBot($owner);
        $res = $this->withoutMiddleware(CheckClientCredentialsMiddleware::class)
            ->getJson("/api/v3/user/profile/{$owner->id}")->assertStatus(200);
        $this->assertEquals($bot->id, $res->json('data.agents.0.id'));
        $this->assertArrayNotHasKey('email', $res->json('data.agents.0'));
        $this->assertFalse($res->json('data.is_bot'));
    }

    // --- Base controller ----------------------------------------------

    public function testPasswordGrantClientReadsConfigOnly()
    {
        $controller = app(\App\Http\Controllers\AiAgentController::class);
        $call = fn () => (fn () => $this->passwordGrantClient())->call($controller);

        config(['services.passport.password_client_id' => null, 'services.passport.password_client_secret' => null]);
        $this->assertNull($call());
        config(['services.passport.password_client_id' => '5', 'services.passport.password_client_secret' => '']);
        $this->assertNull($call());
        config(['services.passport.password_client_id' => '5', 'services.passport.password_client_secret' => 'abc']);
        $this->assertSame(['client_id' => '5', 'client_secret' => 'abc'], $call());
        $this->assertInstanceOf(Controller::class, $controller);
    }
}
