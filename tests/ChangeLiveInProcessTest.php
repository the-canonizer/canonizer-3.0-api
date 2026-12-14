<?php

namespace Tests;

use Tests\Concerns\CleansMongoTestData;
use App\Helpers\UtilHelper;
use App\Http\Controllers\TopicController;
use App\Services\Api\v1\TreeService;
use App\Services\ChangeLiveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Mockery;

/**
 * Milestone 5: the tree job commits and agrees to changes in-process, not over HTTP.
 */
class ChangeLiveInProcessTest extends TestCase
{
    use CleansMongoTestData;
    protected function setUp(): void
    {
        parent::setUp();
        $this->registerMongoTopic(999999501);
        Http::fake();
        $util = Mockery::mock(UtilHelper::class);
        $util->shouldReceive('curlExecute')->never();
        $this->app->instance(UtilHelper::class, $util);
    }

    private function fakeController(string $method, array &$seen, array $result): void
    {
        $ctrl = Mockery::mock(TopicController::class);
        $ctrl->shouldReceive($method)->once()->andReturnUsing(function (Request $r) use (&$seen, $result) {
            $seen = ['all' => $r->all(), 'internal' => $r->attributes->get('internal_service_call')];
            return new JsonResponse($result);
        });
        $this->app->instance(TopicController::class, $ctrl);
    }

    public function test_commit_runs_in_process_without_http(): void
    {
        $seen = [];
        $this->fakeController('commitAndNotifyChange', $seen, ['status_code' => 200]);

        $res = app(ChangeLiveService::class)->commit(['id' => 5, 'type' => 'statement']);

        $this->assertSame(200, $res['status_code']);
        $this->assertTrue($seen['internal']);
        $this->assertSame(5, $seen['all']['id']);
        $this->assertTrue((bool) $seen['all']['called_from_service']);
        Http::assertNothingSent();
    }

    public function test_agree_for_live_runs_in_process_without_http(): void
    {
        $seen = [];
        $this->fakeController('agreeToChangeForLiveJob', $seen, ['status_code' => 200]);

        app(ChangeLiveService::class)->agreeForLive(['record_id' => 9, 'topic_num' => 1]);

        $this->assertTrue($seen['internal']);
        $this->assertSame(9, $seen['all']['record_id']);
        Http::assertNothingSent();
    }

    public function test_internal_call_passes_service_auth_without_token(): void
    {
        config(['services.canonizer.api_token' => '']);
        // Real controller: invalid input must reach validation (400), not the 401 auth check.
        $res = app(ChangeLiveService::class)->commit(['id' => 0, 'type' => 'statement']);
        $this->assertNotEquals(401, $res['status_code'] ?? null);
        Http::assertNothingSent();
    }

    public function test_tree_service_calls_change_service_for_live_job(): void
    {
        $svc = Mockery::mock(ChangeLiveService::class);
        $svc->shouldReceive('agreeForLive')->once()->with(Mockery::on(fn ($d) => $d['record_id'] === 77 && $d['change_for'] === 'statement'))->andReturn(['status_code' => 200]);
        $svc->shouldReceive('commit')->never();
        $this->app->instance(ChangeLiveService::class, $svc);

        $tree = Mockery::mock(TreeService::class)->makePartial();
        $tree->shouldReceive('upsertTree')->once()->andReturn(['ok']);

        $out = $tree->storeTree(['topic_num' => 999999501, 'job_type' => 'live-time-job', 'model_id' => 77, 'model_type' => 'statement', 'camp_num' => 1]);
        $this->assertSame(['ok'], $out);
        Http::assertNothingSent();
    }

    public function test_tree_service_throws_on_401_result(): void
    {
        $svc = Mockery::mock(ChangeLiveService::class);
        $svc->shouldReceive('agreeForLive')->andReturn(['status_code' => 401]);
        $this->app->instance(ChangeLiveService::class, $svc);

        $tree = Mockery::mock(TreeService::class)->makePartial();
        $tree->shouldReceive('upsertTree')->andReturn([]);

        $this->expectExceptionCode(401);
        $tree->storeTree(['topic_num' => 999999501, 'job_type' => 'live-time-job', 'model_id' => 1, 'model_type' => 'statement']);
    }

    public function test_no_api_app_url_left_in_app(): void
    {
        $out = shell_exec('grep -rlE "API_APP_URL|API_COMMIT_CHANGE|API_AGREE_CHANGE_FOR_LIVE" ' . escapeshellarg(base_path('app')));
        $this->assertSame('', trim((string) $out));
    }
}
