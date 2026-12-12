<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->loadEnvironmentFrom('.env.testing');
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
$c = DB::connection('mysql_testing');
foreach (['topic','camp','person','nick_name','support','oauth_clients'] as $t) echo "$t=", $c->table($t)->count(), " ";
echo "trees=", App\Models\Tree::count(), " timelines=", App\Models\Timeline::count(), "\n";
