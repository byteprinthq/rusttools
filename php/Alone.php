<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * One lock per server for everything that begins a wipe or touches old worlds: the button, the clock, the way back, "delete old files" and
 * the tidying at night. Whoever comes second sees what the first one did.
 */
final class Alone
{
    /**
     * @template T
     *
     * @param  callable(): T  $do
     * @return T
     */
    public static function on(int $server, callable $do, int $wait = 5): mixed
    {
        try {
            return Cache::lock("rusttools:begin:$server", 60)->block($wait, $do);
        } catch (LockTimeoutException) {
            throw new Refused('other');
        }
    }
}
