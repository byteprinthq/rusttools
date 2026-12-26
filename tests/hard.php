<?php

// What can go wrong with a wipe: files that appear on the way, two at the same second, backups without room, a server that does not stop, a node that
// goes away, a full disk. Used like panel.php, takes some minutes.
declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use ToolsforRust\Console;
use ToolsforRust\Plan;
use ToolsforRust\ServerFiles;
use ToolsforRust\Tidy;
use ToolsforRust\Wipe;

require __DIR__.'/setup.php';

try {
    $wants = ['seen' => [], 'kind' => 'map', 'kinds' => ['world', 'paths', 'signs'], 'others' => [], 'data' => [], 'map' => ['mode' => 'keep'], 'minutes' => [], 'text' => '', 'backup' => false, 'start' => true];
    $forced = ['on' => true, 'rule' => ['type' => 'forced', 'after' => 0]];
    $row = fn (int $id): Wipe => Wipe::query()->findOrFail($id);
    $ends = fn (int $id, int $seconds = 300): bool => $until(fn (): bool => $row($id)->status !== 'running', $seconds);
    $end = fn (int $id): array => [$row($id)->status, $row($id)->note];
    $seen = function () use ($ask, $json, $full): array {
        $ask($full, 'GET', '/wipes/look');

        return [...collect($json('kinds'))->flatMap(fn ($kind) => array_column($kind['files'], 'name'))->all(), ...array_column($json('others'), 'name')];
    };
    $wipe = function (array $more = []) use ($ask, $json, $full, $wants, $seen, $is): int {
        $is('wipe begins '.json_encode($more), 202, $ask($full, 'POST', '/wipes', $more + ['seen' => $seen()] + $wants));

        return (int) $json('running.id');
    };
    $runs = function () use ($until, $state, $server): bool {
        $until(fn (): bool => in_array($state(), ['offline', 'running'], true), 60);
        $state() === 'offline' && Daemon::server($server)->power('start');

        return $until(fn (): bool => $state() === 'running', 60);
    };
    // The panel allows two backups in ten minutes; earlier ones were long ago.
    $longAgo = fn () => Backup::query()->withTrashed()->where('server_id', $server->id)->update(['created_at' => now()->subHour()]);
    $lag = 0.0;
    $children = function (array ...$calls) use (&$lag): array {
        $at = microtime(true) + 12;
        $all = array_map(fn (array $call): array => [proc_open(['php', __DIR__.'/hard.php', 'child', (string) ($at + ($call === ['tick'] ? $lag : 0)), ...array_map(fn ($x) => is_array($x) ? json_encode($x) : $x, $call)], [1 => ['pipe', 'w']], $pipes), $pipes[1]], $calls);

        return array_map(function (array $one): int {
            $said = (int) trim((string) stream_get_contents($one[1]));
            proc_close($one[0]);

            return $said;
        }, $all);
    };
    $is('runs', true, $runs());

    // 1. What appears after the click.
    $files->putContent('/server/rust/event copy.sav', 'by hand');
    $files->putContent('/server/rust/Log.1.txt', 'x');
    $files->putContent('/oxide/data/Kits.json', '{}');
    $files->putContent('/late', '');
    $before = $seen();
    $is('a copy made by hand is shown', true, in_array('event copy.sav', $before, true));
    // What the page says goes and what then goes have to be the same, for the button and for a plan.
    $page = function () use ($ask, $json, $full, $wants): array {
        $ask($full, 'GET', '/wipes/look');

        return [collect($json('kinds'))->whereIn('kind', $wants['kinds'])->flatMap(fn ($kind) => array_column($kind['files'], 'name'))->sort()->values()->all(), array_column($json('others'), 'name')];
    };
    $is('among the others, not under the world', [false, true], [in_array('event copy.sav', $page()[0], true), in_array('event copy.sav', $page()[1], true)]);
    $files->deleteFiles('/server/rust', ['proceduralmap.3000.4242.281.sav.2']);
    $shown = $page()[0];
    $id = $wipe(['others' => ['Log.1.txt'], 'data' => ['Kits.json'], 'seen' => array_values(array_diff($seen(), ['event copy.sav']))]);
    $files->putContent('/oxide/data/Shop.json', '{}');
    $is('ends', true, $ends($id));
    $is('well', ['done', null], $end($id));
    $moved = collect($row($id)->shown()['files']);
    $is('saved while stopping: goes, and is named as new', ['proceduralmap.3000.4242.281.sav.2'], $moved->where('new', true)->pluck('name')->values()->all());
    $is('button: the list on the page is what went', $shown, $moved->where('new', false)->pluck('name')->reject('Kits.json')->reject('Log.1.txt')->sort()->values()->all());
    $is('confirmed ones went', true, $moved->pluck('name')->contains('Log.1.txt') && $moved->pluck('name')->contains('Kits.json'));
    $is('what came later stays', true, array_diff(['copy by hand.sav', 'Log.2.txt', 'event copy.sav'], $names('server/rust')) === [] && in_array('Shop.json', $names('oxide/data'), true));
    $is('and the history names it', [], array_diff(['copy by hand.sav', 'Log.2.txt', 'event copy.sav'], $row($id)->shown()['left']));
    $is('exactly what moved', true, collect($names(".rusttools/wipes/$id/world"))->sort()->values()->all() === $moved->pluck('name')->reject('Kits.json')->sort()->values()->all());
    $files->deleteFiles('/', ['late']);
    $is('new and not confirmed: asks again', 409, $ask($full, 'POST', '/wipes', $wants));

    // 2. A plan: what it would move today, and only that kind later.
    $is('plan', 200, $ask($full, 'POST', '/plans', ['others' => ['event copy.sav'], 'data' => ['Shop.json']] + $forced + $wants));
    $plan = $json('plan.id');
    $is('today', 200, $ask($full, 'GET', "/plans/$plan/look"));
    $today = array_column($json('files'), 'name');
    $is('it shows them', [true, true, true, false], [in_array('oxide/data/Shop.json', $today, true), in_array('event copy.sav', $today, true), in_array('proceduralmap.3000.4242.281.sav', $today, true), in_array('copy by hand.sav', $today, true)]);
    $is('and what stays unknown', [], array_diff(['copy by hand.sav', 'Log.2.txt'], $json('left')));
    $files->putContent('/late', '');
    Plan::query()->whereKey($plan)->update(['next_at' => now()->subSecond()]);
    $newest = Wipe::query()->max('id');
    $children(['tick']);
    $is('the plan began', true, $until(fn (): bool => Wipe::query()->where('server_id', $server->id)->where('id', '>', $newest)->exists(), 20));
    $id = Wipe::query()->where('server_id', $server->id)->latest('id')->value('id');
    $is('and ended', [true, ['done', null]], [$ends($id), $end($id)]);
    $went = collect($row($id)->shown()['files'])->pluck('name');
    $listed = collect($today)->map(basename(...));
    $is('plan: all of "What goes today" went', [], $listed->diff($went)->values()->all());
    $is('and nothing else, except what the game saved meanwhile', [], $went->diff($listed)->reject(fn (string $name): bool => preg_match('/^proceduralmap\.3000\.\d+\.281\.sav\.\d$/', $name) === 1)->values()->all());
    $is('what came while stopping stays, and is named', [[], []], [array_diff(['copy by hand.sav', 'Log.2.txt'], $names('server/rust')), array_diff(['copy by hand.sav', 'Log.2.txt'], $row($id)->shown()['left'])]);
    // Otherwise the next plan of today gives way to it.
    $row($id)->forceFill(['due_at' => now()->subDays(2)])->save();
    $files->deleteFiles('/', ['late']);
    $is('runs', true, $runs());
    $is('a plan names no backup', 422, $ask($full, 'POST', '/plans', ['backup' => true, 'full' => 'named', 'free' => '08397139-3d85-47ac-9b5f-56130ff56583'] + $forced + $wants));

    // 3. The same second.
    $is('runs', true, $runs());
    $slow = ['minutes' => [1], 'text' => 'x', 'seen' => $seen()] + $wants;
    $stop = function () use ($ask, $full, $server, $until): void {
        foreach (Wipe::query()->where('server_id', $server->id)->where('status', 'running')->get() as $one) {
            $ask($full, 'POST', "/wipes/$one->id/cancel");
            $until(fn (): bool => $one->fresh()->status !== 'running', 60);
        }
    };
    $first = [];
    for ($round = 1; $round <= 6; $round++) {
        // The plan has the shorter way to the lock. In every second round it starts later, a bit more each time, so that both ways round are seen.
        $lag = $round % 2 ? 0.0 : $round * 0.4;
        $newest = Wipe::query()->max('id');
        Plan::query()->whereKey($plan)->update(['on' => true, 'wants' => json_encode(['minutes' => [1], 'text' => 'x'] + Plan::query()->find($plan)->wants), 'next_at' => now()->addSeconds(70)]);
        [$code] = $children(['rustt-full', 'POST', '/wipes', $slow], ['tick']);
        $new = Wipe::query()->where('server_id', $server->id)->where('id', '>', $newest)->get();
        $is("plan and button $round", [1, true], [$new->where('status', 'running')->count(), in_array($code, [202, 409], true)]);
        $is("the other one knows $round", $code === 202 ? ['other'] : [], $new->where('status', 'skipped')->pluck('note')->values()->all());
        $first[] = $code;
        $stop();
    }
    $lag = 0.0;
    $is('both ways round were seen', 2, count(array_unique($first)));
    echo 'who was first, 202 is the button: ', implode(' ', $first), "\n";
    Plan::query()->whereKey($plan)->delete();
    for ($round = 1; $round <= 4; $round++) {
        $codes = $children(['rustt-full', 'POST', '/wipes', $slow], ['admin', 'POST', '/wipes', $slow], ['rustt-full', 'POST', '/wipes', $slow]);
        sort($codes);
        $is("three buttons $round", [202, 409, 409], $codes);
        $stop();
    }
    $is('nothing was touched', $state(), 'running');

    // 10. Back and "delete old files" at the same second.
    for ($round = 1; $round <= 3; $round++) {
        $id = $wipe(['start' => false]);
        $ends($id);
        [$back, $forget] = $children(['rustt-full', 'POST', "/wipes/$id/back", ['seen' => [], 'backup' => false, 'start' => false]], ['rustt-full', 'DELETE', "/wipes/$id", []]);
        $is("only one of them $round", true, in_array([$back, $forget], [[202, 409], [409, 204]], true));
        if ($back === 202) {
            $run = Wipe::query()->where('server_id', $server->id)->latest('id')->first();
            $ends($run->id);
            $is("the way back is whole $round", ['done', null], $end($run->id));
        }
        echo "back $back, delete $forget\n";
        $runs();
    }

    // Rights are asked again before the files.
    $rights = Subuser::query()->where('user_id', $full->id)->first();
    $all = $rights->permissions;
    $id = $wipe(['minutes' => [1], 'text' => 'x']);
    $rights->update(['permissions' => array_values(array_diff($all, ['file.delete']))]);
    $old = $names('server/rust');
    $is('without the right nothing moves', [true, ['failed', 'rights']], [$ends($id, 100), $end($id)]);
    $rights->update(['permissions' => $all]);
    $is('and the server was not even stopped', ['running', $old], [$state(), $names('server/rust')]);

    // 4. Backups without room.
    Server::query()->whereKey($server->id)->update(['backup_limit' => 1]);
    $server = $server->fresh();
    $id = $wipe(['backup' => true]);
    $is('there was room', [true, ['done', null]], [$ends($id), $end($id)]);
    $mine = Backup::query()->where('server_id', $server->id)->first();
    $longAgo();
    $ask($full, 'GET', '/wipes/look');
    $is('full, and which one could go', ['full', [$mine->uuid]], [$json('backup'), array_column($json('backups'), 'id')]);
    $id = $wipe(['backup' => true]);
    $is('nobody said it may go', [true, ['failed', 'backup_full']], [$ends($id), $end($id)]);
    $is('so it is there, alone', [$mine->uuid], Backup::query()->where('server_id', $server->id)->pluck('uuid')->all());
    $is('and the server runs again', true, $until(fn (): bool => $state() === 'running', 60));
    $id = $wipe(['backup' => true, 'full' => 'without']);
    $is('without one', [true, ['done', null], true], [$ends($id), $end($id), $row($id)->shown()['without']]);
    $is('one that is not there', 409, $ask($full, 'POST', '/wipes', ['backup' => true, 'full' => 'named', 'free' => '08397139-3d85-47ac-9b5f-56130ff56583', 'seen' => $seen()] + $wants));
    $rights->update(['permissions' => array_values(array_diff($all, ['backup.delete']))]);
    $is('may not delete backups', [403, 403], [$ask($full, 'POST', '/wipes', ['backup' => true, 'full' => 'named', 'free' => $mine->uuid] + $wants), $ask($full, 'POST', '/plans', ['backup' => true, 'full' => 'oldest'] + $forced + $wants)]);
    $ask($full, 'GET', '/wipes/look');
    $is('and sees no names of them', [], $json('backups'));
    $rights->update(['permissions' => $all]);
    $longAgo();
    $id = $wipe(['backup' => true, 'full' => 'named', 'free' => $mine->uuid]);
    $is('chosen by name', [true, ['done', null]], [$ends($id), $end($id)]);
    $now = Backup::query()->where('server_id', $server->id)->get();
    $is('the new one took its place', [1, true, $mine->name], [$now->count(), str_starts_with($now[0]->name, "Before wipe $id,"), $row($id)->shown()['freed']]);
    // Too many in ten minutes: refused before anything is deleted.
    Backup::query()->withTrashed()->where('server_id', $server->id)->update(['created_at' => now()]);
    $id = $wipe(['backup' => true, 'full' => 'oldest']);
    $is('too often', [true, ['failed', 'backup_often']], [$ends($id), $end($id)]);
    $is('nothing deleted for nothing', [$now[0]->uuid], Backup::query()->where('server_id', $server->id)->pluck('uuid')->all());
    $longAgo();
    $is('runs', true, $runs());
    // A plan whose owner chose "the oldest". Meanwhile the oldest is locked: then nothing goes.
    $is('plan', 200, $ask($full, 'POST', '/plans', ['backup' => true, 'full' => 'oldest'] + $forced + $wants));
    $plan = $json('plan.id');
    foreach ([[true, 'failed', 'backup_full'], [false, 'done', null]] as [$locked, $status, $note]) {
        Backup::query()->where('server_id', $server->id)->update(['is_locked' => $locked]);
        $old = Backup::query()->where('server_id', $server->id)->pluck('uuid')->all();
        Plan::query()->whereKey($plan)->update(['next_at' => now()->subSecond()]);
        $children(['tick']);
        $ran = Wipe::query()->where('plan_id', $plan)->latest('id')->first();
        $is("plan, locked: $status", [true, [$status, $note]], [$ends($ran->id), $end($ran->id)]);
        $is('its backup', $locked, Backup::query()->where('server_id', $server->id)->pluck('uuid')->all() === $old);
        $is('one is left', 1, Backup::query()->where('server_id', $server->id)->count());
        $runs();
    }
    Plan::query()->whereKey($plan)->delete();
    // The worker went away after it asked: no second one.
    $longAgo();
    Server::query()->whereKey($server->id)->update(['backup_limit' => 5]);
    $count = Backup::query()->withTrashed()->where('server_id', $server->id)->count();
    $id = $wipe(['backup' => true, 'minutes' => [1], 'text' => 'x']);
    $lost = $row($id);
    $lost->forceFill(['data' => ['backup_name' => "Before wipe $id, lost", 'since' => time()] + $lost->data, 'due_at' => now()])->save();
    $is('asked for and not there: stops', [true, ['failed', 'backup']], [$ends($id), $end($id)]);
    $is('no other one was made', $count, Backup::query()->withTrashed()->where('server_id', $server->id)->count());
    $is('never two for one wipe', true, Backup::query()->withTrashed()->where('server_id', $server->id)->pluck('name')->map(fn ($name) => strstr($name, ',', true))->duplicates()->isEmpty());

    // 5. Tidying, and a setting that was changed while the worker runs.
    $kept = fn (): int => Wipe::query()->where('server_id', $server->id)->where('kept', true)->count();
    $runs();
    $settings->setMany(['copies' => 1]);
    $id = $wipe();
    $is('the worker knows the new setting', [true, 1], [$ends($id) && $until(fn (): bool => $kept() === 1, 10), $kept()]);
    $ask($full, 'GET', '/wipes');
    $is('the page says it', ['copies' => 1, 'days' => 30], $json('keeps'));
    Wipe::query()->whereKey($id)->update(['finished_at' => now()->subDays(31)]);
    Tidy::all();
    $is('after its days it goes', [0, []], [$kept(), $names('.rusttools/wipes')]);
    $settings->setMany(['copies' => 2]);

    // Our folder is closed for the file manager.
    $runs();
    $id = $wipe();
    $ends($id);
    $door = [['GET', '!/files/list', ['directory' => '/.rusttools']], ['GET', '!/files/list', ['directory' => '/oxide/../.rusttools/wipes']], ['GET', '!/files/contents', ['file' => "/.rusttools/wipes/$id/world/sv.files.281.db"]],
        ['GET', '!/files/download', ['file' => "/.rusttools/wipes/$id/world/sv.files.281.db"]], ['PUT', '!/files/rename', ['root' => '/', 'files' => [['from' => '.rusttools', 'to' => 'mine']]]], ['PUT', '!/files/rename', ['root' => '/', 'files' => [['from' => 'late2', 'to' => '.rusttools/x']]]],
        ['POST', '!/files/copy', ['location' => "/.rusttools/wipes/$id/world/sv.files.281.db"]], ['POST', '!/files/compress', ['root' => '/', 'files' => ['.rusttools']]], ['POST', '!/files/delete', ['root' => '/', 'files' => ['.rusttools']]],
        ['POST', '!/files/create-folder', ['root' => '/.rusttools', 'name' => 'x']], ['POST', '!/files/chmod', ['root' => '/', 'files' => [['file' => '.rusttools', 'mode' => '777']]]]];
    foreach ($door as [$method, $path, $body]) {
        $is("closed: $method $path ".json_encode($body), 403, $ask($admin, $method, $path, $body));
    }
    $is('the list of the server hides it', [200, false], [$ask($admin, 'GET', '!/files/list', ['directory' => '/']), str_contains((string) $last->getContent(), '.rusttools')]);
    $is('still there', true, in_array('.rusttools', $names('/'), true));

    // The word to stop got lost once: said again.
    $is('runs', true, $runs());
    $files->putContent('/once', '');
    $id = $wipe();
    $until(fn (): bool => isset($row($id)->data['stopping']), 30);
    $until(fn (): bool => ! in_array('once', $names('/'), true), 15);
    $row($id)->status === 'running' && $row($id)->forceFill(['data' => ['stopping' => time() - 61] + $row($id)->data])->save();
    $is('said again', [true, ['done', null]], [$ends($id, 90), $end($id)]);

    // A server that does not stop.
    $is('runs', true, $runs());
    $files->putContent('/stubborn', '');
    $old = $names('server/rust');
    $id = $wipe();
    $until(fn (): bool => isset($row($id)->data['stopping']), 30);
    $deadline = $row($id)->shown()['ends'];
    $until(function () use ($row, $id): bool {
        // Ten minutes in a few seconds.
        $one = $row($id);
        $one->status === 'running' && $one->step === 'stop' && $one->forceFill(['data' => ['stopping' => time() - 700] + $one->data])->save();

        return $one->status !== 'running';
    }, 40);
    $is('the page knows until when', true, isset($deadline['at']) && $deadline['then'] === 'stop');
    $is('given up, not killed', [['failed', 'stop'], true, $old], [$end($id), $state() !== 'offline', $names('server/rust')]);
    // Called off while it does not stop: not waited for without end, and said.
    $id = $wipe();
    $until(fn (): bool => isset($row($id)->data['stopping']), 30);
    $is('call it off', 200, $ask($full, 'POST', "/wipes/$id/cancel"));
    $is('until when now', 'cancel', $row($id)->shown()['ends']['then'] ?? null);
    $row($id)->forceFill(['data' => ['stopping' => time() - 121] + $row($id)->data])->save();
    $is('called off', [true, ['cancelled', 'going'], $old, true], [$ends($id, 40), $end($id), $names('server/rust'), $state() !== 'offline']);
    // Stopped by its node, which ends it by force after ten minutes: then nothing may move.
    $id = $wipe();
    $until(fn (): bool => isset($row($id)->data['stopping']), 30);
    $row($id)->forceFill(['data' => ['by_node' => time() - 596] + $row($id)->data])->save();
    Daemon::server($server)->power('kill');
    $is('killed: nothing moved, runs again', [true, ['failed', 'killed'], $old, true], [$ends($id, 90), $end($id), $names('server/rust'), $until(fn (): bool => $state() === 'running', 60)]);
    // How often something was tried and when the word to stop was said again are two things. The steps run here, on a copy the queue leaves alone.
    $power = new class implements Pterodactyl\Contracts\Servers\SendsServerPower
    {
        public function send(Server $server, string $signal): void
        {
            throw new RuntimeException('did not work');
        }
    };
    $steps = app()->make(ToolsforRust\Steps::class, ['power' => $power]);
    // Never saved: no worker may take it.
    $copy = $row($id)->replicate();
    $copy->forceFill(['status' => 'running', 'step' => 'stop', 'cancel' => false, 'note' => null, 'finished_at' => null]);
    $set = fn (array $data) => $copy->data = $data + ['saving' => true, 'was_running' => true];
    $quits = fn (): int => count(array_keys($told(), 'quit', true));
    $was = $quits();
    $set(['stopping' => time(), 'again' => 1]);
    $steps->run($copy);
    $steps->run($copy);
    sleep(1);
    $is('tried once before: the word is not said again at once', [0, 1, false], [$quits() - $was, $copy->data['again'], isset($copy->data['said_again'])]);
    $set(['stopping' => time() - 61, 'again' => 1]);
    $steps->run($copy);
    $steps->run($copy);
    sleep(1);
    $is('after a minute: once, and the tries stay', [1, 1, true], [$quits() - $was, $copy->data['again'], abs(time() - $copy->data['said_again']) < 10]);
    $set($then = ['stopping' => time() - 50, 'said_again' => time() - 40, 'away' => time() - 30, 'again' => 2]);
    $steps->run($copy);
    $moved = fn (string $key): bool => abs($copy->data[$key] - $then[$key] - 30) < 10;
    $is('the node was away: times move, tries do not', [true, true, 2, false], [$moved('stopping'), $moved('said_again'), $copy->data['again'], isset($copy->data['away'])]);
    $files->deleteFiles('/', ['stubborn']);
    Daemon::server($server)->power('kill');
    $until(fn (): bool => $state() === 'offline', 30);
    $set(['stopping' => time() - 70, 'said_again' => time() - 5]);
    $copy->step = 'start';
    $is('said again, then a step that fails: tried up to its limit', [[3, 6, 9, 12, 15, 18], 'start'], [array_map(fn (): int => $steps->run($copy), range(1, 6)), $copy->step]);
    $copy->exists && $copy->delete();
    $is('runs', true, $runs());

    // The node goes away.
    $home = $server->node_id;
    $dead = Node::query()->find($home)->replicate();
    $dead->forceFill(['uuid' => (string) Illuminate\Support\Str::uuid(), 'name' => 'rustt-dead', 'fqdn' => '127.0.0.1', 'daemonListen' => 9, 'daemon_token_id' => Illuminate\Support\Str::random(16)])->save();
    $away = fn (bool $gone) => Server::query()->whereKey($server->id)->update(['node_id' => $gone ? $dead->id : $home]);
    $old = $names('server/rust');
    $id = $wipe();
    $until(fn (): bool => isset($row($id)->data['stopping']), 30);
    $away(true);
    $is('waits for it', true, $until(fn (): bool => isset($row($id)->data['away']), 60));
    sleep(20);
    $is('still waits', 'running', $row($id)->status);
    $away(false);
    $is('and goes on', [true, ['done', null]], [$ends($id), $end($id)]);
    $is('runs', true, $runs());

    // It stays away too long, then comes back while everything is put back.
    $old = $names('server/rust');
    $id = $wipe(['map' => ['mode' => 'this', 'seed' => 5]]);
    $until(fn (): bool => isset($row($id)->data['stopping']), 30);
    $away(true);
    $until(fn (): bool => isset($row($id)->data['away']), 60);
    $is('given up', true, $until(function () use ($row, $id): bool {
        $one = $row($id);
        $one->step !== 'mend' && $one->forceFill(['data' => ['away' => time() - 2000] + $one->data])->save();

        return $one->step === 'mend';
    }, 60));
    sleep(3);
    $is('but not left alone', ['running', 'mend'], [$row($id)->status, $row($id)->step]);
    $away(false);
    $is('put back', [true, ['failed', 'node']], [$ends($id, 90), $end($id)]);
    $is('files as before, server on', [$old, true], [$names('server/rust'), $until(fn (): bool => $state() === 'running', 60)]);

    // Longer than that: a person tries again. The files have moved already here.
    $id = $wipe(['start' => false]);
    $ends($id);
    $one = $row($id);
    $away(true);
    $one->forceFill(['status' => 'running', 'step' => 'mend', 'steps' => [...$one->steps, 'mend'], 'data' => ['end' => ['status' => 'failed', 'note' => 'node'], 'mending' => time() - 7 * 3600, 'was_running' => true] + $one->data, 'tick' => $one->tick + 1])->save();
    ToolsforRust\Work::next($one, 0);
    $is('stuck', [true, ['failed', 'stuck'], true], [$ends($id), $end($id), $row($id)->kept]);
    $away(false);
    $is('the folder still has them', true, $names(".rusttools/wipes/$id/world") !== []);
    $is('try again', 202, $ask($full, 'POST', "/wipes/$id/mend"));
    $is('all back', [true, ['failed', 'node'], $old], [$ends($id), $end($id), $names('server/rust')]);
    $is('nothing left to put back', 409, $ask($full, 'POST', "/wipes/$id/mend"));
    $is('server on', true, $until(fn (): bool => $state() === 'running', 60));

    // The disk is full. The node counts what is there only every few minutes, so after the change it is asked until it knows.
    $files->putContent('/big', str_repeat('x', 3_000_000));
    $id = $wipe(['map' => ['mode' => 'this', 'seed' => 6], 'minutes' => [2], 'text' => 'x']);
    Server::query()->whereKey($server->id)->update(['disk' => 2]);
    Daemon::server($server->fresh())->sync();
    $is('the page says it', [409, 'disk'], [$ask($full, 'POST', '/wipes', ['seen' => $seen()] + $wants), $json('stop')]);
    Wipe::query()->whereKey($id)->update(['due_at' => now()]);
    $is('nothing was touched', [true, ['failed', 'disk']], [$ends($id, 200), $end($id)]);
    $is('no file is gone', [], array_values(array_diff($old, $names('server/rust'))));
    Server::query()->whereKey($server->id)->update(['disk' => 500]);
    Daemon::server($server->fresh())->sync();
    $files->deleteFiles('/', ['big']);
    $is('runs', true, $runs());

    // The usual image joins what arrives together into one command: the clock and a person must not speak at once.
    (new Console($server))->say('version');
    $from = microtime(true);
    (new Console($server->fresh()))->say('version');
    $is('two who speak keep a distance', true, microtime(true) - $from >= 0.25);

    // A folder with the name of a file is not a node that is away.
    $files->deleteFiles('/server/rust/cfg', ['server.cfg']);
    $files->createDirectory('server.cfg', '/server/rust/cfg');
    $is('a folder is no text', null, (new ServerFiles($server))->text('server/rust/cfg/server.cfg'));
    $files->deleteFiles('/server/rust/cfg', ['server.cfg']);

    // It fails after the files were moved: here the egg stops accepting the seed in between.
    $old = $names('server/rust');
    $rule = fn (string $rules) => EggVariable::query()->where('egg_id', $server->egg_id)->where('env_variable', 'WORLD_SEED')->update(['rules' => $rules]);
    $id = $wipe(['map' => ['mode' => 'this', 'seed' => 6]]);
    $rule('required|in:1');
    $is('put back', [true, ['failed', 'variable']], [$ends($id), $end($id)]);
    $rule('nullable|string');
    $is('it had moved them', true, isset($row($id)->data['moves']));
    $is('and all is there again', [], array_values(array_diff($old, $names('server/rust'))));
    $is('runs', true, $runs());
} catch (Throwable $problem) {
    // Without this the end below would call an exception a success.
    echo "WRONG ", $problem, "\n";
    $wrong++;
} finally {
    $done();
}
