<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;

/** What was measured, one strip for each day of UTC: [minute of the day, people, frames, things, memory in MB, in, out] each. */
final class Figures
{
    /** Minutes between two looks. */
    public const int EVERY = 5;

    public const int DAYS = 60;

    private const array KEYS = ['people', 'frames', 'things', 'memory', 'in', 'out'];

    /** @param array<string, mixed> $info */
    public static function add(int $server, array $info): void
    {
        [$day, $minute] = [gmdate('Y-m-d'), (int) (intdiv(time(), 60) % 1440)];
        $row = json_encode([$minute, ...array_map(fn (string $key): int => (int) $info[$key], self::KEYS)]);
        $strip = DB::table('rusttools_figures')->where('server_id', $server)->where('day', $day)->value('strip');
        $strip === null
            ? DB::table('rusttools_figures')->insertOrIgnore(['server_id' => $server, 'day' => $day, 'strip' => $row])
            : DB::table('rusttools_figures')->where('server_id', $server)->where('day', $day)->update(['strip' => "$strip,$row"]);
    }

    /**
     * Points for a chart, at most about 300: [seconds since 1970, people, frames, things, memory, in, out], the middle of what lies in a step.
     * Of the people the most, of the frames the fewest: a chart must not hide an evening or a stutter.
     *
     * @return array{step: int, points: list<list<int>>}
     */
    public static function past(Server $server, int $hours): array
    {
        $from = time() - $hours * 3600;
        $step = max(self::EVERY * 60, (int) (ceil($hours * 3600 / 288 / 300) * 300));
        $steps = [];
        foreach (DB::table('rusttools_figures')->where('server_id', $server->id)->where('day', '>=', gmdate('Y-m-d', $from))->orderBy('day')->get(['day', 'strip']) as $one) {
            $begin = (int) strtotime(substr((string) $one->day, 0, 10).' UTC');
            foreach ((array) json_decode("[$one->strip]", true) as $row) {
                $at = $begin + $row[0] * 60;
                if ($at >= $from) {
                    $steps[intdiv($at, $step) * $step][] = array_slice($row, 1);
                }
            }
        }
        ksort($steps);
        $points = [];
        foreach ($steps as $at => $rows) {
            $middle = fn (int $n): int => (int) round(array_sum(array_column($rows, $n)) / count($rows));
            $points[] = [$at, max(array_column($rows, 0)), min(array_column($rows, 1)), $middle(2), $middle(3), $middle(4), $middle(5)];
        }

        return ['step' => $step, 'points' => $points];
    }

    public static function tidy(): void
    {
        DB::table('rusttools_figures')->where('day', '<', gmdate('Y-m-d', time() - self::DAYS * 86400))->delete();
    }
}
