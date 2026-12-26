<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Auth;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;

/**
 * Brings the plugins of one server up to date, because somebody planned it. Only those by the same author, under the same name, checked against the
 * sum of the site. A new version that does not load is taken back by itself, and that version is not tried again.
 */
final class PluginsTurn implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 115;

    /** How many in one go, so that neither the queue nor umod.org has to wait long. */
    private const int MOST = 6;

    /** Seconds until a plugin is compiled and runs, or does not. */
    private const int COMPILES = 20;

    /** So often a server that says nothing, or is not done compiling, is asked again. */
    private const int LOOKS = 4;

    /** @param array<string, array{string, string}>|null $check updated a moment ago, name => version of the site and in the file: do they run? */
    public function __construct(private readonly int $server, private readonly ?array $check = null, private readonly int $round = 0, private readonly int $looks = 0)
    {
        $this->onQueue('standard');
    }

    public function handle(Umod $umod): void
    {
        gc_collect_cycles();
        $server = Server::query()->find($this->server);
        $desk = $server === null ? null : Desk::of($server);
        $user = $desk?->user();
        if ($server === null || $user === null || $server->status !== null || $server->transfer !== null || Wipe::runningOn($server) !== null || Planned::working($server->id)) {
            return;
        }
        $rights = ['ext.rusttools.updates', 'ext.rusttools.plugins', 'file.read', 'file.create', 'file.update', 'control.console'];
        if (array_filter($rights, fn (string $right): bool => ! $user->can($right, $server)) !== [] || ! Allowed::open($server) || ! Limits::plugins($server) || ! Place::fits($server)
            || ! app(\Pterodactyl\Services\Extensions\ExtensionRepository::class)->enabled()->has('rusttools') || ! PluginsController::asksUmod()) {
            return;
        }
        Auth::setUser($user);
        try {
            $plugins = new Plugins($server);
            $this->check === null ? $this->update($server, $desk, $plugins, $umod) : $this->look($server, $desk, $plugins, $this->check);
        } finally {
            Auth::forgetGuards();
        }
    }

    private function update(Server $server, Desk $desk, Plugins $plugins, Umod $umod): void
    {
        $all = $plugins->all();
        $bad = $desk->seen['bad'] ?? [];
        $names = array_column($all['plugins'], 'name');
        if ($this->round === 0) {
            Umod::forget($names);
        }
        ['found' => $found, 'more' => $more] = $umod->many($names, 15, 40);
        $done = [];
        foreach ($all['plugins'] as $one) {
            $new = $found[$one['name']] ?? null;
            if ($new === null || count($done) >= self::MOST || ! self::newer($one, $new) || ($bad[$one['name']] ?? null) === $new['version']) {
                $more = $more || ($new !== null && count($done) >= self::MOST);

                continue;
            }
            rescue(function () use ($server, $plugins, $umod, $one, $new, &$done): void {
                $code = $umod->code($new);
                // The site and the file do not always agree, and the game goes by the file. One that calls itself as before would come again every day.
                $inside = (string) (Answers::plugin($code)['version'] ?? '');
                if (! Versions::older($one['version'], $inside)) {
                    return;
                }
                $plugins->put($new['name'], $code);
                $done[$new['name']] = [$new['version'], $inside];
                Activity::event('server:rusttools.plugin_updated')->subject($server)->property(['name' => $new['name'], 'version' => $new['version']])->log();
            }, report: false);
        }
        if ($done !== []) {
            self::dispatch($this->server, $done, $this->round)->delay(self::COMPILES);
        } elseif (($more || $all['more']) && $this->round < 40) {
            self::dispatch($this->server, null, $this->round + 1)->delay(30);
        }
    }

    /** @param array<string, array{string, string}> $check */
    private function look(Server $server, Desk $desk, Plugins $plugins, array $check): void
    {
        $loaded = rescue(fn (): array => $plugins->loaded(), report: false);
        $titles = array_column($plugins->all()['plugins'], 'title', 'name');
        $found = array_map(fn (string $name): ?bool => self::runs((array) $loaded, $name, $titles[$name] ?? null, $check[$name][1]), array_combine(array_keys($check), array_keys($check)));
        if (in_array(null, $found, true) && $this->looks < self::LOOKS && (new Console($server))->state() === 'running') {
            self::dispatch($this->server, $check, $this->round, $this->looks + 1)->delay(self::COMPILES);

            return;
        }
        $bad = $desk->seen['bad'] ?? [];
        $back = [];
        foreach (array_keys(array_filter($found, fn (?bool $runs): bool => $runs === false)) as $name) {
            $plugins->bringBack($name);
            $bad[$name] = $check[$name][0];
            $back[] = $name;
            Activity::event('server:rusttools.plugin_back')->subject($server)->property(['name' => $name])->log();
        }
        // Many go in several rounds, and all of them are one turn for whoever looks.
        $before = $this->round > 0 && time() - ($desk->seen['turn']['at'] ?? 0) < 1800 ? $desk->seen['turn'] : ['done' => [], 'back' => []];
        $desk->note(['bad' => $bad, 'turn' => ['at' => time(), 'done' => array_values(array_unique([...$before['done'], ...array_diff(array_keys($check), $back)])), 'back' => array_values(array_unique([...$before['back'], ...$back]))]]);
        self::dispatch($this->server, null, $this->round + 1)->delay(10);
    }

    /**
     * Whether this version runs. No: it did not load, or the framework went back to the one from before by itself, which only helps until the next
     * start. Null: nothing is said about it yet.
     *
     * @param list<array{file: string|null, title: string|null, state: string, why: string|null, version?: string}> $loaded
     */
    public static function runs(array $loaded, string $name, ?string $title, string $version): ?bool
    {
        $same = fn (string $a): array => array_slice([...array_map(intval(...), explode('.', $a)), 0, 0, 0], 0, 3);
        $runs = null;
        foreach ($loaded as $one) {
            // A list may name it twice: the older one runs, the newer one failed.
            if ($one['file'] === $name && $one['state'] === 'failed') {
                return false;
            }
            if ($one['file'] === $name || ($one['file'] === null && $title !== null && $one['title'] === $title)) {
                $runs = $one['state'] !== 'loaded' || $same($one['version'] ?? $version) === $same($version);
            }
        }

        return $runs;
    }

    /** @param array<string, mixed> $is @param array<string, mixed> $new */
    public static function newer(array $is, array $new): bool
    {
        [$a, $b] = [mb_strtolower((string) $is['author']), mb_strtolower((string) $new['author'])];

        return ($is['version'] ?? '') !== '' && $new['version'] !== '' && version_compare($is['version'], $new['version'], '<') && $a !== '' && $b !== '' && (str_contains($a, $b) || str_contains($b, $a));
    }
}
