<?php

declare(strict_types=1);

namespace ToolsforRust;

use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionSettings;

/** Old worlds take room on the disk of the server, so only some stay. */
final class Tidy
{
    /** Never while something moves, and never while somebody just begins to go back. */
    public static function server(Server $server): void
    {
        Alone::on($server->id, function () use ($server): void {
            if (Wipe::runningOn($server) !== null) {
                return;
            }
            $files = new ServerFiles($server);
            foreach (self::over($server) as $wipe) {
                $files->remove($wipe->folder());
                Wipe::query()->whereKey($wipe->id)->update(['kept' => false]);
            }
        });
    }

    /** @return array{copies: int, days: int} */
    public static function rule(): array
    {
        // Read fresh each time: the worker of the queue lives long and would keep the old ones.
        $settings = new ExtensionSettings('rusttools');

        return ['copies' => (int) ($settings->get('copies') ?? 2), 'days' => (int) ($settings->get('days') ?? 30)];
    }

    /** @return list<Wipe> */
    private static function over(Server $server): array
    {
        ['copies' => $copies, 'days' => $days] = self::rule();
        $kept = Wipe::query()->where('server_id', $server->id)->where('kept', true)->where('status', 'done')->latest('id')->get();

        return array_values($kept->filter(fn (Wipe $wipe, int $place): bool => $place >= $copies || $wipe->finished_at?->lt(now()->subDays($days)))->all());
    }

    public static function all(): void
    {
        foreach (Wipe::query()->where('kept', true)->distinct()->pluck('server_id') as $id) {
            $server = Server::query()->find($id);
            // While something moves, nothing is thrown away.
            if ($server !== null && Wipe::runningOn($server) === null) {
                rescue(fn () => self::server($server), report: false);
            }
        }
    }
}
