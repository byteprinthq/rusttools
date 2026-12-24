<?php

// For start.sh: the server of setup.php with something in it, running, and left there.
declare(strict_types=1);

use Pterodactyl\Facades\Daemon;
use ToolsforRust\Wipe;

require __DIR__.'/setup.php';

$files->putContent('/server/rust/Log.1.txt', 'x');
$files->putContent('/oxide/data/Kits.json', '{}');
Daemon::server($server)->power('start');
$until(fn (): bool => $state() === 'running');
foreach ([['Give', 'Give', 'Hands things to people by command'], ['Welcome', 'Welcome', 'Greets whoever joins'], ['Old', 'Old one', 'Needs a plugin that is not here']] as [$name, $title, $about]) {
    $files->putContent("/oxide/plugins/$name.cs", ($name === 'Old' ? "// Requires: ImageLibrary\n" : '')."[Info(\"$title\", \"Me\", \"1.0.0\")]\n[Description(\"$about\")]\nclass $name {}");
}
$giveRights('/oxide/plugins');
$files->putContent('/oxide/config/Give.json', json_encode(['Chat prefix' => '[Give]', 'Discord webhook' => 'https://discord.com/api/webhooks/1/not-a-real-one', 'API key' => 'not-a-real-key', 'Items' => ['wood', 'stones'], 'Use limits' => true, 'Rate' => 2.5], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
$wants = ['seen' => ['Log.1.txt', 'Kits.json'], 'kind' => 'map', 'kinds' => ['world', 'paths', 'signs'], 'others' => [], 'data' => ['Kits.json'], 'map' => ['mode' => 'new'], 'minutes' => [60, 10, 1], 'text' => 'Wipe: {minutes}', 'backup' => false, 'start' => true];
$ask($admin, 'POST', '/plans', ['on' => true, 'rule' => ['type' => 'forced', 'after' => 0]] + $wants);
$ask($admin, 'POST', '/plans', ['on' => true, 'kind' => 'both', 'kinds' => ['world', 'paths', 'signs', 'blueprints'], 'rule' => ['type' => 'biweekly', 'zone' => 'Europe/Vienna', 'time' => '18:00', 'first' => date('Y-m-d', time() + 5 * 86400)]] + $wants);
$ask($admin, 'GET', '/wipes/look');
$seen = [...collect($json('kinds'))->flatMap(fn ($kind) => array_column($kind['files'], 'name'))->all(), 'Log.1.txt', 'Kits.json'];
$ask($admin, 'POST', '/wipes', ['minutes' => [], 'backup' => true, 'others' => ['Log.1.txt'], 'seen' => $seen] + $wants);
$until(fn (): bool => ! Wipe::query()->where('server_id', $server->id)->where('status', 'running')->exists(), 120);
echo "It runs: /server/$server->uuidShort/rusttools on the test panel. Take it away with the word clean.\n";
