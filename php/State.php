<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;

/** What the server said of itself last. Whoever may not use the console sees this; asking anew needs that right. */
final class State
{
    private const int KEPT = 86400;

    /** @param array<string, mixed> $info */
    public static function keep(int $server, array $info): void
    {
        Cache::put("rusttools:info:$server", ['at' => time()] + $info, self::KEPT);
    }

    /** @return array<string, mixed>|null */
    public static function last(Server $server): ?array
    {
        return Cache::get("rusttools:info:$server->id");
    }

    /** When this run of the server began, from what the node measures. 0: nobody knows. @param array<string, mixed> $use */
    public static function began(array $use): int
    {
        $uptime = (int) (($use['uptime'] ?? 0) / 1000);

        return $uptime > 0 ? time() - $uptime : 0;
    }

    /** What it said since then: figures of the run before a restart are not the state of now. @return array<string, mixed>|null */
    public static function since(Server $server, int $began): ?array
    {
        $last = self::last($server);

        return $last !== null && $last['at'] >= $began - 5 ? $last : null;
    }

    /** Asks, but not when somebody else just did. @return array<string, mixed>|null */
    public static function now(Server $server, int $fresh = 20): ?array
    {
        $last = self::last($server);
        if ($last !== null && time() - $last['at'] < $fresh) {
            return $last;
        }
        self::keep($server->id, (new Console($server))->ask('serverinfo', Info::read(...)));

        return self::last($server);
    }
}
