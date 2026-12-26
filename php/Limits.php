<?php

declare(strict_types=1);

namespace ToolsforRust;

use Pterodactyl\Models\Server;

/** What the extension Plans allows on a server. Without Plans: no limit of wipes, 20 plans, plugins. */
final class Limits
{
    public const int PLANS = 20;

    /** Wipes within 24 hours; 0 is no limit. */
    public static function wipes(Server $server): int
    {
        return (int) Allowed::limit($server, 'wipes', 0);
    }

    public static function plans(Server $server): int
    {
        return min(self::PLANS, (int) Allowed::limit($server, 'plans', self::PLANS));
    }

    public static function plugins(Server $server): bool
    {
        return (bool) Allowed::limit($server, 'plugins', true);
    }

    /** How many count against today. Going back and what was cancelled or left out changed no world. */
    public static function wiped(Server $server): int
    {
        return Wipe::query()->where('server_id', $server->id)->whereNotIn('kind', ['back', 'restart'])->whereIn('status', ['running', 'done', 'failed'])->where('due_at', '>', now()->subDay())->count();
    }

    /** When one more may be made again; null while one is free now. */
    public static function free(Server $server): ?string
    {
        $most = self::wipes($server);
        if ($most <= 0 || ($over = self::wiped($server) - $most) < 0) {
            return null;
        }
        $one = Wipe::query()->where('server_id', $server->id)->whereNotIn('kind', ['back', 'restart'])->whereIn('status', ['running', 'done', 'failed'])->where('due_at', '>', now()->subDay())->orderBy('due_at')->skip($over)->first();

        return $one?->due_at->addDay()->toAtomString();
    }

    public static function full(Server $server): bool
    {
        $most = self::wipes($server);

        return $most > 0 && self::wiped($server) >= $most;
    }
}
