<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Support\Facades\Cache;
use Throwable;

/** Looks for plugins on umod.org. Asked by the panel, never by the browser, and only when somebody searches, installs or looks for updates. */
final class Umod
{
    private const string AT = 'https://umod.org/plugins/';

    private const int LARGEST = 3_000_000;

    /** @return array{plugins: list<array<string, mixed>>, page: int, pages: int, total: int} */
    public function search(string $words, int $page): array
    {
        $query = http_build_query(['query' => $words, 'page' => $page, 'sort' => 'downloads', 'sortdir' => 'desc', 'categories' => ['rust']]);

        return $this->kept("search:$query", 600, function () use ($query): array {
            $found = $this->json(self::AT.'search.json?'.$query);

            return [
                'plugins' => array_values(array_filter(array_map($this->plugin(...), (array) ($found['data'] ?? [])))),
                'page' => (int) ($found['current_page'] ?? 1), 'pages' => (int) ($found['last_page'] ?? 1), 'total' => (int) ($found['total'] ?? 0),
            ];
        });
    }

    /** By the name of its file, without .cs. Null when it is not there. @return array<string, mixed>|null */
    public function find(string $name): ?array
    {
        return $this->kept('plugin:'.strtolower($name), 6 * 3600, function () use ($name): array {
            $url = self::AT.rawurlencode($name).'.json';
            $answer = Outside::to($url)->acceptJson()->get($url);
            if ($answer->status() === 404) {
                return ['plugin' => null];
            }
            $found = $this->plugin((array) $answer->throw()->json());

            return ['plugin' => $found !== null && strcasecmp($found['name'], $name) === 0 ? $found : null];
        })['plugin'];
    }

    /**
     * What is known about many plugins at once, and a few more that nobody asked for yet, one after the other: umod.org is a guest's house.
     *
     * @param  list<string>  $names
     * @return array{found: array<string, array<string, mixed>|null>, more: bool}
     */
    public function many(array $names, int $most = 5, int $seconds = 8): array
    {
        $end = microtime(true) + $seconds;
        $found = [];
        $more = false;
        foreach ($names as $name) {
            $known = Cache::get(self::key('plugin:'.strtolower($name)));
            if (! is_array($known)) {
                if ($most <= 0 || microtime(true) > $end) {
                    $more = true;

                    continue;
                }
                $most--;
                $this->find($name);
                $known = Cache::get(self::key('plugin:'.strtolower($name)));
            }
            $found[$name] = $known['plugin'] ?? null;
        }

        return ['found' => $found, 'more' => $more];
    }

    /** Forgets what was asked longer than five minutes ago, so that "look again" really looks. @param list<string> $names */
    public static function forget(array $names): void
    {
        foreach ($names as $name) {
            $key = self::key('plugin:'.strtolower($name));
            if (time() - (Cache::get($key)['asked'] ?? 0) > 300) {
                Cache::forget($key);
            }
        }
    }

    private static function key(string $of): string
    {
        return 'rusttools:umod:'.hash('sha256', $of);
    }

    /** The code of the newest version, checked against the sum the site gives. @param array<string, mixed> $plugin */
    public function code(array $plugin): string
    {
        $url = self::AT.rawurlencode($plugin['name']).'.cs';
        try {
            $answer = Outside::to($url, 30)->withOptions(['progress' => function (int $all, int $now): void {
                throw_if(max($all, $now) > self::LARGEST, Refused::class, 'umod');
            }])->get($url)->throw()->body();
        } catch (Throwable $problem) {
            Outside::report($problem);
            throw new Refused('umod', 502);
        }
        if ($plugin['sum'] !== '' && ! hash_equals($plugin['sum'], sha1($answer))) {
            // Perhaps a newer version came out a moment ago: ask again next time.
            Cache::forget(self::key('plugin:'.strtolower($plugin['name'])));
            throw new Refused('sum');
        }
        throw_unless(str_contains($answer, 'class '), Refused::class, 'umod');

        return $answer;
    }

    /** @param mixed $one @return array<string, mixed>|null */
    private function plugin(mixed $one): ?array
    {
        if (! is_array($one) || preg_match('/^\w{1,80}$/D', (string) ($one['name'] ?? '')) !== 1) {
            return null;
        }
        $games = array_column((array) ($one['games_detail'] ?? []), 'slug');
        if ($games !== [] && ! in_array('rust', $games, true)) {
            return null;
        }
        $page = (string) ($one['url'] ?? '');

        return [
            'name' => $one['name'], 'title' => (string) ($one['title'] ?? $one['name']), 'about' => mb_substr(strip_tags((string) ($one['description'] ?? '')), 0, 300),
            'author' => (string) ($one['author'] ?? ''), 'version' => (string) ($one['latest_release_version'] ?? ''), 'at' => $one['latest_release_at_atom'] ?? null,
            'downloads' => (int) ($one['downloads'] ?? 0), 'page' => str_starts_with($page, 'https://umod.org/') ? $page : null, 'license' => $one['license'] ?? null,
            'icon' => is_string($one['icon_url'] ?? null) && Pictures::allowed($one['icon_url']) ? $one['icon_url'] : null,
            'sum' => strtolower((string) ($one['latest_release_version_checksum'] ?? '')),
        ];
    }

    /** @return array<string, mixed> */
    private function json(string $url): array
    {
        return (array) Outside::to($url)->acceptJson()->get($url)->throw()->json();
    }

    /** @param callable(): array<string, mixed> $ask @return array<string, mixed> */
    private function kept(string $key, int $seconds, callable $ask): array
    {
        $key = self::key($key);
        $known = Cache::get($key);
        if (is_array($known)) {
            return $known;
        }
        try {
            $answer = $ask();
        } catch (Throwable $problem) {
            Outside::report($problem);
            throw new Refused('umod', 502);
        }
        Cache::put($key, ['asked' => time()] + $answer, $seconds);

        return $answer;
    }
}
