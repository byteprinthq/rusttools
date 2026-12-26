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
DB::statement('create table rusttools_wipes (id integer primary key, server_id int, status text, kept int, tick int, updated_at text, created_at text)');
DB::statement('create table rusttools_desks (server_id integer primary key, figures int, restart text, plugins text, looked_at text)');
DB::statement('create table rusttools_figures (server_id int, day text)');
DB::statement('create table rusttools_people (server_id int, last int)');
DB::statement('create table rusttools_plans (id integer primary key, server_id int, "on" int, next_at text)');
$wipe = fn (string $status, int $ago) => DB::table('rusttools_wipes')->insert(['server_id' => 1, 'status' => $status, 'tick' => 0, 'updated_at' => $then($ago), 'created_at' => $then($ago)]);
$plan = fn (int $on, int $in) => DB::table('rusttools_plans')->insert(['server_id' => 1, 'on' => $on, 'next_at' => now()->addMinutes($in)->format('Y-m-d H:i:s')]);

// The jobs as the installed extension gives them to the scheduler of the panel: with nothing set up none of them starts, and each asks one question.
$app->make(Illuminate\Contracts\Console\Kernel::class)->all();
$jobs = collect($app->make(Illuminate\Console\Scheduling\Schedule::class)->events())->filter(fn ($job): bool => str_starts_with((string) $job->description, 'rusttools:'))->keyBy('description');
$starts = fn (): array => $jobs->map(fn ($job): bool => $job->filtersPass($app))->sortKeys()->all();
is_dir(ToolsforRust\Pictures::folder()) && glob(ToolsforRust\Pictures::folder().'/*') !== [] && $jobs->forget('rusttools:old');
$none = array_fill_keys($jobs->keys()->sort()->all(), false);
$is('our jobs are there', true, $jobs->count() >= 2);
$queries = 0;
$is('with nothing set up none starts', [$none, true], [$starts(), $queries <= $jobs->count()]);
DB::table('rusttools_desks')->insert(['server_id' => 1, 'figures' => 0]);
$is('nor with everything switched off again', $none, $starts());
DB::table('rusttools_desks')->update(['figures' => 1]);
$is('figures wake the clock', true, $starts()['rusttools:clock']);
DB::table('rusttools_desks')->update(['looked_at' => $then(1)]);
$is('and not every minute', $none, $starts());
DB::table('rusttools_desks')->delete();

$wipe('done', 60);
$plan(0, 5);
$plan(1, 3000);
$is('nothing waits: nothing queued', [2, 0], array_slice($ask(fn () => ToolsforRust\Clock::tick()), 1));
$plan(1, 600);
$is('a plan within a day is looked at', [true, true], [ToolsforRust\Clock::waits(), ToolsforRust\Clock::due()]);
DB::table('rusttools_plans')->delete();
$wipe('running', 10);
$is('a wipe that got lost, as after a restart, is queued again', 1, $ask(fn () => ToolsforRust\Clock::tick())[2]);
DB::statement('drop table rusttools_wipes');
$is('without its tables: nothing, and no fault', [false, false, false], [ToolsforRust\Clock::waits(), ToolsforRust\Clock::due(), ToolsforRust\Clock::kept()]);

echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
