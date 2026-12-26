<?php

// What the pages do when our plugin in the game is old, broken, gone, or has nothing to run on: an answer in words, never a broken page.
// Used like panel.php.
declare(strict_types=1);

use Pterodactyl\Facades\Daemon;
use ToolsforRust\Faults;
use ToolsforRust\Helper;

require __DIR__.'/setup.php';

try {
    Daemon::server($server)->power('start');
    $is('up', true, $until(fn (): bool => $state() === 'running'));
    sleep(4);
    $alma = '76561198000000001';
    $at = 'oxide/plugins/ZrzurDesk.cs';
    $files->putContent("/$at", Helper::code());
    sleep(3);
    $is('it answers', [200, 'helper'], [$ask($full, 'POST', '/known'), $json('by')]);
    // Every page and every act: which answers came, and none of them may be a fault of ours.
    $all = function (string $when) use ($ask, $full, $is, $last, $alma): array {
        $got = [];
        foreach ([['GET', '/state'], ['GET', '/known'], ['POST', '/known'], ['GET', "/known/$alma"], ['GET', "/known/$alma/now"], ['GET', '/items'], ['GET', '/map'], ['GET', '/plugins'], ['GET', '/updates'],
            ['POST', "/known/$alma", ['do' => 'heal']], ['POST', "/known/$alma", ['do' => 'message', 'text' => 'Hi']], ['POST', "/known/$alma", ['do' => 'give', 'item' => 'wood', 'amount' => 3]]] as $one) {
            $got[] = $ask($full, $one[0], $one[1], $one[2] ?? []);
        }
        $is("$when: no broken page", [], array_values(array_filter($got, fn (int $code): bool => $code >= 500)));

        return $got;
    };
    $said = fn (): string => (string) ($json('stop') ?? $json('errors.0.detail') ?? $json('message'));

    // An older one, as an earlier version of this extension put it in
    $files->putContent("/$at", str_replace('"'.Helper::newest().'")]', '"1.0.0")]', Helper::code()));
    sleep(3);
    $ask($full, 'GET', '/known');
    $is('an old one is called old', ['1.0.0', Helper::newest(), true], [$json('helper.version'), $json('helper.newest'), $json('helper.there')]);
    $is('and still works', array_fill(0, 12, 200), $all('old'));
    $is('renewed', [200, Helper::newest()], [$ask($full, 'POST', '/helper'), $json('helper.version')]);

    // One that does not compile: the plain game answers what it can, the rest says why not
    $files->putContent("/$at", "// BROKEN\n".Helper::code());
    sleep(3);
    $is('people come from the plain game', [200, 'game'], [$ask($full, 'POST', '/known'), $json('by')]);
    $all('broken');
    $is('heal says why', 409, $ask($full, 'POST', "/known/$alma", ['do' => 'heal']));
    $is('in our words', 'helper_silent', $said());

    // Carbon names one file for each fault in it
    Faults::plugins($server, [['file' => 'Two', 'state' => 'failed'], ['file' => 'Two', 'state' => 'failed'], ['file' => 'One', 'state' => 'loaded']]);
    $ask($full, 'GET', '/state');
    $is('one name once', [['names' => 'Two', 'count' => 1]], collect($json('faults'))->where('what', 'plugins')->pluck('about')->all());

    // An empty file, and one that is something else
    foreach (['empty' => '', 'something else' => "\0\1\2 no code"] as $what => $text) {
        $files->putContent("/$at", $text);
        sleep(2);
        $is("$what: old", [200, true, ''], [$ask($full, 'GET', '/known'), $json('helper.there'), $json('helper.version')]);
        $all($what);
    }

    // Deleted by hand
    $files->deleteFiles('/oxide/plugins', ['ZrzurDesk.cs']);
    sleep(3);
    $is('not there', [200, false, null], [$ask($full, 'GET', '/known'), $json('helper.there'), $json('helper.version')]);
    $all('deleted');
    $is('heal asks for it', [409, 'needs_helper'], [$ask($full, 'POST', "/known/$alma", ['do' => 'heal']), $said()]);
$is('so does a message', [409, 'needs_helper'], [$ask($full, 'POST', "/known/$alma", ['do' => 'message', 'text' => 'Hi']), $said()]);
    $is('giving goes the plain way', [200, 'game'], [$ask($full, 'POST', "/known/$alma", ['do' => 'give', 'item' => 'wood', 'amount' => 3]), $json('by')]);
    $is('taking away what is gone', true, $ask($full, 'DELETE', '/helper') < 500);

    // Nothing to run on: no Oxide and no Carbon, the file of the helper lies there still
    $files->putContent("/$at", Helper::code());
    $is('vanilla', 200, $ask($admin, 'PUT', '/framework', ['value' => 'vanilla']));
    $is('impossible', [200, false, false], [$ask($full, 'GET', '/known'), $json('helper.there'), $json('helper.possible')]);
    $all('vanilla');
    $ask($full, 'GET', '/state');
    $is('nothing about plugins of before', 0, collect($json('faults'))->where('what', 'plugins')->count());
    $is('the folders of before are no framework', [200, null], [$ask($full, 'GET', '/plugins'), $json('mods')]);
    $is('people come from the plain game at once', [200, 'game', true], (function () use ($ask, $full, $json) { $from = microtime(true); return [$ask($full, 'POST', '/known'), $json('by'), microtime(true) - $from < 4]; })());
    $is('nothing to put it in', [409, false], [$ask($full, 'POST', '/helper'), isset($files->getDirectory('/')['none'])]);
} catch (Throwable $problem) {
    echo 'WRONG ', $problem, "\n";
    $wrong++;
} finally {
    $done();
}
