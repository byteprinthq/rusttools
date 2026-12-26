<?php

// The daily turn of the plugins on the real panel with a real node; umod.org and the game are pretended. A good new version stays, one that does not
// load goes back, one the framework took back by itself does too, and none of those is tried twice. Used like panel.php.
declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Subuser;
use ToolsforRust\Desk;
use ToolsforRust\PluginsTurn;
use ToolsforRust\Umod;

require __DIR__.'/setup.php';

try {
    $code = fn (string $name, string $version, string $more = '') => "[Info(\"$name\", \"Me\", \"$version\")]\n[Description(\"x\")]\nclass $name { $more }";
    // Good: loads. Bad: does not compile. Same: nothing new. Other: somebody else's plugin of the same name. Broken sum: not what the site promised.
    $new = ['ZtGood' => ['2.0.0', 'Me', $code('ZtGood', '2.0.0')], 'ZtBad' => ['2.0.0', 'Me', $code('ZtBad', '2.0.0', 'BROKEN')], 'ZtSame' => ['1.0.0', 'Me', $code('ZtSame', '1.0.0')], 'ZtOther' => ['9.0.0', 'Nobody', $code('ZtOther', '9.0.0')], 'ZtSum' => ['2.0.0', 'Me', $code('ZtSum', '2.0.0')],
        'ZtSays' => ['3.0.0', 'Me', $code('ZtSays', '2.5.0')], 'ZtForgot' => ['3.0.0', 'Me', $code('ZtForgot', '1.0.0', '/* new */')], 'ZtKept' => ['2.0.0', 'Me', $code('ZtKept', '2.0.0', 'KEEPSOLD')]];
    foreach (range(1, 6) as $n) {
        $new["ZtMany$n"] = ['1.5', 'Me', $code("ZtMany$n", '1.5')];
    }
    $heard = [];
    Http::fake(function ($request) use ($new, &$heard) {
        if (preg_match('~^https://umod\.org/plugins/(\w+)\.(json|cs)$~', $request->url(), $part) !== 1) {
            return null;
        }
        $heard[] = $part[1];
        [$version, $author, $text] = $new[$part[1]] ?? [null, null, null];

        return $version === null ? Http::response('', 404) : ($part[2] === 'cs' ? Http::response($text) : Http::response(['name' => $part[1], 'title' => $part[1], 'author' => $author, 'latest_release_version' => $version,
            'latest_release_version_checksum' => $part[1] === 'ZtSum' ? sha1('other') : sha1($text)]));
    });
    foreach (array_keys($new) as $name) {
        Cache::forget('rusttools:umod:'.hash('sha256', 'plugin:'.strtolower($name)));
        $files->putContent("/oxide/plugins/$name.cs", $code($name, '1.0.0'));
    }
    $files->putContent('/oxide/plugins/OnlyHere.cs', $code('OnlyHere', '1.0.0'));
    Daemon::server($server)->power('start');
    $is('up', true, $until(fn (): bool => $state() === 'running'));
    sleep(4);
    Queue::fake([PluginsTurn::class]);
    $is('switched on', 200, $ask($full, 'PUT', '/updates', ['plugins' => ['on' => true, 'time' => gmdate('H:i'), 'zone' => 'UTC']]));
    // Every job the turn asks for, one after the other, without the waiting between.
    $jobs = 0;
    $go = function (PluginsTurn $job) use (&$jobs): void {
        $next = [$job];
        while ($next !== [] && $jobs++ < 30) {
            Queue::fake([PluginsTurn::class]);
            array_shift($next)->handle(app(Umod::class));
            $next = [...$next, ...Queue::pushed(PluginsTurn::class)->all()];
            $next === [] || sleep(4);
        }
    };
    $go(new PluginsTurn($server->id));
    $version = fn (string $name): string => preg_match('/"Me", "([\d.]+)"/', (string) $files->getContent("/oxide/plugins/$name.cs"), $part) === 1 ? $part[1] : '';
    $is('it ends', true, $jobs < 30);
    $is('a new one stays', '2.0.0', $version('ZtGood'));
    $is('one that does not load goes back', '1.0.0', $version('ZtBad'));
    $is('one the framework took back does too', '1.0.0', $version('ZtKept'));
    $is('the version in the file counts', '2.5.0', $version('ZtSays'));
    $is('one that calls itself as before does not come every day', false, str_contains((string) $files->getContent('/oxide/plugins/ZtForgot.cs'), '/* new */'));
    $is('nothing new, nothing done', '1.0.0', $version('ZtSame'));
    $is('of somebody else: left alone', '1.0.0', $version('ZtOther'));
    $is('not what was promised: left alone', '1.0.0', $version('ZtSum'));
    $is('unknown to the site: left alone', '1.0.0', $version('OnlyHere'));
    $is('more than one round', array_fill(0, 6, '1.5'), array_map(fn (int $n): string => $version("ZtMany$n"), range(1, 6)));
    $ask($full, 'GET', '/updates');
    $turn = $json('turn');
    sort($turn['done']);
    sort($turn['back']);
    $is('all rounds are one turn', [['ZtGood', 'ZtMany1', 'ZtMany2', 'ZtMany3', 'ZtMany4', 'ZtMany5', 'ZtMany6', 'ZtSays'], ['ZtBad', 'ZtKept']], [$turn['done'], $turn['back']]);
    $is('and which version was bad', ['ZtBad' => '2.0.0', 'ZtKept' => '2.0.0'], collect($json('bad'))->sortKeys()->all());

    // The next day: neither is tried again.
    $heard = [];
    $jobs = 0;
    $go(new PluginsTurn($server->id));
    $is('bad ones stay as they are', ['1.0.0', '1.0.0', 1], [$version('ZtBad'), $version('ZtKept'), $jobs]);

    // Whoever planned it lost the right: nothing happens.
    $files->putContent('/oxide/plugins/ZtGood.cs', $code('ZtGood', '1.0.0'));
    Subuser::query()->where('user_id', $full->id)->update(['permissions' => json_encode(['websocket.connect', 'file.read', 'ext.rusttools.view', 'ext.rusttools.updates', 'control.console'])]);
    $jobs = 0;
    $go(new PluginsTurn($server->id));
    $is('without the right nothing happens', '1.0.0', $version('ZtGood'));
} catch (Throwable $problem) {
    echo 'WRONG ', $problem, "\n";
    $wrong++;
} finally {
    $done();
}
