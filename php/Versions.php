<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Throwable;

/**
 * What runs on a server and what the newest is. The game is compared by the number of its build, which Steam gives and which the installer of
 * Steam writes into a file on the server. The three questions to the outside carry nothing about anybody and are the same for all servers.
 */
final class Versions
{
    /** The dedicated server at Steam. */
    private const int GAME = 258550;

    private const string BUILD = 'steamapps/appmanifest_258550.acf';

    /** Seconds until the outside is asked again, and after a question nobody answered. */
    private const int FRESH = 900;

    private const int FAILED = 300;

    private const array FROM = [
        'game' => 'https://api.steamcmd.net/v1/info/258550',
        'oxide' => 'https://umod.org/games/rust.json',
        'carbon' => 'https://api.github.com/repos/CarbonCommunity/Carbon/releases/tags/production_build',
    ];

    /** @return array{version: string, at: int|null}|null null: nobody knows just now */
    public static function newest(string $of, bool $again = false): ?array
    {
        // Whoever switched umod.org off does not want it asked for this either.
        if ($of === 'oxide' && ! PluginsController::asksUmod()) {
            return null;
        }
        $key = "rusttools:newest:$of";
        $known = $again ? null : Cache::get($key);
        if ($known === null) {
            // Many pages at once are one question.
            $known = Cache::lock("$key:asks", 30)->get(function () use ($of, $key): array {
                try {
                    $said = Outside::to(self::FROM[$of])->acceptJson()->get(self::FROM[$of])->throw()->json();
                    $known = ['found' => self::read($of, (array) $said)];
                } catch (Throwable $problem) {
                    Outside::report($problem);
                    $known = ['found' => null];
                }
                Cache::put($key, $known, $known['found'] === null ? self::FAILED : self::FRESH);

                return $known;
            });
        }

        return is_array($known) ? $known['found'] : null;
    }

    /** @param array<string, mixed> $said @return array{version: string, at: int|null}|null */
    public static function read(string $of, array $said): ?array
    {
        [$version, $at] = match ($of) {
            'game' => [data_get($said, 'data.'.self::GAME.'.depots.branches.public.buildid'), data_get($said, 'data.'.self::GAME.'.depots.branches.public.timeupdated')],
            'oxide' => [$said['latest_release_version'] ?? null, strtotime((string) ($said['latest_release_at_atom'] ?? '')) ?: null],
            'carbon' => [preg_match('/v?(\d+\.\d+\.\d+)/', (string) ($said['name'] ?? ''), $part) === 1 ? $part[1] : null, strtotime((string) ($said['published_at'] ?? '')) ?: null],
        };

        return is_scalar($version) && preg_match('/^\d[\d.]{0,30}$/D', (string) $version) === 1 ? ['version' => (string) $version, 'at' => $at === null ? null : (int) $at] : null;
    }

    /** The build that lies on the server. Null where the file is missing: then it was not put there by the installer of Steam. */
    public static function build(ServerFiles $files): ?string
    {
        return self::buildIn((string) $files->text(self::BUILD, 100_000));
    }

    public static function buildIn(string $text): ?string
    {
        return preg_match('/"buildid"\s+"(\d{1,20})"/', $text, $part) === 1 ? $part[1] : null;
    }

    /** What the framework calls itself, asked of the running server. */
    public static function framework(Console $console, Mods $mods): ?string
    {
        return $console->ask($mods->id === 'oxide' ? 'oxide.version' : 'c.version', fn (array $lines): ?string => self::frameworkIn($mods->id, $lines), 5);
    }

    /** @param list<string> $lines */
    public static function frameworkIn(string $id, array $lines): ?string
    {
        foreach (array_reverse($lines) as $line) {
            if (preg_match($id === 'oxide' ? '/Oxide\.Rust Version:\s*(\d+\.\d+\.\d+)/i' : '/Carbon\b.*?\bv?(\d+\.\d+\.\d+)/i', $line, $part) === 1) {
                return $part[1];
            }
        }

        return null;
    }

    /** Whether the egg brings the newest at every start. Null: it does not say. */
    public static function atStart(Server $server): ?bool
    {
        $one = $server->resolvedVariables()->first(fn ($one): bool => in_array($one->env_variable, ['AUTO_UPDATE', 'AUTOUPDATE', 'UPDATE_ON_START'], true));

        // The usual image takes an empty value for yes.
        return $one === null ? null : in_array(strtolower(trim((string) $one->server_value)), ['', '1', 'true', 'yes', 'on'], true);
    }

    /** a is older than b. Builds are numbers, versions have dots. */
    public static function older(?string $a, ?string $b): bool
    {
        return $a !== null && $b !== null && $a !== '' && version_compare($a, $b, '<');
    }
}
