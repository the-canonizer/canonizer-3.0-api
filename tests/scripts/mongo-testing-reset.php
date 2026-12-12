<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.testing');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = config('database.connections.mongodb.database');
if ($db !== 'canonizer_testing') { fwrite(STDERR, "refuse: $db\n"); exit(1); }
$m = Illuminate\Support\Facades\DB::connection('mongodb');
echo "before trees=", App\Models\Tree::count(), " timelines=", App\Models\Timeline::count(), "\n";
if (($argv[1] ?? '') === 'drop') { $m->getMongoDB()->drop(); echo "dropped $db\n"; }
echo "after trees=", App\Models\Tree::count(), "\n";
