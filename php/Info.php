<?php

declare(strict_types=1);

namespace ToolsforRust;

use DateTimeImmutable;
use Throwable;

/** What `serverinfo` says: the plain game answers it with JSON over several lines. */
final class Info
{
    /** The last whole answer in the text. @param list<string> $lines @return array<string, mixed>|null */
    public static function read(array $lines): ?array
    {
        for ($end = count($lines) - 1; $end >= 0; $end--) {
            if (trim($lines[$end]) !== '}') {
                continue;
            }
            for ($start = $end - 1; $start >= 0 && $end - $start < 60; $start--) {
                if (trim($lines[$start]) !== '{') {
                    continue;
                }
                $said = json_decode(implode("\n", array_slice($lines, $start, $end - $start + 1)), true);
                if (is_array($said) && isset($said['Framerate'], $said['EntityCount'])) {
                    return self::shown($said);
                }
                break;
            }
        }

        return null;
    }

    /** @param array<string, mixed> $said @return array<string, mixed> */
    private static function shown(array $said): array
    {
        $number = fn (string $key): int => max(0, (int) round((float) (is_numeric($said[$key] ?? null) ? $said[$key] : 0)));

        return [
            'people' => $number('Players'), 'most' => $number('MaxPlayers'), 'queued' => $number('Queued'), 'joining' => $number('Joining'),
            'frames' => $number('Framerate'), 'things' => $number('EntityCount'), 'memory' => $number('MemoryUsageSystem') ?: $number('Memory'),
            'in' => $number('NetworkIn'), 'out' => $number('NetworkOut'), 'uptime' => $number('Uptime'),
            'map' => mb_substr((string) ($said['Map'] ?? ''), 0, 80), 'time' => self::time($said['GameTime'] ?? null), 'wiped' => self::time($said['SaveCreatedTime'] ?? null),
            'restarting' => (bool) ($said['Restarting'] ?? false), 'version' => is_scalar($said['Version'] ?? null) ? (string) $said['Version'] : null, 'protocol' => is_scalar($said['Protocol'] ?? null) ? (string) $said['Protocol'] : null,
        ];
    }

    /** The game writes its times like 12/25/2026 13:05:00, without a zone. They are in UTC. */
    private static function time(mixed $text): ?int
    {
        if (! is_string($text) || preg_match('~^\d{1,4}[/\-]\d{1,2}[/\-]\d{1,4}[ T]\d{1,2}:\d{2}:\d{2}~', $text) !== 1) {
            return null;
        }
        try {
            return (new DateTimeImmutable($text, new \DateTimeZone('UTC')))->getTimestamp();
        } catch (Throwable) {
            return null;
        }
    }
}
