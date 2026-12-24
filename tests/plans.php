<?php
// With Plans: what this extension does with a stand-in for \Plans\Plans. Writes nothing, needs no node.
// Run in a panel container, from a copy of this folder: php tests/plans.php
declare(strict_types=1);

require '/app/vendor/autoload.php';
spl_autoload_register(static fn (string $c) => str_starts_with($c, 'ToolsforRust\\') && is_file($f = dirname(__DIR__).'/php/'.str_replace('\\', '/', substr($c, 13)).'.php') ? require $f : null);
// The stand-in stands before the panel starts, so that an installed Plans is never asked. Without Plans = not enabled.
eval('namespace Plans; class Plans { public static function open($e, $s): bool { return $GLOBALS["open"]; } public static function limit($e, $s, $k): mixed { return $GLOBALS["wire"][$k] ?? null; } }');
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$GLOBALS['enabled'] = [];
$app->instance(Pterodactyl\Services\Extensions\ExtensionRepository::class, new class extends Pterodactyl\Services\Extensions\ExtensionRepository
{
    public function __construct() {}
    public function enabled(): Illuminate\Support\Collection { return collect($GLOBALS['enabled']); }
    // The settings of the owner are not under test: every setting has its default.
    public function settings(string $id): Pterodactyl\Services\Extensions\ExtensionSettings { return new Pterodactyl\Services\Extensions\ExtensionSettings('wire-none'); }
});

$wrong = $asked = 0;
$is = function (string $name, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) { $wrong++; echo "WRONG $name: wanted ".json_encode($want).', got '.json_encode($got)."\n"; }
};
$server = new Pterodactyl\Models\Server;
$server->forceFill(['id' => 987654321, 'uuid' => '00000000-0000-4000-8000-00000000wire', 'egg_id' => 1]);
/** Plans is installed from here on, saying what is given here. */
$plans = function (array $plan = [], bool $open = true): void {
    $GLOBALS['enabled'] = ['plans' => true];
    $GLOBALS['wire'] = $plan;
    $GLOBALS['open'] = $open;
};
$defaults = json_decode((string) file_get_contents(dirname(__DIR__).'/plans.json'), true)['limits'];
use Illuminate\Support\Facades\DB;
use ToolsforRust\{Alone, Allowed, Limits, Refused};

$is('without Plans: no limit of wipes', 0, Limits::wipes($server));
$is('without Plans: twenty plans', 20, Limits::plans($server));
$is('without Plans: plugins', true, Limits::plugins($server));
foreach ($defaults as $key => $one) { $is("without Plans the default of plans.json: $key", $one['default'], Allowed::limit($server, $key, $one['default'])); }

$plans(['wipes' => 2, 'plans' => 1, 'plugins' => false]);
$is('two a day', 2, Limits::wipes($server));
$is('one plan', 1, Limits::plans($server));
$is('plugins closed', false, Limits::plugins($server));
$plans(['plans' => 0]);
$is('no new plans', 0, Limits::plans($server));

// The count of a day, on a table of its own in memory: nothing of the panel is written.
config(['database.connections.wire' => ['driver' => 'sqlite', 'database' => ':memory:'], 'database.default' => 'wire']);
DB::statement('create table rusttools_wipes (id integer primary key, server_id int, kind text, status text, due_at text)');
$wipe = fn (string $kind, string $status, int $hours) => DB::table('rusttools_wipes')->insert(['server_id' => $server->id, 'kind' => $kind, 'status' => $status, 'due_at' => now()->subHours($hours)->format('Y-m-d H:i:s')]);
$wipe('map', 'done', 1);
$wipe('all', 'failed', 2);
$wipe('back', 'done', 1);
$wipe('map', 'cancelled', 1);
$wipe('map', 'skipped', 1);
$wipe('map', 'done', 30);
$is('only real wipes of the last day count', 2, Limits::wiped($server));
$plans(['wipes' => 3]);
$is('one left', false, Limits::full($server));
$wipe('both', 'running', 0);
$is('full', true, Limits::full($server));
$plans(['wipes' => 1]);
$is('lowered below what was done', true, Limits::full($server));
$plans(['wipes' => 0]);
$is('0 is no limit', false, Limits::full($server));

$code = fn (string $file): string => (string) file_get_contents(dirname(__DIR__)."/php/$file");
$is('the button counts behind the lock', 1, preg_match('/function now\(.*?->alone\(\$server, function.*?Limits::full.*?Clock::begin/s', $code('WipesController.php')));
$is('plans are counted behind the lock', 1, preg_match('/function store\(.*?Alone::on.*?Limits::plans.*?->save/s', $code('WipesController.php')));
$is('the clock asks before it starts', 1, preg_match('/Allowed::open\(\$server\).*?Limits::full\(\$server\).*?self::begin/s', $code('Clock.php')));
$is('plugins are refused for every route of theirs', 1, preg_match("/\['plugins', 'permissions'\].*?Limits::plugins/s", $code('Guards.php')));
$got = Alone::on($server->id, function () use ($server): string {
    try { Alone::on($server->id, fn () => null, 0); return 'ran'; } catch (Refused $no) { return $no->getMessage(); }
});
$is('two at once', 'other', $got);

echo "$asked asked, $wrong wrong\n";
exit($wrong ? 1 : 0);
