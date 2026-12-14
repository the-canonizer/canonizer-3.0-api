<?php

namespace Tests;

use App\Models\Nickname;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CleansMongoTestData;

/** Build 4 M1: namespace / as_of_time / topic_num / nick id are bound, not pasted, in Nickname.php raw SQL. */
class NicknameRawSqlBindingTest extends TestCase
{
    use CleansMongoTestData;
    use DatabaseTransactions;

    private User $user;
    private Nickname $nick;
    private int $topicX;
    private int $topicY;
    private string $nameX;
    private string $nameY;
    private array $queries = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['status' => 1]);
        $this->nick = Nickname::factory()->create(['user_id' => $this->user->id]);
        $this->topicX = random_int(800000000, 849999999);
        $this->topicY = random_int(850000000, 899999999);
        $this->nameX = 'NsBindX' . $this->topicX;
        $this->nameY = 'NsBindY' . $this->topicY;
        $this->seedTopic($this->topicX, $this->nameX, 1);
        $this->seedTopic($this->topicY, $this->nameY, 2);
    }

    protected function tearDown(): void
    {
        unset($_REQUEST['namespace']);
        parent::tearDown();
    }

    private function seedTopic(int $topicNum, string $name, int $namespaceId): void
    {
        $nickId = $this->nick->id;
        DB::table('topic')->insert([
            'topic_num' => $topicNum, 'topic_name' => $name, 'namespace_id' => $namespaceId,
            'submitter_nick_id' => $nickId, 'go_live_time' => time() - 3600, 'submit_time' => time() - 7200,
            'language' => 'English', 'grace_period' => 0,
        ]);
        DB::table('camp')->insert([
            'topic_num' => $topicNum, 'camp_num' => 1, 'parent_camp_num' => null, 'camp_name' => $name,
            'title' => $name, 'submitter_nick_id' => $nickId, 'go_live_time' => time() - 3600,
            'submit_time' => time() - 7200, 'language' => 'English', 'grace_period' => 0,
        ]);
        // groupCampsForNickId drops topics with no non-root camp, so support camp 2.
        DB::table('camp')->insert([
            'topic_num' => $topicNum, 'camp_num' => 2, 'parent_camp_num' => 1, 'camp_name' => $name . 'C2',
            'title' => $name . 'C2', 'submitter_nick_id' => $nickId, 'go_live_time' => time() - 3600,
            'submit_time' => time() - 7200, 'language' => 'English', 'grace_period' => 0,
        ]);
        DB::table('support')->insert([
            'nick_name_id' => $nickId, 'delegate_nick_name_id' => 0, 'topic_num' => $topicNum,
            'camp_num' => 2, 'support_order' => 1, 'start' => time() - 3600, 'end' => 0,
        ]);
    }

    private function listen(): void
    {
        $this->queries = [];
        DB::listen(function ($q) {
            $this->queries[] = ['sql' => $q->sql, 'bindings' => $q->bindings];
        });
    }

    private function supportQueries(): array
    {
        return array_values(array_filter($this->queries, fn ($q) => str_contains($q['sql'], 'from support p')));
    }

    private function assertNoSqlContains(string $needle): void
    {
        $this->assertNotEmpty($this->supportQueries(), 'support query was not executed');
        foreach ($this->supportQueries() as $q) {
            $this->assertStringNotContainsStringIgnoringCase($needle, $q['sql']);
        }
    }

    public function test_support_camp_list_binds_request_namespace(): void
    {
        $_REQUEST['namespace'] = '1 OR 1=1';
        $this->listen();
        $result = $this->nick->getSupportCampList(1, ['nofilter' => true]);

        $this->assertNoSqlContains('OR 1=1');
        $this->assertArrayHasKey($this->topicX, $result);
        $this->assertArrayNotHasKey($this->topicY, $result);
    }

    public function test_support_camp_list_union_payload_not_in_sql(): void
    {
        $_REQUEST['namespace'] = '1 UNION SELECT 1,2,3,4,5,6';
        $this->listen();
        $result = $this->nick->getSupportCampList(1, ['nofilter' => true]);

        $this->assertNoSqlContains('UNION');
        $this->assertIsArray($result);
    }

    public function test_support_camp_list_binds_topic_num(): void
    {
        $this->listen();
        $result = $this->nick->getSupportCampList(1, ['nofilter' => true], $this->topicX);

        $q = $this->supportQueries()[0];
        $this->assertStringContainsString('u.topic_num = ?', $q['sql']);
        $this->assertContains($this->topicX, $q['bindings']);
        $this->assertSame([$this->topicX], array_keys($result));
    }

    public function test_nickname_supported_camp_list_binds_namespace_argument(): void
    {
        $this->listen();
        $rows = $this->nick->getNicknameSupportedCampList('1 OR 1=1', ['nofilter' => true]);

        $this->assertNoSqlContains('OR 1=1');
        $topics = array_map(fn ($r) => (int) $r->topic_num, $rows);
        $this->assertContains($this->topicX, $topics);
        $this->assertNotContains($this->topicY, $topics);
    }

    public function test_bound_queries_have_no_literal_values(): void
    {
        $this->listen();
        $this->nick->getSupportCampList(1, ['nofilter' => true]);
        $this->nick->getNicknameSupportedCampList(1, ['nofilter' => true]);

        $queries = $this->supportQueries();
        $this->assertCount(2, $queries);
        foreach ($queries as $q) {
            $this->assertStringContainsString('namespace_id=?', $q['sql']);
            $this->assertStringContainsString('nick_name_id = ?', $q['sql']);
            $this->assertStringNotContainsString('nick_name_id = ' . $this->nick->id, $q['sql']);
            $this->assertDoesNotMatchRegularExpression('/go_live_time < \d/', $q['sql']);
            $this->assertDoesNotMatchRegularExpression('/p\.start < \d/', $q['sql']);
            $this->assertContains((int) $this->nick->id, $q['bindings']);
            $this->assertCount(8, $q['bindings']);
        }
    }

    public function test_user_supports_rejects_non_integer_namespace(): void
    {
        $response = $this->actingAs($this->user)
            ->get('/api/v3/user/supports/' . $this->nick->id . '?namespace=abc');

        $response->assertStatus(400);
        $response->assertJsonStructure(['status_code', 'message', 'error', 'data']);
    }

    public function test_user_supports_owner_success_response_unchanged(): void
    {
        $response = $this->actingAs($this->user)
            ->get('/api/v3/user/supports/' . $this->nick->id . '?namespace=1');

        $response->assertStatus(200);
        $response->assertJsonStructure(['status_code', 'message', 'data' => ['profile', 'support_list']]);
        $this->assertSame(200, $response->json('status_code'));
        $list = json_encode($response->json('data.support_list'));
        $this->assertStringContainsString($this->nameX, $list);
        $this->assertStringNotContainsString($this->nameY, $list);
    }
}
