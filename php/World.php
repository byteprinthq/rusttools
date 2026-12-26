<?php

declare(strict_types=1);

namespace ToolsforRust;

/**
 * What the files in the folder of a server are, as far as somebody who should know has written it down.
 *
 * Facepunch: wiki.facepunch.com/rust/Getting-Started_w-Server (sav, map, blueprints, deaths, states, tokens, sv.files, companion.id, cfg).
 * For what goes with which wipe there is no list by Facepunch. LOW.MS and ZAP-Hosting publish theirs (both read in December 2026) and
 * do not agree on states, teams and clans. So those are not chosen for a map wipe by themselves, and a person confirms the list each time.
 * The names of saves are from the wiki: proceduralmap.SIZE.SEED.map, a custom map as its maker called it, and the save as the map plus a number.
 */
final class World
{
    /** kind => [part of the server, patterns, chosen for these wipes]; # is a number, @ the name of the map */
    public const array KINDS = [
        'world' => ['map', ['@.map', '@.#.map', '@.sav', '@.#.sav', '@.sav.#', '@.#.sav.#'], ['map', 'both', 'all']],
        'paths' => ['map', ['*.navmesh', '*_occlusion_*.dat', '*_oceanpatrol_*.dat'], ['map', 'both', 'all']],
        'signs' => ['map', ['sv.files.#.db'], ['map', 'both', 'all']],
        'states' => ['map', ['player.states.#.db'], ['all']],
        'teams' => ['map', ['relationship.#.db'], ['all']],
        'clans' => ['map', ['clans.#.db'], ['all']],
        'blueprints' => ['blueprints', ['player.blueprints.#.db'], ['both', 'all']],
        'deaths' => ['people', ['player.deaths.#.db'], ['all']],
        'identities' => ['people', ['player.identities.#.db'], ['all']],
        'tokens' => ['people', ['player.tokens.db', 'player.tokens.#.db'], ['all']],
    ];

    /** Kinds the published lists judge differently for a map wipe. */
    public const array DISPUTED = ['states', 'teams', 'clans'];

    /** Never touched, whatever somebody sends. */
    private const array STAYS = ['cfg', 'companion.id'];

    /** Files a database keeps next to itself. */
    private const string BESIDE = '(?:-wal|-shm|-journal)?';

    /**
     * The kind of a file whose name says without doubt what it is; null for everything else, which only goes when a person ticks it by name. A map of
     * one's own can be called anything, so its world counts by the name of the map in use. A file like "before the event.sav" is somebody's copy.
     * The list on the page, the look at a plan and the wipe itself all ask here, so they cannot differ.
     */
    public static function kind(string $name, ?string $ownMap = null): ?string
    {
        foreach (self::KINDS as $kind => [, $patterns]) {
            foreach ($patterns as $pattern) {
                if (self::matches($pattern, $name, $ownMap)) {
                    return $kind;
                }
            }
        }

        return null;
    }

    public static function stays(string $name): bool
    {
        return in_array(strtolower($name), self::STAYS, true);
    }

    /**
     * The names that go, out of those that are there.
     *
     * @param list<string> $names
     * @param list<string> $kinds
     * @param list<string> $others names of files we do not know, which a person ticked
     * @return list<string>
     */
    public static function goes(array $names, array $kinds, array $others, ?string $ownMap = null): array
    {
        return array_values(array_filter($names, fn (string $name): bool => ! self::stays($name)
            && (in_array($name, $others, true) || in_array(self::kind($name, $ownMap), $kinds, true))));
    }

    private static function matches(string $pattern, string $name, ?string $ownMap): bool
    {
        $map = '(?:proceduralmap\.\d+\.\d+'.($ownMap === null ? '' : '|'.preg_quote($ownMap, '~')).')';
        $rule = strtr(preg_quote($pattern, '~'), ['\*' => '.*', '\#' => '\d+', '@' => $map]);

        return preg_match('~^'.$rule.self::BESIDE.'$~iD', $name) === 1;
    }
}
