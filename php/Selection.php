<?php

declare(strict_types=1);

namespace ToolsforRust;

use Pterodactyl\Models\Server;

/** Which files a wipe moves, out of those that lie there at this moment. The same answer for the page and for the wipe itself. */
final class Selection
{
    /**
     * @param array<string, mixed> $wants see Wants
     * @return array{moves: list<array{from: string, place: string, size: int, new: bool}>, left: list<string>} left: what we do not know and leave
     */
    public static function of(Server $server, ServerFiles $files, array $wants): array
    {
        $identity = Place::identity($server);
        $here = array_filter($files->in($identity), fn (array $file): bool => ! $file['folder']);
        $names = array_map(strval(...), array_keys($here));
        $map = self::ownMap($server, $files);
        $seen = [...($wants['seen'] ?? []), ...$wants['others']];
        $goes = World::goes($names, $wants['kinds'], $wants['others'], $map);
        $moves = array_map(fn (string $name): array => ['from' => "$identity/$name", 'place' => "world/$name", 'size' => $here[$name]['size'], 'new' => ! in_array($name, $seen, true)], $goes);

        $mods = $wants['data'] === [] ? null : Mods::on($server, $files);
        if ($mods !== null) {
            $data = $files->in($mods->data);
            foreach (array_intersect($wants['data'], array_map(strval(...), array_keys($data))) as $name) {
                if (! Mods::holdsRights($name)) {
                    $moves[] = ['from' => "$mods->data/$name", 'place' => "data/$name", 'size' => $data[$name]['size'], 'new' => false];
                }
            }
        }
        $left = array_filter($names, fn (string $name): bool => ! in_array($name, $goes, true) && ! World::stays($name) && World::kind($name, $map) === null);

        return ['moves' => $moves, 'left' => array_slice(array_values($left), 0, 100)];
    }

    /**
     * What goes aside when an old world comes back: the world of now, chosen the same way as in the wipe, and whatever stands where an old file belongs.
     *
     * @param list<string> $seen
     * @return array{moves: list<array{from: string, place: string, size: int, new: bool}>, left: list<string>}
     */
    public static function back(Server $server, ServerFiles $files, Wipe $old, array $seen): array
    {
        $found = self::of($server, $files, ['data' => [], 'seen' => $seen] + $old->wants);
        $taken = array_column($found['moves'], 'from');
        $identity = Place::identity($server);
        foreach ($old->data['moves'] as $one) {
            [$folder, $name] = [dirname($one['from']), basename($one['from'])];
            $here = $one['part'] === 1 && ! in_array($one['from'], $taken, true) ? $files->in($folder)[$name] ?? null : null;
            if ($here !== null) {
                $found['moves'][] = ['from' => $one['from'], 'place' => ($folder === $identity ? 'world/' : 'data/').$name, 'size' => $here['size'], 'new' => false];
                $found['left'] = array_values(array_diff($found['left'], [$name]));
            }
        }

        return $found;
    }

    /** The name of the custom map the server uses now, without .map. Its world is called the same (wiki.facepunch.com/rust). */
    public static function ownMap(Server $server, ServerFiles $files): ?string
    {
        $url = app(Settings::class)->now($server, 'server.levelurl', Cfg::read((string) $files->text(Settings::file($server))))['value'];

        return self::stem((string) $url);
    }

    public static function stem(string $url): ?string
    {
        $name = rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)));

        return preg_match('/^([^\/\\\\\x00-\x1f]+)\.map$/iD', $name, $part) === 1 ? $part[1] : null;
    }
}
