<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;

/**
 * Everybody who was seen on a server: id, name, when, and for how long. From the list the game gives when somebody looks (or while figures are
 * kept), and from our helper, which also counts while nobody looks. Addresses are never written down.
 */
final class Known
{
    public const int PAGE = 50;

    private const string TABLE = 'rusttools_people';

    /** Longer than this without a look: nobody knows whether somebody stayed, so the visit ends where it was last seen. */
    private const int BLIND = 900;

    public static function of(Server $server): Builder
    {
        return DB::table(self::TABLE)->where('server_id', $server->id);
    }

    /** Who is here now, as `playerlist` says it. @param list<array<string, mixed>> $online */
    public static function seen(Server $server, array $online): void
    {
        $now = time();
        $ids = array_column($online, 'id');
        self::close($server, $ids, $now);
        $old = $ids === [] ? collect() : self::of($server)->whereIn('steam', $ids)->get()->keyBy('steam');
        $rows = [];
        foreach ($online as $one) {
            $was = $old[$one['id']] ?? null;
            $began = $now - max(0, (int) $one['seconds']);
            // The same visit as at the last look, or a new one.
            $since = $was?->since !== null && $was->since <= $began + 120 && $was->since >= $began - 120 ? $was->since : $began;
            $rows[] = ['server_id' => $server->id, 'steam' => $one['id'], 'name' => mb_substr($one['name'], 0, 64), 'first' => min($was->first ?? $began, $began), 'last' => $now,
                'played' => ($was->played ?? 0) + ($was?->since !== null && $since !== $was->since ? max(0, $was->last - $was->since) : 0), 'since' => $since];
        }
        foreach (array_chunk($rows, 500) as $some) {
            DB::table(self::TABLE)->upsert($some, ['server_id', 'steam'], ['name', 'first', 'last', 'played', 'since']);
        }
        self::here($server, $online);
    }

    /** What our helper wrote down. It counts itself, so its numbers stand instead of ours. @param list<array<int, mixed>> $online @param list<array<int, mixed>> $known */
    public static function told(Server $server, array $online, array $known): void
    {
        $now = time();
        $row = fn (string $id, string $name, int $first, int $last, int $played, int $kills, int $deaths): array => ['server_id' => $server->id, 'steam' => $id, 'name' => mb_substr($name, 0, 64), 'first' => max(0, $first),
            'last' => min(max(0, $last), $now), 'played' => max(0, $played), 'since' => null, 'kills' => max(0, $kills), 'deaths' => max(0, $deaths)];
        $rows = [];
        foreach ($known as $one) {
            Cfg::isPerson((string) $one[0]) && $rows[] = $row((string) $one[0], (string) $one[1], (int) $one[2], (int) $one[3], (int) $one[4], (int) $one[5], (int) $one[6]);
        }
        foreach ($online as $one) {
            Cfg::isPerson((string) $one[0]) && $rows[] = $row((string) $one[0], (string) $one[1], (int) $one[5], $now, (int) $one[6], (int) $one[7], (int) $one[8]);
        }
        self::close($server, array_map(strval(...), array_column($online, 0)), $now);
        foreach (array_chunk($rows, 500) as $some) {
            DB::table(self::TABLE)->upsert($some, ['server_id', 'steam'], ['name', 'last', 'played', 'since', 'kills', 'deaths', 'first' => DB::raw(self::least())]);
        }
        self::here($server, array_map(fn (array $one): array => ['id' => (string) $one[0], 'name' => (string) $one[1], 'health' => (int) $one[2], 'ping' => (int) $one[3], 'seconds' => (int) $one[4], 'x' => (int) $one[9], 'z' => (int) $one[10]], $online));
    }

    /** The earlier of two beginnings, in the words of the database at hand. */
    private static function least(): string
    {
        return match (DB::getDriverName()) {
            'mysql', 'mariadb' => 'LEAST(rusttools_people.first, VALUES(first))',
            'sqlite' => 'MIN(rusttools_people.first, excluded.first)',
            default => 'LEAST(rusttools_people.first, excluded.first)',
        };
    }

    /** Whoever was here and is not any more. @param list<string> $here */
    private static function close(Server $server, array $here, int $now): void
    {
        self::of($server)->whereNotNull('since')->when($here !== [], fn (Builder $query) => $query->whereNotIn('steam', $here))
            ->update(['played' => DB::raw('played + (CASE WHEN last > since THEN last - since ELSE 0 END)'), 'since' => null]);
    }

    /** @param list<array<string, mixed>> $online */
    private static function here(Server $server, array $online): void
    {
        Cache::put("rusttools:online:$server->id", ['at' => time(), 'players' => array_column($online, null, 'id')], self::BLIND);
    }

    /** The last answer about who is here. @return array{at: int, players: array<string, array<string, mixed>>}|null */
    public static function online(Server $server): ?array
    {
        return Cache::get("rusttools:online:$server->id");
    }

    /** The server went off: nobody is here. */
    public static function gone(Server $server): void
    {
        self::close($server, [], time());
        Cache::forget("rusttools:online:$server->id");
    }

    /** @return array<string, mixed> */
    public static function shown(object $row, ?array $online): array
    {
        return ['id' => $row->steam, 'name' => $row->name, 'first' => (int) $row->first, 'last' => (int) $row->last, 'played' => (int) $row->played + ($row->since === null ? 0 : max(0, $row->last - $row->since)),
            'kills' => $row->kills === null ? null : (int) $row->kills, 'deaths' => $row->deaths === null ? null : (int) $row->deaths,
            'online' => $online !== null, 'health' => $online['health'] ?? null, 'ping' => $online['ping'] ?? null, 'seconds' => $online['seconds'] ?? null];
    }

    public static function tidy(int $days): void
    {
        DB::table(self::TABLE)->where('last', '<', time() - $days * 86400)->delete();
    }
}
