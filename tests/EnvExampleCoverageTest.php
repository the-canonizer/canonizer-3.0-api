<?php

namespace Tests;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Milestone 6: .env.example documents every env() key read under app/ and holds no secrets.
 */
class EnvExampleCoverageTest extends TestCase
{
    private function envExample(): string
    {
        return file_get_contents(base_path('.env.example'));
    }

    public function test_every_env_key_read_in_app_is_in_env_example(): void
    {
        $keys = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path()));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            preg_match_all('/\benv\s*\(\s*[\'"]([A-Z0-9_]+)/', file_get_contents($file->getPathname()), $m);
            $keys = array_merge($keys, $m[1]);
        }
        $env = $this->envExample();
        $missing = array_values(array_filter(array_unique($keys), fn ($k) => !preg_match('/^' . $k . '=/m', $env)));
        $this->assertSame([], $missing, 'Keys read under app/ but missing from .env.example');
    }

    public function test_env_example_has_no_real_secrets(): void
    {
        $env = $this->envExample();
        $this->assertDoesNotMatchRegularExpression('/AKIA[0-9A-Z]{16}/', $env);
        foreach (['APP_KEY', 'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY', 'PASSPORT_MASTER_PASSWORD'] as $key) {
            $this->assertMatchesRegularExpression('/^' . $key . '=("")?\s*$/m', $env, "$key must be empty");
        }
    }

    public function test_removed_keys_absent(): void
    {
        $env = $this->envExample();
        foreach (['CS_GET_TIMELINE', 'CS_STORE_TIMELINE', 'CS_STORE_TREE', 'CS_APP_URL', 'API_APP_URL'] as $key) {
            $this->assertDoesNotMatchRegularExpression('/^' . $key . '=/m', $env, "$key should be gone");
        }
    }

    public function test_cors_middleware_retired(): void
    {
        $this->assertFalse(class_exists(\App\Http\Middleware\CorsMiddleware::class));
    }

    public function test_touched_code_reads_config_not_env(): void
    {
        foreach ([
            'app/Http/Controllers/Api/v1/TreeController.php' => 'QUEUE_NAME',
            'app/Services/Api/v1/TreeService.php' => 'REFERER_URL',
            'app/Services/Api/v1/TimelineService.php' => 'REFERER_URL',
            'app/Models/Algorithm.php' => 'ETHER_',
            'app/Helpers/Util.php' => 'CS_STORE_',
        ] as $file => $key) {
            $this->assertStringNotContainsString("env('$key", file_get_contents(base_path($file)), $file);
        }
    }

    public function test_empty_cs_cron_date_falls_back_to_today(): void
    {
        putenv('CS_CRON_DATE=');
        $_ENV['CS_CRON_DATE'] = $_SERVER['CS_CRON_DATE'] = '';
        try {
            $this->assertSame(strtotime(date('Y-m-d')), (new \App\Helpers\UtilHelper())->getCronRunDateString());
        } finally {
            putenv('CS_CRON_DATE');
            unset($_ENV['CS_CRON_DATE'], $_SERVER['CS_CRON_DATE']);
        }
    }
}
