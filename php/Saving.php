<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;
use Throwable;

/** Writes the settings of a plugin after it was unloaded, and loads it again. */
final class Saving implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public int $tries = 6;

    public int $timeout = 60;

    /** Seconds until the next try, when the node is away. @var list<int> */
    public array $backoff = [5, 15, 60, 180, 600];

    public string $queue = 'standard';

    /** What a plugin needs to write its own settings while it is unloaded. */
    public int $delay = 2;

    public function __construct(private readonly int $server, private readonly string $plugin) {}

    public static function begin(Server $server, string $plugin): void
    {
        Cache::put(self::key($server->id, $plugin), 'working', 1200);
        dispatch(new self($server->id, $plugin));
    }

    /** @return string working, done, failed or "" when nothing was saved lately */
    public static function state(Server $server, string $plugin): string
    {
        return (string) Cache::get(self::key($server->id, $plugin), '');
    }

    public function handle(): void
    {
        $server = Server::query()->find($this->server);
        if ($server !== null) {
            (new Plugins($server))->finish($this->plugin);
        }
        Cache::put(self::key($this->server, $this->plugin), 'done', 60);
    }

    public function failed(?Throwable $problem): void
    {
        Cache::put(self::key($this->server, $this->plugin), 'failed', 600);
    }

    private static function key(int $server, string $plugin): string
    {
        return "rusttools:saving:$server:$plugin";
    }
}
