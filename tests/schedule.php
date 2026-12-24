<?php
// What runs every minute costs one question while nothing waits, and still does its work when something does. Writes to a table in memory only.
// Run in a panel container, from a copy of this folder: timeout 120 php tests/schedule.php
declare(strict_types=1);

require '/app/vendor/autoload.php';
spl_autoload_register(static fn (string $c) => str_starts_with($c, 'ToolsforRust\\') && is_file($f = dirname(__DIR__).'/php/'.str_replace('\\', '/', substr($c, 13)).'.php') ? require $f : null);
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\{Bus, DB};

config(['database.connections.wire' => ['driver' => 'sqlite', 'database' => ':memory:'], 'database.default' => 'wire']);
$wrong = $asked = $queries = 0;
DB::listen(function () use (&$queries): void { $queries++; });
$is = function (string $name, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want).', got '.json_encode($got)."\n"; }
};
$ask = function (Closure $what) use (&$queries): array {
    Bus::fake();
    $queries = 0;
    $said = $what();

    return [$said, $queries, count(Bus::dispatched(ToolsforRust\Work::class))];
};
$then = fn (int $minutes): string => now()->subMinutes($minutes)->format('Y-m-d H:i:s');
DB::statement('create table rusttools_wipes (id integer primary key, server_id int, status text, tick int, updated_at text, created_at text)');
DB::statement('create table rusttools_plans (id integer primary key, server_id int, "on" int, next_at text)');
$wipe = fn (string $status, int $ago) => DB::table('rusttools_wipes')->insert(['server_id' => 1, 'status' => $status, 'tick' => 0, 'updated_at' => $then($ago), 'created_at' => $then($ago)]);
$plan = fn (int $on, int $in) => DB::table('rusttools_plans')->insert(['server_id' => 1, 'on' => $on, 'next_at' => now()->addMinutes($in)->format('Y-m-d H:i:s')]);

$wipe('done', 60);
$plan(0, 5);
$plan(1, 3000);
$is('nothing waits: one question, nothing queued', [1, 0], array_slice($ask(fn () => ToolsforRust\Clock::tick()), 1));
$plan(1, 600);
$is('a plan within a day is looked at', true, ToolsforRust\Clock::waits());
DB::table('rusttools_plans')->delete();
$wipe('running', 10);
$is('a wipe that got lost, as after a restart, is queued again', 1, $ask(fn () => ToolsforRust\Clock::tick())[2]);
DB::statement('drop table rusttools_wipes');
$is('without its tables: nothing, and no fault', false, ToolsforRust\Clock::waits());

echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
