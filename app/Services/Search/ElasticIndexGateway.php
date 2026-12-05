<?php

namespace App\Services\Search;

/** The index operations the import command needs; lets tests run without a cluster. */
interface ElasticIndexGateway
{
    public function exists(string $index): bool;

    public function count(string $index): int;

    public function delete(string $index): void;

    public function create(array $definition): void;

    public function bulk(array $body): array;

    public function refresh(string $index): void;
}
