<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;

/** Asks a running server who is there: our helper where it is, otherwise the plain game. */
final class People
{
    /** Rounds of 400 in one go; the rest comes the next time. */
    private const int ROUNDS = 5;

    /** @return array{by: string, more: bool, sleeping: int|null} */
    public static function ask(Server $server): array
    {
        if (Limits::plugins($server) && Helper::lies($server)) {
            try {
                return self::helper($server);
            } catch (Refused $problem) {
                // It lies there and says nothing, for example because it did not compile. The plain game still answers.
                if ($problem->getMessage() !== 'helper_silent') {
                    throw $problem;
                }
            }
        }
        Known::seen($server, (new Console($server))->players());

        return ['by' => 'game', 'more' => false, 'sleeping' => null];
    }

    /** @return array{by: string, more: bool, sleeping: int|null} */
    private static function helper(Server $server): array
    {
        $key = "rusttools:heard:$server->id";
        [$since, $after, $began] = Cache::get($key) ?? [0, '0', 0];
        $helper = new Helper($server);
        for ($round = 0; $round < self::ROUNDS; $round++) {
            $said = $helper->ask('people', ['since' => $since, 'after' => $after]);
            if ((int) $said['began'] !== $began) {
                // It counts from a new beginning, for example a new world: what was heard before is asked for again.
                [$again, $since, $after, $began] = [$since > 0, 0, '0', (int) $said['began']];
                if ($again) {
                    $said['more'] = true;

                    continue;
                }
            }
            Known::told($server, (array) $said['online'], (array) $said['known']);
            if ($said['known'] !== []) {
                $last = end($said['known']);
                [$since, $after] = [(int) $last[3], (string) $last[0]];
            }
            Cache::put($key, [$since, $after, $began], 30 * 86400);
            if (! $said['more']) {
                break;
            }
        }

        return ['by' => 'helper', 'more' => (bool) $said['more'], 'sleeping' => (int) $said['sleeping']];
    }

    /** Reads everybody again from the beginning, after the helper was put in or taken out. */
    public static function anew(Server $server): void
    {
        Cache::forget("rusttools:heard:$server->id");
    }
}
