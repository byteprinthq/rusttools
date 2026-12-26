<?php

// A server and an egg of our own on the real panel and a real node, for panel.php, hard.php and start.sh. The server is rust.py, which only
// pretends to be the game. Whatever begins with rustt-, "Rust test" and the settings of this extension are ours and go away at the end.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;
use ToolsforRust\Clock;
use ToolsforRust\Plan;
use ToolsforRust\Wipe;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class
{
    public function handle($request, $next)
    {
        return $next($request);
    }
});

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want, JSON_UNESCAPED_UNICODE), ', got ', json_encode($got, JSON_UNESCAPED_UNICODE), "\n";
    }
};
$last = null;
$ask = function (?User $user, string $method, string $path, array $body = []) use ($app, $kernel, &$last, &$server): int {
    $app->forgetScopedInstances();
    // "!/files/list" is a route of the panel itself.
    $path = str_starts_with($path, '!') ? substr($path, 1) : "/extensions/rusttools$path";
    $request = Request::create("/api/client/servers/$server->uuid$path", $method, $method === 'GET' ? $body : [], server: ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'], content: $method === 'GET' ? null : json_encode($body));
    $app->instance('request', $request);
    $app['auth']->forgetGuards();
    if ($user) {
        $app['auth']->guard('web')->setUser($user->fresh());
    }
    $last = $kernel->handle($request);
    if ($last->getStatusCode() >= 500) {
        echo "$path: ", substr((string) $last->getContent(), 0, 700), "\n";
    }

    return $last->getStatusCode();
};
$json = function (?string $key = null) use (&$last): mixed {
    return data_get(json_decode((string) $last->getContent(), true), $key);
};
$until = function (callable $good, int $seconds = 60): bool {
    for ($end = time() + $seconds; time() < $end; usleep(500_000)) {
        if ($good()) {
            return true;
        }
    }

    return false;
};

$clean = function (): void {
    foreach (Server::query()->where('name', 'Rust test')->get() as $old) {
        app(DeletesServers::class)->withForce()->delete($old);
    }
    $egg = Egg::query()->where('name', 'Rust test egg')->first();
    if ($egg !== null) {
        EggVariable::query()->where('egg_id', $egg->id)->delete();
        $egg->delete();
    }
    User::query()->where('username', 'like', 'rustt-%')->delete();
    Allocation::query()->where('ip_alias', 'rustt-test')->delete();
    Node::query()->where('name', 'rustt-dead')->delete();
};
if (($argv[1] ?? '') === 'clean') {
    $clean();
    exit("Cleaned.\n");
}
if (($argv[1] ?? '') === 'child') {
    // Another process, for two things at the same second: child <second> <user> <method> <path> <body>, or child <second> tick
    $server = Server::query()->where('name', 'Rust test')->firstOrFail();
    $user = ($argv[3] ?? '') === 'tick' ? null : User::query()->where('username', $argv[3])->firstOrFail();
    @time_sleep_until((float) $argv[2]);
    if ($user === null) {
        Clock::tick();
        exit("0\n");
    }
    exit($ask($user, $argv[4], $argv[5], json_decode($argv[6], true))."\n");
}
$clean();

$admin = User::query()->where('username', 'admin')->firstOrFail();
$person = fn (string $name): User => User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => "rustt-$name", 'email' => "rustt-$name@example.test", 'name_first' => 'Rust', 'name_last' => $name, 'password' => Str::random(60), 'language' => 'en', 'root_admin' => false]);
[$full, $viewer, $stranger] = [$person('full'), $person('viewer'), $person('stranger')];
$egg = Egg::query()->where('name', 'Test game')->firstOrFail()->replicate();
$egg->forceFill(['uuid' => (string) Str::uuid(), 'name' => 'Rust test egg', 'description' => 'A pretended server of the game.', 'docker_images' => ['Test' => '~byteprint-rust-test:1'],
    'startup' => 'python rust.py +server.identity "rust" +server.hostname "{{HOSTNAME}}" +server.maxplayers {{MAX_PLAYERS}} +server.worldsize "{{WORLD_SIZE}}" +server.seed "{{WORLD_SEED}}" +server.levelurl "{{MAP_URL}}" +rust.game RustDedicated',
    'script_install' => "#!/bin/bash
",
    'config_startup' => '{"done": "Server startup complete"}', 'config_stop' => 'quit'])->save();
foreach ([['HOSTNAME', 'A Rust Server', 'required|string|max:60', true], ['MAX_PLAYERS', '40', 'required|integer', false], ['WORLD_SIZE', '3000', 'required|integer', true], ['WORLD_SEED', '', 'nullable|string', true], ['MAP_URL', '', 'nullable|url', true], ['FRAMEWORK', 'oxide', 'required|in:vanilla,oxide,carbon', true]] as [$name, $value, $rules, $free]) {
    EggVariable::query()->forceCreate(['egg_id' => $egg->id, 'name' => $name, 'description' => '', 'env_variable' => $name, 'default_value' => $value, 'user_viewable' => true, 'user_editable' => $free, 'rules' => $rules]);
}
$place = Allocation::query()->forceCreate(['node_id' => Node::query()->value('id'), 'ip' => '127.0.0.1', 'ip_alias' => 'rustt-test', 'port' => 47871]);
$server = null;
$done = function () use (&$wrong, &$asked, &$settled, $clean, $argv): never {
    DB::table('extension_settings')->where('extension', 'rusttools')->delete();
    $settled === [] || Extensions::settings('rusttools')->setMany($settled);
    ($argv[1] ?? '') === 'keep' || $clean();
    echo $wrong === 0 ? "All $asked right.\n" : "$wrong of $asked wrong.\n";
    exit($wrong === 0 ? 0 : 1);
};
// Not a name the tests use for something of theirs: what stands in it is written into the panel at the end.
$settled = Extensions::settings('rusttools')->all();
// Whatever the panel has set, the tests count from what the extension comes with.
Extensions::settings('rusttools')->setMany(['copies' => 2, 'days' => 30]);
set_exception_handler(function (Throwable $problem) use (&$wrong, $done): void {
    echo $problem, "\n";
    $wrong++;
    $done();
});
$server = app(CreatesServers::class)->create(['name' => 'Rust test', 'description' => '', 'owner_id' => $admin->id, 'egg_id' => $egg->id, 'image' => '~byteprint-rust-test:1', 'startup' => $egg->startup,
    'environment' => ['HOSTNAME' => 'A Rust Server', 'MAX_PLAYERS' => '40', 'WORLD_SIZE' => '3000', 'WORLD_SEED' => '4242', 'MAP_URL' => '', 'FRAMEWORK' => 'oxide'],
    'memory' => 256, 'swap' => 0, 'disk' => 500, 'io' => 500, 'cpu' => 100, 'database_limit' => 0, 'allocation_limit' => 1, 'backup_limit' => 3, 'allocation_id' => $place->id]);
$settings = Extensions::settings('rusttools');

$until(fn (): bool => $server->fresh()->status === null, 90);
$server = $server->fresh();
$is('installed', null, $server->status);
$files = Daemon::server($server)->files();
$files->putContent('/rust.py', (string) file_get_contents(__DIR__.'/rust.py'));
$files->createDirectory('steamapps', '/');
$files->putContent('/steamapps/game.bin', str_repeat('big ', 1000));
$names = function (string $folder) use ($files): array {
    $names = array_column(rescue(fn () => $files->getDirectory($folder), [], false), 'name');
    sort($names);

    return $names;
};
// Two plugins that offer permissions.
$giveRights = function (string $folder) use ($files): void {
    foreach (['Kits' => ['kits.admin', 'kits.vip'], 'Vanish' => ['vanish.allow']] as $name => $rights) {
        $files->putContent("$folder/$name.cs", "[Info(\"$name\", \"Me\", \"1.0.0\")]\n[Description(\"Offers permissions\")]\nclass $name { void Init() { ".implode(' ', array_map(fn ($right) => "permission.RegisterPermission(\"$right\", this);", $rights)).' } }');
    }
};
$state = fn (): string => (string) (json_decode((string) json_encode(Daemon::server($server)->details()), true)['state'] ?? '');
$told = fn (): array => explode("\n", trim((string) rescue(fn () => $files->getContent('/commands.txt'), '', false)));
foreach ([[$full, ['control.console', 'control.start', 'control.stop', 'backup.create', 'backup.delete', 'file.read', 'file.read-content', 'file.create', 'file.update', 'file.delete', 'startup.update', ...array_map(fn ($r) => "ext.rusttools.$r", ['view', 'wipe', 'plugins', 'permissions', 'settings', 'people', 'quick', 'bodies', 'addresses', 'events', 'updates'])]], [$viewer, ['file.read', 'ext.rusttools.view']]] as [$user, $rights]) {
    Subuser::query()->forceCreate(['user_id' => $user->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect', ...$rights]]);
}
