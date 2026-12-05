<?php

namespace Tests;

use Illuminate\Support\Facades\Route;
use OpenApi\Generator;
use Psr\Log\AbstractLogger;

/**
 * Milestone 8: the v1 tree/topic/timeline OpenAPI spec (app/Swagger/V1) generates,
 * documents every v1 route with request/response schemas and auth, and matches the routes.
 */
class OpenApiV1SpecTest extends TestCase
{
    private const POSTS = [
        '/v1/tree/store' => ['topic_num', 'asofdate', 'algorithm'],
        '/v1/tree/remove-sandbox-tree' => ['topic_numbers'],
        '/v1/tree/get' => ['topic_num', 'asofdate', 'algorithm'],
        '/v1/topic/getAll' => ['page_number', 'page_size', 'asofdate', 'algorithm', 'asof'],
        '/v1/timeline/store' => ['topic_num', 'algorithm'],
        '/v1/timeline/get' => ['topic_num', 'algorithm'],
    ];
    private const GETS = ['/v1/tree/all', '/v1/timeline/all'];
    private const PROTECTED = ['/v1/tree/store', '/v1/tree/remove-sandbox-tree', '/v1/timeline/store'];

    public static array $warnings = [];

    private function generate(): string
    {
        self::$warnings = [];
        $logger = new class extends AbstractLogger {
            public function log($level, \Stringable|string $message, array $context = []): void
            {
                if (in_array($level, ['debug', 'info'], true)) {
                    return;
                }
                OpenApiV1SpecTest::$warnings[] = "$level: $message";
            }
        };
        $openapi = (new Generator($logger))->generate([app_path('Swagger/V1')]);
        $this->assertNotNull($openapi);

        return $openapi->toJson();
    }

    private function spec(): array
    {
        return json_decode($this->generate(), true);
    }

    public function test_spec_generates_without_warnings(): void
    {
        $this->generate();
        $this->assertSame([], self::$warnings);
    }

    public function test_all_v1_paths_are_documented(): void
    {
        $paths = $this->spec()['paths'];
        foreach (array_keys(self::POSTS) as $p) {
            $this->assertArrayHasKey('post', $paths[$p] ?? [], $p);
        }
        foreach (self::GETS as $p) {
            $this->assertArrayHasKey('get', $paths[$p] ?? [], $p);
        }
    }

    public function test_post_paths_have_request_body_and_response_schemas(): void
    {
        $spec = $this->spec();
        foreach (self::POSTS as $p => $required) {
            $op = $spec['paths'][$p]['post'];
            $schema = $this->resolve($spec, $op['requestBody']['content']['application/json']['schema']);
            $this->assertEqualsCanonicalizing($required, $schema['required'] ?? [], $p);
        }
        foreach ($spec['paths'] as $p => $item) {
            foreach ($item as $op) {
                $ok = $this->resolveResponse($spec, $op['responses']['200']);
                $this->assertArrayHasKey('schema', $ok['content']['application/json'] ?? [], $p);
            }
        }
    }

    public function test_store_routes_declare_token_or_passport_security(): void
    {
        $spec = $this->spec();
        $this->assertArrayHasKey('serviceApiToken', $spec['components']['securitySchemes']);
        $this->assertArrayHasKey('passportBearer', $spec['components']['securitySchemes']);
        foreach ($spec['paths'] as $p => $item) {
            foreach ($item as $op) {
                if (in_array($p, self::PROTECTED, true)) {
                    $this->assertEquals([['serviceApiToken' => []], ['passportBearer' => []]], $op['security'], $p);
                    $this->assertArrayHasKey('401', $op['responses'], $p);
                } else {
                    $this->assertSame([], $op['security'], $p);
                }
            }
        }
    }

    public function test_documented_paths_match_registered_routes(): void
    {
        $registered = [];
        foreach (Route::getRoutes() as $route) {
            foreach ($route->methods() as $m) {
                $registered[strtolower($m).' /'.$route->uri()] = true;
            }
        }
        $count = 0;
        foreach ($this->spec()['paths'] as $p => $item) {
            foreach (array_keys($item) as $method) {
                $this->assertArrayHasKey("$method /api$p", $registered);
                $count++;
            }
        }
        $this->assertSame(8, $count);
    }

    public function test_published_json_is_current(): void
    {
        $file = public_path('canonizer_service.json');
        $this->assertFileExists($file);
        $this->assertEquals(json_decode($this->generate(), true), json_decode(file_get_contents($file), true),
            'Regenerate: php vendor/bin/openapi app/Swagger/V1 -o public/canonizer_service.json');
    }

    private function resolveResponse(array $spec, array $response): array
    {
        if (isset($response['$ref'])) {
            $name = substr($response['$ref'], strrpos($response['$ref'], '/') + 1);
            return $spec['components']['responses'][$name];
        }
        return $response;
    }

    private function resolve(array $spec, array $schema): array
    {
        if (isset($schema['$ref'])) {
            $name = substr($schema['$ref'], strrpos($schema['$ref'], '/') + 1);
            return $spec['components']['schemas'][$name];
        }
        return $schema;
    }
}
