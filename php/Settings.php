<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Support\Facades\Validator;
use Pterodactyl\Contracts\Servers\UpdatesServerVariable;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * The settings of the game. server.cfg counts more than the start command (wiki.facepunch.com/rust/Creating-a-server).
 *
 * Names, kinds and defaults: the list of commands of the public game, build 27502668 of December 2026 (rustlas.com/public/commands),
 * and where they have a page, the wiki of Facepunch.
 */
final readonly class Settings
{
    /** group => [name => [kind, default, least, most or choices]] */
    public const array ALL = [
        'look' => [
            'server.hostname' => ['text', 'My Untitled Rust Server', 1, 100],
            'server.description' => ['long', 'No server description has been provided.', 0, 1000],
            'server.url' => ['link', '', 0, 300],
            'server.headerimage' => ['link', '', 0, 300],
            'server.logoimage' => ['link', '', 0, 300],
            'server.tags' => ['tags', '', 0, 128],
        ],
        'play' => [
            'server.maxplayers' => ['number', '500', 0, 1000],
            'server.gamemode' => ['choice', '', ['', 'softcore', 'hardcore', 'primitive']],
            'server.pve' => ['switch', 'false'],
            'relationshipmanager.maxteamsize' => ['number', '8', 0, 1000],
            'server.radiation' => ['switch', 'true'],
            'server.woundingenabled' => ['switch', 'true'],
            'chat.globalchat' => ['switch', 'true'],
            'craft.instant' => ['switch', 'false'],
            'server.max_sleeping_bags' => ['number', '15', 0, 10000],
        ],
        'build' => [
            'server.stability' => ['switch', 'true'],
            'decay.upkeep' => ['switch', 'true'],
            'decay.scale' => ['decimal', '1', 0, 1000],
            'decay.upkeep_period_minutes' => ['number', '1440', 1, 1000000],
            'decay.upkeep_grief_protection' => ['number', '1440', 0, 1000000],
            'server.max_tool_cupboards' => ['number', '0', 0, 10000],
            'server.itemdespawn' => ['number', '300', 1, 1000000],
        ],
        'events' => [
            'server.events' => ['switch', 'true'],
            'cargoship.event_enabled' => ['switch', 'true'],
            'bradley.enabled' => ['switch', 'true'],
            'bradley.respawndelayminutes' => ['number', '60', 1, 100000],
            'heli.lifetimeminutes' => ['number', '30', 0, 100000],
            'hackablelockedcrate.requiredhackseconds' => ['number', '900', 0, 100000],
            'xmas.enabled' => ['switch', 'true'],
            'halloween.enabled' => ['switch', 'false'],
        ],
        'run' => [
            'server.saveinterval' => ['number', '600', 30, 86400],
            'server.savebackupcount' => ['number', '2', 0, 100],
            'server.idlekick' => ['number', '30', 0, 100000],
            'fps.limit' => ['number', '240', 0, 1000],
            'server.tickrate' => ['number', '10', 1, 100],
        ],
        'timer' => [
            'wipetimer.wipedayofweek' => ['choice', '4', ['0', '1', '2', '3', '4', '5', '6']],
            'wipetimer.wipehourofday' => ['decimal', '19', 0, 23.99],
            'wipetimer.wipetimezone' => ['zone', 'Europe/London'],
        ],
    ];

    /** wiki.facepunch.com/rust/server-browser-tags; tags of one row rule each other out. */
    public const array TAGS = [
        ['monthly', 'biweekly', 'weekly'], ['vanilla', 'hardcore', 'softcore'], ['NA', 'SA', 'EU', 'WA', 'EA', 'OC', 'AF'],
        ['pve'], ['roleplay'], ['creative'], ['minigame'], ['training'], ['battlefield'], ['broyale'], ['builds'], ['tut'], ['premium'], ['primitive'],
    ];

    public function __construct(private UpdatesServerVariable $variables) {}

    /** @return array{file: bool, settings: list<array<string, mixed>>} */
    public function read(Server $server, ?User $user = null): array
    {
        $text = (new ServerFiles($server))->text(self::file($server));
        $said = Cfg::read((string) $text);
        $all = [];
        foreach (self::ALL as $group => $settings) {
            foreach ($settings as $key => $rule) {
                $now = $this->now($server, $key, $said);
                $variable = Place::variable($server, $key);
                $value = $now['value'] ?? $rule[1];
                $all[] = ['key' => $key, 'group' => $group, 'kind' => $rule[0], 'default' => $rule[1], 'value' => $rule[0] === 'switch' ? self::yes($value) : $value, 'from' => $now['from'],
                    'least' => is_array($rule[2] ?? null) ? null : $rule[2] ?? null, 'most' => $rule[3] ?? null, 'choices' => is_array($rule[2] ?? null) ? $rule[2] : null,
                    'fixed' => $variable !== null && ! self::free($variable, $user)];
            }
        }

        return ['file' => $text !== null, 'settings' => $all];
    }

    /**
     * Writes values where they are said now: in server.cfg, and in the variable of the egg when it has one.
     *
     * @param array<string, string|null> $values null: back to what the game does by itself
     */
    public function write(Server $server, array $values, ?User $user): void
    {
        $files = new ServerFiles($server);
        $path = self::file($server);
        $before = $text = (string) $files->text($path);
        $said = Cfg::read($text);
        foreach ($values as $key => $value) {
            $variable = Place::variable($server, $key);
            if ($variable !== null) {
                throw_unless(self::free($variable, $user), new Refused('fixed', 403, ['name' => $key]));
                $value ??= (string) ($variable->default_value ?? '');
                $problem = Validator::make(['value' => $value], ['value' => $variable->rules]);
                throw_if($problem->fails(), new Refused('variable', 422, ['name' => $variable->name]));
            }
        }
        foreach ($values as $key => $value) {
            $variable = Place::variable($server, $key);
            if ($variable !== null) {
                $this->variables->update($server, $variable->id, $value ?? (string) ($variable->default_value ?? ''));
            }
            if ($variable === null || array_key_exists($key, $said)) {
                $text = Cfg::set($text, $key, $value === null && $variable !== null ? null : $value);
            }
        }
        if ($text !== $before) {
            $files->folder(dirname($path));
            $files->write($path, $text);
        }
    }

    /** @param array<string, string> $said @return array{value: string|null, from: string} */
    public function now(Server $server, string $key, array $said): array
    {
        if (array_key_exists($key, $said)) {
            return ['value' => $said[$key], 'from' => 'file'];
        }
        $variable = Place::variable($server, $key);
        if ($variable !== null) {
            return ['value' => (string) $variable->server_value, 'from' => 'start'];
        }
        if (preg_match('/[+-]'.preg_quote($key, '/').'\s+(?:\\\\?"([^"\\\\]*)\\\\?"|([^\s"\\\\]+))/i', $server->startupCommand(), $part) === 1) {
            return ['value' => $part[2] ?? $part[1], 'from' => 'start'];
        }

        return ['value' => null, 'from' => 'game'];
    }

    public static function free(EggVariable $variable, ?User $user): bool
    {
        return $variable->user_editable || ($user?->root_admin ?? false);
    }

    public static function file(Server $server): string
    {
        return Place::identity($server).'/cfg/server.cfg';
    }

    /** @return list<mixed>|null the rules for a value somebody sends; null for a setting we do not know */
    public static function rules(string $key): ?array
    {
        $rule = array_merge(...array_values(self::ALL))[$key] ?? null;
        // Quotes would end the value in the file; how to write them there is documented nowhere.
        $words = ['nullable', 'string', 'not_regex:/["\\\\\x00-\x1f\x7f]/'];

        return match ($rule[0] ?? null) {
            null => null,
            'text' => [...$words, "min:$rule[2]", "max:$rule[3]"],
            // \n is how a new line is written in a description.
            'long' => ['nullable', 'string', 'not_regex:/["\x00-\x1f\x7f]|\\\\(?!n)/', "max:$rule[3]"],
            'link' => [...$words, "max:$rule[3]", 'url:https'],
            'tags' => [...$words, "max:$rule[3]", function (string $field, mixed $value, \Closure $fail): void {
                $known = array_merge(...self::TAGS);
                foreach (array_filter(explode(',', (string) $value)) as $tag) {
                    in_array($tag, $known, true) || $fail('unknown tag');
                }
            }],
            'number' => ['nullable', 'integer', "between:$rule[2],$rule[3]"],
            'decimal' => ['nullable', 'numeric', 'regex:/^\d+(\.\d+)?$/', "between:$rule[2],$rule[3]"],
            'switch' => ['nullable', 'in:true,false'],
            'choice' => ['nullable', 'in:'.implode(',', array_map(fn (string $one): string => "\"$one\"", $rule[2]))],
            'zone' => ['nullable', 'timezone:all'],
        };
    }

    private static function yes(string $value): string
    {
        return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true) ? 'true' : 'false';
    }
}
