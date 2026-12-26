<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * What is wrong right now, each with the way to put it right. Only from what is known already or lies in a file: opening the page asks nothing extra.
 * The page has a sentence for each word, and a button for each "way".
 */
final class Faults
{
    /** A server that makes fewer frames than this in a second lags for everybody (the game itself aims at its fps.limit, 256 as it comes). */
    private const int SLOW = 15;

    /** @param array<string, mixed> $use @return list<array{what: string, way: string|null, about: array<string, string|int>}> */
    public static function of(User $user, Server $server, Desk $desk, string $state, array $use): array
    {
        $all = [];
        $add = function (string $what, ?string $way = null, array $about = []) use (&$all): void {
            $all[] = ['what' => $what, 'way' => $way, 'about' => (object) $about];
        };
        $can = fn (string ...$rights): bool => array_filter($rights, fn (string $right): bool => ! $user->can($right, $server)) === [];
        [$disk, $most] = [(int) ($use['disk_bytes'] ?? 0), (int) $server->disk * 1024 * 1024];
        if ($most > 0 && $disk >= $most) {
            $add('disk_full', 'wipes');
        } elseif ($most > 0 && $disk > $most * 0.93) {
            $add('disk_soon', 'wipes', ['percent' => (int) floor($disk / $most * 100)]);
        }
        $last = Wipe::query()->where('server_id', $server->id)->where('status', '!=', 'running')->latest('id')->first();
        if ($last !== null && $last->finished_at?->gt(now()->subDays(3)) && ($last->status === 'failed' || in_array($last->note, ['crashed', 'slow', 'unseen'], true)) && $state !== 'running') {
            $add($last->kind === 'restart' ? 'restart_failed' : 'wipe_failed', $last->kind === 'restart' ? 'updates' : 'wipes');
        }
        $began = State::began($use);
        $info = $state === 'running' ? State::since($server, $began) : null;
        if ($info !== null && time() - $info['at'] < 900) {
            if ($info['frames'] > 0 && $info['frames'] < self::SLOW && $info['uptime'] > 600) {
                $add('slow', 'figures', ['num' => $info['frames']]);
            }
        }
        $memory = (int) ($use['memory_bytes'] ?? 0);
        if ($server->memory > 0 && $memory > $server->memory * 1024 * 1024 * 0.94) {
            $add('memory', $can('ext.rusttools.updates') ? 'restart' : null, ['percent' => (int) floor($memory / ($server->memory * 1024 * 1024) * 100)]);
        }
        // The outside is not asked for this: only what somebody else's look has found already.
        $mods = Place::framework($server)?->server_value;
        foreach (['game', $mods] as $of) {
            $newest = in_array($of, ['game', 'oxide', 'carbon'], true) ? Cache::get("rusttools:newest:$of")['found'] ?? null : null;
            // A start since then may have brought it already; the page Updates looks again.
            if ($newest !== null && ($desk->seen['asked'] ?? 0) >= $began && Versions::older($desk->seen[$of] ?? null, $newest['version'])) {
                $add("old_$of", 'updates', ['version' => $newest['version']]);
            }
        }
        if (($desk->restart['on'] ?? false) && in_array($desk->seen['waits'] ?? '', ['rights', 'tried'], true)) {
            $add("updates_{$desk->seen['waits']}", 'updates');
        }
        foreach (Plan::query()->where('server_id', $server->id)->where('on', false)->whereNotNull('note')->limit(1)->get() as $plan) {
            $add('plan_off', 'wipes', ['name' => (string) $plan->user_name]);
        }
        $broken = Cache::get("rusttools:broken:$server->id");
        if (is_array($broken) && $broken !== [] && Limits::plugins($server)) {
            $add('plugins', 'plugins', ['names' => implode(', ', array_slice($broken, 0, 5)), 'count' => count($broken)]);
        }

        return $all;
    }

    /** What the last look at the plugins found. @param list<array{file: string|null, state: string}> $loaded */
    public static function plugins(Server $server, array $loaded): void
    {
        // Carbon names a file once for every fault in it.
        $bad = array_values(array_unique(array_filter(array_map(fn (array $one): ?string => $one['state'] === 'failed' ? $one['file'] : null, $loaded))));
        Cache::put("rusttools:broken:$server->id", $bad, 86400);
    }
}
