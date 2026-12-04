<?php

namespace Tests;

use Illuminate\Support\Facades\Schema;

class CommandHistoriesMigrationTest extends TestCase
{
    public function test_command_histories_table_exists_with_columns(): void
    {
        $this->assertTrue(Schema::hasTable('command_histories'));
        $this->assertTrue(Schema::hasColumns('command_histories', [
            'id', 'name', 'parameters', 'error_output', 'started_at', 'finished_at',
        ]));
    }

    public function test_migration_is_idempotent(): void
    {
        $migration = require base_path('database/migrations/2026_12_04_000000_create_command_histories_table.php');
        $migration->up();
        $migration->up();
        $this->assertTrue(Schema::hasTable('command_histories'));
    }
}
