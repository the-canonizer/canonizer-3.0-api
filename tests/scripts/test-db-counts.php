<?php
// Build 3 M4: one-line key=value count snapshot of the TEST databases only.
// Usage: APP_ENV=testing MONGODB_DB=canonizer_testing php tests/scripts/test-db-counts.php
// Refuses (exit 1, no output to stdout) unless MySQL mysql_testing and Mongo are both 'canonizer_testing'.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.testing');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

const EXPECTED_DB = 'canonizer_testing';
$mongoDb = config('database.connections.mongodb.database');
$mysql = DB::connection('mysql_testing');
$mysqlDb = $mysql->getDatabaseName();
if ($mysqlDb !== EXPECTED_DB || $mongoDb !== EXPECTED_DB) {
    fwrite(STDERR, "test-db-counts refused: mysql_testing='{$mysqlDb}', mongodb='{$mongoDb}', expected '".EXPECTED_DB."'.\n");
    exit(1);
}

$out = [];
foreach (['topic', 'camp', 'person', 'nick_name', 'support', 'statement', 'news_feed', 'oauth_clients', 'oauth_access_tokens'] as $t) {
    $out[] = "$t=".$mysql->table($t)->count();
}
$out[] = 'trees='.App\Models\Tree::count();
$out[] = 'timelines='.App\Models\Timeline::count();
echo implode(' ', $out), "\n";
