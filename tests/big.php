<?php
// 20,000 files in the folder a wipe looks through, with the 128 MB the panel and its worker have. Used like panel.php: bash tests/run.sh <panel> (part "big").
declare(strict_types=1);

use ToolsforRust\Wipe;

require __DIR__.'/setup.php';
ini_set('memory_limit', '128M');

/** The queue's worker: one that died of its memory is another process afterwards. */
$worker = function (): string {
    foreach (glob('/proc/[0-9]*/cmdline') as $file) {
        if (str_contains(str_replace("\0", ' ', (string) @file_get_contents($file)), 'artisan queue:work')) {
            return basename(dirname($file));
        }
    }

    return '';
};
$workerWas = $worker();
$path = tempnam('/tmp', 'big');
$zip = new ZipArchive;
$zip->open($path, ZipArchive::OVERWRITE);
for ($i = 0; $i < 20000; $i++) {
    $zip->addFromString("server/rust/f$i.dat", '');
}
$zip->addFromString('server/rust/proceduralmap.3000.4242.1.map', 'x');
$zip->addFromString('server/rust/proceduralmap.3000.4242.1.sav', 'x');
$zip->close();
$files->putContent('/fill.zip', (string) file_get_contents($path));
unlink($path);
try {
    $files->decompressFile('/', 'fill.zip');
} catch (Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException) {
}
sleep(3);
$files->deleteFiles('/', ['fill.zip']);

$at = microtime(true);
$is('what would go is listed', 200, $ask($admin, 'GET', '/wipes/look'));
printf("looked: %.1f s, peak %d MB\n", microtime(true) - $at, memory_get_peak_usage(true) / 1048576);
$seen = collect($json('kinds'))->flatMap(fn ($kind) => array_column($kind['files'], 'name'))->all();
$is('the map is among them', true, in_array('proceduralmap.3000.4242.1.map', $seen, true));
$is('a wipe is taken', 202, $ask($admin, 'POST', '/wipes', ['minutes' => [], 'backup' => false, 'others' => [], 'seen' => $seen, 'kind' => 'map', 'kinds' => ['world', 'paths', 'signs'], 'data' => [], 'map' => ['mode' => 'new'], 'text' => 'Wipe: {minutes}', 'start' => false]));
$until(fn (): bool => ! Wipe::query()->where('server_id', $server->id)->where('status', 'running')->exists(), 300);
$wipe = Wipe::query()->where('server_id', $server->id)->latest('id')->first();
$is('done by the queue', ['done', null], [$wipe?->status, $wipe?->status === 'done' ? null : $wipe?->note]);
// The whole server in one archive, with 20,000 names at the top of it.
$path = tempnam('/tmp', 'big');
$zip = new ZipArchive;
$zip->open($path, ZipArchive::OVERWRITE);
for ($i = 0; $i < 20000; $i++) {
    $zip->addFromString("top$i.dat", '');
}
$zip->close();
$files->putContent('/fill.zip', (string) file_get_contents($path));
unlink($path);
try {
    $files->decompressFile('/', 'fill.zip');
} catch (Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException) {
}
sleep(3);
$files->deleteFiles('/', ['fill.zip']);
memory_reset_peak_usage();
$at = microtime(true);
$made = app(Pterodactyl\Contracts\Files\CompressesFiles::class)->compress($server, '/', ['.']);
printf("the whole server compressed: %.1f s, peak %d MB\n", microtime(true) - $at, memory_get_peak_usage(true) / 1048576);
$is('an archive of everything', true, str_ends_with((string) ($made['name'] ?? ''), '.tar.gz'));
$is('the worker of the queue is the same as before', $workerWas, $worker());
$done();
