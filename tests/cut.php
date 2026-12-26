<?php

// A wipe that is cut off in each of its steps: the worker of the panel dies, the node is gone, somebody starts or stops the server by hand, a step
// that ends the worker again and again. With the real clocks, about 45 minutes; one part alone: cut.php kill|node|hand|worn. Used like panel.php.
declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use ToolsforRust\Wipe;
use ToolsforRust\Work;

$only = $argv[1] ?? '';
$argv = [$argv[0]];
require __DIR__.'/setup.php';
$part = fn (string $name): bool => $only === '' || $only === $name;

try {
    $row = fn (int $id): Wipe => Wipe::query()->findOrFail($id);
    $ends = fn (int $id, int $seconds = 420): bool => $until(fn (): bool => $row($id)->status !== 'running', $seconds);
    $end = fn (int $id): array => [$row($id)->status, $row($id)->note];
    $on = fn (int $seconds = 60): bool => $until(fn (): bool => $state() === 'running', $seconds);
    $seed = 100;
    $wipe = function (array $more = []) use ($ask, $json, $full, $is, $names, &$seed): int {
        Backup::query()->withTrashed()->update(['created_at' => now()->subHour()]);
        $is('wipe begins', 202, $ask($full, 'POST', '/wipes', $more + ['seen' => $names('server/rust'), 'kind' => 'map', 'kinds' => ['world', 'paths', 'signs'], 'others' => [], 'data' => [], 'map' => ['mode' => 'this', 'seed' => ++$seed],
            'minutes' => [], 'text' => '', 'backup' => false, 'start' => true]));

        return (int) $json('running.id');
    };
    // Seen within a few thousandths of a second, or it is over before anybody notices.
    $reach = function (int $id, string $step): bool {
        for ($end = microtime(true) + 90; microtime(true) < $end; usleep(4000)) {
            $one = Wipe::query()->whereKey($id)->first(['step', 'status']);
            if ($one->step === $step || $one->status !== 'running') {
                return $one->step === $step;
            }
        }

        return false;
    };
    $die = fn () => exec('pkill -9 -f "artisan queue:work"');
    $home = $server->node_id;
    $dead = Node::query()->find($home)->replicate();
    $dead->forceFill(['uuid' => (string) Illuminate\Support\Str::uuid(), 'name' => 'rustt-dead', 'fqdn' => '127.0.0.1', 'daemonListen' => 9, 'daemon_token_id' => Illuminate\Support\Str::random(16)])->save();
    $away = fn (bool $gone) => Server::query()->whereKey($server->id)->update(['node_id' => $gone ? $dead->id : $home]);
    $book = fn (): string => (string) rescue(fn () => $files->getContent('/server/rust/sv.files.281.db'), '', false);
    $cfg = fn (): string => (string) rescue(fn () => $files->getContent('/server/rust/cfg/server.cfg'), '', false).' '.Server::query()->find($server->id)->startupCommand();
    // Whole: the old world lies aside, there is one new world of the new seed, and it runs.
    $whole = function (string $what, int $id, string $old) use ($row, $end, $is, $on, $names, $files, $book, $cfg, &$seed): void {
        $is("$what: done", ['done', null], $end($id));
        $is("$what: runs", true, $on());
        $is("$what: the old world lies aside, word for word", true, $old !== '' && $old === (string) rescue(fn () => $files->getContent(".rusttools/wipes/$id/world/sv.files.281.db"), '', false));
        $is("$what: a new one is there", [true, true], [$book() !== $old && $book() !== '', in_array("proceduralmap.3000.$seed.281.sav", $names('server/rust'), true)]);
        $is("$what: one old world, no other", 1, count(array_filter($names("server/rust"), fn (string $name): bool => str_ends_with($name, '.map'))));
    };
    Daemon::server($server)->power('start');
    $is('up', true, $on());
    sleep(3);

    if ($part('kill')) {
        foreach (['wait', 'stop', 'backup', 'move', 'map', 'start', 'watch'] as $step) {
            $old = $book();
            $id = $wipe(['minutes' => $step === 'wait' ? [1] : [], 'text' => 'x', 'backup' => $step === 'backup']);
            $is("worker dies in $step: it was that step", true, $reach($id, $step));
            $die();
            $from = time();
            $ends($id);
            echo "worker died in $step, over after ", time() - $from, " seconds\n";
            $whole("worker died in $step", $id, $old);
            sleep(3);
        }
        // The way back, in the middle of the files.
        $of = $id;
        $now = $book();
        $ask($full, 'POST', "/wipes/$of/back", ['backup' => false, 'start' => true, 'seen' => $names('server/rust')]);
        $id = (int) $json('running.id');
        $reach($id, 'move');
        $die();
        $is('back, worker dies: ends', [true, ['done', null]], [$ends($id), $end($id)]);
        $is('back: the world of now lies aside', $now, (string) $files->getContent(".rusttools/wipes/$id/world/sv.files.281.db"));
        $is('back: the old one is in its place', $old, $book());
        $is('back: runs', true, $on());
    }

    if ($part('node')) {
        foreach (['wait', 'backup', 'move', 'map', 'start', 'watch'] as $step) {
            $old = $book();
            $id = $wipe(['minutes' => $step === 'wait' ? [1] : [], 'text' => 'x', 'backup' => $step === 'backup']);
            $is("node gone in $step: it was that step", true, $reach($id, $step));
            // The node asks the panel before it starts a server, and here the panel would not know it any more: only gone once that is over.
            $step === 'watch' && $until(fn (): bool => $state() !== 'offline', 60);
            $away(true);
            sleep(75);
            $is("node gone in $step: it waits", 'running', $row($id)->status);
            $away(false);
            $ends($id);
            $whole("node gone in $step", $id, $old);
            sleep(3);
        }
    }

    if ($part('hand')) {
        // Stopped by hand while the messages run: nobody has to wait for them any more, the wipe comes at its time.
        $old = $book();
        $id = $wipe(['minutes' => [1], 'text' => 'x']);
        $reach($id, 'wait');
        Daemon::server($server)->power('stop');
        $ends($id);
        $whole('stopped by hand in wait', $id, $old);

        // Started by hand while the backup is made.
        $old = $book();
        $id = $wipe(['backup' => true]);
        $is('backup', true, $reach($id, 'backup'));
        Daemon::server($server)->power('start');
        $ends($id);
        $whole('started by hand in backup', $id, $old);

        // Started by hand when the files are aside and the map is not set yet: it makes a world of the map from before, and that is said.
        $old = $book();
        $id = $wipe();
        $is('map', true, $reach($id, 'map'));
        $away(true);
        $until(fn (): bool => isset($row($id)->data['away']), 40);
        // The node is back, and somebody is faster than the next look of the wipe.
        $away(false);
        Daemon::server($server)->power('start');
        $is('started by hand', true, $on(10));
        $is('it is said', [true, ['done', 'early']], [$ends($id), $end($id)]);
        $is('the old world lies aside', $old, (string) $files->getContent(".rusttools/wipes/$id/world/sv.files.281.db"));

        // The node is away for too long when the files are aside. Before everything is put back somebody starts the server, and it makes new files with the
        // same names. The old ones must neither go under the running world nor be lost.
        $old = $book();
        $id = $wipe();
        $is('map again', true, $reach($id, 'map'));
        $away(true);
        $is('given up', true, $until(function () use ($row, $id): bool {
            $one = $row($id);
            isset($one->data['away']) && $one->step !== 'mend' && $one->forceFill(['data' => ['away' => time() - 2000] + $one->data])->save();

            return $one->step === 'mend';
        }, 90));
        $away(false);
        Daemon::server($server)->power('start');
        $is('started by hand', true, $on(10));
        $new = $book();
        $is('it is said', [true, ['done', 'meanwhile']], [$ends($id, 90), $end($id)]);
        $is('nothing went under the running world', [true, 'running'], [$new !== '' && $new === $book(), $state()]);
        $is('the old one is not lost', true, $old === (string) rescue(fn () => $files->getContent(".rusttools/wipes/$id/world/sv.files.281.db"), '', false));
        $is('the page offers the way back', true, $row($id)->kept);
        $is('back', 202, $ask($full, 'POST', "/wipes/$id/back", ['backup' => false, 'start' => true, 'seen' => $names('server/rust')]));
        $of = $id;
        $id = (int) $json('running.id');
        $is('back, done', [true, ['done', null]], [$ends($id), $end($id)]);
        $is('and it is the old world', $old, $book());
        $is('runs', true, $on());
    }

    if ($part('worn')) {
        // A step that ended the worker three times is not tried a fourth time.
        $old = $names('server/rust');
        $id = $wipe();
        $is('map', true, $reach($id, 'map'));
        $away(true);
        $until(fn (): bool => isset($row($id)->data['away']), 40);
        Cache::put("rusttools:tried:$id:map", 3, 600);
        $away(false);
        $is('put back and said', [true, ['failed', 'refused']], [$ends($id, 90), $end($id)]);
        $is('all is there again', [], array_values(array_diff($old, $names('server/rust'))));
        $is('runs again', true, $on());

        // Also the way back ended it three times: the old files wait, and a person can try again.
        $old = $names('server/rust');
        $id = $wipe();
        $is('map', true, $reach($id, 'map'));
        $away(true);
        $until(fn (): bool => isset($row($id)->data['away']), 40);
        $one = $row($id);
        Cache::put("rusttools:tried:$id:mend", 3, 600);
        $one->forceFill(['step' => 'mend', 'steps' => [...$one->steps, 'mend'], 'data' => ['end' => ['status' => 'failed', 'note' => 'node'], 'mending' => time()] + $one->data, 'tick' => $one->tick + 1])->save();
        $away(false);
        Work::next($one, 0);
        $is('stuck, and the button is there', [true, ['failed', 'stuck'], true], [$ends($id, 90), $end($id), $row($id)->kept]);
        Cache::forget("rusttools:tried:$id:mend");
        $is('try again', 202, $ask($full, 'POST', "/wipes/$id/mend"));
        $is('all back', [true, ['failed', 'node'], []], [$ends($id, 90), $end($id), array_values(array_diff($old, $names('server/rust')))]);
        $is('runs', true, $on());
    }
} catch (Throwable $problem) {
    echo 'WRONG ', $problem, "\n";
    $wrong++;
} finally {
    $done();
}
