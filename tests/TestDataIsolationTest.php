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

    /** Build 3 M4: a real tree/store write for a topic created in the test leaves no Mongo docs. */
    public function test_tree_store_leaves_no_mongo_docs_for_topic(): void
    {
        $n = random_int(800000, 849999);
        config(['services.canonizer.api_token' => 'isolation-token']);
        $topic = \App\Models\Topic::factory()->create(['topic_num' => $n]);
        try {
            $this->withHeaders(['X-Api-Token' => 'isolation-token'])->json('POST', '/api/v1/tree/store', [
                'topic_num' => $topic->topic_num, 'asofdate' => time(), 'algorithm' => 'blind_popularity', 'update_all' => 0,
            ]);
            $this->assertContains($n, $this->mongoTopicNums, 'topics created via the model are auto-registered');
            $this->cleanMongoTestData();
            $this->assertSame(0, Tree::where('topic_id', $n)->count());
        } finally {
            Tree::where('topic_id', $n)->delete();
            \App\Models\Timeline::where('topic_id', $n)->delete();
            $topic->delete();
        }
    }

    /** Build 3 M4: ClientTokenReproductionTest used to leave one oauth_clients row per run. */
    public function test_client_token_test_leaves_no_oauth_client(): void
    {
        $count = fn () => \Illuminate\Support\Facades\DB::table('oauth_clients')->where('name', 'Test Client Credentials')->count();
        $before = $count();
        $out = $this->runPhp([base_path('vendor/bin/phpunit'), '--filter', 'testClientTokenWithNewClient', base_path('tests/ClientTokenReproductionTest.php')]);
        $this->assertSame(0, $out['code'], $out['output']);
        $this->assertSame($before, $count(), 'ClientTokenReproductionTest left an oauth client behind');
    }

    /** Build 3 M4: the count snapshot refuses a non-testing database and prints nothing. */
    public function test_count_script_refuses_non_testing_db(): void
    {
        $out = $this->runPhp([base_path('tests/scripts/test-db-counts.php')], ['APP_ENV' => 'testing', 'MONGODB_DB' => 'canonizer']);
        $this->assertSame(1, $out['code']);
        $this->assertSame('', $out['stdout']);
        $ok = $this->runPhp([base_path('tests/scripts/test-db-counts.php')], ['APP_ENV' => 'testing', 'MONGODB_DB' => 'canonizer_testing']);
        $this->assertSame(0, $ok['code'], $ok['output']);
        $this->assertMatchesRegularExpression('/^topic=\d+ .*oauth_access_tokens=\d+ trees=\d+ timelines=\d+$/', trim($ok['stdout']));
    }

    /** Build 3 M4 guard: every test file that writes trees or timelines uses CleansMongoTestData. */
    public function test_every_mongo_writer_uses_cleanup_trait(): void
    {
        $missing = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('tests'))) as $f) {
            if (!str_ends_with($f->getFilename(), 'Test.php')) {
                continue;
            }
            $src = file_get_contents($f->getPathname());
            if (preg_match('#api/v1/(tree|timeline)/store|\bTree::create\(|\bTimeline::create\(#', $src)
                && !str_contains($src, 'use CleansMongoTestData')) {
                $missing[] = $f->getFilename();
            }
        }
        sort($missing);
        $this->assertSame([], $missing, 'Tree/timeline writers without CleansMongoTestData');
    }

    private function runPhp(array $args, array $env = []): array
    {
        $p = new \Symfony\Component\Process\Process(array_merge([PHP_BINARY], $args), base_path(), $env ?: null, null, 300);
        $p->run();
        return ['code' => $p->getExitCode(), 'stdout' => $p->getOutput(), 'output' => $p->getOutput().$p->getErrorOutput()];
    }
}
