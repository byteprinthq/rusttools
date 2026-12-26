<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Models\Server;

/**
 * Looks at the servers where somebody switched figures or updates on: one question to each that runs, then one short wait for all of them together,
 * so that many servers take no longer than one.
 */
final class Look implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public int $tries = 1;

    public int $timeout = 115;

    public string $queue = 'standard';

    /** @param list<int> $servers */
    public function __construct(private readonly array $servers) {}

    public function handle(): void
    {
        gc_collect_cycles();
        $end = time() + 90;
        $silent = $asked = [];
        $desks = Desk::query()->whereIn('server_id', $this->servers)->get()->keyBy('server_id');
        $servers = Server::query()->whereIn('id', $this->servers)->with(['node', 'egg'])->get()->filter(fn (Server $one): bool => isset($desks[$one->id]) && $one->status === null && $one->transfer === null);
        // Two rounds: first the figures, then who is there, where somebody is.
        foreach ($servers as $server) {
            if (time() > $end || isset($silent[$server->node_id])) {
                continue;
            }
            try {
                if (! Place::fits($server) || ! Allowed::open($server)) {
                    continue;
                }
                $console = new Console($server);
                if ($console->state() === 'running') {
                    $console->say('serverinfo');
                    $asked[$server->id] = $console;
                } else {
                    Known::gone($server);
                }
            } catch (DaemonConnectionException) {
                // The node does not answer: its other servers would only make everybody wait.
                $silent[$server->node_id] = true;
            } catch (\Throwable $problem) {
                report($problem);
            }
        }
        if ($asked === []) {
            return;
        }
        sleep(3);
        $people = [];
        foreach ($asked as $id => $console) {
            rescue(function () use ($id, $console, $desks, &$people): void {
                $info = Info::read($console->lines());
                // An old answer still stands in the console when the server is too busy for a new one.
                if ($info === null || $info['uptime'] === ($desks[$id]->seen['uptime'] ?? null)) {
                    return;
                }
                $desks[$id]->note(['uptime' => $info['uptime']]);
                State::keep($id, $info);
                if ($desks[$id]->figures) {
                    Figures::add($id, $info);
                }
                $people[$id] = $info['people'];
            }, report: false);
        }
        foreach ($people as $id => $count) {
            $server = $servers->firstWhere('id', $id);
            if (time() < $end && $desks[$id]->figures) {
                rescue(fn () => $count === 0 ? Known::gone($server) : People::ask($server), report: false);
            }
            if (time() < $end) {
                rescue(fn () => Updates::server($desks[$id], $server, $count));
            }
            if (Updates::pluginsDue($desks[$id], time())) {
                $desks[$id]->note(['plugins_at' => time()]);
                PluginsTurn::dispatch($id);
            }
        }
    }
}
