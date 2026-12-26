<?php

declare(strict_types=1);

namespace ToolsforRust;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * Restarts a server when the game, Oxide or Carbon has a new version, in the way somebody chose. A wipe restarts the server too and brings the new
 * version along, so near a planned wipe nothing is done here, and never while Planner works on the server.
 */
final class Updates
{
    /** Minutes between two looks at a server that waits for new versions. */
    private const int EVERY = 10;

    /** A turn at a fixed time may be this late, in seconds. */
    private const int LATE = 1800;

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'restart' => ['sometimes', 'array'],
            'restart.on' => ['required_with:restart', 'boolean'],
            'restart.what' => ['required_with:restart', 'array', 'list', 'min:1', 'max:2'],
            'restart.what.*' => ['string', 'distinct', 'in:game,framework'],
            // now: as soon as it is seen, after the messages; empty: when nobody plays; time: at that time of the day.
            'restart.when' => ['required_with:restart', 'in:now,empty,time'],
            'restart.time' => ['required_if:restart.when,time', 'nullable', 'date_format:H:i'],
            'restart.zone' => ['required_if:restart.when,time', 'nullable', 'timezone:all'],
            'restart.minutes' => ['present_with:restart', 'array', 'list', 'max:10'],
            'restart.minutes.*' => ['integer', 'distinct', 'between:1,120'],
            'restart.text' => ['nullable', 'required_with:restart.minutes.0', 'string', 'max:200'],
            // Hours before a planned wipe in which nothing is restarted.
            'restart.apart' => ['required_with:restart', 'integer', 'between:1,48'],
            'plugins' => ['sometimes', 'array'],
            'plugins.on' => ['required_with:plugins', 'boolean'],
            'plugins.time' => ['required_with:plugins', 'date_format:H:i'],
            'plugins.zone' => ['required_with:plugins', 'timezone:all'],
        ];
    }

    /** @param array<string, mixed> $sent @return array<string, mixed> */
    public static function tidy(array $sent): array
    {
        $minutes = array_map(intval(...), $sent['minutes']);
        rsort($minutes);
        $timed = $sent['when'] === 'time';

        return ['on' => (bool) $sent['on'], 'what' => array_values($sent['what']), 'when' => $sent['when'], 'time' => $timed ? $sent['time'] : null, 'zone' => $timed ? $sent['zone'] : null,
            'minutes' => $minutes, 'text' => Cfg::clean((string) ($sent['text'] ?? '')), 'apart' => (int) $sent['apart']];
    }

    /** Servers where something is switched on and whose turn it is. @return \Illuminate\Database\Eloquent\Builder<Desk> */
    public static function due(): \Illuminate\Database\Eloquent\Builder
    {
        return Desk::query()->where(fn ($query) => $query->where('figures', true)->orWhereNotNull('restart')->orWhereNotNull('plugins'))
            ->where(fn ($query) => $query->whereNull('looked_at')->orWhere('looked_at', '<=', now()->subSeconds(Figures::EVERY * 60 - 20)));
    }

    /** Every minute, and one question to the database while nobody switched anything on. */
    public static function tick(): void
    {
        rescue(function (): void {
            $due = self::due()->orderBy('looked_at')->limit(500)->pluck('server_id');
            if ($due->isEmpty()) {
                return;
            }
            Desk::query()->whereIn('server_id', $due)->update(['looked_at' => now()]);
            foreach ($due->chunk(25) as $some) {
                Look::dispatch($some->values()->all());
            }
        });
    }

    /** The next time this comes round at or after a moment. */
    public static function next(string $time, string $zone, int $from): int
    {
        $there = new DateTimeZone($zone);
        $day = (new DateTimeImmutable('@'.$from))->setTimezone($there);
        [$hour, $minute] = array_map(intval(...), explode(':', $time));
        for ($n = 0; $n < 3; $n++) {
            $at = $day->modify("+$n day")->setTime($hour, $minute)->getTimestamp();
            if ($at >= $from) {
                return $at;
            }
        }

        return $from + 86400;
    }

    /**
     * Which new versions are out for what runs here. "Seen" is what the server had when it was asked last.
     *
     * @param array<string, mixed> $seen
     * @return array<string, array{is: string|null, newest: string|null, at: int|null, old: bool}>
     */
    public static function compare(Server $server, array $seen, ?Mods $mods, bool $again = false): array
    {
        $all = [];
        foreach (array_filter(['game', $mods?->id]) as $of) {
            $newest = Versions::newest($of, $again);
            $all[$of] = ['is' => $seen[$of] ?? null, 'newest' => $newest['version'] ?? null, 'at' => $newest['at'] ?? null, 'old' => Versions::older($seen[$of] ?? null, $newest['version'] ?? null)];
        }

        return $all;
    }

    /** Reads what lies on the server and, while it runs, what the framework says of itself. @return array<string, string> */
    public static function look(Server $server, ?Mods $mods, bool $running): array
    {
        $found = ['game' => Versions::build(new ServerFiles($server))];
        if ($mods !== null && $running) {
            $found[$mods->id] = rescue(fn () => Versions::framework(new Console($server), $mods), report: false);
        }

        return array_filter($found, is_string(...));
    }

    /**
     * What the plan of a server does now. Everything that speaks against it is a word, shown on the page.
     *
     * @return array{do: bool, why: string|null, for: string, at: int|null}
     */
    public static function judge(Desk $desk, Server $server, array $versions, int $people, int $now): array
    {
        $plan = $desk->restart;
        $wanted = [];
        foreach ($versions as $of => $one) {
            if ($one['old'] && in_array($of === 'game' ? 'game' : 'framework', $plan['what'], true)) {
                $wanted[] = "$of $one[newest]";
            }
        }
        $for = implode(', ', $wanted);
        $say = fn (?string $why, bool $do = false, ?int $at = null): array => ['do' => $do, 'why' => $why, 'for' => $for, 'at' => $at];
        if ($wanted === []) {
            return $say('none');
        }
        // The same version is tried once. If it did not arrive, the egg does not update at its start, and trying again would only throw people out.
        if (($desk->seen['tried'] ?? null) === $for) {
            return $say('tried');
        }
        if (self::wipeNear($server, $plan['apart'], $now)) {
            return $say('wipe');
        }
        if ($plan['when'] === 'empty' && $people > 0) {
            return $say('people');
        }
        if ($plan['when'] === 'time') {
            // The messages come before the time, so it begins that much earlier.
            $ahead = max([0, ...$plan['minutes']]) * 60;
            $at = self::next($plan['time'], $plan['zone'], $now - self::LATE);
            if ($at - $ahead > $now + Figures::EVERY * 60) {
                return $say('time', at: $at);
            }

            return $say(null, true, max($at, $now + $ahead));
        }

        return $say(null, true, $now + ($people > 0 ? max([0, ...$plan['minutes']]) * 60 : 0));
    }

    /** A planned wipe comes within these hours, or began less than two hours ago. */
    public static function wipeNear(Server $server, int $hours, int $now): bool
    {
        $at = fn (int $time): string => Plan::stored(new DateTimeImmutable("@$time"));

        return Plan::query()->where('server_id', $server->id)->where('on', true)->whereBetween('next_at', [$at($now - 7200), $at($now + $hours * 3600)])->exists()
            || Wipe::query()->where('server_id', $server->id)->where('kind', '!=', 'restart')->where(fn ($query) => $query->where('status', 'running')->orWhere('finished_at', '>', $at($now - 600)))->exists();
    }

    /** One server, with what was just measured there. Called in the queue. */
    public static function server(Desk $desk, Server $server, int $people): void
    {
        $plan = $desk->restart;
        if (! ($plan['on'] ?? false) || ! Cache::add("rusttools:updates:$server->id", 1, self::EVERY * 60 - 30)) {
            return;
        }
        $user = $desk->user();
        if (Wants::missing($user, $server, ['restart' => true, 'minutes' => $plan['minutes']]) !== [] || ! Allowed::open($server) || ! Place::fits($server)) {
            $desk->note(['waits' => 'rights']);

            return;
        }
        $mods = Mods::on($server);
        $seen = self::look($server, $mods, true);
        $desk->note($seen + ['asked' => time()]);
        $verdict = self::judge($desk, $server, self::compare($server, $seen, $mods), $people, time());
        $desk->note(['waits' => $verdict['why'] ?? 'none']);
        if (! $verdict['do'] || $server->status !== null || $server->transfer !== null || Planned::working($server->id)) {
            return;
        }
        Alone::on($server->id, function () use ($desk, $server, $user, $plan, $verdict, $people): void {
            if (Wipe::runningOn($server) !== null) {
                return;
            }
            $desk->note(['tried' => $verdict['for']]);
            Clock::restart($server, $user->id, $user->username, $people > 0 ? $plan['minutes'] : [], $plan['text'], ['for' => $verdict['for']], new DateTimeImmutable('@'.($people > 0 ? $verdict['at'] : ($plan['when'] === 'time' ? $verdict['at'] : time()))));
        }, 20);
    }

    /** For the calendar of Planner: the daily look at the plugins, and a restart that waits for its time. */
    public static function plan(\Planner\Entries $entries): void
    {
        // The panel answers its pages in English and lets them translate; these names go out as they are, so in the language of whoever looks.
        $user = auth()->user();
        $name = fn (string $key): string => (string) trans("ext-rusttools::ui.updates.$key", locale: $user instanceof User ? $user->language : null);
        $desks = Desk::query()->when($entries->servers() !== null, fn ($query) => $query->whereIn('server_id', $entries->servers()))->where(fn ($query) => $query->whereNotNull('restart')->orWhereNotNull('plugins'))->get();
        foreach ($desks as $desk) {
            if ($desk->plugins['on'] ?? false) {
                $at = self::next($desk->plugins['time'], $desk->plugins['zone'], max(time(), $entries->from()));
                for (; $at < $entries->to(); $at = self::next($desk->plugins['time'], $desk->plugins['zone'], $at + 60)) {
                    $entries->add('rusttools', 'plugins', $desk->server_id, $name('planner_plugins'), $at, minutes: 5, does: 'update', right: 'ext.rusttools.view', page: 'rusttools');
                }
            }
            if (($desk->restart['on'] ?? false) && $desk->restart['when'] === 'time' && ($desk->seen['waits'] ?? '') === 'time') {
                $at = self::next($desk->restart['time'], $desk->restart['zone'], time());
                $entries->add('rusttools', 'restart', $desk->server_id, $name('planner_restart'), $at, minutes: 15, does: 'restart', right: 'ext.rusttools.view', page: 'rusttools');
            }
        }
    }

    /** Whether it is the turn of the plugins: once a day, at the chosen time. */
    public static function pluginsDue(Desk $desk, int $now): bool
    {
        $plan = $desk->plugins;
        if (! ($plan['on'] ?? false)) {
            return false;
        }
        $at = self::next($plan['time'], $plan['zone'], $now - self::LATE);

        return $at <= $now && ($desk->seen['plugins_at'] ?? 0) < $at;
    }
}
