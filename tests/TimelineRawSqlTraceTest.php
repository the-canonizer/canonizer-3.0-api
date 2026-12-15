<?php

namespace Tests;

use App\Models\Nickname;
use App\Models\User;
use App\Services\Api\v1\CampService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CleansMongoTestData;

/**
 * Build 5 M2: trace tests for the last two raw-SQL audit rows
 * (CampService timeline path and CreateTopicTimelineCommand). They document
 * that no request/argument text reaches the SQL: if one fails, a real
 * request-fed path exists and needs a bind or cast.
 */
class TimelineRawSqlTraceTest extends TestCase
{
    use CleansMongoTestData;
    use DatabaseTransactions;

    private int $topic;
    private array $queries = [];

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create(['status' => 1]);
        $nick = Nickname::factory()->create(['user_id' => $user->id]);
        $this->topic = random_int(950000000, 989999999);
        $this->registerMongoTopic($this->topic);
        $now = time();
        DB::table('topic')->insert([
            'topic_num' => $this->topic, 'topic_name' => 'TlTrace' . $this->topic, 'namespace_id' => 1,
            'submitter_nick_id' => $nick->id, 'go_live_time' => $now - 3600, 'submit_time' => $now - 7200,
            'language' => 'English', 'grace_period' => 0,
        ]);
        DB::table('camp')->insert([
            'topic_num' => $this->topic, 'camp_num' => 1, 'parent_camp_num' => null, 'camp_name' => 'Agreement',
            'title' => 'Agreement', 'submitter_nick_id' => $nick->id, 'go_live_time' => $now - 3600,
            'submit_time' => $now - 7200, 'language' => 'English', 'grace_period' => 0,
        ]);
        DB::table('support')->insert([
            'nick_name_id' => $nick->id, 'delegate_nick_name_id' => 0, 'topic_num' => $this->topic,
            'camp_num' => 1, 'support_order' => 1, 'start' => $now - 3600, 'end' => 0,
        ]);
    }

    private function listen(): void
    {
        $this->queries = [];
        DB::listen(function ($q) {
            $this->queries[] = $q->sql;
        });
    }

    /** prepareCampTimeline is untyped, but its first callees take int: a non-numeric topic throws before SQL. */
    public function test_prepare_camp_timeline_rejects_non_int_topic_before_sql(): void
    {
        $this->listen();
        $thrown = null;
        try {
            app(CampService::class)->prepareCampTimeline('blind_popularity', '1 OR 1=1', time());
        } catch (\TypeError $e) {
            $thrown = $e;
        }
        $this->assertInstanceOf(\TypeError::class, $thrown);
        foreach ($this->queries as $sql) {
            $this->assertStringNotContainsStringIgnoringCase('OR 1=1', $sql);
        }
    }

    /**
     * The topic_num argument only reaches a bound Eloquent where and (int) casts; the raw
     * history SQL gets $topic->topic_num from the DB row. MySQL coerces "<n> OR 1=1" to <n>
     * in the bound where, so only the seeded topic is processed.
     */
    public function test_timeline_command_sql_uses_db_topic_num(): void
    {
        $this->listen();
        Artisan::call('timeline:all', ['topic_num' => $this->topic . ' OR 1=1', 'algorithm_id' => 'blind_popularity']);

        $this->assertNotEmpty($this->queries, 'no query executed');
        foreach ($this->queries as $sql) {
            $this->assertStringNotContainsStringIgnoringCase('OR 1=1', $sql);
        }
        $raw = array_filter($this->queries, fn ($sql) => str_contains($sql, (string) $this->topic));
        $this->assertNotEmpty($raw, 'history SQL with the DB topic_num did not run');
    }
}
