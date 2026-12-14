<?php

namespace Tests;

use Tests\Concerns\CleansMongoTestData;
use App\Models\User;
use App\Services\Api\v1\TimelineService;
use Laravel\Passport\Passport;
use Mockery;

class TimelineStoreArgumentMappingTest extends TestCase
{
    use CleansMongoTestData;
    public function test_store_passes_arguments_in_service_order(): void
    {
        $this->registerMongoTopic(999999001);
        $captured = null;
        $mock = Mockery::mock(TimelineService::class)->makePartial();
        $mock->shouldReceive('upsertTimeline')->once()->andReturnUsing(function (...$args) use (&$captured) {
            $captured = $args;
            return [];
        });
        $this->app->instance(TimelineService::class, $mock);

        config(['services.canonizer.api_token' => 'secret-token']);
        $this->withHeaders(['X-Api-Token' => 'secret-token']); // build 2 M2: service token only

        $this->json('POST', '/api/v1/timeline/store', [
            'topic_num' => 999999001,
            'asofdate' => 1700000000,
            'algorithm' => 'blind_popularity',
            'update_all' => 1,
            'message' => 'msg',
            'type' => 'create_camp',
            'id' => 42,
            'old_parent_id' => 7,
            'new_parent_id' => 8,
            'url' => '/topic/1',
        ]);

        $this->assertNotNull($captured, 'upsertTimeline was not called through the container');
        $this->assertSame(999999001, $captured[0]);
        $this->assertSame(1700000000, $captured[2]);
        $this->assertSame('msg', $captured[3]);
        $this->assertSame('create_camp', $captured[4]);
        $this->assertEquals(42, $captured[5]);
        $this->assertEquals(7, $captured[6]);
        $this->assertEquals(8, $captured[7]);
        $this->assertSame(1, $captured[11]);
        $this->assertSame('/topic/1', $captured[15]);
    }
}
