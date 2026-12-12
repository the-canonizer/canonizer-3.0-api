<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;

use App\Repository\Search\SearchSyncRepository;
use App\Services\Search\ElasticIndexDefinition;
use App\Services\Search\ElasticIndexGateway;
use Illuminate\Support\Collection;

class FakeElasticIndexGateway implements ElasticIndexGateway
{
    use DatabaseTransactions;

    public array $calls = [];
    public function __construct(public bool $exists = false, public int $count = 0) {}
    public function exists(string $index): bool { $this->calls[] = ['exists']; return $this->exists; }
    public function count(string $index): int { $this->calls[] = ['count']; return $this->count; }
    public function delete(string $index): void { $this->calls[] = ['delete']; }
    public function create(array $definition): void { $this->calls[] = ['create', $definition]; }
    public function bulk(array $body): array { $this->calls[] = ['bulk', $body]; return ['errors' => false]; }
    public function refresh(string $index): void { $this->calls[] = ['refresh']; }
    public function names(): array { return array_map(fn ($c) => $c[0], $this->calls); }
}

class ElasticImportCommandTest extends TestCase
{
    private FakeElasticIndexGateway $gateway;

    private function bind(bool $exists, int $count, $rows): void
    {
        $this->gateway = new FakeElasticIndexGateway($exists, $count);
        $this->app->instance(ElasticIndexGateway::class, $this->gateway);
        $repo = $this->createMock(SearchSyncRepository::class);
        if ($rows instanceof \Throwable) {
            $repo->method('syncAndFetch')->willThrowException($rows);
        } elseif ($rows === null) {
            $repo->expects($this->never())->method('syncAndFetch');
        } else {
            $repo->method('syncAndFetch')->willReturn($rows);
        }
        $this->app->instance(SearchSyncRepository::class, $repo);
    }

    private function nicknameRow(): array
    {
        return ['id' => 'nickname_1', 'type' => 'nickname', 'record_id' => 0, 'camp_num' => 0, 'topic_num' => 0,
            'statement_num' => 0, 'go_live_time' => 0, 'nick_name_id' => 0, 'support_count' => 0,
            'namespace' => '', 'link' => '', 'is_live' => 1, 'is_archive' => 0];
    }

    private function lockPath(): string
    {
        return storage_path('framework/elasticsearch_import.lock');
    }

    public function testSkipsWhenIndexHasDocuments()
    {
        $this->bind(true, 5, null);
        $this->artisan('elasticsearch:import')->expectsOutputToContain('Skipping')->assertExitCode(0);
        $this->assertNotContains('delete', $this->gateway->names());
        $this->assertNotContains('create', $this->gateway->names());
    }

    public function testForceRebuildsWhenIndexHasDocuments()
    {
        $this->bind(true, 5, collect([$this->nicknameRow()]));
        $this->artisan('elasticsearch:import', ['--force' => true])->assertExitCode(0);
        $names = $this->gateway->names();
        $this->assertContains('delete', $names);
        $this->assertLessThan(array_search('create', $names), array_search('delete', $names));
        $create = array_values(array_filter($this->gateway->calls, fn ($c) => $c[0] === 'create'))[0];
        $this->assertSame(ElasticIndexDefinition::create(), $create[1]);
        $this->assertSame(1, count(array_keys($names, 'bulk')));
    }

    public function testRunsWhenIndexMissing()
    {
        $this->bind(false, 0, collect([$this->nicknameRow()]));
        $this->artisan('elasticsearch:import')->assertExitCode(0);
        $this->assertContains('create', $this->gateway->names());
        $this->assertNotContains('delete', $this->gateway->names());
    }

    public function testRefusesConcurrentRun()
    {
        $this->bind(false, 0, null);
        @mkdir(dirname($this->lockPath()), 0775, true);
        $h = fopen($this->lockPath(), 'c');
        $this->assertTrue(flock($h, LOCK_EX | LOCK_NB));
        try {
            $this->artisan('elasticsearch:import', ['--force' => true])
                ->expectsOutputToContain('already running')->assertExitCode(0);
        } finally {
            flock($h, LOCK_UN);
            fclose($h);
        }
        $this->assertSame([], $this->gateway->calls);
    }

    public function testAbortsOnZeroRows()
    {
        $this->bind(true, 0, new Collection());
        $this->artisan('elasticsearch:import')->expectsOutputToContain('Aborting')->assertExitCode(0);
        $this->assertNotContains('delete', $this->gateway->names());
        $this->assertNotContains('create', $this->gateway->names());
    }

    public function testReleasesLockAfterFailure()
    {
        $this->bind(false, 0, new \RuntimeException('boom'));
        $this->artisan('elasticsearch:import')->assertExitCode(1);
        $h = fopen($this->lockPath(), 'c');
        $this->assertTrue(flock($h, LOCK_EX | LOCK_NB), 'lock should be free after a failed run');
        flock($h, LOCK_UN);
        fclose($h);
    }
}
