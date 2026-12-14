<?php

namespace Tests;

use Tests\Concerns\CleansMongoTestData;
use App\Facades\Repositories\TreeRepositoryFacade;
use App\Facades\Services\TreeServiceFacade;
use App\Facades\Util;
use App\Http\Controllers\TopicController;
use App\Models\Nickname;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;

/** Build 2, milestone 1 (audit S3): deleteTopic/restoreTopic update the Mongo tree in-process. */
class AdminTopicTreeInProcessTest extends TestCase
{
    use CleansMongoTestData;
    use DatabaseTransactions;

    private int $topicNum;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        putenv('CS_APP_URL=http://cs.invalid');
        putenv('API_TOKEN=test-token');
        // Raw curl (Util::execute) is not caught by Http::fake, so forbid it explicitly.
        Util::shouldReceive('execute')->never();

        $this->owner = User::factory()->create(['status' => 1]);
        $nick = Nickname::factory()->create(['user_id' => $this->owner->id]);
        $this->topicNum = random_int(900000000, 999999999);
        Topic::factory()->create([
            'topic_num' => $this->topicNum, 'submitter_nick_id' => $nick->id,
            'objector_nick_id' => null, 'is_disabled' => 0, 'grace_period' => 0,
        ]);
    }

    protected function tearDown(): void
    {
        putenv('CS_APP_URL');
        putenv('API_TOKEN');
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['status' => 1, 'type' => 'admin']);
    }

    private function disabled(): int
    {
        return (int) Topic::where('topic_num', $this->topicNum)->value('is_disabled');
    }

    public function test_delete_topic_removes_tree_in_process(): void
    {
        TreeRepositoryFacade::shouldReceive('deleteTreesByTopic')->once()->with($this->topicNum)->andReturn(1);
        Passport::actingAs($this->admin());

        $res = $this->postJson('/api/v3/delete-topic', ['topic_num' => $this->topicNum]);

        $res->assertStatus(200)->assertJsonPath('data.topic_num', $this->topicNum);
        $this->assertSame(1, $this->disabled());
        Http::assertNothingSent();
    }

    public function test_delete_topic_endpoint_removes_real_tree_rows(): void
    {
        try {
            \App\Models\Tree::where('topic_id', $this->topicNum)->delete();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MongoDB unreachable: ' . $e->getMessage());
        }
        \App\Models\Tree::create(['topic_id' => $this->topicNum, 'algorithm_id' => 'blind_popularity', 'as_of_date' => 1]);
        \App\Models\Tree::create(['topic_id' => $this->topicNum, 'algorithm_id' => 'mind_experts', 'as_of_date' => 1]);
        Passport::actingAs($this->admin());

        try {
            $this->postJson('/api/v3/delete-topic', ['topic_num' => $this->topicNum])->assertStatus(200);
            $this->assertSame(0, \App\Models\Tree::where('topic_id', $this->topicNum)->count());
            Http::assertNothingSent();
        } finally {
            \App\Models\Tree::where('topic_id', $this->topicNum)->delete();
        }
    }

    public function test_topic_creator_can_delete(): void
    {
        TreeRepositoryFacade::shouldReceive('deleteTreesByTopic')->once()->with($this->topicNum)->andReturn(1);
        Passport::actingAs($this->owner);

        $this->postJson('/api/v3/delete-topic', ['topic_num' => $this->topicNum])->assertStatus(200);
        Http::assertNothingSent();
    }

    public function test_delete_topic_forbidden_for_non_owner(): void
    {
        TreeRepositoryFacade::shouldReceive('deleteTreesByTopic')->never();
        Passport::actingAs(User::factory()->create(['status' => 1]));

        $this->postJson('/api/v3/delete-topic', ['topic_num' => $this->topicNum])->assertStatus(403);
        $this->assertSame(0, $this->disabled());
    }

    public function test_delete_topic_still_succeeds_when_tree_removal_fails(): void
    {
        TreeRepositoryFacade::shouldReceive('deleteTreesByTopic')->once()->andThrow(new \RuntimeException('mongo down'));
        Passport::actingAs($this->admin());

        $this->postJson('/api/v3/delete-topic', ['topic_num' => $this->topicNum])->assertStatus(200);
        $this->assertSame(1, $this->disabled());
    }

    public function test_restore_topic_rebuilds_tree_in_process(): void
    {
        Topic::where('topic_num', $this->topicNum)->update(['is_disabled' => 1]);
        TreeServiceFacade::shouldReceive('upsertTree')->once()
            ->withArgs(fn ($num, $algo) => (int) $num === $this->topicNum && $algo === 'blind_popularity');
        Passport::actingAs($this->admin());

        $res = $this->postJson('/api/v3/restore-topic', ['topic_num' => $this->topicNum]);

        $res->assertStatus(200)->assertJsonPath('data.topic_num', $this->topicNum);
        $this->assertStringNotContainsString('canonizer-service', (string) $res->json('message'));
        $this->assertSame(0, $this->disabled());
        Http::assertNothingSent();
    }

    public function test_no_cs_app_url_in_delete_or_restore(): void
    {
        foreach (['deleteTopic', 'restoreTopic'] as $method) {
            $ref = new \ReflectionMethod(TopicController::class, $method);
            $lines = file($ref->getFileName());
            $body = implode('', array_slice($lines, $ref->getStartLine() - 1, $ref->getEndLine() - $ref->getStartLine() + 1));
            $this->assertStringNotContainsString('CS_APP_URL', $body, $method);
            $this->assertStringNotContainsString('canonizer-service', $body, $method);
        }
    }
}
