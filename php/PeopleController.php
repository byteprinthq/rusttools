<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Everybody who was seen here, and one person with everything the server knows and lets do. */
final class PeopleController
{
    use Guards;

    /** What needs a body in the game, and with it the right "bodies". The others are for whoever looks after people. */
    private const array BODY = ['heal', 'feed', 'water', 'hurt', 'kill', 'to', 'place', 'give', 'take', 'empty'];

    private const array WORDS = ['message', 'mute', 'unmute'];

    /** The list from what is written down: no question to the console. */
    public function known(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'people', 'file.read', 'file.read-content');
        $sent = $request->validate(['q' => ['nullable', 'string', 'max:64'], 'show' => ['nullable', 'in:all,online,team,banned'], 'page' => ['nullable', 'integer', 'between:1,100000']]);
        $state = (new Console($server))->state();
        $here = $state === 'running' ? Known::online($server) : null;
        [$roles, $bans] = $this->lists($server);
        $online = array_map(strval(...), array_keys($here['players'] ?? []));
        $all = fn () => Known::of($server);
        $query = match ($sent['show'] ?? 'all') {
            'online' => $all()->whereIn('steam', $online),
            'team' => $all()->whereIn('steam', array_map(strval(...), array_keys($roles))),
            'banned' => $all()->whereIn('steam', array_map(strval(...), array_keys($bans))),
            default => $all(),
        };
        if (($words = trim($sent['q'] ?? '')) !== '') {
            $like = '%'.addcslashes($words, '%_\\').'%';
            $query->where(fn ($some) => $some->where('name', 'like', $like)->orWhere('steam', $words));
        }
        $count = (clone $query)->count();
        $pages = max(1, (int) ceil($count / Known::PAGE));
        $page = min($pages, (int) ($sent['page'] ?? 1));
        if ($online !== []) {
            $query->orderByRaw('CASE WHEN steam IN ('.implode(',', array_fill(0, count($online), '?')).') THEN 0 ELSE 1 END', $online);
        }
        $rows = $query->orderByDesc('last')->orderBy('steam')->forPage($page, Known::PAGE)->get();

        return new JsonResponse([
            'state' => $state, 'page' => $page, 'pages' => $pages, 'found' => $count,
            'counts' => ['all' => $all()->count(), 'online' => count($online)],
            'at' => $here['at'] ?? null, 'helper' => Helper::shown($server),
            'people' => $rows->map(fn (object $row): array => Known::shown($row, $here['players'][$row->steam] ?? null) + ['role' => $roles[$row->steam] ?? null, 'banned' => isset($bans[$row->steam])])->all(),
        ]);
    }

    /** Asks the game who is there. */
    public function look(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'people', 'control.console');
        throw_if((new Console($server))->state() !== 'running', Refused::class, 'offline');

        return new JsonResponse(People::ask($server) + ['at' => time()]);
    }

    /** What is written down about one person; quick. */
    public function show(Request $request, Server $server, string $person): JsonResponse
    {
        $this->may($request, $server, 'people', 'file.read', 'file.read-content');
        [$roles, $bans] = $this->lists($server);
        $state = (new Console($server))->state();
        $here = $state === 'running' ? Known::online($server) : null;
        $row = Known::of($server)->where('steam', $person)->first();
        $ban = $bans[$person] ?? null;
        abort_if($row === null && $ban === null && ! isset($roles[$person]), 404);
        $user = $request->user();

        return new JsonResponse([
            'state' => $state, 'helper' => Helper::shown($server), 'at' => $here['at'] ?? null,
            'person' => ($row === null ? ['id' => $person, 'name' => $ban['name'] ?? '', 'first' => null, 'last' => null, 'played' => 0, 'kills' => null, 'deaths' => null, 'online' => false, 'health' => null, 'ping' => null, 'seconds' => null]
                : Known::shown($row, $here['players'][$person] ?? null)) + ['role' => $roles[$person] ?? null, 'banned' => $ban !== null, 'reason' => $ban['reason'] ?? null],
            'can' => ['console' => $console = $user->can('control.console', $server), 'bodies' => $console && $user->can('ext.rusttools.bodies', $server), 'address' => $user->can('ext.rusttools.addresses', $server),
                'helper' => Limits::plugins($server) && $user->can('ext.rusttools.plugins', $server) && $user->can('file.create', $server) && $user->can('file.update', $server)],
            'history' => $this->history($server, $person),
        ]);
    }

    /** What the server says about this person right now. */
    public function card(Request $request, Server $server, string $person): JsonResponse
    {
        $this->may($request, $server, 'people', 'control.console');
        throw_if((new Console($server))->state() !== 'running', Refused::class, 'offline');
        if (! Limits::plugins($server) || ! Helper::lies($server)) {
            // The plain game: who is there, with health and ping, for all of them at once.
            $players = (new Console($server))->players();
            Known::seen($server, $players);

            return new JsonResponse(['by' => 'game', 'at' => time(), 'online' => in_array($person, array_column($players, 'id'), true), 'body' => null, 'bag' => null, 'counted' => null]);
        }
        $said = (new Helper($server))->ask('person', ['id' => $person]);

        return new JsonResponse(['by' => 'helper', 'at' => time(), 'online' => (bool) ($said['body']['online'] ?? false), 'counted' => $said['counted'], 'since' => $said['since'], 'body' => $this->covered($request->user(), $server, $said['body']),
            'bag' => $request->user()->can('ext.rusttools.bodies', $server) ? $said['bag'] : null]);
    }

    /** What this page does to somebody in the game. Kick, ban and roles go the way they always went, see ServerController::person(). */
    public function act(Request $request, Server $server, string $person): JsonResponse
    {
        $do = $request->validate(['do' => ['required', Rule::in([...self::BODY, ...self::WORDS])]])['do'];
        $this->may($request, $server, in_array($do, self::BODY, true) ? 'bodies' : 'people', 'control.console');
        $sent = $request->validate([
            'name' => ['nullable', 'string', 'max:64'],
            'text' => ['required_if:do,message', 'nullable', 'string', 'max:200'],
            'amount' => ['required_if:do,hurt,give', 'nullable', 'integer', 'between:1,1000000'],
            'to' => ['required_if:do,to', 'nullable', 'string', 'regex:/^7656119\d{10}$/D', 'not_in:'.$person],
            'x' => ['required_if:do,place', 'nullable', 'numeric', 'between:-4000,4000'], 'y' => ['nullable', 'numeric', 'between:-100,1000'], 'z' => ['required_if:do,place', 'nullable', 'numeric', 'between:-4000,4000'],
            'item' => ['required_if:do,give', 'nullable', 'string', 'regex:/^[a-z0-9_.\-]{1,80}$/D'],
            'uid' => ['required_if:do,take', 'nullable', 'string', 'regex:/^\d{1,20}$/D'],
            'part' => ['required_if:do,empty', 'nullable', 'in:main,belt,wear,pack,all'],
        ]);
        $console = new Console($server);
        throw_if($console->state() !== 'running', Refused::class, 'offline');
        $name = Cfg::clean((string) ($sent['name'] ?? ''), 64) ?: $person;
        $helped = Limits::plugins($server) && Helper::lies($server);
        $said = $helped ? $this->helped($server, $do, $person, $sent) : $this->plain($console, $do, $person, $sent);
        $about = match ($do) {
            'message' => Cfg::clean($sent['text']), 'hurt' => (string) $sent['amount'], 'give' => ($said['given'] ?? $sent['amount']).' '.Cfg::clean((string) ($said['name'] ?? $sent['item'])), 'take' => ($said['taken'] ?? '').' '.Cfg::clean((string) ($said['name'] ?? '')),
            'to' => $sent['to'], 'place' => round((float) $sent['x']).', '.round((float) $sent['z']), 'empty' => $sent['part'], default => '',
        };
        $this->log($server, "body_$do", ['name' => $name === $person ? $person : "$name ($person)", 'who' => $person, 'about' => trim($about)]);
        if (isset($said['body'])) {
            $said['body'] = $this->covered($request->user(), $server, $said['body']);
        }

        return new JsonResponse(['by' => $helped ? 'helper' : 'game'] + $said);
    }

    /** @param array<string, mixed> $sent @return array<string, mixed> */
    private function helped(Server $server, string $do, string $person, array $sent): array
    {
        $helper = new Helper($server);

        return match ($do) {
            'give' => $helper->ask('give', ['id' => $person, 'item' => $sent['item'], 'amount' => (int) $sent['amount']]),
            'take' => $helper->ask('take', ['id' => $person, 'uid' => $sent['uid']] + (isset($sent['amount']) ? ['amount' => (int) $sent['amount']] : [])),
            'empty' => $helper->ask('empty', ['id' => $person, 'part' => $sent['part']]),
            default => $helper->ask('act', array_filter(['id' => $person, 'do' => $do, 'text' => $do === 'message' ? Cfg::clean($sent['text']) : null, 'amount' => isset($sent['amount']) ? (int) $sent['amount'] : null,
                'to' => $sent['to'] ?? null, 'x' => isset($sent['x']) ? (float) $sent['x'] : null, 'y' => isset($sent['y']) ? (float) $sent['y'] : null, 'z' => isset($sent['z']) ? (float) $sent['z'] : null], fn (mixed $one): bool => $one !== null)),
        };
    }

    /** What the plain game lets its console do to one person. Everything else needs the helper. @param array<string, mixed> $sent @return array<string, mixed> */
    private function plain(Console $console, string $do, string $person, array $sent): array
    {
        $line = match ($do) {
            'mute' => "mute $person",
            'unmute' => "unmute $person",
            'give' => "inventory.giveto $person $sent[item] ".min(100_000, (int) $sent['amount']),
            default => throw new Refused('needs_helper'),
        };
        // It says nothing when a mute worked, and one of these when something did not.
        $no = ['Player not found' => 'desk_away', "Couldn't find player!" => 'desk_away', 'Invalid Item!' => 'desk_item', "Couldn't give item" => 'desk_room'];
        try {
            $said = $console->ask($line, function (array $lines) use ($no, $do): ?string {
                foreach ($lines as $line) {
                    foreach ($no as $words => $why) {
                        if (str_starts_with(trim($line), $words)) {
                            return $why;
                        }
                    }
                    if ($do === 'give' && str_contains($line, '[ServerVar] giving ')) {
                        return 'ok';
                    }
                }

                return null;
            }, $do === 'give' ? 6 : 3);
        } catch (Refused $problem) {
            $said = $problem->getMessage() === 'silent' && $do !== 'give' ? 'ok' : throw $problem;
        }
        throw_if($said !== 'ok', Refused::class, $said);

        return [];
    }

    /** Every item, for the search: from the helper with the names of the game, otherwise from the list the server itself lies on. */
    public function items(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'bodies', 'control.console', 'file.read');
        $build = Desk::of($server)->seen['game'] ?? (string) intdiv(time(), 86400);
        $helped = Limits::plugins($server) && Helper::lies($server) && (new Console($server))->state() === 'running';
        $key = "rusttools:items:$server->id:$build:".($helped ? 'named' : 'plain');
        $items = Cache::get($key);
        if ($items === null) {
            $items = $helped ? (new Helper($server))->ask('items', seconds: 15)['items'] : $this->files($server);
            // Prizes of a chat service nobody can use here are not worth a line.
            $items = array_values(array_filter($items, fn (array $item): bool => ! str_starts_with((string) $item[0], 'discord')));
            $items !== [] && Cache::put($key, $items, 7 * 86400);
        }

        return new JsonResponse(['items' => $items, 'named' => $helped]);
    }

    /** The game brings one small file for each item, called like the item. @return list<array{string, null, null, null}> */
    private function files(Server $server): array
    {
        $names = array_map(strval(...), array_keys((new ServerFiles($server))->in('Bundles/items')));

        return array_values(array_map(fn (string $name): array => [substr($name, 0, -5), null, null, null], array_filter($names, fn (string $name): bool => preg_match('/^[a-z0-9_.\-]{1,80}\.json$/D', $name) === 1)));
    }

    /** The map as a square with its places. Changes only with a wipe. */
    public function map(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'people', 'control.console');
        $info = State::last($server);
        $key = "rusttools:places:$server->id:".($info['wiped'] ?? 0);
        $map = Cache::get($key);
        if ($map === null && Limits::plugins($server) && Helper::lies($server) && (new Console($server))->state() === 'running') {
            Cache::put($key, $map = (new Helper($server))->ask('map'), 86400);
        }

        return new JsonResponse(['size' => (int) ($map['size'] ?? 0), 'places' => $map['places'] ?? []]);
    }

    /** An address belongs to a person, so it has a right of its own. @param array<string, mixed>|null $body @return array<string, mixed>|null */
    private function covered(User $user, Server $server, ?array $body): ?array
    {
        if ($body === null) {
            return null;
        }
        $address = $user->can('ext.rusttools.addresses', $server) ? preg_replace('/:\d+$/', '', (string) ($body['address'] ?? '')) : '';

        return ['address' => $address === '' ? null : $address] + $body;
    }

    /** @return array{array<string, string>, array<string, array<string, string>>} roles and bans by id */
    private function lists(Server $server): array
    {
        $files = new ServerFiles($server);
        $folder = Place::identity($server).'/cfg';
        $roles = $bans = [];
        foreach (Cfg::people($files->text("$folder/users.cfg")."\n".$files->text("$folder/bans.cfg", 5_000_000)) as $one) {
            match ($one['kind']) {
                'ownerid' => $roles[$one['id']] = 'owner',
                'moderatorid' => $roles[$one['id']] ??= 'moderator',
                'banid' => $bans[$one['id']] = $one,
                default => null,
            };
        }

        return [$roles, $bans];
    }

    /** What was done to this person from here, out of the panel's own log. @return list<array{what: string, about: string, by: string|null, at: int}> */
    private function history(Server $server, string $person): array
    {
        return DB::table('activity_logs')->join('activity_log_subjects', 'activity_logs.id', '=', 'activity_log_subjects.activity_log_id')
            ->leftJoin('users', fn ($join) => $join->on('users.id', '=', 'activity_logs.actor_id')->where('activity_logs.actor_type', '=', (new User)->getMorphClass()))
            ->where('activity_log_subjects.subject_type', (new Server)->getMorphClass())->where('activity_log_subjects.subject_id', $server->id)
            ->where(fn ($query) => $query->where('activity_logs.event', 'like', 'server:rusttools.person\_%')->orWhere('activity_logs.event', 'like', 'server:rusttools.body\_%'))
            ->where('activity_logs.properties', 'like', "%$person%")->orderByDesc('activity_logs.id')->limit(50)
            ->get(['activity_logs.event', 'activity_logs.properties', 'activity_logs.timestamp', 'users.username'])
            ->map(function (object $one): array {
                $about = (array) json_decode((string) $one->properties, true);

                return ['what' => preg_replace('/^.*\.(person|body)_/', '', $one->event), 'about' => (string) ($about['about'] ?? $about['reason'] ?? ''), 'by' => $one->username, 'at' => \Illuminate\Support\Carbon::parse($one->timestamp)->getTimestamp()];
            })->all();
    }
}
