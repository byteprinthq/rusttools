<?php

// State, figures, people, the helper, updates and restarts on the real panel with a real node. The game and our helper in it are only pretended
// (rust.py). docker exec <panel> php /tmp/rustt/tests/desk.php [keep]
declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Subuser;
use ToolsforRust\Desk;
use ToolsforRust\Figures;
use ToolsforRust\Known;
use ToolsforRust\Plan;
use ToolsforRust\Updates;
use ToolsforRust\Wipe;

require __DIR__.'/setup.php';

try {
    $alma = '76561198000000001';
    $benno = '76561198000000002';
    $plan = ['on' => true, 'what' => ['game', 'framework'], 'when' => 'empty', 'time' => null, 'zone' => null, 'minutes' => [], 'text' => '', 'apart' => 6];
    // Method, path, body, what an owner of every right gets while the server is off, and what somebody who may only look gets.
    $routes = [['GET', '/state', [], 200, 200], ['GET', '/state/now', [], 409, 403], ['GET', '/figures', [], 200, 200], ['PUT', '/figures', ['on' => false], 200, 403], ['GET', '/updates', [], 200, 200],
        ['PUT', '/updates', ['restart' => ['on' => false] + $plan], 200, 403], ['POST', '/restart', ['minutes' => []], 409, 403], ['GET', '/known', [], 200, 403], ['POST', '/known', [], 409, 403], ['GET', "/known/$alma", [], 404, 403],
        ['GET', "/known/$alma/now", [], 409, 403], ['POST', "/known/$alma", ['do' => 'heal'], 409, 403], ['POST', "/known/$alma", ['do' => 'mute'], 409, 403], ['GET', '/items', [], 200, 403], ['GET', '/map', [], 200, 403], ['POST', '/events', ['do' => 'heli'], 409, 403]];
    foreach ($routes as [$method, $path, $body, $owner, $looks]) {
        $is("nobody $method $path", 401, $ask(null, $method, $path, $body));
        $is("stranger $method $path", 404, $ask($stranger, $method, $path, $body));
        $is("viewer $method $path", $looks, $ask($viewer, $method, $path, $body));
        $is("owner $method $path", $owner, $ask($full, $method, $path, $body));
    }
    foreach ([['POST', '/helper'], ['DELETE', '/helper'], ['POST', '/plugins/about']] as [$method, $path]) {
        $is("stranger $method $path", 404, $ask($stranger, $method, $path, ['names' => ['Kits']]));
    }
    $is('viewer puts no helper in', 403, $ask($viewer, 'POST', '/helper'));
    $is('nor takes it away', 403, $ask($viewer, 'DELETE', '/helper'));
    $ask($viewer, 'GET', '/state');
    $is('a viewer without the files sees no seed', null, $json('map'));

    // Off, then on without the helper
    $is('off', 'offline', (function () use ($ask, $full, $json) { $ask($full, 'GET', '/state'); return $json('state'); })());
    Daemon::server($server)->power('start');
    $is('up', true, $until(fn (): bool => $state() === 'running'));
    sleep(3);
    $is('asked now', 200, $ask($full, 'GET', '/state/now'));
    $is('figures of the game', [3, 40, 58], [$json('info.people'), $json('info.most'), $json('info.frames')]);
    $from = microtime(true);
    $ask($full, 'GET', '/state');
    $is('state without waiting for the console', true, microtime(true) - $from < 1.5);
    $is('kept for the next look', 58, $json('info.frames'));
    $is('versions', 200, $ask($full, 'GET', '/updates'));
    $is('people by the game', [200, 'game'], [$ask($full, 'POST', '/known'), $json('by')]);
    $ask($full, 'GET', '/known');
    $is('three people', 3, $json('found'));
    $is('names', true, in_array('ياسمين', array_column($json('people'), 'name'), true));
    $is('no address in a list', false, str_contains((string) json_encode($json()), '203.0.113'));
    $is('search', 1, (function () use ($ask, $full, $json) { $ask($full, 'GET', '/known', ['q' => 'alm']); return count($json('people')); })());
    foreach (['%', '_', "' OR 1=1 --", '\\'] as $words) {
        $is("search $words", 200, $ask($full, 'GET', '/known', ['q' => $words]));
        $is("search $words finds nobody", 0, count($json('people')));
    }
    $is('heal needs the helper', 409, $ask($full, 'POST', "/known/$alma", ['do' => 'heal']));
    $is('mute without it', 200, $ask($full, 'POST', "/known/$alma", ['do' => 'mute', 'name' => "Al\"ma\nquit"]));
    $is('give without it', 200, $ask($full, 'POST', "/known/$alma", ['do' => 'give', 'item' => 'wood', 'amount' => 50]));
    $is('told', true, $until(fn (): bool => in_array("mute $alma", $told(), true) && in_array("inventory.giveto $alma wood 50", $told(), true), 8));

    foreach ([['76561198000000099', ['do' => 'mute'], 'desk_away'], ['76561198000000099', ['do' => 'give', 'item' => 'wood', 'amount' => 1], 'desk_away'], [$alma, ['do' => 'give', 'item' => 'nonsense', 'amount' => 1], 'desk_item']] as [$who, $what, $why]) {
        $is('the game says no: '.json_encode($what), [409, $why], [$ask($full, 'POST', "/known/$who", $what), $json('stop')]);
    }

    // What must never reach the console
    foreach ([['do' => 'give', 'item' => 'wood; quit', 'amount' => 1], ['do' => 'give', 'item' => "wood\nquit", 'amount' => 1], ['do' => 'give', 'item' => 'wood', 'amount' => 0], ['do' => 'give', 'item' => 'wood', 'amount' => 9_999_999], ['do' => 'quit'], ['do' => 'take', 'uid' => '1 2'],
        ['do' => 'to', 'to' => $alma], ['do' => 'to', 'to' => '1'], ['do' => 'place', 'x' => 'a', 'z' => 1], ['do' => 'place', 'x' => 99999, 'z' => 1], ['do' => 'empty', 'part' => '../x'], ['do' => 'message', 'text' => '']] as $bad) {
        $is('refused '.json_encode($bad), 422, $ask($full, 'POST', "/known/$alma", $bad));
    }
    $is('no such person in the address', 404, $ask($full, 'GET', '/known/1%3B%20quit'));
    $is('an event of nobody', 422, $ask($full, 'POST', '/events', ['do' => 'quit']));
    foreach (['heli' => 'eventschedule.triggerevent event_helicopter', 'airdrop' => 'eventschedule.triggerevent event_airdrop'] as $do => $line) {
        $is($do, 200, $ask($full, 'POST', '/events', ['do' => $do]));
        $is("$do told", true, $until(fn (): bool => in_array($line, $told(), true), 8));
    }
    $is('cargo', 200, $ask($full, 'POST', '/events', ['do' => 'cargo']));
    $files->putContent('/busy', '');
    $is('an event the game did not start', [409, 'event_none'], [$ask($full, 'POST', '/events', ['do' => 'cargo']), $json('stop')]);
    $files->deleteFiles('/', ['busy']);

    // The helper
    $is('put in', 200, $ask($full, 'POST', '/helper'));
    $is('there', [true, true], [$json('helper.there'), $json('helper.version') === $json('helper.newest')]);
    sleep(4);
    $is('people by the helper', [200, 'helper'], [$ask($full, 'POST', '/known'), $json('by')]);
    $ask($full, 'GET', '/known');
    $is('also somebody who left', true, in_array('Gone', array_column($json('people'), 'name'), true));
    $is('card', 200, $ask($full, 'GET', "/known/$alma/now"));
    $is('body and bag', [87.5, 'K12', 4], [$json('body.health'), $json('body.grid'), count($json('bag'))]);
    $is('address for who may see it', '203.0.113.7', $json('body.address'));
    $rights = fn (array $names) => Subuser::query()->where('user_id', $viewer->id)->update(['permissions' => json_encode(['websocket.connect', ...$names])]);
    $rights(['file.read', 'file.read-content', 'control.console', 'ext.rusttools.view', 'ext.rusttools.people']);
    $is('a helper of the owner looks', 200, $ask($viewer, 'GET', "/known/$alma/now"));
    $is('without address and bag', [null, null], [$json('body.address'), $json('bag')]);
    $is('not in the whole answer', false, str_contains((string) json_encode($json()), '203.0.113'));
    $is('and heals nobody', 403, $ask($viewer, 'POST', "/known/$alma", ['do' => 'heal']));
    $is('but writes', 200, $ask($viewer, 'POST', "/known/$alma", ['do' => 'message', 'text' => "Hi\nquit; x"]));
    foreach (['heal' => [], 'feed' => [], 'water' => [], 'hurt' => ['amount' => 30], 'mute' => [], 'unmute' => [], 'to' => ['to' => $benno], 'place' => ['x' => 100, 'z' => 200], 'give' => ['item' => 'stones', 'amount' => 700], 'empty' => ['part' => 'belt']] as $do => $more) {
        $is($do, 200, $ask($full, 'POST', "/known/$alma", ['do' => $do, 'name' => 'Alma'] + $more));
        $is("$do by the helper", 'helper', $json('by'));
    }
    $ask($full, 'GET', "/known/$alma/now");
    $is('after it all', [70, 500, 100, 200], array_map(intval(...), [$json('body.health'), $json('body.food'), $json('body.x'), $json('body.z')]));
    $wood = collect($json('bag.main.items'))->firstWhere(2, 'wood');
    $is('take some', [200, 120], [$ask($full, 'POST', "/known/$alma", ['do' => 'take', 'uid' => $wood[1], 'amount' => 120]), $json('taken')]);
    $is('a thing that is gone', [409, true], [$ask($full, 'POST', "/known/$alma", ['do' => 'take', 'uid' => '99999']), str_contains((string) json_encode($json()), 'desk_moved') || $json() !== null]);
    $is('outside the map', 409, $ask($full, 'POST', "/known/$alma", ['do' => 'place', 'x' => 3000, 'z' => 1]));
    $is('no backpack', 409, $ask($full, 'POST', "/known/$alma", ['do' => 'empty', 'part' => 'pack']));
    $is('kill', 200, $ask($full, 'POST', "/known/$alma", ['do' => 'kill']));
    $is('the dead are not fed', 409, $ask($full, 'POST', "/known/$alma", ['do' => 'feed']));
    $is('items by name', [200, true], [$ask($full, 'GET', '/items'), $json('named')]);
    $is('map with places', [200, 3000, 2], [$ask($full, 'GET', '/map'), $json('size'), count($json('places'))]);
    $is('what was done to her', 200, $ask($full, 'GET', "/known/$alma"));
    $is('is written down', true, count($json('history') ?? $json('record') ?? []) >= 12);
    $is('with the name of the thing', true, (bool) preg_grep('/^\d+ Stones$/', array_column($json('history'), 'about')));
    $is('nothing slipped through', 'running', $state());
    $is('no line of theirs alone', false, in_array('quit', $told(), true));
    $is('taken away', [200, false], [$ask($full, 'DELETE', '/helper'), $json('helper.there')]);
    $is('no file left', false, in_array('ZrzurDesk.cs', $names('oxide/plugins'), true));

    // Figures: only when somebody wants them
    $id = $server->id;
    DB::table('rusttools_figures')->where('server_id', $id)->delete();
    Desk::query()->where('server_id', $id)->update(['figures' => false, 'restart' => null, 'plugins' => null, 'looked_at' => null]);
    Updates::tick();
    sleep(6);
    $is('nobody asked for figures', 0, DB::table('rusttools_figures')->where('server_id', $id)->count());
    $is('on', 200, $ask($full, 'PUT', '/figures', ['on' => true]));
    Desk::query()->where('server_id', $id)->update(['looked_at' => null]);
    Updates::tick();
    $is('measured by the worker', true, $until(fn (): bool => DB::table('rusttools_figures')->where('server_id', $id)->exists(), 40));
    $is('shown', [200, true], [$ask($full, 'GET', '/figures', ['hours' => 24]), $json('on')]);
    // The look of every minute reads, asks the servers and writes some seconds later; the daily turn may have written in between.
    [$look, $turn] = [Desk::of($server), Desk::of($server)];
    $turn->note(['turn' => ['at' => 1, 'done' => ['Kits'], 'back' => []], 'bad' => ['Shop' => '2.0.0']]);
    $look->note(['uptime' => 5]);
    $is('two that write do not lose a word of each other', [['Kits'], ['Shop' => '2.0.0'], 5], [Desk::of($server)->seen['turn']['done'] ?? null, Desk::of($server)->seen['bad'] ?? null, Desk::of($server)->seen['uptime'] ?? null]);
    $look->note(['turn' => null, 'bad' => null]);
    $is('and what is taken away is gone', false, isset(Desk::of($server)->seen['turn']) || isset(Desk::of($server)->seen['bad']));
    $is('no other span', 422, $ask($full, 'GET', '/figures', ['hours' => 25]));

    // The verdict about a restart, without doing it
    $desk = Desk::of($server);
    $desk->restart = $plan;
    $desk->seen = [];
    $old = ['game' => ['is' => '1', 'newest' => '2', 'at' => null, 'old' => true]];
    $now = time();
    $judge = fn (array $change = [], int $people = 0, array $versions = []) => (function () use ($desk, $server, $plan, $change, $people, $versions, $old, $now) { $desk->restart = $change + $plan; return Updates::judge($desk, $server, $versions ?: $old, $people, $now); })();
    $is('empty and nobody there', [true, null], [$judge()['do'], $judge()['why']]);
    $is('somebody plays', 'people', $judge(people: 1)['why']);
    $is('nothing new', 'none', $judge(versions: ['game' => ['old' => false] + $old['game']])['why']);
    $is('only the framework counts', 'none', $judge(['what' => ['framework']])['why']);
    $is('at a time that is far', 'time', $judge(['when' => 'time', 'zone' => 'UTC', 'time' => gmdate('H:i', $now + 7200)])['why']);
    $is('at a time that is now', true, $judge(['when' => 'time', 'zone' => 'UTC', 'time' => gmdate('H:i', $now)])['do']);
    $desk->seen = ['tried' => 'game 2'];
    $is('the same is tried once', 'tried', $judge()['why']);
    $desk->seen = [];
    $soon = Plan::query()->forceCreate(['server_id' => $id, 'user_id' => $full->id, 'user_name' => 'rustt-full', 'on' => true, 'kind' => 'map', 'rule' => ['every' => 'once'], 'wants' => ['minutes' => []], 'next_at' => now()->addHours(3)]);
    $is('never close to a planned wipe', 'wipe', $judge()['why']);
    $is('unless it is far enough', true, $judge(['apart' => 2])['do']);
    $soon->delete();

    // A restart with a message before it, and one that is called off
    $is('restart', 202, $ask($full, 'POST', '/restart', ['minutes' => [1], 'text' => "Back in {minutes}\nquit"]));
    $is('two at once', 409, $ask($full, 'POST', '/restart', ['minutes' => []]));
    $run = Wipe::query()->where('server_id', $id)->latest('id')->first();
    $is('said in the game', true, $until(fn (): bool => in_array('say Back in 1 quit', $told(), true), 20));
    $is('called off', 200, $ask($full, 'POST', "/wipes/$run->id/cancel"));
    $is('and over soon', true, $until(fn (): bool => $run->fresh()->status === 'cancelled', 90));
    $is('still runs', 'running', $state());
    $before = $names('server/rust');
    // The start brings a new version, as the usual image does it.
    $files->createDirectory('steamapps', '/');
    $files->putContent('/steamapps/appmanifest_258550.acf', '"buildid" "11"');
    $is('version before', [200, '11'], [$ask($full, 'GET', '/updates', ['again' => true]), $json('versions.game.is')]);
    $files->putContent('/steamapps/appmanifest_258550.acf', '"buildid" "99999999999"');
    $is('at once', 202, $ask($full, 'POST', '/restart', ['minutes' => []]));
    $run = Wipe::query()->where('server_id', $id)->latest('id')->first();
    $is('done', true, $until(fn (): bool => $run->fresh()->status !== 'running', 150));
    $is('and well', ['done', 'running', 'restart'], [$run->fresh()->status, $state(), $run->fresh()->kind]);
    $is('the world is where it was', $before, $names('server/rust'));
    $ask($full, 'GET', '/state');
    $is('what was said before the start is not the state of now', null, $json('info'));
    $is('nor the version of before', [], collect($json('faults'))->where('what', 'old_game')->values()->all());
    $is('version after', [200, '99999999999', false], [$ask($full, 'GET', '/updates'), $json('versions.game.is'), $json('versions.game.old')]);
    $is('in the list of restarts', true, count($json('history')) >= 1);

    // The calendar of the extension Planner, where it is installed: in the language of whoever looks
    if (class_exists(\Planner\Entries::class)) {
        $is('plugins by plan', 200, $ask($admin, 'PUT', '/updates', ['plugins' => ['on' => true, 'time' => '05:30', 'zone' => 'UTC']]));
        $spoke = $admin->language;
        foreach (['en' => 'Rust plugins are updated', 'de' => 'Rust-Plugins werden aktualisiert'] as $language => $words) {
            $admin->newQuery()->whereKey($admin->id)->update(['language' => $language]);
            $is("calendar in $language", [200, $words], [$ask($admin, 'GET', '!/extensions/planner/calendar', ['from' => time(), 'to' => time() + 90000]), collect($json('series'))->firstWhere('from', 'rusttools')['name'] ?? null]);
        }
        $admin->newQuery()->whereKey($admin->id)->update(['language' => $spoke]);
        $ask($admin, 'PUT', '/updates', ['plugins' => ['on' => false, 'time' => '05:30', 'zone' => 'UTC']]);
    }

    // An own command and a pattern with a wipe
    $files->putContent('/server/rust/old copy 1.sav.bak', 'x');
    $ask($full, 'GET', '/wipes/look');
    $seen = [...collect($json('kinds'))->flatMap(fn (array $kind): array => array_column($kind['files'], 'name'))->all(), ...array_column($json('others') ?? [], 'name')];
    $is('wipe', 202, $ask($full, 'POST', '/wipes', ['seen' => $seen, 'kind' => 'map', 'kinds' => ['world'], 'others' => [], 'data' => [], 'map' => ['mode' => 'keep'], 'minutes' => [], 'text' => '', 'backup' => false, 'start' => true, 'patterns' => ['old copy ?.sav.*'], 'commands' => ['my.command one']]));
    $json('stop') === null || print(json_encode($json())."\n");
    $run = Wipe::query()->where('server_id', $id)->latest('id')->first();
    $is('wiped', true, $until(fn (): bool => $run->fresh()->status !== 'running', 150));
    $is('well', 'done', $run->fresh()->status);
    $is('the command came first', true, in_array('my.command one', $told(), true));
    $is('the pattern too', false, in_array('old copy 1.sav.bak', $names('server/rust'), true));
    foreach ([['patterns' => ['../x*']], ['patterns' => ['**']], ['patterns' => ['/etc/*']], ['commands' => ["a\nquit"]], ['commands' => ['1', '2', '3', '4', '5', '6']]] as $bad) {
        $is('refused '.json_encode($bad), 422, $ask($full, 'POST', '/wipes', $bad + ['seen' => [], 'kind' => 'map', 'kinds' => ['world'], 'others' => [], 'data' => [], 'map' => ['mode' => 'keep'], 'minutes' => [], 'text' => '', 'backup' => false, 'start' => true]));
    }

    // Ten thousand people
    $rows = [];
    for ($n = 0; $n < 10_000; $n++) {
        $rows[] = ['server_id' => $id, 'steam' => (string) (76561198100000000 + $n), 'name' => "Somebody $n", 'first' => time() - 9_000_000, 'last' => time() - $n * 60];
    }
    foreach (array_chunk($rows, 1000) as $some) {
        DB::table('rusttools_people')->insert($some);
    }
    foreach ([['page' => 1], ['q' => 'body 99'], ['page' => 200]] as $query) {
        $from = microtime(true);
        $is('many people '.json_encode($query), 200, $ask($full, 'GET', '/known', $query));
        printf("  %s in %d ms\n", json_encode($query), (microtime(true) - $from) * 1000);
        $is('quickly enough', true, microtime(true) - $from < 2);
    }

    // A console that says nothing
    $files->putContent('/silent', '');
    Cache::forget("rusttools:info:$id");
    $from = microtime(true);
    $is('a silent game', 409, $ask($full, 'GET', '/state/now'));
    $is('the page still comes', 200, $ask($full, 'GET', '/state'));
    printf("  silent: %d ms\n", (microtime(true) - $from) * 1000);
} catch (Throwable $problem) {
    // Without this the end below would call an exception a success.
    echo "WRONG ", $problem, "\n";
    $wrong++;
} finally {
    $done();
}
