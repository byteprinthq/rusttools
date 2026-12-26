<?php

declare(strict_types=1);

namespace ToolsforRust;

/**
 * Reads what the console says. Null means: the answer is not complete yet.
 *
 * Formats: `playerlist` is JSON (wiki.facepunch.com/rust/useful_commands), its fields are those of Facepunch's own web console.
 * The lists of plugins and groups are read as github.com/OxideMod/Oxide.Rust and github.com/CarbonCommunity/Carbon write them.
 */
final class Answers
{
    /** What is new in $after, when the console only ever shows its last lines. @param list<string> $before @param list<string> $after @return list<string> */
    public static function fresh(array $before, array $after): array
    {
        for ($same = min(count($before), count($after)); $same > 0; $same--) {
            if (array_slice($before, -$same) === array_slice($after, 0, $same)) {
                return array_slice($after, $same);
            }
        }

        return $after;
    }

    /** @param list<string> $lines @return list<string> without colours */
    public static function plain(array $lines): array
    {
        $all = [];
        foreach ($lines as $line) {
            foreach (preg_split('/\r?\n|\r/', $line) ?: [] as $one) {
                $all[] = rtrim((string) preg_replace('/\x1b\[[0-9;?]*[A-Za-z]/', '', $one));
            }
        }

        return $all;
    }

    /**
     * The last whole list of people in the text.
     *
     * @return list<array{id: string, name: string, ping: int, seconds: int, health: int}>|null
     */
    public static function players(string $text): ?array
    {
        // From the back: the last "]" that closes a list of people or an empty one.
        $lines = explode("\n", $text);
        for ($end = count($lines) - 1; $end >= 0; $end--) {
            $line = trim($lines[$end]);
            if ($line === '[]') {
                return [];
            }
            if ($line !== ']') {
                continue;
            }
            for ($start = $end - 1; $start >= 0; $start--) {
                if (trim($lines[$start]) !== '[') {
                    continue;
                }
                $rows = json_decode(implode("\n", array_slice($lines, $start, $end - $start + 1)), true);
                if (is_array($rows) && $rows !== [] && is_array($rows[0] ?? null) && isset($rows[0]['SteamID'])) {
                    return array_map(self::player(...), $rows);
                }
                break;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $row @return array{id: string, name: string, ping: int, seconds: int, health: int} */
    private static function player(array $row): array
    {
        return ['id' => (string) ($row['SteamID'] ?? ''), 'name' => (string) ($row['DisplayName'] ?? ''), 'ping' => (int) ($row['Ping'] ?? 0),
            'seconds' => (int) ($row['ConnectedSeconds'] ?? 0), 'health' => (int) round((float) ($row['Health'] ?? 0))];
    }

    /**
     * Listing 3 plugins:
     *   01 "Vanish" (2.1.6) by Whispers88 (0.04s / 12 KB) - Vanish.cs
     *   03 Broken - Failed to compile: …
     *
     * @param list<string> $lines
     * @return list<array{file: string|null, title: string|null, state: string, why: string|null, version?: string}>|null
     */
    public static function oxidePlugins(array $lines): ?array
    {
        $all = [];
        $left = null;
        foreach ($lines as $line) {
            if (preg_match('/Listing (\d+) plugins:/', $line, $part) === 1) {
                $all = [];
                $left = (int) $part[1];
            } elseif (str_contains($line, 'No plugins are currently available')) {
                return [];
            } elseif ($left !== null && $left > 0 && preg_match('/^\s*\d+ "(.*)" \(([^)]*)\) by .* - (\S+)\.cs$/', $line, $part) === 1) {
                $all[] = ['file' => $part[3], 'title' => $part[1], 'state' => 'loaded', 'why' => null, 'version' => $part[2]];
                $left--;
            } elseif ($left !== null && $left > 0 && preg_match('/^\s*\d+ (\S+) - (.*)$/', $line, $part) === 1) {
                $all[] = ['file' => $part[1], 'title' => null, 'state' => $part[2] === 'Unloaded' ? 'unloaded' : 'failed', 'why' => $part[2] === 'Unloaded' ? null : mb_substr($part[2], 0, 500)];
                $left--;
            }
        }

        return $left === 0 ? $all : null;
    }

    /**
     * Three tables: what runs (by title), "unloaded plugins (n)" and "failed plugins (n)" (by file).
     *
     * @param list<string> $lines
     * @return list<array{file: string|null, title: string|null, state: string, why: string|null, version?: string}>|null
     */
    public static function carbonPlugins(array $lines): ?array
    {
        $all = [];
        $part = null;
        foreach ($lines as $line) {
            if (preg_match('/^\s*#\s+package\s+author\s+version/', $line) === 1) {
                $all = [];
                $part = 'loaded';
            } elseif ($part !== null && preg_match('/^\s*\*\s+(unloaded|failed) plugins \(([\d,.\s]+)\)/', $line, $found) === 1) {
                $part = $found[1];
                $left = (int) preg_replace('/\D/', '', $found[2]);
            } elseif ($part === 'loaded' && preg_match('/^\s+(\S.*?)\s{2,}(\S.*?)\s{2,}v(\d\S*)/', $line, $found) === 1) {
                $all[] = ['file' => null, 'title' => $found[1], 'state' => 'loaded', 'why' => null, 'version' => $found[3]];
            } elseif ($part === 'unloaded' && preg_match('/^\s+(\S+)\.cs\s*$/', $line, $found) === 1) {
                $all[] = ['file' => $found[1], 'title' => null, 'state' => 'unloaded', 'why' => null];
            } elseif ($part === 'failed' && preg_match('/^\s+(\S+)\.cs\s+(\d+:\d+)?\s*(.*)$/', $line, $found) === 1) {
                $all[] = ['file' => $found[1], 'title' => null, 'state' => 'failed', 'why' => trim($found[2].' '.$found[3])];
                $left = max(0, ($left ?? 0) - 1);
            }
        }

        return $part === 'failed' && ($left ?? 0) === 0 ? $all : null;
    }

    /** The words after "Groups:" or "Permissions:". @param list<string> $lines @return list<string>|null */
    public static function named(array $lines, string $title): ?array
    {
        $found = null;
        foreach ($lines as $place => $line) {
            if (trim($line) === "$title:" && isset($lines[$place + 1])) {
                $found = self::words($lines[$place + 1]);
            } elseif (preg_match('/^Couldn\'t find any (group|permission)/', trim($line)) === 1) {
                $found = [];
            }
        }

        return $found;
    }

    /**
     * Who is in a group and what it may do.
     *
     * @param list<string> $lines
     * @return array{people: list<string>, rights: list<string>, parent: string|null}|null
     */
    public static function group(array $lines, string $name): ?array
    {
        $same = preg_quote($name, '/');
        $people = $rights = $parent = null;
        foreach ($lines as $place => $line) {
            $next = $lines[$place + 1] ?? null;
            if ($next === null) {
                break;
            }
            if (preg_match("/^Group '$same' players:$/i", $line) === 1 || preg_match("/^Group $same has [\d,.]+ users:$/i", $line) === 1) {
                $people = str_starts_with($next, 'No players') ? [] : self::words($next);
                $rights = $parent = null;
            } elseif (preg_match("/^Group '$same' permissions:$/i", $line) === 1 || ($people !== null && $rights === null && preg_match('/^and has [\d,.]+ permissions:$/', $line) === 1)) {
                $rights = str_starts_with($next, 'No permissions') ? [] : self::words($next);
            } elseif ($rights !== null && $parent === null && preg_match("/^Parent group '(.+)' permissions:$/", $line, $part) === 1) {
                $parent = $part[1];
            }
        }

        return $people === null || $rights === null ? null : ['people' => $people, 'rights' => $rights, 'parent' => $parent];
    }

    /** @return list<string> */
    private static function words(string $line): array
    {
        return array_values(array_filter(array_map(trim(...), explode(', ', trim($line))), fn (string $word): bool => $word !== ''));
    }

    /**
     * What the author wrote at the top of a plugin.
     *
     * @return array{title: string|null, author: string|null, version: string|null, about: string|null, needs: list<string>}
     */
    public static function plugin(string $code): array
    {
        $text = '"((?:[^"\\\\]|\\\\.)*)"';
        $info = preg_match("/\[\s*Info\s*\(\s*$text\s*,\s*$text\s*,\s*$text\s*\)/", $code, $part) === 1 ? $part : [];
        $about = preg_match("/[\[,]\s*Description\s*\(\s*$text\s*\)/", $code, $part) === 1 ? $part[1] : null;
        preg_match_all('/^\s*\/\/\s*Requires:\s*(.+?)\s*$/mi', $code, $needs);

        return [
            'title' => isset($info[1]) ? stripcslashes($info[1]) : null, 'author' => isset($info[2]) ? stripcslashes($info[2]) : null,
            'version' => $info[3] ?? null, 'about' => $about === null ? null : mb_substr(stripcslashes($about), 0, 300),
            'needs' => array_values(array_unique(array_filter(array_map(trim(...), explode(',', implode(',', $needs[1])))))),
        ];
    }
}
