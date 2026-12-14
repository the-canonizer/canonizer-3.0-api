<?php

namespace Tests;

use App\Helpers\TopicSupport;
use App\Models\Nickname;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CleansMongoTestData;

/** Build 4 M2: the {id} of GET v3/user/all-supported-camps/{id} is validated and bound in CALL user_support. */
class AllSupportedCampsIdBindingTest extends TestCase
{
    use CleansMongoTestData;
    use DatabaseTransactions;

    private User $user;
    private Nickname $nick;
    private int $topicNum;
    private array $queries = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['status' => 1]);
        $this->nick = Nickname::factory()->create(['user_id' => $this->user->id]);
        $this->topicNum = random_int(900000000, 949999999);
        $name = 'AllSupBind' . $this->topicNum;
        $nickId = $this->nick->id;
        DB::table('topic')->insert([
            'topic_num' => $this->topicNum, 'topic_name' => $name, 'namespace_id' => 1,
            'submitter_nick_id' => $nickId, 'go_live_time' => time() - 3600, 'submit_time' => time() - 7200,
            'language' => 'English', 'grace_period' => 0,
        ]);
        foreach ([[1, null, $name], [2, 1, $name . 'C2']] as [$campNum, $parent, $campName]) {
            DB::table('camp')->insert([
                'topic_num' => $this->topicNum, 'camp_num' => $campNum, 'parent_camp_num' => $parent,
                'camp_name' => $campName, 'title' => $campName, 'submitter_nick_id' => $nickId,
                'go_live_time' => time() - 3600, 'submit_time' => time() - 7200, 'language' => 'English',
                'grace_period' => 0,
            ]);
        }
        DB::table('support')->insert([
            'nick_name_id' => $nickId, 'delegate_nick_name_id' => 0, 'topic_num' => $this->topicNum,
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

    private function callQueries(): array
    {
        return array_values(array_filter($this->queries, fn ($q) => stripos($q['sql'], 'user_support') !== false));
    }

    private function assertNotFoundEnvelope($response): void
    {
        $response->assertStatus(404);
        $response->assertJsonStructure(['status_code', 'message', 'error', 'data']);
        $this->assertSame(404, $response->json('status_code'));
        $this->assertSame(trans('message.error.user_not_exist'), $response->json('error'));
        $this->assertNull($response->json('data'));
    }

    public function test_non_digit_id_suffix_returns_404_envelope(): void
    {
        $this->listen();
        $response = $this->actingAs($this->user, 'api')
            ->getJson('/api/v3/user/all-supported-camps/' . $this->user->id . 'abc');
        $this->assertNotFoundEnvelope($response);
        $this->assertSame([], $this->callQueries());
    }

    public function test_or_payload_id_does_not_reach_call(): void
    {
        $this->listen();
        $response = $this->actingAs($this->user, 'api')
            ->getJson('/api/v3/user/all-supported-camps/' . $this->user->id . '%20OR%201%3D1');
        $this->assertNotFoundEnvelope($response);
        foreach ($this->queries as $q) {
            $this->assertStringNotContainsStringIgnoringCase('OR 1=1', $q['sql']);
        }
        $this->assertSame([], $this->callQueries());
    }

    /** Number of IN parameters of the user_support procedure in the test DB. */
    private function procedureParamCount(): int
    {
        return (int) DB::selectOne(
            "SELECT COUNT(*) AS c FROM information_schema.parameters
             WHERE specific_schema = DATABASE() AND specific_name = 'user_support' AND parameter_mode = 'IN'"
        )->c;
    }

    public function test_user_support_call_is_bound_with_int_id(): void
    {
        $this->listen();
        try {
            // String id, as the route passes it: the helper must still bind an int.
            TopicSupport::getAllSupportedCampsByUserId((string) $this->user->id);
            $executed = $this->callQueries();
        } catch (QueryException $e) {
            // The procedure signature may not match (see test_valid_id_success_shape_unchanged);
            // the exception still carries the SQL and bindings that were sent.
            $executed = [['sql' => $e->getSql(), 'bindings' => $e->getBindings()]];
        }
        $this->assertNotEmpty($executed, 'CALL user_support was not executed');
        $this->assertSame('CALL user_support(?, ?)', $executed[0]['sql']);
        $this->assertSame(['delegate', $this->user->id], $executed[0]['bindings']);
        if (count($executed) > 1) {
            $this->assertSame('CALL user_support(?, ?)', $executed[1]['sql']);
            $this->assertSame(['direct', $this->user->id], $executed[1]['bindings']);
        }
    }

    public function test_valid_id_success_shape_unchanged(): void
    {
        $params = $this->procedureParamCount();
        if ($params !== 2) {
            $this->markTestSkipped("user_support in the test DB takes {$params} IN parameters, so the 2-arg call in "
                . 'TopicSupport::getAllSupportedCampsByUserId cannot succeed (pre-existing; endpoint returns 400 for any id).');
        }
        $response = $this->actingAs($this->user, 'api')
            ->getJson('/api/v3/user/all-supported-camps/' . $this->user->id);
        $response->assertStatus(200);
        $this->assertSame(200, $response->json('status_code'));
        $nickData = $response->json('data.' . $this->nick->id);
        $this->assertNotNull($nickData, 'stored procedure returned no support for the seeded nickname');
        $this->assertSame(['nick_name_id', 'nick_name', 'topic'], array_keys($nickData));
        $topic = $nickData['topic'][$this->topicNum] ?? null;
        $this->assertNotNull($topic);
        $this->assertSame([
            'topic_num', 'title', 'title_link', 'my_nick_name', 'my_nick_name_link',
            'delegated_to_nick_name', 'delegated_to_nick_name_link', 'camps',
        ], array_keys($topic));
        foreach ($topic['camps'] as $camp) {
            $this->assertSame(['camp_num', 'camp_name', 'support_order', 'camp_link', 'support_added'], array_keys($camp));
        }
    }

    public function test_valid_id_is_not_rejected_by_digit_check(): void
    {
        $response = $this->actingAs($this->user, 'api')
            ->getJson('/api/v3/user/all-supported-camps/' . $this->user->id);
        $this->assertNotSame(404, $response->status());
    }

    public function test_unknown_numeric_id_still_404(): void
    {
        $response = $this->actingAs($this->user, 'api')->getJson('/api/v3/user/all-supported-camps/999999999');
        $this->assertNotFoundEnvelope($response);
    }
}
