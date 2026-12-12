<?php

namespace Tests\Concerns;

use App\Models\Timeline;
use App\Models\Tree;

/**
 * Build 2 M6: removes the Mongo Tree/Timeline documents of the topics a test registers.
 * Refuses to run unless the Mongo database is canonizer_testing (forced by phpunit.xml).
 */
trait CleansMongoTestData
{
    protected array $mongoTopicNums = [];

    protected function registerMongoTopic(int ...$topicNums): void
    {
        array_push($this->mongoTopicNums, ...$topicNums);
    }

    protected function assertMongoIsTestingDatabase(): void
    {
        $db = config('database.connections.mongodb.database');
        if ($db !== 'canonizer_testing') {
            throw new \RuntimeException("Mongo cleanup refused: database is '{$db}', expected 'canonizer_testing'.");
        }
    }

    protected function cleanMongoTestData(): void
    {
        $topics = array_values(array_unique(array_map('intval', $this->mongoTopicNums)));
        if (!$topics) {
            return;
        }
        $this->assertMongoIsTestingDatabase();
        Tree::whereIn('topic_id', $topics)->delete();
        Timeline::whereIn('topic_id', $topics)->delete();
        $this->mongoTopicNums = [];
    }

    protected function tearDown(): void
    {
        $this->cleanMongoTestData();
        parent::tearDown();
    }
}
