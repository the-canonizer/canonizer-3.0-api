<?php

namespace Tests;

use App\Models\Search;
use App\Models\Support;
use App\Models\Topic;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

/**
 * Build 3 M1: POST /api/v3/search-filter must not let nick_ids reach SQL text.
 */
class SearchFilterNickIdsValidationTest extends TestCase
{
    use DatabaseTransactions;

    private const PAYLOAD = '1) OR 1=1 -- ';

    private function assertEnvelope400($response): void
    {
        $response->assertStatus(400)
            ->assertJsonStructure(['status_code', 'message', 'error', 'data'])
            ->assertJsonPath('status_code', 400);
    }

    private function seedTopicSupportedBy(int $nickId): Topic
    {
        $topicNum = 987000 + random_int(1, 999);
        $topic = Topic::factory()->create([
            'topic_num' => $topicNum,
            'topic_name' => 'NickFilterTopic' . $topicNum,
            'go_live_time' => time() - 60,
            'objector_nick_id' => null,
        ]);
        // Raw insert: the Support model's events need a real nickname row, which this test does not need.
        DB::table('support')->insert(Support::factory()->raw([
            'nick_name_id' => $nickId,
            'topic_num' => $topicNum,
            'camp_num' => 1,
            'end' => 0,
        ]));
        return $topic;
    }

    public function test_sql_payload_in_nick_ids_returns_400(): void
    {
        $response = $this->postJson('/api/v3/search-filter', ['type' => 'nickname', 'nick_ids' => [self::PAYLOAD]]);
        $this->assertEnvelope400($response);
        $this->assertNotNull($response->json('error')['nick_ids.0'] ?? null);
    }

    public function test_non_numeric_nick_id_returns_400(): void
    {
        $this->assertEnvelope400(
            $this->postJson('/api/v3/search-filter', ['type' => 'nickname', 'nick_ids' => ['abc']])
        );
    }

    public function test_integer_and_numeric_string_ids_return_200(): void
    {
        $nickId = 986000 + random_int(1, 999);
        $topic = $this->seedTopicSupportedBy($nickId);

        $response = $this->postJson('/api/v3/search-filter', [
            'type' => 'nickname',
            'nick_ids' => [$nickId, (string) $nickId],
        ]);

        $response->assertStatus(200)->assertJsonStructure(['data' => ['topic', 'camp']]);
        $this->assertContains($topic->topic_num, array_column($response->json('data.topic'), 'topic_num'));
    }

    public function test_topic_filter_binds_nick_ids(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $crafted = Search::advanceTopicFilterByNickname([self::PAYLOAD], '');
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        foreach ($log as $entry) {
            $this->assertStringNotContainsString('OR 1=1', $entry['query']);
        }
        $this->assertSame(Search::advanceTopicFilterByNickname([1], ''), $crafted);
    }

    public function test_camp_filter_still_binds_nick_ids(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        Search::advanceCampFilterByNickname([self::PAYLOAD], '');
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertNotEmpty($log);
        foreach ($log as $entry) {
            $this->assertStringNotContainsString('OR 1=1', $entry['query']);
        }
    }
}
