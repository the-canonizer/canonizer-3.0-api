<?php

namespace Tests;

use Tests\Concerns\CleansMongoTestData;
use Illuminate\Foundation\Testing\DatabaseTransactions;

use App\Facades\Util;
use App\Jobs\CanonizerService;
use App\Jobs\TimelineJob;
use App\Models\ProcessedJob;
use App\Models\User;
use App\Services\Api\v1\TimelineService;
use App\Services\Api\v1\TreeService;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Mockery;

/**
 * Milestone 4: tree and timeline jobs run in-process instead of posting to CS_APP_URL.
 */
class InProcessRecomputeJobsTest extends TestCase
{
    use CleansMongoTestData;
    use DatabaseTransactions;

    private const TOPIC = 999999401;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registerMongoTopic(self::TOPIC);
        Http::fake();
        putenv('CS_APP_URL=http://cs.invalid');
        putenv('API_TOKEN=test-token');
        // Raw curl (Util::execute) is not caught by Http::fake, so forbid it explicitly.
        Util::shouldReceive('execute')->never();
        ProcessedJob::where('topic_num', self::TOPIC)->delete();
    }

    protected function tearDown(): void
    {
        ProcessedJob::where('topic_num', self::TOPIC)->delete();
        putenv('CS_APP_URL');
        putenv('API_TOKEN');
        parent::tearDown();
    }

    private function treeJobData(): array
    {
        return [
            'topic_num' => self::TOPIC,
            'camp_num' => 3,
            'asOfDate' => 1700000000,
            'algorithm' => 'blind_popularity',
            'updateAll' => 1,
            'additional_info' => [],
            'endpointCSStore' => 'api/v1/tree/store',
        ];
    }

    private function timelineJobData(): array
    {
        return [
            'topic_num' => self::TOPIC,
            'asOfDate' => 1700000000,
            'algorithm' => 'blind_popularity',
            'updateAll' => 1,
            'id' => 42,
            'old_parent_id' => 7,
            'new_parent_id' => 8,
            'message' => 'msg',
            'type' => 'create_camp',
            'url' => '/topic/1',
            'endpointCSStore' => 'api/v1/timeline/store',
        ];
    }

    private function mockTree($return, ?array &$captured = null): void
    {
        $mock = Mockery::mock(TreeService::class)->makePartial();
        $mock->shouldReceive('storeTree')->once()->andReturnUsing(function ($input) use (&$captured, $return) {
            $captured = $input;
            return $return;
        });
        $this->app->instance(TreeService::class, $mock);
    }

    public function test_tree_job_calls_tree_service_in_process(): void
    {
        $captured = null;
        $this->mockTree('{"1":{}}', $captured);

        (new CanonizerService($this->treeJobData()))->handle();

        $this->assertSame(self::TOPIC, $captured['topic_num']);
        $this->assertSame('blind_popularity', $captured['algorithm']);
        $this->assertSame(1700000000, $captured['asofdate']);
        $this->assertSame(1, $captured['update_all']);
        $this->assertSame(3, $captured['camp_num']);
        Http::assertNothingSent();
    }

    public function test_tree_job_records_processed_job_without_envelope_keys(): void
    {
        $this->mockTree(['1' => ['title' => 'x']]);

        (new CanonizerService($this->treeJobData()))->handle();

        $rows = ProcessedJob::where('topic_num', self::TOPIC)->get();
        $this->assertCount(1, $rows);
        $this->assertSame('Success', $rows[0]->status);
        $this->assertEquals(200, $rows[0]->code);
    }

    public function test_tree_job_marks_failed_on_service_error(): void
    {
        $this->mockTree(['success' => false, 'code' => 401, 'message' => 'no']);

        (new CanonizerService($this->treeJobData()))->handle();

        $row = ProcessedJob::where('topic_num', self::TOPIC)->first();
        $this->assertNotNull($row);
        $this->assertSame('Failed', $row->status);
    }

    public function test_timeline_job_maps_arguments_in_service_order(): void
    {
        $captured = null;
        $mock = Mockery::mock(TimelineService::class)->makePartial();
        $mock->shouldReceive('releaseGracePeriods')->once()->with(self::TOPIC);
        $mock->shouldReceive('upsertTimeline')->once()->andReturnUsing(function (...$args) use (&$captured) {
            $captured = $args;
            return [];
        });
        $this->app->instance(TimelineService::class, $mock);

        (new TimelineJob($this->timelineJobData()))->handle();

        $this->assertNotNull($captured);
        $this->assertSame(self::TOPIC, $captured[0]);
        $this->assertSame('blind_popularity', $captured[1]);
        $this->assertSame(1700000000, $captured[2]);
        $this->assertSame('msg', $captured[3]);
        $this->assertSame('create_camp', $captured[4]);
        $this->assertEquals(42, $captured[5]);
        $this->assertEquals(7, $captured[6]);
        $this->assertEquals(8, $captured[7]);
        $this->assertSame(1, $captured[11]);
        $this->assertSame('/topic/1', $captured[15]);
        Http::assertNothingSent();
        $this->assertSame('Success', ProcessedJob::where('topic_num', self::TOPIC)->first()?->status);
    }

    public function test_tree_store_endpoint_delegates_to_store_tree(): void
    {
        $captured = null;
        $this->mockTree(['1' => ['title' => 'x']], $captured);
        config(['services.canonizer.api_token' => 'secret-token']);
        $this->withHeaders(['X-Api-Token' => 'secret-token']); // build 2 M2: service token only
        $topic = \App\Models\Topic::factory()->create();

        try {
            $response = $this->json('POST', '/api/v1/tree/store', [
            'topic_num' => $topic->topic_num,
            'asofdate' => 1700000000,
            'algorithm' => 'blind_popularity',
            'update_all' => 1,
            'camp_num' => 3,
            ]);
        } finally {
            $topic->delete();
        }

        $response->assertStatus(200);
        $this->assertEquals($topic->topic_num, $captured['topic_num']);
        $this->assertSame(['1' => ['title' => 'x']], $response->json('data.0'));
    }

    public function test_root_url_falls_back_without_referer(): void
    {
        config(['services.canonizer.referer_url' => 'https://fallback.test']);
        $this->assertSame('https://fallback.test', (new TreeService())->getRootUrl([]));
        $this->assertSame('https://fallback.test', (new TimelineService())->getRootUrl([]));
    }

    public function test_no_cs_app_url_left_in_app(): void
    {
        $hits = shell_exec('grep -rln CS_APP_URL ' . escapeshellarg(base_path('app')));
        $this->assertSame('', trim((string) $hits));
    }
}
