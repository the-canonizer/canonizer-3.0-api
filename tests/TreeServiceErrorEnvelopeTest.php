<?php

namespace Tests;

use Tests\Concerns\CleansMongoTestData;
use Illuminate\Foundation\Testing\DatabaseTransactions;

use App\Facades\Services\CampServiceFacade;
use App\Models\Topic;
use App\Services\Api\v1\TreeService;
use Illuminate\Http\Request;

/**
 * Build 2 M4, audit D5: tree errors use the status_code envelope and are not
 * wrapped as 200 "Success".
 */
class TreeServiceErrorEnvelopeTest extends TestCase
{
    use CleansMongoTestData;
    use DatabaseTransactions;

    private function failTree(): void
    {
        CampServiceFacade::shouldReceive('prepareCampTree')->andThrow(new \Exception('tree boom'));
    }

    public function test_get_topic_tree_from_mysql_returns_status_code_401_on_failure(): void
    {
        $this->failTree();
        $result = (new TreeService())->getTopicTreeFromMysql(1, 'blind_popularity', time(), 0, new Request());

        $this->assertSame(401, $result['status_code']);
        $this->assertSame('tree boom', $result['error']);
        $this->assertSame([], $result['data']);
        $this->assertArrayNotHasKey('success', $result);
        $this->assertArrayNotHasKey('code', $result);
    }

    public function test_upsert_tree_returns_status_code_401_on_failure(): void
    {
        $this->failTree();
        $result = (new TreeService())->upsertTree(1, 'blind_popularity', time(), 0, new Request());

        $this->assertSame(401, $result['status_code']);
        $this->assertSame('tree boom', $result['error']);
        $this->assertArrayNotHasKey('success', $result);
    }

    public function test_tree_get_error_is_not_reported_as_success(): void
    {
        $topic = Topic::factory()->create();
        $this->failTree();

        $response = $this->json('POST', '/api/v1/tree/get', [
            'topic_num' => $topic->topic_num,
            'asofdate' => time(),
            'algorithm' => 'blind_popularity',
            'update_all' => 0,
            'asOf' => 'default',
            'fetch_topic_history' => 1,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['status_code' => 401, 'data' => [], 'error' => 'tree boom']);
        $this->assertSame([], $response->json('data'));
        $this->assertNotSame('Success', $response->json('message'));
    }

    /** Build 3 M2: the error payload must not carry camp_views or other camp fields. */
    public function test_tree_get_error_data_is_empty(): void
    {
        $topic = Topic::factory()->create();
        $this->failTree();

        $response = $this->json('POST', '/api/v1/tree/get', [
            'topic_num' => $topic->topic_num,
            'asofdate' => time(),
            'algorithm' => 'blind_popularity',
            'update_all' => 0,
            'asOf' => 'default',
            'fetch_topic_history' => 1,
        ]);

        $this->assertSame(401, $response->json('status_code'));
        $this->assertSame([], $response->json('data'));
        $response->assertJsonMissingPath('data.0.1.camp_views');
    }

    public function test_tree_store_error_is_passed_through(): void
    {
        config(['services.canonizer.api_token' => 'secret-token']);
        $topic = Topic::factory()->create();
        $this->failTree();

        $response = $this->withHeaders(['X-Api-Token' => 'secret-token'])->json('POST', '/api/v1/tree/store', [
            'topic_num' => $topic->topic_num,
            'asofdate' => time(),
            'algorithm' => 'blind_popularity',
            'update_all' => 0,
        ]);

        $response->assertStatus(200);
        $response->assertJson(['status_code' => 401, 'data' => [], 'error' => 'tree boom']);
        $this->assertNotSame('Success', $response->json('message'));
    }
}
