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

    /** What Steam wrote down about the game it brought. */
    private const string MANIFEST = 'appmanifest_258550.acf';

    /** Which framework, and what lies in its folder. */
    public function index(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view', 'file.read');
        $variable = Place::framework($server);
        $frame = [
            'umod' => self::asksUmod(),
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

        $loaded = (new Plugins($server))->loaded();
        Faults::plugins($server, $loaded);
        // Our helper has its own place on the page.
        return new JsonResponse(['plugins' => array_values(array_filter($loaded, fn (array $one): bool => $one['file'] !== Helper::NAME && $one['title'] !== 'Zrzur Desk')), 'helper' => collect($loaded)->first(fn (array $one): bool => $one['file'] === Helper::NAME || $one['title'] === 'Zrzur Desk')]);
    }

    public function search(Request $request, Server $server, Umod $umod): JsonResponse
    {
        $this->may($request, $server, 'plugins');
        throw_unless(self::asksUmod(), Refused::class, 'umod_off');
        $sent = $request->validate(['words' => ['nullable', 'string', 'max:80'], 'page' => ['nullable', 'integer', 'between:1,500']]);
        $found = $umod->search(trim($sent['words'] ?? ''), (int) ($sent['page'] ?? 1));
        $pictures = Pictures::of(array_filter(array_column($found['plugins'], 'icon')));
        $found['plugins'] = array_map(fn (array $one): array => ['icon' => $pictures[$one['icon'] ?? ''] ?? null] + array_diff_key($one, ['sum' => 0]), $found['plugins']);

        return new JsonResponse(array_diff_key($found, ['asked' => 0]));
    }

    /** What umod.org says about all plugins that are here, with their pictures: one question of the page. "more": ask again for the rest. */
    public function about(Request $request, Server $server, Umod $umod): JsonResponse
    {
        $this->may($request, $server, 'view');
        throw_unless(self::asksUmod(), Refused::class, 'umod_off');
        $sent = $request->validate(['names' => ['required', 'array', 'list', 'max:300'], 'names.*' => ['string', 'regex:/^\w{1,80}$/D'], 'again' => ['nullable', 'boolean']]);
        $names = array_values(array_diff($sent['names'], [Helper::NAME]));
        if ($sent['again'] ?? false) {
            Umod::forget($names);
        }
        ['found' => $found, 'more' => $more] = $umod->many($names);
        $known = array_filter($found);
        $pictures = Pictures::of(array_filter(array_column($known, 'icon')));
        $more = $more || in_array('', $pictures, true);

        return new JsonResponse(['more' => $more, 'asked' => array_keys($found), 'plugins' => (object) array_map(fn (array $one): array => ['icon' => ($pictures[$one['icon'] ?? ''] ?? null) ?: null]
            + array_intersect_key($one, ['version' => 0, 'author' => 0, 'downloads' => 0, 'at' => 0, 'page' => 0, 'title' => 0]), $known)]);
    }

    /** Our own helper in the game: put in or renewed by a press, never by itself. */
    public function helper(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'plugins', 'file.read', 'file.create', 'file.update');
        (new Plugins($server))->put(Helper::NAME, Helper::code(), false);
        People::anew($server);
        $this->log($server, 'helper');

        return new JsonResponse(['helper' => Helper::shown($server)]);
    }

    /** The file goes for good, with what it counted. */
    public function helperAway(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'plugins', 'file.read', 'file.delete');
        $files = new ServerFiles($server);
        $mods = Mods::on($server, $files) ?? throw new Refused('no_mods');
        isset($files->in($mods->plugins)[Helper::NAME.'.cs']) && $files->remove("$mods->plugins/".Helper::NAME.'.cs');
        // It writes its book once more when it is unloaded.
        if (isset($files->in($mods->data)[Helper::NAME.'.json'])) {
            sleep(3);
            $files->remove("$mods->data/".Helper::NAME.'.json');
        }
        People::anew($server);
        $this->log($server, 'helper_away');

        return new JsonResponse(['helper' => Helper::shown($server)]);
    }

    /** What umod.org says about one plugin that is here: the page compares the versions. */
    public function newest(Request $request, Server $server, Umod $umod, string $plugin): JsonResponse
    {
        $this->may($request, $server, 'view');
        throw_unless(self::asksUmod(), Refused::class, 'umod_off');
        $found = $umod->find($plugin);

        return new JsonResponse(['found' => $found !== null, 'version' => $found['version'] ?? null, 'at' => $found['at'] ?? null, 'page' => $found['page'] ?? null, 'author' => $found['author'] ?? null]);
    }

    /** Installs or updates: both put the newest file in the folder. */
    public function install(Request $request, Server $server, Umod $umod, string $plugin): JsonResponse
    {
        $this->may($request, $server, 'plugins', 'file.read', 'file.create', 'file.update');
        throw_unless(self::asksUmod(), Refused::class, 'umod_off');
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
        // Oxide changes files of the game, and nothing at a start puts them back: Carbon does not come up on them, and without either Oxide stays.
        // Without its own list of what is there Steam looks at every file and brings back those that are not the game's.
        $checks = $value !== 'oxide' && $variable->server_value === 'oxide';
        if ($checks) {
            abort_unless($request->user()->can('file.delete', $server), 403);
            throw_if(Versions::atStart($server) === false, Refused::class, 'oxide_stays');
            $files = new ServerFiles($server);
            isset($files->in('steamapps')[self::MANIFEST]) && $files->remove('steamapps/'.self::MANIFEST);
        }
        $variables->update($server, $variable->id, $value);
        // What did not load there says nothing about here.
        Faults::plugins($server, []);

        return new JsonResponse(['value' => $value, 'checks' => $checks]);
    }

    public static function asksUmod(): bool
    {
        return (bool) (Extensions::settings('rusttools')->get('umod') ?? true);
    }
}
