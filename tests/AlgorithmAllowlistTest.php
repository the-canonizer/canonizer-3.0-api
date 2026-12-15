<?php

namespace Tests;

use App\Helpers\SupportAndScoreCount;
use App\Models\Nickname;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CleansMongoTestData;

/**
 * Build 5 M1: the request `algorithm` value is allowlisted against
 * AlgorithmService::getAlgorithmKeyList('timeline') before SupportAndScoreCount
 * dispatches Algorithm::{$algorithm}(...).
 */
class AlgorithmAllowlistTest extends TestCase
{
    use CleansMongoTestData;
    use DatabaseTransactions;

    private User $user;
    private Nickname $nick;
    private int $topic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['status' => 1]);
        $this->nick = Nickname::factory()->create(['user_id' => $this->user->id]);
        $this->topic = random_int(950000000, 989999999);
        $now = time();
        DB::table('topic')->insert([
            'topic_num' => $this->topic, 'topic_name' => 'AlgoT' . $this->topic, 'namespace_id' => 1,
            'submitter_nick_id' => $this->nick->id, 'go_live_time' => $now - 3600, 'submit_time' => $now - 7200,
            'language' => 'English', 'grace_period' => 0,
        ]);
        foreach ([[1, null, 'Agreement'], [2, 1, 'AlgoC2' . $this->topic]] as [$num, $parent, $name]) {
            DB::table('camp')->insert([
                'topic_num' => $this->topic, 'camp_num' => $num, 'parent_camp_num' => $parent, 'camp_name' => $name,
                'title' => $name, 'submitter_nick_id' => $this->nick->id, 'go_live_time' => $now - 3600,
                'submit_time' => $now - 7200, 'language' => 'English', 'grace_period' => 0,
            ]);
        }
        DB::table('support')->insert([
            'nick_name_id' => $this->nick->id, 'delegate_nick_name_id' => 0, 'topic_num' => $this->topic,
            'camp_num' => 2, 'support_order' => 1, 'start' => $now - 3600, 'end' => 0,
        ]);
    }

    private function api(string $uri, array $body)
    {
        return $this->actingAs($this->user)->postJson('/api/v3/' . $uri, $body);
    }

    private function body(string $algorithm, int $camp): array
    {
        return ['algorithm' => $algorithm, 'topic_num' => $this->topic, 'camp_num' => $camp, 'as_of_date' => time()];
    }

    private function assertRejected($res): void
    {
        $res->assertStatus(400)
            ->assertJsonPath('status_code', 400)
            ->assertJsonPath('message', 'The given data was invalid.');
        $this->assertNotEmpty($res->json('error.algorithm'));
    }

    // --- unlisted names ---------------------------------------------------------------------

    public function test_support_and_score_count_rejects_unlisted_algorithm(): void
    {
        $this->assertRejected($this->api('support-and-score-count', $this->body('shareAlgo', 2)));
    }

    public function test_camp_total_support_score_rejects_unlisted_algorithm(): void
    {
        $this->assertRejected($this->api('camp-total-support-score', $this->body('shareAlgo', 1)));
    }

    public function test_helper_guard_rejects_unlisted_algorithm(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new SupportAndScoreCount())->getCampAndNickNameWiseSupportTree('shareAlgo', $this->topic, time());
    }

    public function test_helper_delegate_guard_rejects_unlisted_algorithm(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new SupportAndScoreCount())->delegateSupportTree('shareAlgo', $this->topic, 2, $this->nick->id, 1, 1, 1, [], time());
    }

    // --- success responses (pass before and after the fix) ----------------------------------

    public function test_support_and_score_count_blind_popularity_unchanged(): void
    {
        $res = $this->api('support-and-score-count', $this->body('blind_popularity', 2));
        $res->assertStatus(200)->assertJsonPath('status_code', 200);
        $data = $res->json('data');
        $this->assertCount(1, $data);
        $row = array_values($data)[0];
        $this->assertSame($this->nick->id, $row['nick_name_id']);
        $this->assertSame($this->nick->nick_name, $row['nick_name']);
        $this->assertEquals(1, $row['score']);
        $this->assertEquals(1, $row['support_order']);
        $this->assertSame([], $row['delegates']);
    }

    public function test_camp_total_support_score_blind_popularity_unchanged(): void
    {
        $res = $this->api('camp-total-support-score', $this->body('blind_popularity', 1));
        $res->assertStatus(200)->assertJsonPath('status_code', 200);
        $this->assertEquals(['topic_num' => $this->topic, 'camp_num' => 1, 'score' => 1, 'full_score' => 1], $res->json('data'));
    }

    public function test_both_endpoints_christian_unchanged(): void
    {
        $res = $this->api('support-and-score-count', $this->body('christian', 2));
        $res->assertStatus(200)->assertJsonPath('status_code', 200);
        $row = array_values($res->json('data'))[0];
        $this->assertSame($this->nick->id, $row['nick_name_id']);
        $this->assertEquals(0, $row['score']);
        $this->assertSame([], $row['delegates']);

        $res = $this->api('camp-total-support-score', $this->body('christian', 1));
        $res->assertStatus(200)->assertJsonPath('status_code', 200);
        $this->assertEquals(['topic_num' => $this->topic, 'camp_num' => 1, 'score' => 0, 'full_score' => 0], $res->json('data'));
    }

    // --- added after the fix only: never run 'truncate' against pre-fix code ---------------

    public function test_truncate_algorithm_rejected_and_tables_unchanged(): void
    {
        $count = fn () => array_map(fn ($t) => DB::table($t)->count(), ['support' => 'support', 'camp' => 'camp', 'topic' => 'topic']);
        $before = $count();
        $this->assertRejected($this->api('support-and-score-count', $this->body('truncate', 2)));
        $this->assertRejected($this->api('camp-total-support-score', $this->body('truncate', 1)));
        $this->assertSame($before, $count());
    }

    public function test_missing_algorithm_returns_400(): void
    {
        foreach (['support-and-score-count' => 2, 'camp-total-support-score' => 1] as $uri => $camp) {
            $body = $this->body('x', $camp);
            unset($body['algorithm']);
            $this->assertRejected($this->api($uri, $body));
        }
    }

    public function test_non_string_algorithm_returns_400(): void
    {
        $body = $this->body('x', 2);
        $body['algorithm'] = ['blind_popularity'];
        $this->assertRejected($this->api('support-and-score-count', $body));
    }
}
