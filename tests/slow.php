<?php

// A server that does not stop, with the real clock: 21 minutes. Once by the command of its egg, once by a signal, where Wings kills it after ten.
declare(strict_types=1);

use Pterodactyl\Facades\Daemon;
use ToolsforRust\Wipe;

require __DIR__.'/setup.php';

try {
    Daemon::server($server)->power('start');
    $is('runs', true, $until(fn (): bool => $state() === 'running', 60));
    sleep(4);
    foreach (['quit' => 'stop', '^C' => 'killed'] as $word => $note) {
        $egg->forceFill(['config_stop' => $word])->saveQuietly();
        Daemon::server($server->fresh())->sync();
        $files->putContent('/stubborn', '');
        $old = $names('server/rust');
        $log = fn (): int => substr_count((string) $files->getContent('/latest.log'), 'Server startup complete');
        $ask($admin, 'GET', '/wipes/look');
        $seen = collect($json('kinds'))->flatMap(fn ($kind) => array_column($kind['files'], 'name'))->all();
        $is("begins, $word", 202, $ask($admin, 'POST', '/wipes', ['seen' => $seen, 'kind' => 'map', 'kinds' => ['world', 'paths', 'signs'], 'others' => [], 'data' => [], 'map' => ['mode' => 'keep'], 'minutes' => [], 'text' => '', 'backup' => false, 'start' => true]));
        $id = (int) $json('running.id');
        $began = microtime(true);
        $moved = $wentOff = null;
        $until(function () use ($id, $names, $old, $state, $began, &$moved, &$wentOff): bool {
            $wentOff ??= $state() === 'offline' ? round(microtime(true) - $began) : null;
            array_diff($old, $names('server/rust')) === [] || $moved ??= round(microtime(true) - $began);

            return Wipe::query()->find($id)->status !== 'running';
        }, 800);
        $wipe = Wipe::query()->find($id);
        echo "$word: ended after ", round(microtime(true) - $began), ' seconds, seen off after ', json_encode($wentOff), "\n";
        $is("$word: given up", ['failed', $note], [$wipe->status, $wipe->note]);
        $is("$word: no file was moved at any time", null, $moved);
        $note === 'stop' && $is('it still runs, nobody killed it', [null, false, 1], [$wentOff, $state() === 'offline', $log()]);
        $files->deleteFiles('/', ['stubborn']);
        $note === 'stop' && Daemon::server($server)->power('kill');
        $note === 'stop' && $until(fn (): bool => $state() === 'offline', 30);
        $note === 'stop' && Daemon::server($server)->power('start');
        $is('runs again', true, $until(fn (): bool => $state() === 'running', 60));
        sleep(4);
    }
} catch (Throwable $problem) {
    // Without this the end below would call an exception a success.
    echo "WRONG ", $problem, "\n";
    $wrong++;
} finally {
    $done();
}
