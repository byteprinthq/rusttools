<?php

declare(strict_types=1);

namespace ToolsforRust;

/**
 * Passwords, tokens and keys in the settings file of a plugin. The browser gets a covered place with a number instead, and the real words come back
 * into that place when the file is saved. The text is never written anew, so 5.0 stays 5.0 and a SteamID keeps its 17 figures.
 */
final class Secrets
{
    private const string COVER = '••••••••';

    private const string NAME = '/pass(word|wd|phrase|code)?$|^pwd|passw|secret|token|webhook|credential|bearer|api[\s_\-]*key|(access|private|auth|license|licence|encryption|client|bot)[\s_\-]*key|^\s*key\s*$|^\s*auth(orization)?\s*$|connection[\s_\-]*string|^dsn$/i';

    /** Some addresses are a key by themselves, whatever the setting is called. */
    private const string VALUE = '~^https?://([^/]*discord(app)?\.com/api/webhooks/.|hooks\.slack\.com/.|api\.telegram\.org/bot.|[^/\s:@]+:[^/\s@]+@)~i';

    /** @return array{0: string, 1: int} the text without them, and how many there are */
    public static function cover(string $text): array
    {
        $found = self::find($text);
        foreach (array_reverse($found, true) as $n => [$at, $long]) {
            $text = substr_replace($text, '"'.self::COVER.($n + 1).'"', $at, $long);
        }

        return [$text, count($found)];
    }

    /** @return list<string> as they stand in the file, in quotes */
    public static function all(string $text): array
    {
        return array_map(fn (array $one): string => substr($text, $one[0], $one[1]), self::find($text));
    }

    /** Puts them back, out of the file as it is now. */
    public static function uncover(string $text, string $file): string
    {
        $all = self::all($file);

        return (string) preg_replace_callback('/"'.self::COVER.'(\d{1,5})"/', fn (array $one): string => $all[(int) $one[1] - 1] ?? throw new Refused('json', 422), $text);
    }

    /** @return list<array{int, int}> where each begins and how long it is */
    private static function find(string $text): array
    {
        preg_match_all('/"(?:[^"\\\\]++|\\\\.)*+"|[{}\[\]:,]/s', $text, $words, PREG_OFFSET_CAPTURE);
        $found = [];
        // For each list or group around: whether it is a list under a secret name.
        $around = [];
        $name = null;
        $all = $words[0];
        foreach ($all as $n => [$word, $at]) {
            if ($word === '{' || $word === '[') {
                $around[] = $word === '[' && ($name !== null ? self::isName($name) : (bool) end($around));
                $name = null;
            } elseif ($word === '}' || $word === ']') {
                array_pop($around);
                $name = null;
            } elseif ($word === ',') {
                $name = null;
            } elseif ($word !== ':') {
                $said = json_decode($word);
                if (($all[$n + 1][0] ?? '') === ':') {
                    $name = is_string($said) ? $said : '';
                } elseif ($said !== '' && ($name !== null ? self::isName($name) : (bool) end($around)) || is_string($said) && preg_match(self::VALUE, $said) === 1) {
                    $found[] = [$at, strlen($word)];
                }
            }
        }

        return $found;
    }

    private static function isName(string $name): bool
    {
        // "botToken" and "Bot token" are the same words.
        return preg_match(self::NAME, (string) preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $name)) === 1;
    }
}
