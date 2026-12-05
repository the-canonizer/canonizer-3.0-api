<?php

namespace App\Services\Search;

use App\Helpers\ElasticSearch;
use RuntimeException;

class ElasticClientGateway implements ElasticIndexGateway
{
    private $client = null;

    private function client()
    {
        if ($this->client === null) {
            $this->client = (new ElasticSearch())->elasticsearchClient;
            if ($this->client === null) {
                throw new RuntimeException('Elasticsearch client is not available.');
            }
        }
        return $this->client;
    }

    private static function asArray($response): array
    {
        return is_array($response) ? $response : $response->asArray();
    }

    public function exists(string $index): bool
    {
        $response = $this->client()->indices()->exists(['index' => $index]);
        return is_bool($response) ? $response : $response->asBool();
    }

    public function count(string $index): int
    {
        return (int) (self::asArray($this->client()->count(['index' => $index]))['count'] ?? 0);
    }

    public function delete(string $index): void
    {
        $this->client()->indices()->delete(['index' => $index]);
    }

    public function create(array $definition): void
    {
        $this->client()->indices()->create($definition);
    }

    public function bulk(array $body): array
    {
        return self::asArray($this->client()->bulk(['body' => $body]));
    }

    public function refresh(string $index): void
    {
        $this->client()->indices()->refresh(['index' => $index]);
    }
}
