<?php

namespace Tests;

use App\Models\Nickname;
use App\Models\Timeline;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\Concerns\CleansMongoTestData;

/**
 * Build 6 M1: request input must not be pasted into the `timeline:all` Artisan command line.
 * POST v1/timeline/get (public) and GET v1/timeline/adding-specific-topic (admin) allowlist the
 * algorithm against AlgorithmService::getAlgorithmKeyList('timeline') and pass an argument array.
 */
class TimelineArtisanInjectionTest extends TestCase
{
    use CleansMongoTestData;
    use DatabaseTransactions;

    private int $topic;

    protected function setUp(): void
    {
        parent::setUp();
        $nick = Nickname::factory()->create();
        $this->topic = random_int(950000000, 989999999);
        $this->registerMongoTopic($this->topic);
        $now = time();
        DB::table('topic')->insert([
            'topic_num' => $this->topic, 'topic_name' => 'TlInj' . $this->topic, 'namespace_id' => 1,
            'submitter_nick_id' => $nick->id, 'go_live_time' => $now - 3600, 'submit_time' => $now - 7200,
            'language' => 'English', 'grace_period' => 0,
        ]);
        DB::table('camp')->insert([
            'topic_num' => $this->topic, 'camp_num' => 1, 'parent_camp_num' => null, 'camp_name' => 'Agreement',
            'title' => 'TlInj' . $this->topic, 'submitter_nick_id' => $nick->id, 'go_live_time' => $now - 3600,
            'submit_time' => $now - 7200, 'language' => 'English', 'grace_period' => 0,
        ]);
    }

    private function seedTimeline(): void
    {
        Timeline::create(['topic_id' => $this->topic, 'algorithm_id' => 'mind_experts', 'as_of_date' => time()]);
    }

    private function timelineCount(): int
    {
        return Timeline::where('topic_id', $this->topic)->count();
    }

    private function timelineGet($algorithm)
    {
        return $this->postJson('/api/v1/timeline/get', ['topic_num' => $this->topic, 'algorithm' => $algorithm]);
    }

    private function admin(string $path)
    {
        Passport::actingAs(User::factory()->make(['id' => 1, 'status' => 1, 'type' => 'admin']));
        return $this->getJson('/api/v1/timeline/adding-specific-topic/' . $path);
    }

    private function assertRejected($res, string $field = 'algorithm'): void
    {
        $res->assertStatus(400)
            ->assertJsonPath('status_code', 400)
            ->assertJsonPath('message', 'The given data was invalid.');
        $this->assertNotEmpty($res->json('error.' . $field));
    }

    public function test_get_rejects_option_injection(): void
    {
        $this->assertRejected($this->timelineGet('blind_popularity --help'));
    }

    public function test_get_rejects_extra_token(): void
    {
        $this->assertRejected($this->timelineGet('blind_popularity 1'));
    }

    public function test_get_rejects_unlisted_method_name(): void
    {
        $this->assertRejected($this->timelineGet('campTreeCount'));
    }

    public function test_get_rejects_empty_algorithm_and_keeps_timelines(): void
    {
        $this->seedTimeline();
        $this->assertRejected($this->timelineGet(''));
        $this->assertSame(1, $this->timelineCount());
    }

    public function test_get_rejects_non_string_algorithm(): void
    {
        $this->assertRejected($this->timelineGet(['blind_popularity']));
    }

    public function test_admin_route_rejects_injected_algorithm(): void
    {
        $this->assertRejected($this->admin($this->topic . '/blind_popularity%20--help'));
    }

    public function test_admin_route_rejects_blank_algorithm_and_keeps_timelines(): void
    {
        $this->seedTimeline();
        $this->assertRejected($this->admin($this->topic . '/%20'));
        $this->assertSame(1, $this->timelineCount());
    }

    public function test_admin_route_rejects_non_digit_topic(): void
    {
        $this->assertRejected($this->admin('1%20--x/blind_popularity'), 'topic_num');
    }

    public function test_get_valid_blind_popularity_shape_unchanged(): void
    {
        $this->timelineGet('blind_popularity')->assertStatus(200)->assertJsonStructure([
            'status_code', 'message', 'error',
            'data' => ['topic_name', 'timeline' => ['*' => ['as_of_date', 'event']]],
        ]);
    }
}
