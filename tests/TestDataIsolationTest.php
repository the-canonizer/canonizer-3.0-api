<?php

namespace Tests;

use App\Models\Tree;
use Tests\Concerns\CleansMongoTestData;

/** Build 2 M6: the Mongo cleanup trait only touches canonizer_testing and only registered topics. */
class TestDataIsolationTest extends TestCase
{
    use CleansMongoTestData;

    public function test_mongo_cleanup_refuses_non_testing_db(): void
    {
        $original = config('database.connections.mongodb.database');
        config(['database.connections.mongodb.database' => 'canonizer']);
        $this->registerMongoTopic(1);
        try {
            $this->expectException(\RuntimeException::class);
            $this->cleanMongoTestData();
        } finally {
            config(['database.connections.mongodb.database' => $original]);
            $this->mongoTopicNums = [];
        }
    }

    public function test_mongo_cleanup_removes_registered_topic_docs(): void
    {
        $mine = random_int(800000, 849999);
        $other = $mine + 100000;
        Tree::create(['topic_id' => $mine, 'algorithm_id' => 'blind_popularity', 'as_of_date' => 1]);
        Tree::create(['topic_id' => $other, 'algorithm_id' => 'blind_popularity', 'as_of_date' => 1]);
        try {
            $this->registerMongoTopic($mine);
            $this->cleanMongoTestData();
            $this->assertSame(0, Tree::where('topic_id', $mine)->count());
            $this->assertSame(1, Tree::where('topic_id', $other)->count(), 'unregistered topics must be kept');
        } finally {
            Tree::whereIn('topic_id', [$mine, $other])->delete();
        }
    }
}
