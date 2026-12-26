<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;

/** The plugins of one server: files in a folder, settings next to them, and what the console knows. */
final class Plugins
{
    /** The version from before an update and what was taken out wait here. */
    private const string OLD = ServerFiles::OURS.'/plugins';

    /** Reading a plugin means carrying its whole code over, so only some are read per question. The page asks again for the rest. */
    private const int READS = 8;

    private const int LARGEST = 3_000_000;

    private readonly ServerFiles $files;

    private readonly Console $console;

    public readonly Mods $mods;

    public function __construct(private readonly Server $server)
    {
        $this->files = new ServerFiles($server);
        $this->console = new Console($server);
        $this->mods = Mods::on($server, $this->files) ?? throw new Refused('no_mods');
    }

    /** @return array{folder: string, plugins: list<array<string, mixed>>, removed: list<string>, more: bool} */
    public function all(): array
    {
        $configs = $this->files->in($this->mods->config);
        $old = $this->files->in(self::OLD);
        $all = [];
        $read = 0;
        $more = false;
        foreach ($this->files->in($this->mods->plugins) as $file) {
            // Our helper has its own place on the page.
            if ($file['folder'] || ! str_ends_with($file['name'], '.cs') || $file['name'] === Helper::NAME.'.cs') {
                continue;
            }
            $name = substr($file['name'], 0, -3);
            $key = 'rusttools:plugin:'.hash('sha256', $this->server->uuid.$file['name'].$file['size'].$file['changed']);
            $facts = Cache::get($key);
            if ($facts === null && $read < self::READS) {
                $read++;
                $facts = $file['size'] > self::LARGEST ? [] : Answers::plugin((string) $this->files->text($this->mods->plugins.'/'.$file['name'], self::LARGEST));
                Cache::put($key, $facts, 30 * 86400);
            }
            $more = $more || $facts === null;
            $all[$name] = ['name' => $name, 'file' => $file['name'], 'size' => $file['size'], 'changed' => $file['changed'], 'read' => $facts !== null,
                'title' => $facts['title'] ?? null, 'author' => $facts['author'] ?? null, 'version' => $facts['version'] ?? null, 'about' => $facts['about'] ?? null, 'needs' => $facts['needs'] ?? [],
                'config' => isset($configs["$name.json"]), 'old' => isset($old["$name.cs"])];
        }
        ksort($all, SORT_FLAG_CASE | SORT_STRING);
        $removed = array_map(fn (string $name): string => substr($name, 0, -3), array_filter(array_map(strval(...), array_keys($old)), fn (string $name): bool => str_ends_with($name, '.cs') && ! isset($all[substr($name, 0, -3)])));

        return ['folder' => $this->mods->plugins, 'plugins' => array_values($all), 'removed' => array_values($removed), 'more' => $more];
    }

    /** What really runs. @return list<array{file: string|null, title: string|null, state: string, why: string|null}> */
    public function loaded(): array
    {
        return $this->mods->id === 'oxide'
            ? $this->console->ask('oxide.plugins', Answers::oxidePlugins(...))
            : $this->console->ask('c.plugins', Answers::carbonPlugins(...));
    }

    public function has(string $name): bool
    {
        return isset($this->files->in($this->mods->plugins)["$name.cs"]);
    }

    /** Puts code in the folder. The framework sees the file and loads it by itself. */
    public function put(string $name, string $code, bool $keep = true): void
    {
        if ($keep && $this->has($name)) {
            $this->aside($name, true);
        }
        $this->files->folder($this->mods->plugins);
        $this->files->write("{$this->mods->plugins}/$name.cs", $code);
    }

    /** Takes a plugin out; its file waits, so that it can come back. */
    public function takeOut(string $name): void
    {
        $this->needs($name);
        $this->aside($name, false);
    }

    /** The version that waits comes back; what is there now waits instead. */
    public function bringBack(string $name): void
    {
        $code = $this->files->text(self::OLD."/$name.cs", self::LARGEST) ?? throw new Refused('gone', 404);
        $now = $this->files->text("{$this->mods->plugins}/$name.cs", self::LARGEST);
        $this->files->write("{$this->mods->plugins}/$name.cs", $code);
        $now === null ? $this->files->remove(self::OLD."/$name.cs") : $this->files->write(self::OLD."/$name.cs", $now);
    }

    /** @param 'load'|'unload'|'reload' $do */
    public function tell(string $do, string $name): void
    {
        $this->needs($name);
        $this->console->say($this->mods->say."$do $name");
    }

    /** @return array{text: string, sum: string, covered: int} */
    public function config(string $name): array
    {
        $file = $this->configText($name);
        [$text, $covered] = Secrets::cover($file);

        return ['text' => $text, 'sum' => hash('sha256', $file), 'covered' => $covered];
    }

    /** What stands in the covered places. @return list<string> */
    public function secrets(string $name, string $sum): array
    {
        $file = $this->configText($name);
        throw_if(hash('sha256', $file) !== $sum, Refused::class, 'changed');

        return Secrets::all($file);
    }

    /**
     * Some plugins write their settings when they are unloaded, over what somebody just changed. So: unload, write, load
     * (docs.oxidemod.com says the same). Between unload and write the plugin needs a moment; Saving in the queue does the rest.
     *
     * @return bool whether the queue does the rest
     */
    public function configure(string $name, string $text, string $sum, bool $now): bool
    {
        throw_if(Saving::state($this->server, $name) === 'working', Refused::class, 'saving');
        $file = $this->configText($name);
        throw_if(hash('sha256', $file) !== $sum, Refused::class, 'changed');
        $text = Secrets::uncover($text, $file);
        // A plugin reads a group or a list of settings. A bare word or number is JSON too, but no settings.
        $read = json_decode($text, false, 200);
        throw_if(json_last_error() !== JSON_ERROR_NONE || ! (is_object($read) || is_array($read)), new Refused('json', 422));
        if (! $now || ! $this->has($name) || $this->console->state() !== 'running') {
            $this->files->write($this->configOf($name), $text);

            return false;
        }
        // It waits on the server, not in the queue: there can be passwords in it.
        $this->files->folder(dirname(self::waiting($name)));
        $this->files->write(self::waiting($name), $text);
        Saving::begin($this->server, $name);
        $this->console->say($this->mods->say."unload $name");

        return true;
    }

    /** The second half of configure. Can run again. */
    public function finish(string $name): void
    {
        $text = $this->files->text(self::waiting($name));
        if ($text !== null) {
            $this->files->write($this->configOf($name), $text);
            $this->files->remove(self::waiting($name));
        }
        $this->console->state() === 'running' && $this->console->say($this->mods->say."load $name");
    }

    private static function waiting(string $name): string
    {
        return ServerFiles::OURS."/saving/$name.json";
    }

    private function configText(string $name): string
    {
        return $this->files->text($this->configOf($name), 1_000_000) ?? throw new Refused('gone', 404);
    }

    private function configOf(string $name): string
    {
        return "{$this->mods->config}/$name.json";
    }

    private function needs(string $name): void
    {
        throw_unless($this->has($name), new Refused('gone', 404));
    }

    private function aside(string $name, bool $copy): void
    {
        $this->files->folder(self::OLD);
        if (isset($this->files->in(self::OLD)["$name.cs"])) {
            $this->files->remove(self::OLD."/$name.cs");
        }
        // For an update the old file stays in place until the new one is written over it: the plugin is never missing.
        $copy
            ? $this->files->write(self::OLD."/$name.cs", (string) $this->files->text("{$this->mods->plugins}/$name.cs", self::LARGEST))
            : $this->files->move([['from' => "{$this->mods->plugins}/$name.cs", 'to' => self::OLD."/$name.cs"]]);
    }
}
