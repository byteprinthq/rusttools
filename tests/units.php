<?php

// Sums and reading, without a server: docker cp . <panel>:/tmp/rustt && docker exec <panel> php /tmp/rustt/tests/units.php
declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use ToolsforRust\Answers;
use ToolsforRust\Cfg;
use ToolsforRust\Dates;
use ToolsforRust\Helper;
use ToolsforRust\Info;
use ToolsforRust\Map;
use ToolsforRust\Mods;
use ToolsforRust\Pictures;
use ToolsforRust\Place;
use ToolsforRust\Plan;
use ToolsforRust\PluginsTurn;
use ToolsforRust\Secrets;
use ToolsforRust\Selection;
use ToolsforRust\Steps;
use ToolsforRust\Updates;
use ToolsforRust\Versions;
use ToolsforRust\Wants;
use ToolsforRust\World;

require '/app/vendor/autoload.php';
spl_autoload_register(function (string $class): void {
    $file = dirname(__DIR__).'/php/'.basename(str_replace('\\', '/', $class)).'.php';
    str_starts_with($class, 'ToolsforRust\\') && is_file($file) && require $file;
});
$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want, JSON_UNESCAPED_UNICODE), ', got ', json_encode($got, JSON_UNESCAPED_UNICODE), "\n";
    }
};
$utc = fn (string $time): DateTimeImmutable => new DateTimeImmutable($time, new DateTimeZone('UTC'));
$next = fn (array $rule, string $after, int $count = 1): array => array_map(fn ($d) => $d->format('Y-m-d H:i'), Dates::several($rule, $utc($after), $count));

// The forced wipe: 19:00 in London is 19:00 UTC in winter and 18:00 UTC in summer.
$is('forced', ['2027-01-07 19:00', '2027-02-04 19:00', '2027-03-04 19:00', '2027-04-01 18:00', '2027-05-06 18:00'], $next(['type' => 'forced'], '2026-12-23 00:00', 5));
$is('forced autumn', ['2027-10-07 18:00', '2027-11-04 19:00'], $next(['type' => 'forced'], '2027-10-01 00:00', 2));
$is('forced on the day, before', ['2027-01-07 19:00'], $next(['type' => 'forced'], '2027-01-07 18:59'));
$is('forced on the minute', ['2027-02-04 19:00'], $next(['type' => 'forced'], '2027-01-07 19:00'));
$is('forced later', ['2027-01-07 19:30', '2027-02-04 19:30'], $next(['type' => 'forced', 'after' => 30], '2027-01-07 19:10', 2));
// Berlin changes its clocks on 28 March 2027 and on 31 October 2027.
$weekly = ['type' => 'weekly', 'zone' => 'Europe/Berlin', 'time' => '18:00', 'weekday' => 4];
$is('weekly spring', ['2027-03-25 17:00', '2027-04-01 16:00'], $next($weekly, '2027-03-20 00:00', 2));
$is('weekly autumn', ['2027-10-28 16:00', '2027-11-04 17:00'], $next($weekly, '2027-10-25 00:00', 2));
$is('weekly same day', ['2027-01-07 17:00'], $next($weekly, '2027-01-07 16:59'));
$is('weekly after', ['2027-01-14 17:00'], $next($weekly, '2027-01-07 17:00'));
$is('weekly, other side of the world', ['2027-01-09 11:00'], $next(['type' => 'weekly', 'zone' => 'Pacific/Auckland', 'time' => '00:00', 'weekday' => 0], '2027-01-05 00:00'));
$is('an hour that does not exist', ['2027-03-28 01:30'], $next(['type' => 'weekly', 'zone' => 'Europe/Berlin', 'time' => '02:30', 'weekday' => 0], '2027-03-27 00:00'));
$two = ['type' => 'biweekly', 'zone' => 'Europe/Berlin', 'time' => '18:00', 'first' => '2027-01-07'];
$is('biweekly', ['2027-01-07 17:00', '2027-01-21 17:00', '2027-02-04 17:00'], $next($two, '2026-12-23 00:00', 3));
$is('biweekly over spring', ['2027-03-18 17:00', '2027-04-01 16:00'], $next($two, '2027-03-05 00:00', 2));
$is('biweekly, long after', ['2028-01-06 17:00'], $next($two, '2027-12-24 00:00'));
$is('monthly last', ['2027-01-29 20:00', '2027-02-26 20:00'], $next(['type' => 'monthly', 'zone' => 'UTC', 'time' => '20:00', 'weekday' => 5, 'nth' => -1], '2027-01-01 00:00', 2));
$is('monthly, first on the 1st', ['2027-04-01 10:00'], $next(['type' => 'monthly', 'zone' => 'UTC', 'time' => '10:00', 'weekday' => 4, 'nth' => 1], '2027-03-05 00:00'));
$is('monthly in a far zone at the end of a month', ['2027-01-31 15:00'], $next(['type' => 'monthly', 'zone' => 'Asia/Tokyo', 'time' => '00:00', 'weekday' => 1, 'nth' => 1], '2027-01-31 14:59'));

$is('same day: the smaller gives way', true, Plan::givesWay('map', 1, 1000, 'both', 2, 5000));
$is('same day: the bigger stays', false, Plan::givesWay('both', 2, 5000, 'map', 1, 1000));
$is('same day, alike: the older stays', [true, false], [Plan::givesWay('map', 2, 0, 'map', 1, 0), Plan::givesWay('map', 1, 0, 'map', 2, 0)]);
$is('another day', false, Plan::givesWay('map', 1, 0, 'all', 2, 86400));

// Files
$names = ['proceduralmap.4500.1337.281.map', 'proceduralmap.4500.1337.281.sav', 'proceduralmap.4500.1337.281.sav.1', 'proceduralmap.navmesh', 'proceduralmap_occlusion_4500.dat', 'sv.files.281.db', 'player.states.281.db', 'player.states.281.db-wal',
    'relationship.281.db', 'clans.281.db', 'player.blueprints.5.db', 'player.blueprints.5.db-wal', 'player.deaths.5.db', 'player.identities.5.db', 'player.tokens.db', 'companion.id', 'cfg', 'Log.12.txt', 'my notes.sav.old', 'player.blueprints.5.db.bak'];
$for = fn (string $what): array => array_keys(array_filter(World::KINDS, fn (array $kind): bool => in_array($what, $kind[2], true)));
$is('map', array_slice($names, 0, 6), World::goes($names, $for('map'), []));
$is('map and blueprints', [...array_slice($names, 0, 6), 'player.blueprints.5.db', 'player.blueprints.5.db-wal'], World::goes($names, $for('both'), []));
$is('all', array_slice($names, 0, 15), World::goes($names, $for('all'), []));
$is('what is unknown stays', [], World::goes(['Log.12.txt', 'x.db', 'save.zip'], $for('all'), []));
$is('ticked by name goes, its neighbour does not', ['Log.12.txt'], World::goes(['Log.12.txt', 'Log.13.txt'], [], ['Log.12.txt']));
$is('cfg and companion.id never', [], World::goes(['cfg', 'companion.id', 'CFG'], $for('all'), ['cfg', 'companion.id']));
$is('saved while stopping, seen by nobody', ['proceduralmap.4500.1337.281.sav.2', 'proceduralmap.4000.7.282.sav'], World::goes(['proceduralmap.4500.1337.281.sav.2', 'proceduralmap.4000.7.282.sav'], ['world'], []));
$is('the paths of its ships go with a map', ['proceduralmap.1000.4242.291_oceanpatrol_1.dat', 'proceduralmap.1000.4242.291_occlusion_3.dat'], World::goes(['proceduralmap.1000.4242.291_oceanpatrol_1.dat', 'proceduralmap.1000.4242.291_occlusion_3.dat'], ['paths'], []));
$copies = ['before the event.sav', 'my.map', 'proceduralmap.backup.sav', 'proceduralmap.1.2.3.4.sav', 'proceduralmap.4500.1337.281.sav.old'];
$is('copies somebody made stay', [], World::goes($copies, ['world'], []));
$is('unless a person ticks them by name', ['my.map'], World::goes($copies, ['world'], ['my.map']));
$is('a map of ones own, by the name in use', ['Hapis v2.map', 'Hapis v2.281.sav', 'Hapis v2.281.sav.1', 'Hapis v2.sav'], World::goes(['Hapis v2.map', 'Hapis v2.281.sav', 'Hapis v2.281.sav.1', 'Hapis v2.sav', 'Hapis.map', 'xHapis v2.map'], ['world'], [], 'Hapis v2'));
$is('databases have a number', [], World::goes(['player.blueprints.old.db', 'player.states.copy.db', 'sv.files.x.db', 'player.tokens.old.db'], $for('all'), []));
$is('name of a map in its address', ['my map', 'a', null, null, null], array_map(Selection::stem(...), ['https://x.test/a/my%20map.map?dl=1', 'http://x.test/a.MAP', 'https://x.test/a/', '', 'https://x.test/..%2Fcfg.map']));

// A node that is away is waited for, a node that says no is not.
$away = fn (Throwable $why): bool => (new ReflectionMethod(Steps::class, 'isAway'))->invoke(null, new DaemonConnectionException($why));
$said = fn (int $status): RequestException => new RequestException(new Response(new GuzzleHttp\Psr7\Response($status)));
$is('away', [true, true, false, false], [$away(new ConnectionException('gone')), $away($said(502)), $away($said(500)), $away($said(400))]);

// Secrets in the settings of a plugin
$json = "{\n  \"Discord Webhook URL\": \"https://discord.com/api/webhooks/1/abc\",\n  \"botToken\": \"a\\\"b\",\n  \"Key\": \"\",\n  \"Token seconds\": 5.0,\n  \"Use API key\": true,\n  \"Keybind\": \"e\",\n  \"API Keys\": [\"k1\", \"k2\"],\n  \"DB\": {\"Password\": \"p\", \"Host\": \"h\"},\n  \"Link\": \"https://me:pw@x.test/\",\n  \"Owner\": 76561198000000001\n}";
[$covered, $count] = Secrets::cover($json);
$is('six secrets', 6, $count);
$is('none is left', [], array_values(array_filter(['webhooks', 'a\\"b', 'k1', 'k2', '"p"', 'me:pw'], fn (string $one): bool => str_contains($covered, $one))));
$is('the rest is as it was', [true, true, true, true], [str_contains($covered, '5.0'), str_contains($covered, '"Keybind": "e"'), str_contains($covered, '"Host": "h"'), str_contains($covered, '76561198000000001')]);
$is('still JSON', true, is_array(json_decode($covered, true)));
$is('there and back', $json, Secrets::uncover($covered, $json));
$is('one replaced, one taken out', '{"API Keys": ["k2"], "Password": "new"}', Secrets::uncover('{"API Keys": ["••••••••5"], "Password": "new"}', '{"A token":"1","B token":"2","C token":"3","D token":"4","API Keys":["k2"]}'));
$is('a number nobody gave', 'json', rescue(fn () => Secrets::uncover('["••••••••9"]', $json), fn (Throwable $x): string => $x->getMessage(), false));
$is('the words themselves', '"a\\"b"', Secrets::all($json)[1]);
$is('long text is no trouble', 1, Secrets::cover('{"x": "'.str_repeat('a\\n', 300_000).'", "token": "t"}')[1]);

// server.cfg
$text = "\u{FEFF}// my server\r\nserver.hostname \"One | Two\"\nserver.maxplayers 50\nserver.maxplayers 60\n\noxide.something\nserver.description \"a\\nb\"\n";
$is('read', ['server.hostname' => 'One | Two', 'server.maxplayers' => '60', 'oxide.something' => '', 'server.description' => 'a\nb'], Cfg::read($text));
$is('set keeps the rest', "// my server\nserver.hostname \"One | Two\"\nserver.maxplayers 80\n\noxide.something\nserver.description \"a\\nb\"\n", Cfg::set($text, 'server.maxplayers', '80'));
$is('set new', "a.b 1\nserver.url \"https://example.test/x\"\n", Cfg::set("a.b 1\n\n\n", 'server.url', 'https://example.test/x'));
$is('take out', "a.b 1\n", Cfg::set("a.b 1\nServer.PVE true\n", 'server.pve', null));
$is('empty', '', Cfg::set('', 'server.pve', null));
$is('switches and numbers bare', "server.pve true\ndecay.scale 0.5\n", Cfg::set(Cfg::set('', 'server.pve', 'true'), 'decay.scale', '0.5'));
$users = "ownerid 76561198123456789 \"Tom \\ Smith\" \"no reason\"\nmoderatorid 76561198123456780 \"Eva\"\nskipqueueid 76561198123456789 \"\"\nownerid 12 \"wrong\"\nbanid 76561198123456781 \"Bad\" \"cheats\" -1\n";
$is('people', [['ownerid', '76561198123456789', 'Tom \\ Smith', 'no reason'], ['moderatorid', '76561198123456780', 'Eva', ''], ['skipqueueid', '76561198123456789', '', ''], ['banid', '76561198123456781', 'Bad', 'cheats']], array_map(fn ($p) => [$p['kind'], $p['id'], $p['name'], $p['reason']], Cfg::people($users)));
$is('without', 1, substr_count(Cfg::without($users, '76561198123456789', ['ownerid', 'moderatorid']), '76561198123456789'));
$is('clean', "a'b, quit c/d", Cfg::clean("a\"b; quit\nc\\d"));
$is('person', [true, false, false, false], [Cfg::isPerson('76561198123456789'), Cfg::isPerson("76561198123456789\n"), Cfg::isPerson('7656119812345678'), Cfg::isPerson('76561198123456789; quit')]);
$is('message', 'Wipe in 5, see you', Steps::message("Wipe in {minutes}; see\nyou", 5));

// The start command
$is('identity', ['rust', 'my_server_identity', 'a b', 'x', 'my_server_identity'], array_map(Place::identityIn(...), ['./RustDedicated +server.identity "rust" +server.level x', './RustDedicated', '+server.identity "a b" +x', '-server.identity x', '+server.identity ".." +x']));
$is('which egg', [true, true, true, false, false], [Place::reads('./RustDedicated -batchmode', 'My own'), Place::reads('./start.sh', 'Rust'), Place::reads('./start.sh', 'Rust Staging'), Place::reads('cargo run', 'Rust'), Place::reads('x', 'Rust Generic')]);

// Which map
$list = ['mode' => 'list', 'seeds' => [['seed' => 1, 'size' => 3000], ['seed' => 2, 'size' => null], ['seed' => 3, 'size' => null]], 'order' => 'turn', 'size' => 4000];
$is('list in turn', [['seed' => 1, 'size' => 3000, 'url' => null], ['seed' => 2, 'url' => null, 'size' => 4000], ['seed' => 1, 'size' => 3000, 'url' => null]], [Map::choose($list, 0, null), Map::choose($list, 1, null), Map::choose($list, 3, null)]);
$is('list by chance, not the same again', true, collect(range(1, 40))->every(fn () => in_array(Map::choose(['order' => 'chance'] + $list, 0, '2')['seed'], [1, 3], true)));
$new = Map::choose(['mode' => 'new'], 0, null);
$is('new', true, $new['seed'] >= 1 && $new['seed'] <= 2147483647);
$is('keep', [], Map::choose(['mode' => 'keep'], 0, null));
$is('data that holds rights', [true, true, false], [Mods::holdsRights('oxide.users.data'), Mods::holdsRights('carbon.groups.data'), Mods::holdsRights('Kits.json')]);
$tidy = Wants::tidy(['seen' => ['my.map', 'Log.1.txt', 'player.deaths.5.db'], 'kinds' => ['world'], 'others' => ['cfg', 'x.txt'], 'data' => ['Kits.json', 'oxide.users.data', '..'], 'map' => ['mode' => 'new', 'seed' => 5, 'size' => 3500, 'url' => 'x'], 'minutes' => [5, 60, 10], 'text' => null, 'backup' => true, 'start' => true]);
$is('what stood in the list is kept, to tell what is new', ['my.map', 'Log.1.txt', 'player.deaths.5.db'], $tidy['seen']);
$is('nothing is deleted for a backup unless somebody says so', ['stop', null], [$tidy['full'], $tidy['free']]);
$is('tidy', [['x.txt'], ['Kits.json'], ['mode' => 'new', 'size' => 3500], [60, 10, 5]], [$tidy['others'], $tidy['data'], $tidy['map'], $tidy['minutes']]);

// What the console says
$is('fresh', [['c'], ['a'], []], [Answers::fresh(['a', 'b'], ['a', 'b', 'c']), Answers::fresh([], ['a']), Answers::fresh(['x', 'a'], ['x', 'a'])]);
$is('fresh when old lines fell out', ['d'], Answers::fresh(['a', 'b', 'c'], ['b', 'c', 'd']));
$list = json_encode([['SteamID' => '76561198000000001', 'DisplayName' => "]\n[", 'Ping' => 5, 'ConnectedSeconds' => 60, 'Health' => 99.6, 'Address' => '203.0.113.7:1']], JSON_PRETTY_PRINT);
$is('players', [['id' => '76561198000000001', 'name' => "]\n[", 'ping' => 5, 'seconds' => 60, 'health' => 100]], Answers::players("noise\n[Chat] hi\n$list\nmore"));
$is('nobody', [], Answers::players("x\n[]\ny"));
$is('not there yet', null, Answers::players(substr($list, 0, -1)));
$oxide = ['Listing 3 plugins:', '  01 "Admin (Radar)" (5.3.7) by nivex (0.04s / 12 KB) - AdminRadar.cs', '  02 Vanish - Unloaded', '  03 Broken - Failed to compile: x'];
$is('oxide', [['AdminRadar', 'loaded'], ['Vanish', 'unloaded'], ['Broken', 'failed']], array_map(fn ($p) => [$p['file'], $p['state']], Answers::oxidePlugins($oxide)));
$is('its version', '2.1.6', Answers::oxidePlugins(['Listing 1 plugins:', '  01 "Vanish" (2.1.6) by Whispers88 (0.04s / 12 KB) - Vanish.cs'])[0]['version']);
$one = fn (string $state, ?string $version = null, ?string $file = 'Kits', ?string $title = 'Kits') => array_filter(['file' => $file, 'title' => $title, 'state' => $state, 'why' => null, 'version' => $version], fn ($x, $key) => $x !== null || $key !== 'version', ARRAY_FILTER_USE_BOTH);
$is('does the new one run', [true, true, false, false, false, null, true, false, true], [PluginsTurn::runs([$one('loaded', '1.2.0')], 'Kits', 'Kits', '1.2.0'), PluginsTurn::runs([$one('loaded', '1.2.0')], 'Kits', 'Kits', '1.2'),
    PluginsTurn::runs([$one('failed')], 'Kits', 'Kits', '1.2.0'), PluginsTurn::runs([$one('loaded', '1.1.0')], 'Kits', 'Kits', '1.2.0'), PluginsTurn::runs([$one('loaded', '1.1.0', null), $one('failed', null, 'Kits', null)], 'Kits', 'Kits', '1.2.0'),
    PluginsTurn::runs([], 'Kits', 'Kits', '1.2.0'), PluginsTurn::runs([$one('loaded', '1.2.0', null, 'Kits for all')], 'Kits', 'Kits for all', '1.2.0'), PluginsTurn::runs([$one('loaded', '1.1.9', null, 'Kits for all')], 'Kits', 'Kits for all', '1.2.0'), PluginsTurn::runs([$one('unloaded')], 'Kits', 'Kits', '1.2.0')]);
$is('oxide, half', null, Answers::oxidePlugins(array_slice($oxide, 0, 3)));
$is('oxide, none', [], Answers::oxidePlugins(['No plugins are currently available']));
$carbon = ['#  package   author   version  hook time', '   Admin Radar   nivex, x   v5.3.7   0ms', '*  unloaded plugins (1)', '   Vanish.cs', '*  failed plugins (1)   line   stacktrace', '   Broken.cs   12:5   ; expected'];
$is('carbon', [['Admin Radar', 'loaded'], ['Vanish', 'unloaded'], ['Broken', 'failed']], array_map(fn ($p) => [$p['file'] ?? $p['title'], $p['state']], Answers::carbonPlugins($carbon) ?? []));
$is('groups', ['default', 'admin'], Answers::named(['Groups:', 'default, admin'], 'Groups'));
$is('oxide group', ['people' => [], 'rights' => ['a.b', 'c.d'], 'parent' => 'default'], Answers::group(["Group 'vip' players:", 'No players currently in group', '', "Group 'vip' permissions:", 'a.b, c.d', "Parent group 'default' permissions:", 'x'], 'vip'));
$is('carbon group', ['people' => ['7656 (A)'], 'rights' => [], 'parent' => null], Answers::group(['Group vip has 1 users:', '  7656 (A)', 'and has 0 permissions:', '  '], 'vip'));
$is('plugin', ['title' => 'Say "hi"', 'author' => 'Me', 'version' => '1.2.0', 'about' => 'Does it', 'needs' => ['ImageLibrary', 'Economics']], Answers::plugin("// Requires: ImageLibrary, Economics\nnamespace Oxide.Plugins\n{\n [Info(\"Say \\\"hi\\\"\", \"Me\", \"1.2.0\"), Description(\"Does it\")]\n class X"));

// What the server says of itself
$said = explode("\n", "noise\n{\n  \"Hostname\": \"a } b\",\n  \"MaxPlayers\": 5,\n  \"Players\": 2,\n  \"EntityCount\": 41230,\n  \"Framerate\": 58.4,\n  \"MemoryUsageSystem\": 5120,\n  \"Uptime\": 90,\n  \"SaveCreatedTime\": \"12/25/2026 13:05:00\"\n}\nmore");
$info = Info::read($said);
$is('serverinfo', [2, 5, 41230, 58, 5120, 1798203900], [$info['people'], $info['most'], $info['things'], $info['frames'], $info['memory'], $info['wiped']]);
$is('half an answer', null, Info::read(array_slice($said, 0, 6)));
$is('other JSON', null, Info::read(['{', '"a": 1', '}']));
$is('a time that is none', null, Info::read(['{', '"Framerate": 1, "EntityCount": -5, "SaveCreatedTime": "x"', '}'])['wiped']);

// Our helper
$mark = 'abcdefgh12345678';
$is('one piece', ['a' => 1], Helper::read(["zrzurdesk:$mark:1/1:{\"a\":1}"], $mark));
$is('pieces in any order', ['a' => 'bc'], Helper::read(["x zrzurdesk:$mark:2/2:c\"}", "zrzurdesk:$mark:1/2:{\"a\":\"b"], $mark));
$is('one is missing', null, Helper::read(["zrzurdesk:$mark:1/2:{"], $mark));
$is('the mark of somebody else', null, Helper::read(['zrzurdesk:zzzzzzzz12345678:1/1:{"a":1}'], $mark));
$is('no JSON', ['no' => 'helper'], Helper::read(["zrzurdesk:$mark:1/1:{oops"], $mark));
$is('its version stands in the file', 1, preg_match('/^\d+\.\d+\.\d+$/', Helper::newest()));

// Versions
$is('build', '27502668', Versions::buildIn("\"AppState\"\n{\n\t\"buildid\"\t\t\"27502668\"\n}"));
$is('oxide', '2.0.7000', Versions::frameworkIn('oxide', ['Oxide.Rust Version: 2.0.7000', 'Oxide.Rust Branch: master']));
$is('carbon', '2.0.150', Versions::frameworkIn('carbon', ['Carbon v2.0.150.0 [release]']));
$is('older', [true, false, false, false, true], [Versions::older('9', '10'), Versions::older('10', '9'), Versions::older(null, '1'), Versions::older('2.0.1', '2.0.1'), Versions::older('2.0.999', '2.0.1000')]);
$is('nothing strange from outside', [null, null], [Versions::read('oxide', ['latest_release_version' => '1"; quit']), Versions::read('game', [])]);
$is('newer plugin', [true, false, false, false], [PluginsTurn::newer(['version' => '1.2', 'author' => 'Me'], ['version' => '1.10', 'author' => 'me']), PluginsTurn::newer(['version' => '1.2', 'author' => 'Me'], ['version' => '1.3', 'author' => 'Other']),
    PluginsTurn::newer(['version' => '', 'author' => 'Me'], ['version' => '1', 'author' => 'Me']), PluginsTurn::newer(['version' => '2', 'author' => 'Me'], ['version' => '1', 'author' => 'Me'])]);

// The next time of the day, over the change of the clocks
$at = fn (string $text): int => (new DateTimeImmutable($text))->getTimestamp();
$is('later today', $at('2026-12-25T18:00+01:00'), Updates::next('18:00', 'Europe/Berlin', $at('2026-12-25T12:00+01:00')));
$is('tomorrow', $at('2026-12-26T06:00+01:00'), Updates::next('06:00', 'Europe/Berlin', $at('2026-12-25T12:00+01:00')));
$is('summer', $at('2027-03-28T05:00+02:00'), Updates::next('05:00', 'Europe/Berlin', $at('2027-03-27T12:00+01:00')));

// Patterns and pictures
$is('patterns', [true, true, false, false, true], [Selection::fits(['*.map'], 'my.map'), Selection::fits(['Log.?.txt'], 'Log.1.txt'), Selection::fits(['Log.?.txt'], 'Log.12.txt'), Selection::fits(['a.b'], 'aXb'), Selection::fits(['x', '*(1)*'], 'old(1).sav')]);
$is('a wicked pattern is quick', true, (function (): bool {
    $from = microtime(true);
    Selection::fits([str_repeat('*a', 50).'b'], str_repeat('a', 200));

    return microtime(true) - $from < 0.5;
})());
$is('pictures only from umod', [true, false, false, false, false], array_map(Pictures::allowed(...), ['https://assets.umod.org/images/icons/plugin/5c5.png', 'http://assets.umod.org/images/icons/plugin/a.png', 'https://assets.umod.org.evil.test/a.png', 'https://127.0.0.1/a.png', 'https://x@evil.test/assets.umod.org/a.png']));

echo $wrong === 0 ? "All $asked right.\n" : "$wrong of $asked wrong.\n";
exit($wrong === 0 ? 0 : 1);
