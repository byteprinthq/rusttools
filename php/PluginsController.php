<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Contracts\Servers\UpdatesServerVariable;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\Server;

final class PluginsController
{
    use Guards;

    /** Which framework, and what lies in its folder. */
    public function index(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view', 'file.read');
        $variable = Place::framework($server);
        $frame = [
            'umod' => $this->umod(),
            'framework' => $variable === null ? null : ['value' => $variable->server_value, 'fixed' => ! Settings::free($variable, $request->user()) || ! $request->user()->can('startup.update', $server)],
        ];
        if (Mods::on($server) === null) {
            return new JsonResponse($frame + ['mods' => null, 'plugins' => [], 'removed' => [], 'more' => false]);
        }
        $plugins = new Plugins($server);

        return new JsonResponse($frame + ['mods' => $plugins->mods->id] + $plugins->all());
    }

    public function loaded(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view', 'control.console');

        return new JsonResponse(['plugins' => (new Plugins($server))->loaded()]);
    }

    public function search(Request $request, Server $server, Umod $umod): JsonResponse
    {
        $this->may($request, $server, 'plugins');
        throw_unless($this->umod(), Refused::class, 'umod_off');
        $sent = $request->validate(['words' => ['nullable', 'string', 'max:80'], 'page' => ['nullable', 'integer', 'between:1,500']]);
        $found = $umod->search(trim($sent['words'] ?? ''), (int) ($sent['page'] ?? 1));
        $found['plugins'] = array_map(fn (array $one): array => array_diff_key($one, ['sum' => 0]), $found['plugins']);

        return new JsonResponse($found);
    }

    /** What umod.org says about one plugin that is here: the page compares the versions. */
    public function newest(Request $request, Server $server, Umod $umod, string $plugin): JsonResponse
    {
        $this->may($request, $server, 'view');
        throw_unless($this->umod(), Refused::class, 'umod_off');
        $found = $umod->find($plugin);

        return new JsonResponse(['found' => $found !== null, 'version' => $found['version'] ?? null, 'at' => $found['at'] ?? null, 'page' => $found['page'] ?? null, 'author' => $found['author'] ?? null]);
    }

    /** Installs or updates: both put the newest file in the folder. */
    public function install(Request $request, Server $server, Umod $umod, string $plugin): JsonResponse
    {
        $this->may($request, $server, 'plugins', 'file.read', 'file.create', 'file.update');
        throw_unless($this->umod(), Refused::class, 'umod_off');
        $found = $umod->find($plugin) ?? throw new Refused('gone', 404);
        $plugins = new Plugins($server);
        $code = $umod->code($found);
        $was = $plugins->has($found['name']);
        $plugins->put($found['name'], $code);
        $this->log($server, $was ? 'plugin_updated' : 'plugin_installed', ['name' => $found['name'], 'version' => $found['version']]);
        $needs = array_values(array_filter(Answers::plugin($code)['needs'], fn (string $name): bool => preg_match('/^\w{1,80}$/D', $name) === 1 && ! $plugins->has($name)));

        return new JsonResponse(['name' => $found['name'], 'version' => $found['version'], 'needs' => $needs, 'file' => "$found[name].cs", 'size' => strlen($code), 'folder' => $plugins->mods->plugins]);
    }

    public function remove(Request $request, Server $server, string $plugin): JsonResponse
    {
        $this->may($request, $server, 'plugins', 'file.read', 'file.update', 'file.delete');
        (new Plugins($server))->takeOut($plugin);
        $this->log($server, 'plugin_removed', ['name' => $plugin]);

        return new JsonResponse(['name' => $plugin]);
    }

    public function bringBack(Request $request, Server $server, string $plugin): JsonResponse
    {
        $this->may($request, $server, 'plugins', 'file.read', 'file.create', 'file.update');
        (new Plugins($server))->bringBack($plugin);
        $this->log($server, 'plugin_back', ['name' => $plugin]);

        return new JsonResponse(['name' => $plugin]);
    }

    public function tell(Request $request, Server $server, string $plugin): JsonResponse
    {
        $this->may($request, $server, 'plugins', 'control.console');
        $do = $request->validate(['do' => ['required', 'in:load,unload,reload']])['do'];
        (new Plugins($server))->tell($do, $plugin);
        $this->log($server, "plugin_$do", ['name' => $plugin]);

        return new JsonResponse(['name' => $plugin]);
    }

    public function config(Request $request, Server $server, string $plugin): JsonResponse
    {
        $this->may($request, $server, 'plugins', 'file.read', 'file.read-content');

        return new JsonResponse((new Plugins($server))->config($plugin));
    }

    /** The covered words, only when somebody asks. The activity log keeps who did. */
    public function show(Request $request, Server $server, string $plugin): JsonResponse
    {
        $this->may($request, $server, 'plugins', 'file.read', 'file.read-content');
        $sent = $request->validate(['sum' => ['required', 'string', 'size:64']]);
        $words = (new Plugins($server))->secrets($plugin, $sent['sum']);
        $this->log($server, 'plugin_secrets', ['name' => $plugin]);

        return new JsonResponse(['words' => $words]);
    }

    public function saving(Request $request, Server $server, string $plugin): JsonResponse
    {
        $this->may($request, $server, 'plugins');

        return new JsonResponse(['state' => Saving::state($server, $plugin)]);
    }

    public function configure(Request $request, Server $server, string $plugin): JsonResponse
    {
        $this->may($request, $server, 'plugins', 'file.read', 'file.read-content', 'file.update');
        $sent = $request->validate(['text' => ['required', 'string', 'max:1000000'], 'sum' => ['required', 'string', 'size:64'], 'now' => ['required', 'boolean']]);
        $plugins = new Plugins($server);
        $loaded = $plugins->configure($plugin, $sent['text'], $sent['sum'], $sent['now'] && $request->user()->can('control.console', $server));
        $this->log($server, 'plugin_config', ['name' => $plugin]);

        return new JsonResponse(['loading' => $loaded]);
    }

    /** Which framework the egg puts on the server at the next start. */
    public function framework(Request $request, Server $server, UpdatesServerVariable $variables): JsonResponse
    {
        $this->may($request, $server, 'plugins', 'startup.update');
        $value = $request->validate(['value' => ['required', 'in:vanilla,oxide,carbon']])['value'];
        $variable = Place::framework($server) ?? throw new Refused('gone', 404);
        throw_unless(Settings::free($variable, $request->user()), new Refused('fixed', 403, ['name' => $variable->name]));
        $variables->update($server, $variable->id, $value);

        return new JsonResponse(['value' => $value]);
    }

    private function umod(): bool
    {
        return (bool) (Extensions::settings('rusttools')->get('umod') ?? true);
    }
}
