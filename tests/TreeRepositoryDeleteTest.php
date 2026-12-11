<?php

namespace Tests;

use App\Models\Tree;
use App\Repository\Tree\TreeRepository;

/** Build 2, milestone 1 (audit S3): deleteTreesByTopic against MongoDB. */
class TreeRepositoryDeleteTest extends TestCase
{
    private const A = 999999911;
    private const B = 999999912;

    protected function setUp(): void
    {
        parent::setUp();
        try {
            Tree::whereIn('topic_id', [self::A, self::B])->delete();
        } catch (\Throwable $e) {
            $this->markTestSkipped('MongoDB unreachable: ' . $e->getMessage());
        }
    }

    protected function tearDown(): void
    {
        Tree::whereIn('topic_id', [self::A, self::B])->delete();
        parent::tearDown();
    }

    public function test_delete_trees_by_topic_only_removes_that_topic(): void
    {
        Tree::create(['topic_id' => self::A, 'algorithm_id' => 'blind_popularity', 'as_of_date' => 1]);
        Tree::create(['topic_id' => self::A, 'algorithm_id' => 'mind_experts', 'as_of_date' => 1]);
        Tree::create(['topic_id' => self::B, 'algorithm_id' => 'blind_popularity', 'as_of_date' => 1]);

        $deleted = app(TreeRepository::class)->deleteTreesByTopic(self::A);

        $this->assertSame(2, $deleted);
        $this->assertSame(0, Tree::where('topic_id', self::A)->count());
        $this->assertSame(1, Tree::where('topic_id', self::B)->count());
    }
}
