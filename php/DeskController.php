<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;

/** The state of the server on top of the page, its figures over time, what is wrong with it, and new versions. */
final class DeskController
{
    use Guards;

    private const array HOURS = [24, 72, 168, 720, 1440];

    /** Without a question to the console: what the node, the panel and the last answer say. */
    public function state(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');

        return new JsonResponse($this->shown($request->user(), $server));
    }

    /** Asks the game itself. One line in its console. */
    public function now(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view', 'control.console');
        throw_if((new Console($server))->state() !== 'running', Refused::class, 'offline');

        return new JsonResponse(['info' => State::now($server)]);
    }

    /** @return array<string, mixed> */
    private function shown(User $user, Server $server): array
    {
        $desk = Desk::of($server);
        $details = (new Console($server))->details();
        $state = (string) ($details['state'] ?? '');
        $use = (array) ($details['utilization'] ?? []);
        $soon = Plan::query()->where('server_id', $server->id)->where('on', true)->whereNotNull('next_at')->orderBy('next_at')->first();
        $last = Wipe::query()->where('server_id', $server->id)->whereIn('kind', ['map', 'both', 'all'])->where('status', 'done')->latest('id')->first();

        return [
            'state' => $state, 'info' => $state === 'running' ? State::since($server, State::began($use)) : null,
            'machine' => ['memory' => (int) ($use['memory_bytes'] ?? 0), 'memory_most' => (int) $server->memory * 1024 * 1024, 'disk' => (int) ($use['disk_bytes'] ?? 0), 'disk_most' => (int) $server->disk * 1024 * 1024,
                'cpu' => round((float) ($use['cpu_absolute'] ?? 0), 1), 'uptime' => (int) (($use['uptime'] ?? 0) / 1000)],
            'map' => $user->can('file.read-content', $server) ? $this->map($server) : null,
            'figures' => $desk->figures, 'running' => Wipe::runningOn($server)?->shown(),
            'next' => $soon === null ? null : ['at' => $soon->next_at->getTimestamp(), 'kind' => $soon->kind], 'wiped' => $last?->finished_at?->getTimestamp(),
            'faults' => Faults::of($user, $server, $desk, $state, $use),
            // Its charts of the machine itself (processor, memory, network) are better than a second copy of them here.
            'insights' => class_exists(\Insights\Insights::class) && app(ExtensionRepository::class)->enabled()->has('insights') && $user->can('ext.insights.view', $server),
        ];
    }

    /** Seed and size stand in a file of the server and change with a wipe, so they are read once in five minutes. @return array<string, mixed>|null */
    private function map(Server $server): ?array
    {
        return Cache::remember("rusttools:map:$server->id", 300, fn () => rescue(fn (): array => app(Map::class)->now($server), report: false));
    }

    public function figures(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');
        $hours = (int) ($request->validate(['hours' => ['nullable', 'integer', 'in:'.implode(',', self::HOURS)]])['hours'] ?? 24);

        return new JsonResponse(['on' => Desk::of($server)->figures, 'every' => Figures::EVERY, 'days' => Figures::DAYS] + Figures::past($server, $hours));
    }

    public function keepFigures(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'updates', 'control.console');
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $this->write($server, ['figures' => $on]);
        $this->log($server, $on ? 'figures_on' : 'figures_off');

        return new JsonResponse(['on' => $on]);
    }

    /** What runs, what is new, and what somebody planned for it. */
    public function updates(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view', 'file.read');
        $again = (bool) ($request->validate(['again' => ['nullable', 'boolean']])['again'] ?? false);
        $desk = Desk::of($server);
        $files = new ServerFiles($server);
        $mods = Mods::on($server, $files);
        $details = (new Console($server))->details();
        $state = (string) ($details['state'] ?? '');
        $running = $state === 'running' && $request->user()->can('control.console', $server);
        // What the framework says of itself changes only with a start, so the console is asked once for each.
        $began = State::began((array) ($details['utilization'] ?? []));
        $last = State::since($server, $began);
        $key = "rusttools:versions:$server->id:".($state !== 'running' ? 'off' : intdiv($began, 60));
        $seen = $again ? null : cache($key);
        if ($seen === null) {
            $seen = Updates::look($server, $mods, $running);
            ($running || $mods === null) && cache([$key => $seen], $mods === null || isset($seen[$mods->id]) ? 3600 : 60);
        }
        $desk->note($seen + ['asked' => time()]);
        $seen += $desk->seen ?? [];
        $versions = Updates::compare($server, $seen, $mods, $again);
        $people = (int) ($last['people'] ?? 0);

        return new JsonResponse([
            'state' => $state, 'mods' => $mods?->id, 'versions' => $versions, 'start' => Versions::atStart($server),
            'restart' => $desk->restart, 'plugins' => $desk->plugins, 'by' => $desk->user_name, 'turn' => $desk->seen['turn'] ?? null, 'bad' => (object) ($desk->seen['bad'] ?? []),
            'waits' => ($desk->restart['on'] ?? false) ? (($desk->seen['waits'] ?? '') === 'rights' ? ['do' => false, 'why' => 'rights', 'for' => '', 'at' => null] : Updates::judge($desk, $server, $versions, $people, time())) : null,
            'rights' => Wants::missing($request->user(), $server, ['restart' => true, 'minutes' => [1]]),
            'history' => Wipe::query()->where('server_id', $server->id)->where('kind', 'restart')->where('status', '!=', 'running')->latest('id')->limit(10)->get()->map(fn (Wipe $one): array => $one->shown() + ['for' => $one->data['for'] ?? '']),
        ]);
    }

    /** Whoever saves the plans last answers for them: they act with the rights of this person. */
    public function plan(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'updates');
        $sent = $request->validate(Updates::rules());
        $new = [];
        if (isset($sent['restart'])) {
            $new['restart'] = Updates::tidy($sent['restart']);
            foreach (Wants::missing($request->user(), $server, ['restart' => true, 'minutes' => $new['restart']['minutes']]) as $right) {
                throw new Refused('right', 403, ['right' => $right]);
            }
        }
        if (isset($sent['plugins'])) {
            $this->may($request, $server, 'plugins', 'file.read', 'file.create', 'file.update', 'control.console');
            throw_if($sent['plugins']['on'] && ! PluginsController::asksUmod(), Refused::class, 'umod_off');
            $new['plugins'] = ['on' => (bool) $sent['plugins']['on'], 'time' => $sent['plugins']['time'], 'zone' => $sent['plugins']['zone']];
        }
        throw_if($new === [], new Refused('empty', 422));
        $desk = $this->write($server, $new + ['user_id' => $request->user()->id, 'user_name' => $request->user()->username]);
        isset($new['restart']) && $desk->note(['waits' => null, 'tried' => null]);
        // The turn of today is over when its time has passed.
        isset($new['plugins']) && $desk->note(['plugins_at' => time()]);
        $this->log($server, 'updates');

        return new JsonResponse(['restart' => $desk->restart, 'plugins' => $desk->plugins]);
    }

    /** With messages before, at the press of a button. */
    public function restart(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'updates');
        $sent = $request->validate(['minutes' => ['present', 'array', 'list', 'max:10'], 'minutes.*' => ['integer', 'distinct', 'between:1,120'], 'text' => ['nullable', 'required_with:minutes.0', 'string', 'max:200']]);
        $minutes = array_map(intval(...), $sent['minutes']);
        foreach (Wants::missing($request->user(), $server, ['restart' => true, 'minutes' => $minutes]) as $right) {
            throw new Refused('right', 403, ['right' => $right]);
        }
        $console = new Console($server);
        throw_if($console->state() !== 'running', Refused::class, 'offline');
        throw_if($console->diskFull(), Refused::class, 'disk');

        return Alone::on($server->id, function () use ($request, $server, $minutes, $sent): JsonResponse {
            throw_if(Wipe::runningOn($server) !== null, Refused::class, 'other');
            $wipe = Clock::restart($server, $request->user()->id, $request->user()->username, $minutes, Cfg::clean((string) ($sent['text'] ?? '')));

            return new JsonResponse(['running' => $wipe->shown()], 202);
        });
    }

    /** @param array<string, mixed> $new */
    private function write(Server $server, array $new): Desk
    {
        $desk = Desk::query()->firstOrCreate(['server_id' => $server->id]);
        $desk->fill($new)->save();

        return $desk;
    }
}
