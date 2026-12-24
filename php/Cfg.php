<?php

declare(strict_types=1);

namespace ToolsforRust;

/** server.cfg, users.cfg and bans.cfg: one command per line. What we do not know stays exactly as it was. */
final class Cfg
{
    private const string LINE = '/^\s*([a-z_]\w*(?:\.\w+)+)(?:\s+(.*?))?\s*$/i';

    /** @return array<string, string> setting in small letters => value; the last line counts, as in the game */
    public static function read(string $text): array
    {
        $all = [];
        foreach (self::lines($text) as $line) {
            if (preg_match(self::LINE, $line, $part) === 1) {
                $all[strtolower($part[1])] = self::bare($part[2] ?? '');
            }
        }

        return $all;
    }

    /** Null takes the setting out. */
    public static function set(string $text, string $key, ?string $value): string
    {
        $lines = self::lines($text);
        $new = $value === null ? null : $key.' '.(preg_match('/^-?\d+(\.\d+)?$|^(true|false)$/i', $value) === 1 ? $value : "\"$value\"");
        $places = array_keys(array_filter($lines, fn (string $line): bool => preg_match(self::LINE, $line, $part) === 1 && strtolower($part[1]) === strtolower($key)));
        $last = array_pop($places);
        foreach ($places as $place) {
            unset($lines[$place]);
        }
        if ($last !== null && $new !== null) {
            $lines[$last] = $new;
        } elseif ($last !== null) {
            unset($lines[$last]);
        } elseif ($new !== null) {
            while ($lines !== [] && trim((string) end($lines)) === '') {
                array_pop($lines);
            }
            $lines[] = $new;
        }

        return $lines === [] ? '' : rtrim(implode("\n", $lines), "\n")."\n";
    }

    /**
     * ownerid 7656… "name" "why", moderatorid, skipqueueid and banid.
     *
     * @return list<array{kind: string, id: string, name: string, reason: string, rest: string}>
     */
    public static function people(string $text): array
    {
        $all = [];
        foreach (self::lines($text) as $line) {
            $words = self::words($line);
            $kind = strtolower($words[0] ?? '');
            if (in_array($kind, ['ownerid', 'moderatorid', 'skipqueueid', 'banid'], true) && self::isPerson($words[1] ?? '')) {
                $all[] = ['kind' => $kind, 'id' => $words[1], 'name' => $words[2] ?? '', 'reason' => $words[3] ?? '', 'rest' => $words[4] ?? ''];
            }
        }

        return $all;
    }

    /** Takes every line of these kinds about a person out. @param list<string> $kinds */
    public static function without(string $text, string $id, array $kinds): string
    {
        $lines = array_filter(self::lines($text), function (string $line) use ($id, $kinds): bool {
            $words = self::words($line);

            return ! (in_array(strtolower($words[0] ?? ''), $kinds, true) && ($words[1] ?? '') === $id);
        });

        return $lines === [] ? '' : rtrim(implode("\n", $lines), "\n")."\n";
    }

    /** A SteamID of a person, as 17 figures. */
    public static function isPerson(string $id): bool
    {
        return preg_match('/^7656119\d{10}$/D', $id) === 1;
    }

    /** Words for the console: nothing in them can end the quotes, the line or the command. */
    public static function clean(string $text, int $most = 200): string
    {
        $text = (string) preg_replace('/[\x00-\x1f\x7f\x{2028}\x{2029}]+/u', ' ', $text);

        return mb_substr(trim(strtr($text, ['"' => "'", ';' => ',', '\\' => '/'])), 0, $most);
    }

    /** @return list<string> */
    private static function words(string $line): array
    {
        preg_match_all('/"([^"]*)"|(\S+)/', $line, $found, PREG_SET_ORDER);

        return array_map(fn (array $one): string => $one[2] ?? $one[1], $found);
    }

    private static function bare(string $value): string
    {
        $value = trim($value);

        return strlen($value) >= 2 && $value[0] === '"' && $value[-1] === '"' ? substr($value, 1, -1) : $value;
    }

    /** @return list<string> */
    private static function lines(string $text): array
    {
        $text = str_starts_with($text, "\u{FEFF}") ? substr($text, 3) : $text;

        return $text === '' ? [] : explode("\n", rtrim(str_replace(["\r\n", "\r"], "\n", $text), "\n"));
    }
}
