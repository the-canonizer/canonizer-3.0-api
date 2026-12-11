<?php

namespace Tests;

use App\Services\Api\v1\CampService;
use Illuminate\Support\Facades\Log;
use Mockery;

/**
 * Build 2 M4, audit D13: CampService catch blocks keep their fallback return
 * values but log a warning instead of swallowing the error silently.
 */
class CampServiceSwallowedErrorLoggingTest extends TestCase
{
    private function expectWarning(string $method): void
    {
        Log::shouldHaveReceived('warning')->withArgs(
            fn ($msg) => str_contains($msg, $method) && str_contains($msg, 'boom')
        )->once();
    }

    public function test_get_topic_camp_url_logs_and_returns_fallback(): void
    {
        Log::spy();
        $svc = Mockery::mock(CampService::class)->makePartial();
        $svc->shouldReceive('getSeoBasedUrlPortion')->andThrow(new \Exception('boom'));

        $this->assertSame('topic/5/7', $svc->getTopicCampUrl(5, 7, time()));
        $this->expectWarning('getTopicCampUrl');
    }

    public function test_get_seo_based_url_portion_logs_and_returns_fallback(): void
    {
        Log::spy();
        $svc = Mockery::mock(CampService::class)->makePartial();
        $svc->shouldReceive('getLiveCamp')->andThrow(new \Exception('boom'));

        $this->assertSame('5/7', $svc->getSeoBasedUrlPortion(5, 7, time(), false));
        $this->expectWarning('getSeoBasedUrlPortion');
    }

    public function test_get_support_tree_logs_and_returns_empty_array(): void
    {
        Log::spy();
        $svc = Mockery::mock(CampService::class)->makePartial();
        $svc->shouldReceive('getCampAndNickNameWiseSupportTree')->andThrow(new \Exception('boom'));

        $this->assertSame([], $svc->getSupportTree('blind_popularity', 999999405, 1, time()));
        $this->expectWarning('getSupportTree');
    }
}
