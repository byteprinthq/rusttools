<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

/** One short step of a wipe; the next one follows by itself. */
final class Work implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    /** Steps catch their own problems. A step that comes twice sees by its number that it is not its turn any more. */
    public int $tries = 5;

    public int $timeout = 120;

    public string $queue = 'standard';

    public mixed $delay = null;

    public function __construct(private readonly int $wipe, private readonly int $tick) {}

    public function handle(Steps $steps): void
    {
        gc_collect_cycles(); // What the jobs before left lying. PHP itself waits with that until the worker is nearly full.
        $lock = Cache::lock('rusttools:work:'.$this->wipe, 130);
        if (! $lock->get()) {
            return;
        }
        try {
            $wipe = Wipe::query()->find($this->wipe);
            if ($wipe === null || $wipe->status !== 'running' || $wipe->tick !== $this->tick) {
                return;
            }
            // A worker that dies runs no catch: the try is counted before the work, so that this step is not tried for ever.
            $tried = "rusttools:tried:$wipe->id:$wipe->step";
            Cache::add($tried, 0, 86400);
            if (Cache::increment($tried) > 3) {
                $wipe->forceFill(['status' => 'failed', 'note' => 'stuck', 'finished_at' => now()])->save();

                return;
            }
            $wait = $steps->run($wipe);
            Cache::forget($tried);
            $wipe->tick++;
            $wipe->save();
        } finally {
            $lock->release();
        }
        if ($wipe->status === 'running') {
            self::next($wipe, $wait);
        }
    }

    public static function next(Wipe $wipe, int $seconds): void
    {
        $job = new self($wipe->id, $wipe->tick);
        $job->delay = $seconds > 0 ? $seconds : null;
        dispatch($job);
    }

    /** Every minute: a wipe whose step got lost, because the worker was restarted, goes on. */
    public static function wake(): void
    {
        foreach (Wipe::query()->where('status', 'running')->where('updated_at', '<', now()->subMinutes(3))->get() as $wipe) {
            $wipe->tick++;
            $wipe->updated_at = now();
            $wipe->save();
            self::next($wipe, 0);
        }
    }
}
