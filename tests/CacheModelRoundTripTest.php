<?php

namespace Tests;

use App\Models\Topic;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Guard for Laravel 13's cache.serializable_classes default (milestone 15).
 * The array store does not serialize, so this uses the file store.
 */
class CacheModelRoundTripTest extends TestCase
{
    public function test_cached_topic_model_round_trips_through_file_store()
    {
        $store = Cache::store('file');
        $topic = new Topic();
        $topic->forceFill(['id' => 987654, 'topic_name' => 'Cache guard']);
        $key = 'm15-guard-' . uniqid();

        $store->put($key . '-model', $topic, 60);
        $store->put($key . '-coll', new Collection([$topic]), 60);

        $model = $store->get($key . '-model');
        $coll = $store->get($key . '-coll');
        $store->forget($key . '-model');
        $store->forget($key . '-coll');

        $this->assertInstanceOf(Topic::class, $model);
        $this->assertSame('Cache guard', $model->topic_name);
        $this->assertInstanceOf(Collection::class, $coll);
        $this->assertInstanceOf(Topic::class, $coll->first());
    }
}
