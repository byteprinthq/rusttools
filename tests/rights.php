<?php

// Every route with exactly the rights it needs, and once without each of them; and words that try to become a command of the game.
// On the real panel with a real node; the game is only pretended (rust.py). docker exec <panel> php /tmp/rustt/tests/rights.php [keep]
declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Subuser;
use ToolsforRust\Plan;
use ToolsforRust\Wipe;

require __DIR__.'/setup.php';

// Several hundred questions in a minute are too many for one person of a panel, and this one asks them.
foreach ([Illuminate\Routing\Middleware\ThrottleRequests::class, Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class] as $limit) {
    $app->bind($limit, fn () => new class
    {
        public function handle($request, $next)
        {
            return $next($request);
        }
    });
}

try {
    $alma = '76561198000000001';
    $benno = '76561198000000002';
    Daemon::server($server)->power('start');
    $is('up', true, $until(fn (): bool => $state() === 'running'));
    $giveRights('/oxide/plugins');
    sleep(3);
    $is('helper', 200, $ask($admin, 'POST', '/helper'));
    $ask($admin, 'GET', '/wipes/look');
    $seen = collect($json('kinds'))->flatMap(fn (array $kind): array => array_column($kind['files'], 'name'))->all();
    $wants = ['seen' => $seen, 'kind' => 'map', 'kinds' => ['world', 'paths', 'signs'], 'others' => [], 'data' => [], 'map' => ['mode' => 'keep'], 'minutes' => [], 'text' => '', 'backup' => false, 'start' => true];
    $is('a wipe to go back from', 202, $ask($admin, 'POST', '/wipes', $wants));
    $old = Wipe::query()->where('server_id', $server->id)->latest('id')->firstOrFail();
    $is('done', true, $until(fn (): bool => $old->fresh()->status === 'done', 120));
    sleep(4);
    $rule = ['type' => 'weekly', 'zone' => 'UTC', 'time' => gmdate('H:i', time() - 7200), 'weekday' => (int) gmdate('w')];
    $is('a plan', 200, $ask($admin, 'POST', '/plans', ['on' => true, 'rule' => $rule] + $wants));
    $plan = (int) $json('plan.id');
    $ask($admin, 'GET', '/plugins/Kits/config');
    $config = $json();

    $moves = ['wipe', 'control.stop', 'control.start', 'file.read', 'file.create', 'file.update', 'file.delete'];
    $restart = ['on' => false, 'what' => ['game'], 'when' => 'now', 'time' => null, 'zone' => null, 'minutes' => [], 'text' => '', 'apart' => 6];
    $body = ['bodies', 'control.console'];
    $needs = [
        ['GET', '/here', [], ['view']], ['GET', '/wipes', [], ['view']], ['GET', '/wipes/look', [], ['wipe', 'file.read']], ['GET', "/wipes/$old->id/back", [], ['wipe', 'file.read']],
        ['POST', '/plans/preview', ['rule' => $rule], null], ['GET', "/plans/$plan/look", [], ['view', 'file.read']],
        ['GET', '/state', [], ['view']], ['GET', '/state/now', [], ['view', 'control.console']], ['GET', '/figures', [], ['view']], ['PUT', '/figures', ['on' => false], ['updates', 'control.console']],
        ['GET', '/updates', [], ['view', 'file.read']], ['PUT', '/updates', ['restart' => $restart], ['updates', 'control.stop', 'control.start']],
        ['PUT', '/updates', ['restart' => ['minutes' => [5], 'text' => 'x'] + $restart], ['updates', 'control.stop', 'control.start', 'control.console']],
        ['PUT', '/updates', ['plugins' => ['on' => false, 'time' => '05:00', 'zone' => 'UTC']], ['updates', 'plugins', 'file.read', 'file.create', 'file.update', 'control.console']],
        ['GET', '/known', [], ['people', 'file.read', 'file.read-content']], ['POST', '/known', [], ['people', 'control.console']], ['GET', "/known/$alma", [], ['people', 'file.read', 'file.read-content']],
        ['GET', "/known/$alma/now", [], ['people', 'control.console']], ['GET', '/items', [], ['bodies', 'control.console', 'file.read']], ['GET', '/map', [], ['people', 'control.console']],
        ['POST', "/known/$alma", ['do' => 'message', 'text' => 'Hi'], ['people', 'control.console']], ['POST', "/known/$alma", ['do' => 'mute'], ['people', 'control.console']], ['POST', "/known/$alma", ['do' => 'unmute'], ['people', 'control.console']],
        ...array_map(fn (array $one): array => ['POST', "/known/$alma", $one, $body], [['do' => 'heal'], ['do' => 'feed'], ['do' => 'water'], ['do' => 'hurt', 'amount' => 1], ['do' => 'to', 'to' => $benno], ['do' => 'place', 'x' => 1, 'z' => 1],
            ['do' => 'give', 'item' => 'wood', 'amount' => 1], ['do' => 'take', 'uid' => '13', 'amount' => 1], ['do' => 'empty', 'part' => 'belt'], ['do' => 'kill']]),
        ['POST', '/plugins/about', ['names' => ['Kits']], null], ['GET', '/plugins', [], ['view', 'file.read']], ['GET', '/plugins/loaded', [], ['view', 'control.console']], ['GET', '/plugins/Kits/config', [], ['plugins', 'file.read', 'file.read-content']],
        ['POST', '/plugins/Kits/config/show', ['sum' => $config['sum']], ['plugins', 'file.read', 'file.read-content']], ['GET', '/plugins/Kits/saving', [], ['plugins']],
        ['PUT', '/plugins/Kits/config', ['text' => $config['text'], 'sum' => $config['sum'], 'now' => false], ['plugins', 'file.read', 'file.read-content', 'file.update']],
        ['POST', '/plugins/Kits/tell', ['do' => 'reload'], ['plugins', 'control.console']], ['DELETE', '/plugins/Vanish', [], ['plugins', 'file.read', 'file.update', 'file.delete']],
        ['POST', '/plugins/Vanish/back', [], ['plugins', 'file.read', 'file.create', 'file.update']], ['POST', '/plugins/Vanish/install', [], ['plugins', 'file.read', 'file.create', 'file.update']], ['GET', '/plugins/search', ['words' => 'x'], ['plugins']],
        ['POST', '/helper', [], ['plugins', 'file.read', 'file.create', 'file.update']], ['DELETE', '/helper', [], ['plugins', 'file.read', 'file.delete']], ['PUT', '/framework', ['value' => 'carbon'], ['plugins', 'startup.update', 'file.delete']],
        ['GET', '/rights', [], ['permissions', 'control.console']], ['GET', '/rights/default', [], ['permissions', 'control.console']], ['POST', '/rights', ['do' => 'add', 'group' => 'friends'], ['permissions', 'control.console']],
        ['GET', '/settings', [], ['settings', 'file.read', 'file.read-content']], ['PUT', '/settings', ['values' => ['server.pve' => 'true']], ['settings', 'file.read', 'file.read-content', 'file.create', 'file.update']],
        ['PUT', '/settings', ['values' => ['server.hostname' => 'New']], ['settings', 'file.read', 'file.read-content', 'file.create', 'file.update', 'startup.update']], ['POST', '/settings/reload', [], ['settings', 'control.console']],
        ['GET', '/people', [], ['people', 'file.read', 'file.read-content']], ['GET', '/people/online', [], ['people', 'control.console']], ...array_map(fn (string $do): array => ['POST', '/people', ['do' => $do, 'id' => $benno], ['people', 'control.console']], ['kick', 'ban', 'unban', 'owner', 'moderator', 'nothing']),
        ...array_map(fn (string $do): array => ['POST', '/quick', ['do' => $do, 'text' => 'x'], ['quick', 'control.console']], ['save', 'say', 'day', 'night']), ...array_map(fn (string $do): array => ['POST', '/events', ['do' => $do], ['events', 'control.console']], ['heli', 'airdrop', 'cargo']),
        // What takes a while or changes the plans comes last.
        ['PUT', "/plans/$plan", ['on' => true, 'rule' => $rule] + $wants, $moves], ['PUT', "/plans/$plan", ['on' => true, 'rule' => $rule, 'commands' => ['server.fps']] + $wants, [...$moves, 'control.console']], ['PUT', "/plans/$plan", ['on' => true, 'rule' => $rule, 'map' => ['mode' => 'new']] + $wants, [...$moves, 'startup.update']],
        ['PUT', "/plans/$plan", ['on' => true, 'rule' => $rule, 'backup' => true, 'full' => 'oldest'] + $wants, [...$moves, 'backup.create', 'backup.delete']], ['POST', '/plans', ['on' => false, 'rule' => $rule] + $wants, $moves], ['DELETE', "/plans/$plan", [], ['wipe']],
        ['POST', '/restart', ['minutes' => [60], 'text' => 'x'], ['updates', 'control.stop', 'control.start', 'control.console']], ['POST', '/wipes/{run}/cancel', [], ['updates']],
        ['POST', '/wipes', ['minutes' => [60], 'text' => 'x', 'seen' => []] + $wants, [...$moves, 'control.console']], ['POST', '/wipes/{run}/cancel', [], ['wipe']],
        ['POST', "/wipes/$old->id/back", ['backup' => true, 'start' => true, 'seen' => []], [...$moves, 'backup.create']],
    ];
    $all = ['control.console', 'control.start', 'control.stop', 'control.restart', 'backup.create', 'backup.delete', 'file.read', 'file.read-content', 'file.create', 'file.update', 'file.delete', 'startup.read', 'startup.update',
        ...array_map(fn (string $one): string => "ext.rusttools.$one", ['view', 'wipe', 'plugins', 'permissions', 'settings', 'people', 'quick', 'bodies', 'addresses', 'events', 'updates'])];
    $name = fn (string $right): string => str_contains($right, '.') ? $right : "ext.rusttools.$right";
    $rights = fn (array $names) => Subuser::query()->where('user_id', $viewer->id)->update(['permissions' => json_encode(['websocket.connect', ...$names])]);
    $run = fn (string $path): string => str_replace('{run}', (string) Wipe::query()->where('server_id', $server->id)->max('id'), $path);

    // Everything but one right: nobody comes through, and the game hears nothing.
    $heard = $told();
    $rows = [Plan::query()->count(), Wipe::query()->count()];
    foreach ($needs as [$method, $path, $what, $must]) {
        // What is not there yet cannot be called off: asked again below, when it runs.
        foreach (str_contains($path, '{run}') ? [] : $must ?? [] as $one) {
            $rights(array_values(array_diff($all, [$name($one)])));
            $is("$method $path ".($what['do'] ?? '')." without $one", 403, $ask($viewer, $method, $path, $what));
        }
    }
    sleep(2);
    $is('the game heard nothing', $heard, $told());
    $is('no plan and no wipe came of it', $rows, [Plan::query()->count(), Wipe::query()->count()]);

    // Exactly these rights: none more is asked for, and no other page opens with them.
    foreach ($needs as [$method, $path, $what, $must]) {
        $rights(array_map($name, $must ?? ['view']));
        $to = $run($path);
        if (str_ends_with($path, '/cancel')) {
            $rights(array_values(array_diff($all, array_map($name, $must))));
            $is("$to without ".implode(', ', $must), 403, $ask($viewer, $method, $to));
            $rights(array_map($name, $must));
        }
        if ($path === '/wipes' && $method === 'POST') {
            $what['seen'] = $names('server/rust');
        }
        $got = $ask($viewer, $method, $to, $what);
        // 409: the game or umod.org says no, which is behind the question about rights.
        $is("$method $to ".($what['do'] ?? '').' with '.implode(', ', $must ?? ['view'])." ($got ".json_encode($json('stop')).')', true, in_array($got, [200, 202, 204, 409], true));
        if (str_ends_with($path, '/cancel')) {
            $is('called off', true, $until(fn (): bool => Wipe::runningOn($server) === null, 90));
        }
        // Loading a plugin again and an answer of the game take a moment.
        $method === 'GET' || usleep(400_000);
    }
    $is('back ended', true, $until(fn (): bool => Wipe::runningOn($server) === null, 150));
    $is('forget, without the right to delete', 403, (function () use ($rights, $name, $ask, $viewer, $old) { $rights([$name('wipe')]); return $ask($viewer, 'DELETE', "/wipes/$old->id"); })());
    $is('mend, only looking', 403, (function () use ($rights, $name, $ask, $viewer, $old) { $rights([$name('view'), $name('updates')]); return $ask($viewer, 'POST', "/wipes/$old->id/mend"); })());
    $rights($all);
    $is('a stranger still sees nothing', 404, $ask($stranger, 'GET', '/state'));

    // Words that try to become a command. Every line the game hears has to be one of ours, and none of theirs may stand alone.
    $is('runs', true, $until(fn (): bool => $state() === 'running', 60));
    $is('Oxide again', 200, $ask($admin, 'PUT', '/framework', ['value' => 'oxide']));
    $is('the helper again', 200, $ask($admin, 'POST', '/helper'));
    // It still runs with the framework somebody chose above.
    Daemon::server($server->fresh())->power('restart');
    sleep(4);
    $is('runs again', true, $until(fn (): bool => $state() === 'running', 60));
    sleep(4);
    $heard = count($told());
    $long = str_repeat('ا long ', 28);
    $tricks = ["a\"; quit; \"b", "a\nquit", "a\r\nquit\r\n", "a\\\"\nquit", "\u{2028}quit\u{2029}", "\u{202E}tiuq\u{202C} \"", "\u{0085}quit", "quit\0quit", "'; quit //", '$(quit) `quit` %quit%', '{minutes};quit', $long];
    $say = 0;
    foreach ($tricks as $n => $trick) {
        foreach ([['/people', ['do' => 'kick', 'id' => $benno, 'name' => mb_substr($trick, 0, 64), 'reason' => $trick]], ['/people', ['do' => 'ban', 'id' => $benno, 'name' => mb_substr($trick, 0, 64), 'reason' => $trick, 'time' => '1d']],
            ['/people', ['do' => 'owner', 'id' => $benno, 'name' => mb_substr($trick, 0, 64), 'reason' => $trick]], ['/quick', ['do' => 'say', 'text' => $trick]], ["/known/$alma", ['do' => 'message', 'text' => $trick, 'name' => mb_substr($trick, 0, 64)]]] as [$path, $what]) {
            $is("trick $n on $path ".$what['do'], [200, null], [$ask($admin, 'POST', $path, $what), $json('stop')]);
        }
        foreach ([['/people', ['do' => 'kick', 'id' => "$benno$trick"]], ['/people', ['do' => 'ban', 'id' => $benno, 'time' => "1d$trick"]], ["/known/$alma", ['do' => 'give', 'item' => "wood$trick", 'amount' => 1]], ["/known/$alma", ['do' => 'to', 'to' => "$benno$trick"]],
            ['/rights', ['do' => 'add', 'group' => "x$trick"]], ['/rights', ['do' => 'grant', 'group' => 'default', 'permission' => "kits.vip$trick"]], ['/plans', ['on' => true, 'rule' => $rule, 'commands' => ["server.fps\n$trick"]] + $wants]] as [$path, $what]) {
            $is("trick $n refused on $path ".($what['do'] ?? ''), 422, $ask($admin, 'POST', $path, $what));
        }
        $got = $ask($admin, 'PUT', '/settings', ['values' => ['server.hostname' => mb_substr("Name $trick", 0, 60)]]);
        $is("trick $n in the name of the server", preg_match('/["\\\\\x00-\x1f\x7f]/', $trick) === 1 ? 422 : 200, $got);
    }
    sleep(3);
    $lines = array_slice($told(), $heard);
    $is('it heard them', true, count($lines) > 60);
    $ours = "/^(kick $benno \"[^\"]*\"|banid $benno \"[^\"]*\" \"[^\"]*\" 1d|server\.writecfg|serverinfo|removemoderator $benno|ownerid $benno \"[^\"]*\" \"[^\"]*\"|say [^\";]+|zrzurdesk [a-z0-9]{16} act [A-Za-z0-9+\/=]+)$/Du";
    $is('and nothing but lines of ours', [], array_values(preg_grep($ours, $lines, PREG_GREP_INVERT)));
    $is('still runs', 'running', $state());
    $cfg = implode("\n", array_map(fn (string $name): string => (string) rescue(fn () => $files->getContent("/server/rust/cfg/$name.cfg"), '', false), ['server', 'users', 'bans']));
    $is('the files are there', true, str_contains($cfg, "ownerid $benno"));
    $is('no line of theirs in a file', [], array_values(preg_grep('/^\s*quit/m', explode("\n", $cfg))));
} catch (Throwable $problem) {
    echo 'WRONG ', $problem, "\n";
    $wrong++;
} finally {
    $done();
}
