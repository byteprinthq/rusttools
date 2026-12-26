<?php

// How a wipe, a way back, a restart and a planned wipe end. The row says done before the last lines have run, so a fault in those lines does not show in
// it: here the lines themselves are asked, and that a fault is written down. Used like panel.php.
declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Pterodactyl\Facades\Daemon;
use ToolsforRust\Clock;
use ToolsforRust\Plan;
use ToolsforRust\Steps;
use ToolsforRust\Versions;
use ToolsforRust\Wipe;

require __DIR__.'/setup.php';

try {
    $state() === 'running' || Daemon::server($server)->power('start');
    $is('runs', true, $until(fn (): bool => $state() === 'running', 90));
    $wants = ['kind' => 'map', 'kinds' => ['world', 'paths', 'signs'], 'others' => [], 'data' => [], 'minutes' => [], 'text' => '', 'backup' => false, 'start' => true];
    $latest = fn (): ?Wipe => Wipe::query()->where('server_id', $server->id)->latest('id')->first();
    $map = function () use ($ask, $json, $full): array {
        $ask($full, 'GET', '/state');

        return [(int) $json('map.seed'), (int) $json('map.size')];
    };
    // $begin starts it. The page looks before, as anybody would who has it open, and again as soon as it is over.
    $whole = function (string $what, callable $begin, ?int $seed) use ($is, $until, $latest, $map, $state, $server): int {
        $before = $map();
        $is("$what: the page remembers the map", true, Cache::has("rusttools:map:$server->id"));
        $old = $latest()?->id;
        $begin();
        $is("$what: comes", true, $until(fn (): bool => $latest()?->id !== $old, 60));
        $id = $latest()->id;
        $is("$what: ends", true, $until(fn (): bool => $latest()->status !== 'running', 200));
        // The row is written a moment before the job is over; the lock of the job is free when it is.
        $is("$what: its job is over", true, Cache::lock("rusttools:work:$id", 1)->block(20, fn (): bool => true));
        $row = $latest();
        $is("$what: well, and the server runs", ['done', null, 'running'], [$row->status, $row->note, $state()]);
        $is("$what: no step was tried again", 0, $row->data['again'] ?? 0);
        $is("$what: the page asks for the map anew", false, Cache::has("rusttools:map:$server->id"));
        $is("$what: seed and size at once", [$seed ?? $before[0], $before[1]], $map());

        return $id;
    };
    $first = $map()[0];
    $seen = function () use ($ask, $json, $full): array {
        $ask($full, 'GET', '/wipes/look');

        return [...collect($json('kinds'))->flatMap(fn ($kind) => array_column($kind['files'], 'name'))->all(), ...array_column($json('others'), 'name')];
    };
    $wipe = $whole('wipe', fn () => $is('wipe', 202, $ask($full, 'POST', '/wipes', ['seen' => $seen(), 'map' => ['mode' => 'this', 'seed' => 777]] + $wants)), 777);
    $whole('way back', function () use ($is, $ask, $json, $full, $wipe): void {
        $is('look back', 200, $ask($full, 'GET', "/wipes/$wipe/back"));
        $is('back', 202, $ask($full, 'POST', "/wipes/$wipe/back", ['seen' => $json('seen') ?? [], 'backup' => false, 'start' => true]));
    }, $first);
    $whole('restart', fn () => $is('restart', 202, $ask($full, 'POST', '/restart', ['minutes' => []])), null);
    $whole('planned', function () use ($is, $ask, $json, $full, $wants, $server): void {
        $is('plan', 200, $ask($full, 'POST', '/plans', ['seen' => [], 'on' => true, 'rule' => ['type' => 'forced', 'after' => 0], 'map' => ['mode' => 'list', 'seeds' => [['seed' => 888]], 'order' => 'turn']] + $wants));
        Plan::query()->where('server_id', $server->id)->update(['next_at' => now()->subSecond()]);
        Clock::tick();
    }, 888);
    $is('and the plan has its next date', true, Plan::query()->where('server_id', $server->id)->first()?->next_at?->isFuture());

    // A fault of our own is tried again like any other, but never without a word.
    $heard = Exceptions::fake();
    $row = $latest();
    $row->forceFill(['status' => 'running', 'step' => 'nowhere', 'data' => []]);
    app(Steps::class)->run($row);
    $is('a fault on the way: again, and told', [1, 'running', 1], [count($heard->reported()), $row->status, $row->data['again'] ?? 0]);
    app(Steps::class)->run($row);
    $is('told once, not each time', [1, 2], [count($heard->reported()), $row->data['again'] ?? 0]);

    // The same after the row says done: nothing is left to try again.
    $heard = Exceptions::fake();
    $row->forceFill(['status' => 'running', 'step' => 'watch', 'finished_at' => null, 'data' => ['starting' => time()]]);
    $real = Cache::getFacadeRoot();
    Cache::swap(new class($real)
    {
        public function __construct(private readonly object $real) {}

        public function forget(string $key): never
        {
            throw new Error("nobody forgets $key");
        }

        public function __call(string $name, array $with): mixed
        {
            return $this->real->$name(...$with);
        }
    });
    app(Steps::class)->run($row);
    Cache::swap($real);
    $is('a fault after the end: done, told, not tried again', [1, 'done', 0], [count($heard->reported()), $row->status, $row->data['again'] ?? 0]);

    // A service outside that is down is no failure of ours; an answer nobody can read is.
    foreach ([[0, fn () => throw new ConnectionException('timed out')], [0, fn () => Http::response('', 503)], [0, fn () => Http::response('', 429)], [1, fn () => Http::response('', 404)]] as $n => [$told, $answer]) {
        $heard = Exceptions::fake();
        app()->forgetInstance(Illuminate\Http\Client\Factory::class);
        Http::clearResolvedInstances();
        Http::fake($answer);
        $is("outside $n: no answer", null, Versions::newest('game', true));
        $is("outside $n: told", $told, count($heard->reported()));
    }
    Cache::forget('rusttools:newest:game');
    // The node is asked in the same way when the server is taken away at the end.
    app()->forgetInstance(Illuminate\Http\Client\Factory::class);
    Http::clearResolvedInstances();
} catch (Throwable $problem) {
    // Without this the end below would call an exception a success.
    echo 'WRONG ', $problem, "\n";
    $wrong++;
} finally {
    $done();
}
