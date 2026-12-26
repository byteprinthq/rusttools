<?php

// Everything through the real panel, its worker and a real node. Needs the internet for umod.org.
// docker build -t byteprint-rust-test:1 tests
// docker cp . <panel>:/tmp/rustt && docker exec <panel> php /tmp/rustt/tests/panel.php [keep]
declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Subuser;
use ToolsforRust\Clock;
use ToolsforRust\Plan;
use ToolsforRust\Wipe;

require __DIR__.'/setup.php';

try {
    // Who gets in, on every route.
    $map = ['mode' => 'keep'];
    $wants = ['seen' => [], 'kind' => 'map', 'kinds' => ['world', 'paths', 'signs'], 'others' => [], 'data' => [], 'map' => $map, 'minutes' => [], 'text' => '', 'backup' => false, 'start' => true];
    $plan = ['on' => true, 'rule' => ['type' => 'forced', 'after' => 0]] + $wants;
    $routes = [
        ['GET', '/here', [], 200], ['GET', '/wipes', [], 200], ['GET', '/wipes/look', [], 403], ['POST', '/wipes', $wants, 403], ['POST', '/wipes/1/cancel', [], 403], ['POST', '/wipes/1/back', ['seen' => [], 'backup' => false, 'start' => true], 403],
        ['GET', '/wipes/1/back', [], 403], ['POST', '/wipes/1/mend', [], 403], ['GET', '/plans/1/look', [], 404], ['POST', '/plugins/Give/config/show', ['sum' => str_repeat('a', 64)], 403], ['GET', '/plugins/Give/saving', [], 403],
        ['DELETE', '/wipes/1', [], 403], ['POST', '/plans/preview', ['rule' => ['type' => 'forced']], 200], ['POST', '/plans', $plan, 403], ['PUT', '/plans/1', $plan, 403], ['DELETE', '/plans/1', [], 403],
        ['GET', '/plugins', [], 200], ['GET', '/plugins/loaded', [], 403], ['GET', '/plugins/search', [], 403], ['PUT', '/framework', ['value' => 'oxide'], 403], ['POST', '/plugins/Give/install', [], 403], ['POST', '/plugins/Give/back', [], 403],
        ['POST', '/plugins/Give/tell', ['do' => 'load'], 403], ['GET', '/plugins/Give/config', [], 403], ['PUT', '/plugins/Give/config', ['text' => '{}', 'sum' => str_repeat('a', 64), 'now' => false], 403], ['DELETE', '/plugins/Give', [], 403],
        ['GET', '/rights', [], 403], ['GET', '/rights/admin', [], 403], ['POST', '/rights', ['do' => 'add', 'group' => 'x'], 403], ['GET', '/settings', [], 403], ['PUT', '/settings', ['values' => ['server.pve' => 'true']], 403], ['POST', '/settings/reload', [], 403],
        ['GET', '/people', [], 403], ['GET', '/people/online', [], 403], ['POST', '/people', ['do' => 'kick', 'id' => '76561198000000001'], 403], ['POST', '/quick', ['do' => 'save'], 403],
    ];
    foreach ($routes as [$method, $path, $body, $want]) {
        $is("viewer $method $path", $want, $ask($viewer, $method, $path, $body));
        $is("stranger $method $path", 404, $ask($stranger, $method, $path, $body));
        $is("nobody $method $path", 401, $ask(null, $method, $path, $body));
    }

    // Which servers it is for.
    $ask($full, 'GET', '/here');
    $is('fits', true, $json('fits'));
    $settings->setMany(['eggs' => ['Something else']]);
    $ask($full, 'GET', '/here');
    $is('fits not', false, $json('fits'));
    $is('and is closed', 404, $ask($full, 'GET', '/wipes'));
    $settings->setMany(['eggs' => []]);

    // While it is off.
    $is('look while off', 200, $ask($full, 'GET', '/wipes/look'));
    $is('off', ['offline', 'server/rust', 'oxide', 'free'], [$json('state'), $json('folder'), $json('data') === null ? null : explode('/', $json('data.folder'))[0], $json('backup')]);
    $is('online while off', 409, $ask($full, 'GET', '/people/online'));
    $is('its word', 'offline', $json('stop'));
    $is('quick while off', 409, $ask($full, 'POST', '/quick', ['do' => 'save']));
    $is('owner while off', 200, $ask($full, 'POST', '/people', ['do' => 'owner', 'id' => '76561198000000001', 'name' => 'Al"ma; quit']));
    $is('moderator while off', 200, $ask($full, 'POST', '/people', ['do' => 'moderator', 'id' => '76561198000000009', 'name' => 'Mo']));
    $is('ban while off', 409, $ask($full, 'POST', '/people', ['do' => 'ban', 'id' => '76561198000000009']));
    $is('users.cfg', "ownerid 76561198000000001 \"Al'ma, quit\" \"\"\nmoderatorid 76561198000000009 \"Mo\" \"\"\n", $files->getContent('/server/rust/cfg/users.cfg'));

    Daemon::server($server)->power('start');
    $is('runs', true, $until(fn (): bool => $state() === 'running'));

    // People
    $is('online', 200, $ask($full, 'GET', '/people/online'));
    $is('names', ['Alma', 'Benno "the brick" [EU]', 'ياسمين'], array_column($json('players') ?? [], 'name'));
    $is('no addresses', false, str_contains((string) $last->getContent(), '203.0.113'));
    $is('again', 200, $ask($full, 'GET', '/people/online'));
    $is('ban', 200, $ask($full, 'POST', '/people', ['do' => 'ban', 'id' => '76561198000000002', 'name' => 'Benno', 'reason' => "bad\nquit", 'time' => '7d']));
    $is('kick', 200, $ask($full, 'POST', '/people', ['do' => 'kick', 'id' => '76561198000000001', 'reason' => 'x']));
    $is('take the role', 200, $ask($full, 'POST', '/people', ['do' => 'nothing', 'id' => '76561198000000009']));
    $until(fn (): bool => in_array('server.writecfg', $told(), true), 5);
    $is('commands one by one', true, in_array('banid 76561198000000002 "Benno" "bad quit" 7d', $told(), true) && in_array('kick 76561198000000001 "x"', $told(), true));
    sleep(1);
    $ask($full, 'GET', '/people');
    $is('lists', [['76561198000000001'], [], ['76561198000000002']], [array_column($json('owners'), 'id'), $json('moderators'), array_column($json('bans'), 'id')]);
    $is('unban', 200, $ask($full, 'POST', '/people', ['do' => 'unban', 'id' => '76561198000000002']));
    foreach ([['do' => 'kick', 'id' => '1; quit'], ['do' => 'kick', 'id' => "76561198000000001\nquit"], ['do' => 'x', 'id' => '76561198000000001'], ['do' => 'ban', 'id' => '76561198000000001', 'time' => '7d; quit']] as $bad) {
        $is('wrong person '.json_encode($bad), 422, $ask($full, 'POST', '/people', $bad));
    }
    Daemon::server($server)->commands('many 150');
    sleep(1);
    $is('very many', 200, $ask($full, 'GET', '/people/online'));
    $is('all of them', true, count($json('players') ?? []) >= 150);

    // Quick
    foreach (['save', 'day', 'night'] as $do) {
        $is("quick $do", 200, $ask($full, 'POST', '/quick', ['do' => $do]));
    }
    $is('say', 200, $ask($full, 'POST', '/quick', ['do' => 'say', 'text' => "Hallo\nquit; \"x\" مرحبا"]));
    $is('say nothing', 422, $ask($full, 'POST', '/quick', ['do' => 'say', 'text' => " \n "]));
    $is('another command', 422, $ask($full, 'POST', '/quick', ['do' => 'quit']));
    sleep(1);
    $is('said', true, in_array("say Hallo quit, 'x' مرحبا", $told(), true) && in_array('env.time 12', $told(), true));
    $is('still runs', 'running', $state());

    // Settings
    $ask($full, 'GET', '/settings');
    $of = fn (string $key): array => array_values(array_filter($json('settings'), fn (array $one): bool => $one['key'] === $key))[0];
    $is('from the start command', ['A Rust Server', 'start', false], [$of('server.hostname')['value'], $of('server.hostname')['from'], $of('server.hostname')['fixed']]);
    $is('fixed by the egg', true, $of('server.maxplayers')['fixed']);
    $is('default', ['game', '1440'], [$of('decay.upkeep_period_minutes')['from'], $of('decay.upkeep_period_minutes')['value']]);
    $files->putContent('/server/rust/cfg/server.cfg', "// mine\nserver.pve 1\nmy.own \"x\"\n");
    $is('save', 200, $ask($full, 'PUT', '/settings', ['values' => ['server.hostname' => 'Neu | مرحبا', 'decay.scale' => '0.5', 'server.pve' => null, 'server.tags' => 'weekly,EU', 'server.description' => 'one\ntwo', 'wipetimer.wipetimezone' => 'Europe/Berlin']]));
    $is('server.cfg', "// mine\nmy.own \"x\"\ndecay.scale 0.5\nserver.tags \"weekly,EU\"\nserver.description \"one\\ntwo\"\nwipetimer.wipetimezone \"Europe/Berlin\"\n", $files->getContent('/server/rust/cfg/server.cfg'));
    $is('and the variable', 'Neu | مرحبا', $server->fresh()->resolvedVariables()->firstWhere('env_variable', 'HOSTNAME')->server_value);
    foreach ([['server.hostname' => "a\nquit"], ['server.hostname' => 'a"; quit'], ['server.tags' => 'weekly,own'], ['decay.scale' => '-1'], ['decay.scale' => '1e5'], ['server.pve' => 'maybe'], ['server.url' => 'http://example.com'], ['server.url' => 'javascript:alert(1)'], ['rcon.password' => 'x'], ['server.gamemode' => 'vanilla'], ['server.itemdespawn' => ['x']], ['server.description' => 'a\\x']] as $bad) {
        $is('wrong setting '.json_encode($bad), 422, $ask($full, 'PUT', '/settings', ['values' => $bad]));
    }
    $is('fixed one', 403, $ask($full, 'PUT', '/settings', ['values' => ['server.maxplayers' => '80']]));
    $is('fixed one for an admin', 200, $ask($admin, 'PUT', '/settings', ['values' => ['server.maxplayers' => '80']]));
    $is('reload', 200, $ask($full, 'POST', '/settings/reload'));

    // Plugins
    $is('search', 200, $ask($full, 'GET', '/plugins/search', ['words' => 'radar']));
    $is('found', true, in_array('AdminRadar', array_column($json('plugins'), 'name'), true) && ! isset($json('plugins.0')['sum']));
    $is('install', 200, $ask($full, 'POST', '/plugins/Give/install'));
    $is('says where', ['Give.cs', 'oxide/plugins', true], [$json('file'), $json('folder'), $json('size') === strlen($files->getContent('/oxide/plugins/Give.cs'))]);
    $is('there', true, in_array('Give.cs', $names('oxide/plugins'), true));
    $is('not there', 404, $ask($full, 'POST', '/plugins/NoSuchPluginAtAll123/install'));
    $is('no path', 404, $ask($full, 'POST', '/plugins/..%2F..%2Fx/install'));
    $files->putContent('/oxide/plugins/Old.cs', "// Requires: ImageLibrary\n[Info(\"Old one\", \"Me\", \"0.1.0\")]\nclass Old {}");
    $files->putContent('/oxide/plugins/Bad.cs', "[Info(\"Bad\", \"Me\", \"1.0.0\")]\nclass BROKEN {}");
    sleep(3);
    $is('list', 200, $ask($full, 'GET', '/plugins'));
    $is('read', ['Bad' => '1.0.0', 'Give' => true, 'Old' => '0.1.0'], collect($json('plugins'))->mapWithKeys(fn ($p) => [$p['name'] => $p['name'] === 'Give' ? strlen((string) $p['version']) > 2 : $p['version']])->all());
    $is('loaded', 200, $ask($full, 'GET', '/plugins/loaded'));
    $is('states', ['Bad' => 'failed', 'Give' => 'loaded', 'Old' => 'loaded'], collect($json('plugins'))->sortBy('file')->mapWithKeys(fn ($p) => [$p['file'] => $p['state']])->all());
    $is('unload', 200, $ask($full, 'POST', '/plugins/Old/tell', ['do' => 'unload']));
    $is('unload another', 404, $ask($full, 'POST', '/plugins/Nope/tell', ['do' => 'unload']));
    $is('another word', 422, $ask($full, 'POST', '/plugins/Old/tell', ['do' => 'grant']));
    $ask($full, 'GET', '/plugins/loaded');
    $is('unloaded', 'unloaded', collect($json('plugins'))->firstWhere('file', 'Old')['state'] ?? null);
    $is('config', 200, $ask($full, 'GET', '/plugins/Give/config'));
    [$text, $sum] = [$json('text'), $json('sum')];
    $new = str_replace('5.0', '7.0', $text);
    $is('not JSON', 422, $ask($full, 'PUT', '/plugins/Give/config', ['text' => '{"a":}', 'sum' => $sum, 'now' => true]));
    $is('write', 200, $ask($full, 'PUT', '/plugins/Give/config', ['text' => $new, 'sum' => $sum, 'now' => true]));
    $is('the queue does the rest', [true, true], [$json('loading'), $until(fn (): bool => $ask($full, 'GET', '/plugins/Give/saving') === 200 && $json('state') === 'done', 30)]);
    $is('nothing waits any more', [], $names('.rusttools/saving'));
    $is('word for word', $new, $files->getContent('/oxide/config/Give.json'));
    $is('somebody else was faster', 409, $ask($full, 'PUT', '/plugins/Give/config', ['text' => $text, 'sum' => $sum, 'now' => true]));
    $is('unload, write, load', ['oxide.unload Give', 'oxide.load Give'], array_values(array_filter($told(), fn ($c) => str_ends_with($c, 'load Give'))));
    // Only a list or a group is settings.
    foreach (['7', 'null', '"x"', 'true'] as $bare) {
        $is("bare $bare", 422, $ask($full, 'PUT', '/plugins/Give/config', ['text' => $bare, 'sum' => hash('sha256', $new), 'now' => false]));
    }
    // Secrets stay on the server until somebody asks.
    $secret = '{"Discord webhook": "https://discord.com/api/webhooks/1/abcSECRET", "Rate": 5.0, "Password": "hunter2"}';
    $files->putContent('/oxide/config/Give.json', $secret);
    $ask($full, 'GET', '/plugins/Give/config');
    $is('covered', [2, false, false], [$json('covered'), str_contains((string) $last->getContent(), 'SECRET'), str_contains((string) $last->getContent(), 'hunter2')]);
    [$text, $sum] = [$json('text'), $json('sum')];
    $is('only with the right for plugins', 403, $ask($viewer, 'POST', '/plugins/Give/config/show', ['sum' => $sum]));
    $is('shown when asked', 200, $ask($full, 'POST', '/plugins/Give/config/show', ['sum' => $sum]));
    $is('the words', ['"https://discord.com/api/webhooks/1/abcSECRET"', '"hunter2"'], $json('words'));
    $is('and it is in the log', 1, DB::table('activity_logs')->where('event', 'server:rusttools.plugin_secrets')->where('actor_id', $full->id)->count());
    $is('saved with covers', 200, $ask($full, 'PUT', '/plugins/Give/config', ['text' => str_replace('5.0', '6.0', $text), 'sum' => $sum, 'now' => false]));
    $is('secrets are back in place', str_replace('5.0', '6.0', $secret), $files->getContent('/oxide/config/Give.json'));
    $is('take out', 200, $ask($full, 'DELETE', '/plugins/Old'));
    $ask($full, 'GET', '/plugins');
    $is('waits', [['Bad', 'Give'], ['Old']], [array_column($json('plugins'), 'name'), $json('removed')]);
    $is('bring back', 200, $ask($full, 'POST', '/plugins/Old/back'));
    $is('update', 200, $ask($full, 'POST', '/plugins/Give/install'));
    $ask($full, 'GET', '/plugins');
    $is('older one kept', true, collect($json('plugins'))->firstWhere('name', 'Give')['old']);
    $is('newest', 200, $ask($viewer, 'GET', '/plugins/Give/newest'));
    $is('newest, unknown', false, $ask($viewer, 'GET', '/plugins/Old/newest') === 200 ? $json('found') : null);
    $settings->setMany(['umod' => false]);
    $is('umod switched off', 409, $ask($full, 'GET', '/plugins/search'));
    $settings->setMany(['umod' => true]);

    // Permission groups
    $is('rights', 200, $ask($full, 'GET', '/rights'));
    $is('no plugin offers anything', [['default', 'admin'], []], [$json('groups'), $json('permissions')]);
    $giveRights('/oxide/plugins');
    sleep(3);
    $ask($full, 'GET', '/rights');
    $is('what two plugins offer', ['kits.admin', 'kits.vip', 'vanish.allow'], $json('permissions'));
    $is('add', 200, $ask($full, 'POST', '/rights', ['do' => 'add', 'group' => 'vip']));
    $is('its answer', "Group 'vip' created", $json('said'));
    $ask($full, 'POST', '/rights', ['do' => 'grant', 'group' => 'vip', 'permission' => 'kits.admin']);
    $ask($full, 'POST', '/rights', ['do' => 'join', 'group' => 'vip', 'person' => '76561198000000001']);
    $is('group', 200, $ask($full, 'GET', '/rights/vip'));
    $is('in it', ['people' => ['76561198000000001'], 'rights' => ['kits.admin'], 'parent' => null], $json());
    $ask($full, 'POST', '/rights', ['do' => 'grant', 'group' => 'vip', 'permission' => 'no.such']);
    $is('what the server says', "Permission 'no.such' doesn't exist", $json('said'));
    // What makes somebody as strong as the owner asks first.
    foreach ([['grant', 'default', '*', null, 'sure_everybody'], ['grant', 'vip', '*', null, 'sure_all'], ['grant', 'vip', 'kits.*', null, 'sure_all'], ['grant', 'admin', 'kits.admin', null, 'sure_admin'], ['join', 'admin', null, '76561198000000002', 'sure_admin']] as [$do, $group, $permission, $who, $word]) {
        $body = ['do' => $do, 'group' => $group, 'permission' => $permission, 'person' => $who];
        $is("$do $group asks", [409, $word], [$ask($full, 'POST', '/rights', $body), $json('stop')]);
        $is("$do $group, yes", 200, $ask($full, 'POST', '/rights', $body + ['sure' => true]));
    }
    // A harmless name, but it holds a star.
    $ask($full, 'POST', '/rights', ['do' => 'grant', 'group' => 'vip', 'permission' => '*', 'sure' => true]);
    $is('a group with a star', [409, 'sure_admin'], [$ask($full, 'POST', '/rights', ['do' => 'join', 'group' => 'vip', 'person' => '76561198000000003']), $json('stop')]);
    $ask($full, 'POST', '/rights', ['do' => 'revoke', 'group' => 'vip', 'permission' => '*']);
    $ask($full, 'POST', '/rights', ['do' => 'revoke', 'group' => 'default', 'permission' => '*']);
    $files->deleteFiles('/oxide/plugins', ['Kits.cs', 'Vanish.cs']);
    $files->deleteFiles('/oxide/data', ['Kits.json', 'Vanish.json']);
    sleep(2);
    $rights = Subuser::query()->where('user_id', $full->id)->first();
    $all = $rights->permissions;
    $rights->update(['permissions' => array_values(array_diff($all, ['ext.rusttools.permissions']))]);
    $is('the right for plugins is not enough', [403, 403, 200], [$ask($full, 'POST', '/rights', ['do' => 'join', 'group' => 'admin', 'person' => '76561198000000003']), $ask($full, 'GET', '/rights'), $ask($full, 'GET', '/plugins')]);
    $rights->update(['permissions' => $all]);
    foreach ([['do' => 'add', 'group' => 'a b'], ['do' => 'add', 'group' => "a\nquit"], ['do' => 'grant', 'group' => 'vip'], ['do' => 'join', 'group' => 'vip', 'person' => 'x']] as $bad) {
        $is('wrong group '.json_encode($bad), 422, $ask($full, 'POST', '/rights', $bad));
    }

    // Wipes: first what is there.
    $files->putContent('/server/rust/Log.1.txt', 'x');
    $files->putContent('/oxide/data/Kits.json', '{}');
    $ask($full, 'GET', '/wipes/look');
    $kinds = collect($json('kinds'))->keyBy('kind');
    $is('world files', 4, count($kinds['world']['files']));
    $is('unknown', ['Log.1.txt'], array_column($json('others'), 'name'));
    $is('stays', ['cfg', 'companion.id'], collect($json('stays'))->sort()->values()->all());
    $is('locked data', true, collect($json('data.files'))->firstWhere('name', 'oxide.users.data')['locked']);
    $is('map now', ['4242', '3000', null], [$json('map.seed'), $json('map.size'), $json('map.url')]);
    $seen = $kinds->flatMap(fn ($kind) => array_column($kind['files'], 'name'))->push('Log.1.txt')->values()->all();
    $old = $names('server/rust');
    foreach ([['kind' => 'x'], ['kinds' => ['cfg']], ['others' => ['../cfg']], ['others' => ['a/b']], ['data' => ["a\nb"]], ['map' => ['mode' => 'this']], ['map' => ['mode' => 'this', 'seed' => -1]], ['map' => ['mode' => 'new', 'size' => 500]], ['map' => ['mode' => 'own', 'url' => 'file:///etc/passwd']], ['map' => ['mode' => 'own', 'url' => 'https://x.test/$(id).map']], ['minutes' => [5], 'text' => ''], ['minutes' => [99999]]] as $bad) {
        $is('wrong wipe '.json_encode($bad), 422, $ask($full, 'POST', '/wipes', $bad + ['seen' => $seen] + $wants));
    }
    $is('files nobody saw', 409, $ask($full, 'POST', '/wipes', $wants));
    $is('its word', 'files', $json('stop'));

    // With a message, cancelled while it waits.
    $is('announced', 202, $ask($full, 'POST', '/wipes', ['minutes' => [2, 1], 'text' => 'Wipe in {minutes} min'] + ['seen' => $seen] + $wants));
    $id = $json('running.id');
    $is('only one', 409, $ask($full, 'POST', '/wipes', ['seen' => $seen] + $wants));
    $is('told', true, $until(fn (): bool => in_array('say Wipe in 2 min', $told(), true), 20));
    $is('cancel', 200, $ask($full, 'POST', "/wipes/$id/cancel"));
    $is('cancelled', true, $until(fn (): bool => Wipe::query()->find($id)->status === 'cancelled', 30));
    $is('nothing happened', [$old, 'running'], [$names('server/rust'), $state()]);

    // The whole way: backup, plugin data, new seed and size.
    $is('wipe', 202, $ask($full, 'POST', '/wipes', ['kind' => 'both', 'kinds' => ['world', 'paths', 'signs', 'blueprints'], 'others' => ['Log.1.txt'], 'data' => ['Kits.json', 'oxide.users.data'], 'map' => ['mode' => 'this', 'seed' => 777, 'size' => 3500], 'backup' => true] + ['seen' => $seen] + $wants));
    $id = $json('running.id');
    $is('done', true, $until(fn (): bool => Wipe::query()->find($id)->status !== 'running', 150));
    $wipe = Wipe::query()->find($id);
    $is('well', ['done', null, true], [$wipe->status, $wipe->note, $wipe->kept]);
    $is('new world', true, in_array('proceduralmap.3500.777.281.sav', $names('server/rust'), true) && ! in_array('proceduralmap.3000.4242.281.sav', $names('server/rust'), true));
    $is('the rest stays', true, array_diff(['cfg', 'companion.id', 'player.deaths.5.db', 'player.states.281.db'], $names('server/rust')) === []);
    $is('unknown one went', false, in_array('Log.1.txt', $names('server/rust'), true));
    $is('plugin data', ['Give.json', 'Old.json', 'oxide.groups.data', 'oxide.users.data'], $names('oxide/data'));
    $is('saved first', true, in_array('server.save', $told(), true));
    $backup = Backup::query()->where('server_id', $server->id)->latest('id')->first();
    $is('backup', true, $backup?->is_successful);
    echo "backup: $backup->uuid of $server->uuid, $backup->bytes bytes\n";
    $was = $files->getContent("/.rusttools/wipes/$id/world/proceduralmap.3000.4242.281.sav");

    // And back.
    $is('back', 202, $ask($full, 'POST', "/wipes/$id/back", ['seen' => [], 'backup' => false, 'start' => true]));
    $back = $json('running.id');
    $is('back done', true, $until(fn (): bool => Wipe::query()->find($back)->status !== 'running', 90));
    $is('back well', ['done', null], [Wipe::query()->find($back)->status, Wipe::query()->find($back)->note]);
    $is('old files', $old, array_values(array_filter($names('server/rust'), fn ($n) => true)));
    $is('old data', true, in_array('Kits.json', $names('oxide/data'), true));
    $is('old seed', ['4242', '3000'], [$server->fresh()->resolvedVariables()->firstWhere('env_variable', 'WORLD_SEED')->server_value, $server->fresh()->resolvedVariables()->firstWhere('env_variable', 'WORLD_SIZE')->server_value]);
    $is('the same world', substr($was, 0, 30), substr($files->getContent('/server/rust/proceduralmap.3000.4242.281.sav'), 0, 30) === substr($was, 0, 30) ? substr($was, 0, 30) : 'saved again since, which is fine');
    $is('back only once', 409, $ask($full, 'POST', "/wipes/$id/back", ['seen' => [], 'backup' => false, 'start' => true]));
    $is('forward again', 202, $ask($full, 'POST', "/wipes/$back/back", ['seen' => [], 'backup' => false, 'start' => true]));
    $again = $json('running.id');
    $is('forward done', true, $until(fn (): bool => Wipe::query()->find($again)->status !== 'running', 90));
    $is('the newer world', true, in_array('proceduralmap.3500.777.281.map', $names('server/rust'), true) && ! in_array('proceduralmap.3000.4242.281.map', $names('server/rust'), true));

    // It does not start any more: said, not hidden.
    $files->putContent('/keep.py', $files->getContent('/rust.py'));
    $files->putContent('/rust.py', 'raise SystemExit(1)');
    $ask($full, 'POST', '/wipes', ['seen' => [...$seen, ...$names('server/rust')]] + $wants);
    $id = $json('running.id');
    $until(fn (): bool => Wipe::query()->find($id)->status !== 'running', 150);
    $is('does not start', ['done', 'crashed'], [Wipe::query()->find($id)->status, Wipe::query()->find($id)->note]);
    $files->putContent('/rust.py', $files->getContent('/keep.py'));
    $until(fn (): bool => $state() === 'offline', 60);

    // Plans
    $is('preview', 200, $ask($viewer, 'POST', '/plans/preview', ['rule' => ['type' => 'weekly', 'zone' => 'Europe/Berlin', 'time' => '18:00', 'weekday' => 4]]));
    $is('twelve dates', 12, count($json('dates')));
    foreach ([['type' => 'weekly', 'zone' => 'Mars/Base', 'time' => '18:00', 'weekday' => 4], ['type' => 'weekly', 'zone' => 'UTC', 'time' => '25:00', 'weekday' => 4], ['type' => 'weekly', 'zone' => 'UTC', 'time' => '18:00', 'weekday' => 7], ['type' => 'biweekly', 'zone' => 'UTC', 'time' => '18:00', 'first' => 'soon'], ['type' => 'monthly', 'zone' => 'UTC', 'time' => '18:00', 'weekday' => 1, 'nth' => 5]] as $bad) {
        $is('wrong rule '.json_encode($bad), 422, $ask($full, 'POST', '/plans/preview', ['rule' => $bad]));
    }
    $is('plan', 200, $ask($full, 'POST', '/plans', ['rule' => ['type' => 'weekly', 'zone' => 'UTC', 'time' => '18:00', 'weekday' => 4], 'map' => ['mode' => 'list', 'seeds' => [['seed' => 11], ['seed' => 22, 'size' => 4000]], 'order' => 'turn']] + $plan));
    $small = $json('plan.id');
    $is('bigger plan', 200, $ask($full, 'POST', '/plans', ['kind' => 'both', 'kinds' => ['world', 'blueprints']] + $plan));
    $big = $json('plan.id');
    // Both are due now: the bigger one happens, the other steps aside.
    Plan::query()->whereKey([$small, $big])->update(['next_at' => now()->subSeconds(5)]);
    Clock::tick();
    $is('one of two', ['skipped' => 'same_day', 'running' => null], Wipe::query()->whereIn('plan_id', [$small, $big])->orderByDesc('status')->pluck('note', 'status')->all());
    $is('next date', true, Plan::query()->find($big)->next_at->isFuture() && Plan::query()->find($small)->next_at->isFuture());
    $ran = Wipe::query()->where('plan_id', $big)->first();
    $is('plan done', true, $until(fn (): bool => $ran->fresh()->status !== 'running', 90));
    $is('plan well', ['done', null], [$ran->fresh()->status, $ran->fresh()->note]);
    Wipe::query()->whereKey($ran->id)->update(['due_at' => now()->subDays(2)]);
    foreach (['11', '22'] as $seed) {
        Plan::query()->whereKey($small)->update(['next_at' => now()->subSeconds(5)]);
        Clock::tick();
        $ran = Wipe::query()->where('plan_id', $small)->latest('id')->first();
        $until(fn (): bool => $ran->fresh()->status !== 'running', 90);
        $is("seed $seed from the list", $seed, $ran->fresh()->data['to']['seed'] ?? null);
    }
    Plan::query()->whereKey($small)->update(['next_at' => now()->subHours(3)]);
    Clock::tick();
    $is('missed', 'missed', Wipe::query()->where('plan_id', $small)->latest('id')->value('note'));
    Subuser::query()->where('user_id', $full->id)->update(['permissions' => json_encode(['websocket.connect', 'ext.rusttools.view'])]);
    Plan::query()->whereKey($small)->update(['next_at' => now()]);
    Clock::tick();
    $is('without the right it stops', [false, 'rights'], [Plan::query()->find($small)->on, Plan::query()->find($small)->note]);
    $is('two old worlds stay', 2, Wipe::query()->where('server_id', $server->id)->where('kept', true)->count());
    $is('and their folders', Wipe::query()->where('server_id', $server->id)->where('kept', true)->pluck('id')->map(strval(...))->sort()->values()->all(), $names('.rusttools/wipes'));
    $is('delete a plan', 204, $ask($admin, 'DELETE', "/plans/$small"));
    $is('history', 200, $ask($viewer, 'GET', '/wipes'));

    // Carbon says the same in other words.
    $files->createDirectory('steamapps', '/');
    $files->putContent('/steamapps/appmanifest_258550.acf', 'x');
    $is('from Oxide to Carbon', [200, true], [$ask($admin, 'PUT', '/framework', ['value' => 'carbon']), $json('checks')]);
    $is('Steam looks at every file next time', false, in_array('appmanifest_258550.acf', $names('steamapps'), true));
    $server = $server->fresh();
    Daemon::server($server)->power('restart');
    sleep(4);
    $until(fn (): bool => $state() === 'running');
    foreach (['Give', 'Old', 'Bad'] as $name) {
        $files->putContent("/carbon/plugins/$name.cs", $files->getContent("/oxide/plugins/$name.cs"));
    }
    sleep(3);
    $is('carbon loaded', 200, $ask($admin, 'GET', '/plugins/loaded'));
    $is('carbon states', ['failed', 'loaded', 'loaded'], collect($json('plugins'))->pluck('state')->sort()->values()->all());
    $giveRights('/carbon/plugins');
    sleep(3);
    $ask($admin, 'POST', '/rights', ['do' => 'grant', 'group' => 'admin', 'permission' => 'kits.admin', 'sure' => true]);
    $is('carbon group', 200, $ask($admin, 'GET', '/rights/admin'));
    $is('carbon rights', ['kits.admin'], $json('rights'));

    $is('every action is in the log', true, DB::table('activity_logs')->where('event', 'like', 'server:rusttools.%')->distinct()->count('event') >= 18);
    $is('clear', 0, Artisan::call('rusttools:clear', ['--force' => true]));
    $is('cleared', false, in_array('.rusttools', $names('/'), true));
} catch (Throwable $problem) {
    // Without this the end below would call an exception a success.
    echo "WRONG ", $problem, "\n";
    $wrong++;
} finally {
    $done();
}
