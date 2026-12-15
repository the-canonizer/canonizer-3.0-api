<?php

namespace Tests;

use App\Exceptions\Camp\InvalidAlgorithmException;
use App\Models\Nickname;
use App\Services\Api\v1\CampService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CleansMongoTestData;

/**
 * Build 6 M2: POST v1/tree/get must not let the request `algorithm` name an arbitrary
 * AlgorithmService method through $algorithmService->{$algorithm} in CampService.
 */
class CampServiceAlgorithmAllowlistTest extends TestCase
{
    use CleansMongoTestData;
    use DatabaseTransactions;

    private int $topic;
    private int $nickId;

    protected function setUp(): void
    {
        parent::setUp();
        $nick = Nickname::factory()->create();
        $delegator = Nickname::factory()->create();
        $this->nickId = $nick->id;
        $this->topic = random_int(950000000, 989999999);
        $this->registerMongoTopic($this->topic);
        $now = time();
        DB::table('topic')->insert([
            'topic_num' => $this->topic, 'topic_name' => 'AlgAllow' . $this->topic, 'namespace_id' => 1,
            'submitter_nick_id' => $nick->id, 'go_live_time' => $now - 3600, 'submit_time' => $now - 7200,
            'language' => 'English', 'grace_period' => 0,
        ]);
        DB::table('camp')->insert([
            'topic_num' => $this->topic, 'camp_num' => 1, 'parent_camp_num' => null, 'camp_name' => 'Agreement',
            'title' => 'AlgAllow' . $this->topic, 'submitter_nick_id' => $nick->id, 'go_live_time' => $now - 3600,
            'submit_time' => $now - 7200, 'language' => 'English', 'grace_period' => 0,
        ]);
        // One direct supporter and one delegated supporter, so both dispatch sites run.
        DB::table('support')->insert([
            ['nick_name_id' => $nick->id, 'delegate_nick_name_id' => 0, 'topic_num' => $this->topic,
             'camp_num' => 1, 'support_order' => 1, 'start' => $now - 3600, 'end' => 0],
            ['nick_name_id' => $delegator->id, 'delegate_nick_name_id' => $nick->id, 'topic_num' => $this->topic,
             'camp_num' => 1, 'support_order' => 1, 'start' => $now - 3600, 'end' => 0],
        ]);
    }

    private function treeGet($algorithm)
    {
        return $this->postJson('/api/v1/tree/get', [
            'topic_num' => $this->topic, 'asofdate' => time(), 'asOf' => 'default',
            'algorithm' => $algorithm, 'update_all' => 0,
        ]);
    }

    private function assertRejected($response): void
    {
        // D-049: new validation uses the 400 ErrorResource envelope {status_code, message, error, data}.
        $response->assertStatus(400);
        $response->assertJsonPath('status_code', 400);
        $this->assertArrayHasKey('algorithm', $response->json('error'));
        $this->assertEmpty($response->json('data'));
    }

    public function test_tree_get_rejects_method_name_getCacheAlgorithms()
    {
        $this->assertRejected($this->treeGet('getCacheAlgorithms'));
    }

    public function test_tree_get_rejects_shareAlgo()
    {
        $this->assertRejected($this->treeGet('shareAlgo'));
    }

    public function test_tree_get_rejects_differently_cased_algorithm()
    {
        $this->assertRejected($this->treeGet('Blind_Popularity'));
    }

    public function test_camp_service_rejects_unlisted_algorithm_directly()
    {
        $this->expectException(InvalidAlgorithmException::class);
        app(CampService::class)->getCampAndNickNameWiseSupportTree('shareAlgo', $this->topic, time());
    }

    public function test_camp_service_delegate_tree_rejects_unlisted_algorithm()
    {
        $this->expectException(InvalidAlgorithmException::class);
        app(CampService::class)->delegateSupportTree('shareAlgo', $this->topic, 1, $this->nickId, 1, 1, 0, [], time());
    }

    public function test_camp_service_allows_listed_algorithm_directly()
    {
        $tree = app(CampService::class)->getCampAndNickNameWiseSupportTree('blind_popularity', $this->topic, time());
        $this->assertArrayHasKey($this->nickId, $tree['camp_wise_tree'][1][1]);
    }

    private function treeRoot($response): array
    {
        $response->assertStatus(200);
        $this->assertSame(200, $response->json('status_code'));
        $root = $response->json('data.0.1');
        foreach (['topic_id', 'camp_id', 'title', 'score', 'full_score', 'support_tree', 'children'] as $key) {
            $this->assertArrayHasKey($key, $root);
        }
        return $root;
    }

    public function test_tree_get_blind_popularity_unchanged()
    {
        $root = $this->treeRoot($this->treeGet('blind_popularity'));
        // Observed on the pre-fix code (2d749a4f): 1 direct + 1 delegated supporter.
        $this->assertEquals([2, 2], [$root['score'], $root['full_score']]);
    }

    public function test_tree_get_christian_unchanged()
    {
        $root = $this->treeRoot($this->treeGet('christian'));
        // Observed on the pre-fix code (2d749a4f): untagged nicknames score 0 (MySQL path).
        $this->assertEquals([0, 0], [$root['score'], $root['full_score']]);
    }

    public function test_tree_get_empty_algorithm_still_422()
    {
        $this->treeGet('')->assertStatus(422)->assertJsonPath('code', 422);
    }

    public function test_tree_get_unknown_topic_still_404()
    {
        $this->postJson('/api/v1/tree/get', [
            'topic_num' => 999999999, 'asofdate' => time(), 'algorithm' => 'shareAlgo',
        ])->assertStatus(404)->assertJsonPath('code', 404);
    }

    public function test_tree_store_still_uses_tree_store_request()
    {
        $type = (new \ReflectionMethod(\App\Http\Controllers\Api\v1\TreeController::class, 'store'))
            ->getParameters()[0]->getType()->getName();
        $this->assertSame(\App\Http\Requests\TreeStoreRequest::class, $type);
    }
}
