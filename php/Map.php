<?php

declare(strict_types=1);

namespace ToolsforRust;

use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerVariable;
use Pterodactyl\Models\User;

/** Which map the server makes: seed, size or an own one from an address. */
final readonly class Map
{
    private const array KEYS = ['seed' => 'server.seed', 'size' => 'server.worldsize', 'url' => 'server.levelurl'];

    public function __construct(private Settings $settings) {}

    /** @return array{seed: string|null, size: string|null, url: string|null, fixed: bool} */
    public function now(Server $server, ?User $user = null): array
    {
        $said = Cfg::read((string) (new ServerFiles($server))->text(Settings::file($server)));
        $all = array_map(fn (string $key): ?string => ($value = $this->settings->now($server, $key, $said)['value']) === '' ? null : $value, self::KEYS);
        $fixed = array_filter(self::KEYS, fn (string $key): bool => ($one = Place::variable($server, $key)) !== null && ! Settings::free($one, $user));

        return $all + ['fixed' => $fixed !== []];
    }

    /**
     * What the next map is.
     *
     * @param array<string, mixed> $want
     * @return array{seed?: int, size?: int, url?: string|null}
     */
    public static function choose(array $want, int $turn, ?string $now): array
    {
        $size = isset($want['size']) ? ['size' => $want['size']] : [];

        return match ($want['mode']) {
            'keep' => $size,
            'own' => ['url' => $want['url']],
            // An address left from an own map would win over the seed.
            'this' => ['seed' => $want['seed'], 'url' => null] + $size,
            'new' => ['seed' => random_int(1, 2147483647), 'url' => null] + $size,
            'list' => self::pick($want['seeds'], $want['order'], $turn, $now) + ['url' => null] + $size,
        };
    }

    /** @param list<array{seed: int, size: int|null}> $seeds @return array<string, int> */
    private static function pick(array $seeds, string $order, int $turn, ?string $now): array
    {
        if ($order === 'chance') {
            $other = array_values(array_filter($seeds, fn (array $one): bool => (string) $one['seed'] !== $now));
            $seeds = $other === [] ? $seeds : $other;
            $turn = random_int(0, count($seeds) - 1);
        }

        return array_filter($seeds[$turn % count($seeds)], fn (?int $x): bool => $x !== null);
    }

    /** Everything that says which map it is, to put it back exactly. @return array<string, mixed> */
    public function remember(Server $server): array
    {
        $said = Cfg::read((string) (new ServerFiles($server))->text(Settings::file($server)));
        $was = [];
        foreach (self::KEYS as $name => $key) {
            $variable = Place::variable($server, $key);
            $was[$name] = ['file' => $said[$key] ?? null, 'variable' => $variable?->id, 'value' => $variable === null ? null
                : ServerVariable::query()->where('server_id', $server->id)->where('variable_id', $variable->id)->value('variable_value')];
        }

        return $was;
    }

    /** @param array<string, mixed> $was */
    public function restore(Server $server, array $was): void
    {
        $files = new ServerFiles($server);
        $before = $text = (string) $files->text(Settings::file($server));
        foreach (self::KEYS as $name => $key) {
            $text = ($was[$name]['file'] ?? null) === null && ! isset(Cfg::read($text)[$key]) ? $text : Cfg::set($text, $key, $was[$name]['file'] ?? null);
            if (isset($was[$name]['variable'])) {
                $stored = ServerVariable::query()->where('server_id', $server->id)->where('variable_id', $was[$name]['variable']);
                $was[$name]['value'] === null ? $stored->delete() : ServerVariable::query()->updateOrCreate(['server_id' => $server->id, 'variable_id' => $was[$name]['variable']], ['variable_value' => $was[$name]['value']]);
            }
        }
        $text === $before || $files->write(Settings::file($server), $text);
    }

    /** @param array<string, mixed> $new */
    public function write(Server $server, array $new, ?User $user): void
    {
        $now = $this->now($server, $user);
        $values = [];
        foreach (self::KEYS as $name => $key) {
            if (array_key_exists($name, $new) && (string) $new[$name] !== (string) $now[$name]) {
                $values[$key] = $new[$name] === null ? null : (string) $new[$name];
            }
        }
        $values === [] || $this->settings->write($server, $values, $user);
    }
}
