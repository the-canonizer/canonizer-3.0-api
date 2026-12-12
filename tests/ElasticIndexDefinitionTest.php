<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;

use App\Helpers\ElasticSearch;
use App\Services\Search\ElasticIndexDefinition;
use ReflectionClass;

class ElasticIndexDefinitionTest extends TestCase
{
    use DatabaseTransactions;

    private function props(): array
    {
        return ElasticIndexDefinition::create()['body']['mappings']['properties'];
    }

    public function testDefinitionHasArchiveAndBreadcrumbText()
    {
        $p = $this->props();
        $this->assertSame('canonizer_elastic_search', ElasticIndexDefinition::create()['index']);
        $this->assertSame('boolean', $p['is_archive']['type']);
        $this->assertSame('text', $p['breadcrumb_data']['type']);
        $this->assertArrayNotHasKey('breadcrumb', $p);
    }

    public function testTypeHasKeywordSubfield()
    {
        $p = $this->props();
        $this->assertSame('keyword', $p['type']['type']);
        $this->assertSame('keyword', $p['type']['fields']['keyword']['type']);
    }

    public function testHelperIndexNameMatchesDefinition()
    {
        $this->assertSame(ElasticIndexDefinition::NAME, ElasticSearch::$indexName);
    }

    public function testEnsureIndexExistsUsesSharedDefinition()
    {
        $r = new ReflectionClass(ElasticSearch::class);
        $flag = $r->getProperty('indexChecked');
        $flag->setAccessible(true);
        $flag->setValue(null, false);

        $indices = new class {
            public array $created = [];
            public function exists($p) { return false; }
            public function create($p) { $this->created[] = $p; }
        };
        $client = new class($indices) {
            public function __construct(public $i) {}
            public function indices() { return $this->i; }
        };

        ElasticSearch::ensureIndexExists($client);
        $flag->setValue(null, false);

        $this->assertCount(1, $indices->created);
        $this->assertSame(ElasticIndexDefinition::create(), $indices->created[0]);
    }
}
