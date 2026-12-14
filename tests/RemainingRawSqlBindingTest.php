<?php

namespace Tests;

use App\Models\Nickname;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CleansMongoTestData;

/**
 * Build 4 M3: request topic_num / as_of_date no longer pasted into raw SQL in
 * SupportAndScoreCount, Support::getSupportedCampsList and Camp (all-parent, save, manage-camp).
 * Payload "1 OR 1=1" is valid SQL, so pre-fix it executes and shows up in DB::listen.
 */
class RemainingRawSqlBindingTest extends TestCase
{
    use CleansMongoTestData;
    use DatabaseTransactions;

    private const PAYLOAD = '1 OR 1=1';

    private User $user;
    private Nickname $nick;
    private int $topic;
    private array $queries = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['status' => 1]);
        $this->nick = Nickname::factory()->create(['user_id' => $this->user->id]);
        $this->topic = random_int(900000000, 949999999);
        $now = time();
        DB::table('topic')->insert([
            'topic_num' => $this->topic, 'topic_name' => 'RawSqlT' . $this->topic, 'namespace_id' => 1,
            'submitter_nick_id' => $this->nick->id, 'go_live_time' => $now - 3600, 'submit_time' => $now - 7200,
            'language' => 'English', 'grace_period' => 0,
        ]);
        foreach ([[1, null, 'Agreement'], [2, 1, 'RawSqlC2' . $this->topic]] as [$num, $parent, $name]) {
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

    private function listen(): void
    {
        $this->queries = [];
        DB::listen(function ($q) {
            $this->queries[] = ['sql' => $q->sql, 'bindings' => $q->bindings];
        });
    }

    private function assertPayloadNotInSql(): void
    {
        $this->assertNotEmpty($this->queries, 'no query executed');
        foreach ($this->queries as $q) {
            $this->assertStringNotContainsStringIgnoringCase('OR 1=1', $q['sql']);
        }
    }

    /** The target raw fragment ran with ? placeholders and bindings. */
    private function assertBoundQueryRan(string $fragment): void
    {
        $hits = array_filter($this->queries, fn ($q) => str_contains($q['sql'], $fragment));
        $this->assertNotEmpty($hits, "query with '$fragment' did not run");
        foreach ($hits as $q) {
            $this->assertNotEmpty($q['bindings']);
        }
    }

    private function api(string $uri, array $body)
    {
        return $this->actingAs($this->user)->postJson('/api/v3/' . $uri, $body);
    }

    // --- A: SupportAndScoreCount ---------------------------------------------------------------

    public function test_support_and_score_count_payload_not_in_sql(): void
    {
        $this->listen();
        $this->api('support-and-score-count', [
            'algorithm' => 'blind_popularity', 'topic_num' => self::PAYLOAD, 'camp_num' => 2, 'as_of_date' => self::PAYLOAD,
        ]);
        $this->assertPayloadNotInSql();
        $this->assertBoundQueryRan('(start <= ?) and ((end = 0) or (end > ?))');
    }

    public function test_camp_total_support_score_payload_not_in_sql(): void
    {
        foreach (['review', ''] as $asOf) {
            $this->listen();
            $this->api('camp-total-support-score', [
                'algorithm' => 'blind_popularity', 'topic_num' => self::PAYLOAD, 'camp_num' => 1,
                'as_of_date' => self::PAYLOAD, 'as_of' => $asOf,
            ]);
            $this->assertPayloadNotInSql();
            $this->assertBoundQueryRan('from camp where topic_num=?');
        }
    }

    public function test_support_and_score_count_success_response_unchanged(): void
    {
        $res = $this->api('support-and-score-count', [
            'algorithm' => 'blind_popularity', 'topic_num' => $this->topic, 'camp_num' => 2, 'as_of_date' => time(),
        ]);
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

    public function test_camp_total_support_score_success_response_unchanged(): void
    {
        $res = $this->api('camp-total-support-score', [
            'algorithm' => 'blind_popularity', 'topic_num' => $this->topic, 'camp_num' => 1, 'as_of_date' => time(),
        ]);
        $res->assertStatus(200)->assertJsonPath('status_code', 200);
        $this->assertEquals(['topic_num' => $this->topic, 'camp_num' => 1, 'score' => 1, 'full_score' => 1], $res->json('data'));
    }

    // --- B: Support::getSupportedCampsList ----------------------------------------------------

    public function test_topic_support_list_payload_not_in_sql(): void
    {
        $this->listen();
        $this->api('topic-support-list', ['topic_num' => self::PAYLOAD]);
        $this->assertPayloadNotInSql();
        $this->assertBoundQueryRan('WHERE user_id = ?');
    }

    public function test_topic_support_list_success_response_unchanged(): void
    {
        $res = $this->api('topic-support-list', ['topic_num' => $this->topic]);
        $res->assertStatus(200)->assertJsonPath('status_code', 200);
        $data = $res->json('data');
        // Two rows for one support is pre-existing (one per live camp row joined in the query); same before and after the fix.
        $this->assertCount(2, $data);
        foreach ($data as $row) {
            $this->assertEquals($this->topic, $row['topic_num']);
            $this->assertEquals(2, $row['camp_num']);
                    $this->assertEquals($this->nick->id, $row['nick_name_id']);
        $this->assertEquals(1, $row['support_order']);
        }
    }

    // --- C: Camp::getAllParentCamp -----------------------------------------------------------

    public function test_camp_all_parent_payload_not_in_sql(): void
    {
        foreach (['default', 'bydate'] as $filter) {
            $this->listen();
            $this->api('camp/all-parent', ['topic_num' => self::PAYLOAD, 'filter' => $filter, 'asOfDate' => self::PAYLOAD]);
            $this->assertPayloadNotInSql();
            $this->assertBoundQueryRan('go_live_time < ? group by camp_num');
        }
    }

    public function test_camp_all_parent_success_response_unchanged(): void
    {
        $res = $this->api('camp/all-parent', ['topic_num' => $this->topic, 'filter' => 'default']);
        $res->assertStatus(200)->assertJsonPath('status_code', 200);
        $names = array_column($res->json('data'), 'camp_name', 'camp_num');
        ksort($names);
        $this->assertSame([1 => 'Agreement', 2 => 'RawSqlC2' . $this->topic], $names);
    }

    // --- D: Camp::checkAllLiveCampsInTopic (camp/save) ----------------------------------------

    public function test_camp_save_payload_not_in_sql(): void
    {
        $this->listen();
        $this->api('camp/save', [
            'topic_num' => self::PAYLOAD, 'nick_name' => $this->nick->id, 'camp_name' => 'RawSqlNew', 'parent_camp_num' => 1,
        ]);
        $this->assertPayloadNotInSql();
        $this->assertBoundQueryRan('go_live_time < ? group by camp_num');
    }

    public function test_camp_save_duplicate_name_response_unchanged(): void
    {
        $res = $this->api('camp/save', [
            'topic_num' => $this->topic, 'nick_name' => $this->nick->id,
            'camp_name' => 'RawSqlC2' . $this->topic, 'parent_camp_num' => 1,
        ]);
        $res->assertStatus(400)->assertJsonPath('message', 'The given data was invalid.');
    }

    // --- E: Camp::getAllLiveCampsInTopic (manage-camp) ----------------------------------------

    public function test_manage_camp_payload_not_in_sql(): void
    {
        $this->listen();
        $this->api('manage-camp', [
            'topic_num' => self::PAYLOAD, 'camp_num' => 2, 'camp_id' => 1, 'nick_name' => $this->nick->id,
            'submitter' => $this->nick->id, 'camp_name' => 'RawSqlEdit', 'event_type' => 'update',
        ]);
        $this->assertPayloadNotInSql();
        $this->assertBoundQueryRan('go_live_time < ? group by camp_num');
    }

    public function test_manage_camp_duplicate_name_response_unchanged(): void
    {
        $res = $this->api('manage-camp', [
            'topic_num' => $this->topic, 'camp_num' => 3, 'camp_id' => 1, 'nick_name' => $this->nick->id,
            'submitter' => $this->nick->id, 'camp_name' => 'RawSqlC2' . $this->topic, 'event_type' => 'update',
        ]);
        $res->assertStatus(400)->assertJsonPath('message', trans('message.error.camp_alreday_exist'));
    }
}
