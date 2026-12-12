<?php

namespace Tests;

use App\Helpers\Helpers;
use App\Models\Camp;
use App\Models\Nickname;
use App\Models\Support;
use App\Models\Topic;
use App\Models\Tree;
use App\Models\User;
use App\Services\Api\v1\CampService;
use App\Services\Api\v1\TreeService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CleansMongoTestData;

/** Milestone 7: exclude_bots (port of canonizer-service 0b3d054). */
class BotScoreExclusionTest extends TestCase
{
    use DatabaseTransactions;
    use CleansMongoTestData;

    private int $topicNum;
    private int $t;
    private string $name;

    protected function setUp(): void
    {
        parent::setUp();
        // At least 2 days back so a past asofdate (MySQL path) still sees every fixture row.
        $this->t = strtotime('today') - 2 * 86400;
        $this->topicNum = random_int(900000, 999999);
        $this->registerMongoTopic($this->topicNum);
        $this->name = 'BotExcl ' . $this->topicNum;
        Topic::factory()->create(['topic_num' => $this->topicNum, 'topic_name' => $this->name, 'go_live_time' => $this->t - 1000, 'submit_time' => $this->t - 1000, 'grace_period' => 0, 'objector_nick_id' => null]);
        $this->camp(1, 'Agreement', 0);
        $this->camp(2, 'Child', 1);
    }

    private function camp(int $num, string $name, int $parent): Camp
    {
        return Camp::factory()->create([
            'topic_num' => $this->topicNum, 'camp_num' => $num, 'camp_name' => $name,
            'parent_camp_num' => $parent, 'go_live_time' => $this->t - 1000, 'submit_time' => $this->t - 1000,
            'grace_period' => 0, 'objector_nick_id' => null, 'is_archive' => 0, 'direct_archive' => 0,
        ]);
    }

    private function nick(bool $bot = false): Nickname
    {
        $user = User::factory()->create(['status' => 1]);
        if ($bot) {
            DB::table('person')->where('id', $user->id)->update(['type' => 'bot']);
        }
        return Nickname::factory()->create(['user_id' => $user->id]);
    }

    private function support(int $nick, int $camp, int $delegate = 0): void
    {
        Support::factory()->create([
            'topic_num' => $this->topicNum, 'camp_num' => $camp, 'nick_name_id' => $nick,
            'delegate_nick_name_id' => $delegate, 'start' => $this->t - 500,
        ]);
    }

    private function tree(bool $excludeBots = false, ?CampService $service = null): array
    {
        return ($service ?? new CampService())->prepareCampTree('blind_popularity', $this->topicNum, time(), 1, '', null, 'default', 0, $excludeBots);
    }

    private function humanAndBot(): array
    {
        $human = $this->nick();
        $bot = $this->nick(true);
        $this->support($human->id, 2);
        $this->support($bot->id, 2);
        return [$human, $bot];
    }

    private function treeGet(array $extra = [])
    {
        return $this->json('POST', '/api/v1/tree/get', array_merge([
            'topic_num' => $this->topicNum, 'asofdate' => time(), 'algorithm' => 'blind_popularity',
            'asOf' => 'default', 'camp_num' => 1,
        ], $extra));
    }

    private function getAll(array $extra = [])
    {
        return $this->json('POST', '/api/v1/topic/getAll', array_merge([
            'page_number' => 1, 'page_size' => 20, 'asofdate' => time(), 'algorithm' => 'blind_popularity',
            'asof' => 'bydate', 'filter' => -1, 'search' => $this->name, 'namespace_id' => (int) Topic::where('topic_num', $this->topicNum)->value('namespace_id'),
        ], $extra));
    }

    public function test_helper_returns_only_bot_nick_ids(): void
    {
        [$human, $bot] = $this->humanAndBot();
        $ids = Helpers::getBotNickNameIds();
        $this->assertContains($bot->id, $ids);
        $this->assertNotContains($human->id, $ids);
    }

    public function test_tree_excludes_bot_support_when_flag_set(): void
    {
        $this->humanAndBot();
        $this->assertEquals(2, $this->tree()[1]['children'][2]['score']);
        $this->assertEquals(1, $this->tree(true)[1]['children'][2]['score']);
    }

    public function test_bot_support_rows_kept_in_support_tree(): void
    {
        [, $bot] = $this->humanAndBot();
        $supportTree = (new CampService())->getSupportTree('blind_popularity', $this->topicNum, 2, time(), 'default', true);
        $botNode = collect($supportTree)->firstWhere('nick_name_id', $bot->id);
        $this->assertNotNull($botNode, 'bot row must stay in support_tree');
        $this->assertEquals(0, $botNode['score']);
    }

    public function test_delegate_to_bot_still_counts_human(): void
    {
        $bot = $this->nick(true);
        $human = $this->nick();
        $this->support($bot->id, 2);
        $this->support($human->id, 2, $bot->id);
        $this->assertEquals(1, $this->tree(true)[1]['children'][2]['score']);
    }

    public function test_flag_does_not_leak_between_calls(): void
    {
        $this->humanAndBot();
        $service = new CampService();
        $this->assertEquals(1, $this->tree(true, $service)[1]['children'][2]['score']);
        $this->assertEquals(2, $this->tree(false, $service)[1]['children'][2]['score']);
        $this->assertEquals(1, $this->tree(true, $service)[1]['children'][2]['score']);
    }

    public function test_tree_get_endpoint_exclude_bots(): void
    {
        $this->humanAndBot();
        $with = $this->treeGet(['exclude_bots' => 1])->assertOk()->json('data.0.1.children.2.score');
        $without = $this->treeGet()->assertOk()->json('data.0.1.children.2.score');
        $this->assertEquals(1, $with);
        $this->assertEquals(2, $without);
    }

    public function test_tree_get_without_flag_byte_identical(): void
    {
        $this->humanAndBot();
        $absent = $this->treeGet()->assertOk()->getContent();
        $zero = $this->treeGet(['exclude_bots' => 0])->assertOk()->getContent();
        $this->assertSame($absent, $zero);
        $legacy = (new TreeService())->getTopicTreeFromMysql($this->topicNum, 'blind_popularity', time(), 0, request());
        $this->assertEquals($this->tree(), $legacy);
    }

    private function topicScore($response): mixed
    {
        $response->assertOk();
        $row = collect($response->json('data.topic'))->firstWhere('topic_id', $this->topicNum)
            ?? collect($response->json('data.topic'))->firstWhere('topic_num', $this->topicNum);
        $this->assertNotNull($row, 'fixture topic missing: ' . $response->getContent());
        return $row['topic_score'];
    }

    /** Endpoint-level: no flag takes the Mongo path, exclude_bots=1 the MySQL path. */
    public function test_topic_getall_exclude_bots(): void
    {
        $this->humanAndBot();
        (new TreeService())->upsertTree($this->topicNum, 'blind_popularity', time());
        $this->assertEquals(2, $this->topicScore($this->getAll()));
        $this->assertEquals(1, $this->topicScore($this->getAll(['exclude_bots' => 1])));
    }

    /** Same check without Mongo: a past asofdate sends both calls down the MySQL path. */
    public function test_topic_getall_exclude_bots_db_path(): void
    {
        $this->humanAndBot();
        $past = strtotime('yesterday') + 12 * 3600;
        $this->assertEquals(2, $this->topicScore($this->getAll(['asofdate' => $past])));
        $this->assertEquals(1, $this->topicScore($this->getAll(['asofdate' => $past, 'exclude_bots' => 1])));
    }

    public function test_topic_getall_unchanged(): void
    {
        $this->humanAndBot();
        $this->assertSame($this->getAll()->assertOk()->getContent(), $this->getAll(['exclude_bots' => 0])->assertOk()->getContent());
    }

    public function test_rejects_non_boolean_exclude_bots(): void
    {
        $this->assertContains($this->treeGet(['exclude_bots' => 'abc'])->status(), [400, 422]);
        $this->assertContains($this->getAll(['exclude_bots' => 'abc'])->status(), [400, 422]);
    }

    public function test_tree_bot_all_command_listed_and_runs(): void
    {
        $this->assertArrayHasKey('tree:bot:all', Artisan::all());
        $this->humanAndBot();
        $asOfDate = (new \App\Helpers\DateTimeHelper())->getAsOfDate(time());
        $conditions = ['topic_id' => $this->topicNum, 'algorithm_id' => 'blind_popularity', 'as_of_date' => $asOfDate];
        Tree::where('topic_id', $this->topicNum)->delete();
        try {
            (new TreeService())->upsertTree($this->topicNum, 'blind_popularity', time());
            $before = Tree::where($conditions)->first()->tree_structure;

            $this->artisan('tree:bot:all', ['--topic' => [$this->topicNum]])->assertExitCode(0);

            $doc = Tree::where($conditions)->first();
            $this->assertEquals(1, $doc->topic_score_excl_bots ?? null);
            $this->assertEquals($before, $doc->tree_structure);
        } finally {
            Tree::where('topic_id', $this->topicNum)->delete();
        }
    }

    public function test_bot_variant_never_creates_mongo_document(): void
    {
        $this->humanAndBot();
        Tree::where('topic_id', $this->topicNum)->delete();
        (new TreeService())->upsertTree($this->topicNum, 'blind_popularity', time(), 0, [], true);
        $this->assertSame(0, Tree::where('topic_id', $this->topicNum)->count());
    }

    public function test_parent_user_id_column_and_index(): void
    {
        $this->assertTrue(Schema::hasColumn('person', 'parent_user_id'));
        $indexed = collect(Schema::getIndexes('person'))->contains(fn ($i) => $i['columns'] === ['parent_user_id']);
        $this->assertTrue($indexed);
    }
}
