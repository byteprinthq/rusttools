<?php

declare(strict_types=1);

namespace ToolsforRust;

use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;

/** Whether a server runs this game, and where on it things lie. */
final class Place
{
    /** What the game calls the folder when the start command names none. */
    private const string UNNAMED = 'my_server_identity';

    /** The names the common eggs give to a setting. */
    private const array NAMES = [
        'server.hostname' => ['HOSTNAME', 'SERVER_HOSTNAME'], 'server.description' => ['DESCRIPTION'], 'server.url' => ['SERVER_URL'],
        'server.headerimage' => ['SERVER_IMG'], 'server.logoimage' => ['SERVER_LOGO'], 'server.tags' => ['SERVER_TAGS'],
        'server.maxplayers' => ['MAX_PLAYERS'], 'server.saveinterval' => ['SAVEINTERVAL'],
        'server.seed' => ['WORLD_SEED'], 'server.worldsize' => ['WORLD_SIZE'], 'server.levelurl' => ['MAP_URL'],
    ];

    public static function fits(Server $server): bool
    {
        $egg = $server->egg;
        $chosen = array_filter(array_map(fn (mixed $name): string => mb_strtolower(trim((string) $name)), (array) (Extensions::settings('rusttools')->get('eggs') ?? [])));
        if ($chosen !== []) {
            return in_array(mb_strtolower($egg->name), $chosen, true);
        }
        $marks = array_map(mb_strtolower(...), [...(array) $egg->inherit_features, ...$egg->tags->map(fn ($tag): string => $tag->slug)->all()]);

        return in_array('rust', $marks, true) || self::reads($server->startup, $egg->name);
    }

    /** There is a programming language of the same name, so the name alone counts only when nothing speaks against it. */
    public static function reads(string $startup, string $egg): bool
    {
        return str_contains($startup, 'RustDedicated') || (preg_match('/^rust\b/i', $egg) === 1 && preg_match('/generic|cargo|lang/i', $egg.' '.$startup) !== 1);
    }

    /** The folder with the world, the people and server.cfg. */
    public static function identity(Server $server): string
    {
        return 'server/'.self::identityIn($server->startupCommand());
    }

    public static function identityIn(string $command): string
    {
        preg_match('/[+-]server\.identity\s+(?:\\\\?"([^"\\\\]*)|\'([^\']*)|([^\s"\'\\\\]+))/', $command, $part);
        $found = trim((string) end($part));

        return preg_match('/^[\w.\- ]+$/D', $found) === 1 && trim($found, '. ') !== '' ? $found : self::UNNAMED;
    }

    /** The variable of the egg that says this, when the start command or the files the egg writes really use it. */
    public static function variable(Server $server, string $setting): ?EggVariable
    {
        $used = $server->startup.' '.(is_string($server->egg->config_files) ? $server->egg->config_files : json_encode($server->egg->config_files));
        $names = self::NAMES[$setting] ?? [];

        return $server->resolvedVariables()->first(fn (EggVariable $one): bool => in_array($one->env_variable, $names, true) && preg_match('/\b'.preg_quote($one->env_variable, '/').'\b/', $used) === 1);
    }

    public static function framework(Server $server): ?EggVariable
    {
        return $server->resolvedVariables()->firstWhere('env_variable', 'FRAMEWORK');
    }
}
