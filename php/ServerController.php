<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\Server;

/** The settings of the game, the people and the quick buttons. */
final class ServerController
{
    use Guards;

    /** Commands of the plain game, each seen working on a real server. */
    private const array EVENTS = ['heli' => 'event_helicopter', 'airdrop' => 'event_airdrop', 'cargo' => 'event_cargoship'];

    /** Units the wiki of Facepunch names for banid: M months, d days, m minutes. */
    private const array TIMES = ['60m', '1d', '3d', '7d', '1M'];

    public function settings(Request $request, Server $server, Settings $settings): JsonResponse
    {
        $this->may($request, $server, 'settings', 'file.read', 'file.read-content');

        return new JsonResponse($settings->read($server, $request->user()) + ['path' => Settings::file($server), 'tags' => Settings::TAGS, 'state' => (new Console($server))->state()]);
    }

    public function change(Request $request, Server $server, Settings $settings): JsonResponse
    {
        $this->may($request, $server, 'settings', 'file.read', 'file.read-content', 'file.create', 'file.update');
        $sent = (array) $request->validate(['values' => ['required', 'array', 'min:1', 'max:100']])['values'];
        $rules = [];
        foreach (array_keys($sent) as $key) {
            $rules[] = Settings::rules((string) $key) ?? throw new Refused('unknown', 422, ['name' => (string) $key]);
        }
        // Names with dots mean something else to the validator, so it gets them numbered.
        $checked = validator(array_values($sent), $rules);
        if ($checked->fails()) {
            throw new Refused('value', 422, ['name' => (string) array_keys($sent)[(int) $checked->errors()->keys()[0]]]);
        }
        $values = array_map(fn (mixed $value): ?string => $value === null ? null : (string) $value, $sent);
        foreach (array_keys($values) as $key) {
            throw_if(Place::variable($server, $key) !== null && ! $request->user()->can('startup.update', $server), new Refused('right', 403, ['right' => 'startup.update']));
        }
        $settings->write($server, $values, $request->user());
        $this->log($server, 'settings', ['name' => implode(', ', array_keys($values))]);

        return $this->settings($request, Server::query()->findOrFail($server->id), $settings);
    }

    /** The running server reads its file again. Not everything takes effect before the next start. */
    public function reload(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'settings', 'control.console');
        (new Console($server))->say('server.readcfg');
        $this->log($server, 'reload');

        return new JsonResponse(['ok' => true]);
    }

    public function people(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'people', 'file.read', 'file.read-content');
        $files = new ServerFiles($server);
        $folder = Place::identity($server).'/cfg';
        $all = Cfg::people($files->text("$folder/users.cfg")."\n".$files->text("$folder/bans.cfg", 5_000_000));
        $of = fn (string $kind): array => array_values(array_map(fn (array $one): array => array_diff_key($one, ['kind' => 0]), array_filter($all, fn (array $one): bool => $one['kind'] === $kind)));

        return new JsonResponse(['owners' => $of('ownerid'), 'moderators' => $of('moderatorid'), 'bans' => array_reverse($of('banid')), 'state' => (new Console($server))->state()]);
    }

    public function online(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'people', 'control.console');
        $console = new Console($server);
        throw_if($console->state() !== 'running', Refused::class, 'offline');

        return new JsonResponse(['players' => $console->players(), 'at' => now()->toAtomString()]);
    }

    public function person(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'people');
        $sent = $request->validate([
            'do' => ['required', 'in:kick,ban,unban,owner,moderator,nothing'],
            'id' => ['required', 'string', 'regex:/^7656119\d{10}$/D'],
            'name' => ['nullable', 'string', 'max:64'], 'reason' => ['nullable', 'string', 'max:200'],
            'time' => ['nullable', 'in:'.implode(',', self::TIMES)],
        ]);
        ['do' => $do, 'id' => $id] = $sent;
        $name = Cfg::clean($sent['name'] ?? '', 64) ?: $id;
        $why = Cfg::clean($sent['reason'] ?? '');
        $console = new Console($server);

        if ($console->state() === 'running') {
            $this->may($request, $server, 'people', 'control.console');
            $console->say(...match ($do) {
                'kick' => ["kick $id \"$why\""],
                'ban' => [rtrim("banid $id \"$name\" \"$why\" ".($sent['time'] ?? '')), 'server.writecfg'],
                'unban' => ["unban $id", 'server.writecfg'],
                'owner' => ["removemoderator $id", "ownerid $id \"$name\" \"$why\"", 'server.writecfg'],
                'moderator' => ["removeowner $id", "moderatorid $id \"$name\" \"$why\"", 'server.writecfg'],
                'nothing' => ["removeowner $id", "removemoderator $id", 'server.writecfg'],
            });
        } else {
            // How the game writes a ban into its file is documented nowhere, so bans need the running server.
            throw_if(in_array($do, ['kick', 'ban'], true) || $console->state() !== 'offline', Refused::class, 'offline');
            $this->may($request, $server, 'people', 'file.read-content', 'file.create', 'file.update');
            $files = new ServerFiles($server);
            $folder = Place::identity($server).'/cfg';
            $file = $do === 'unban' ? "$folder/bans.cfg" : "$folder/users.cfg";
            $before = (string) $files->text($file, 5_000_000);
            $text = Cfg::without($before, $id, $do === 'unban' ? ['banid'] : ['ownerid', 'moderatorid']);
            if (in_array($do, ['owner', 'moderator'], true)) {
                $text .= "{$do}id $id \"$name\" \"$why\"\n";
            }
            if ($text !== $before) {
                $files->folder($folder);
                $files->write($file, $text);
            }
        }
        $this->log($server, "person_$do", ['name' => $name === $id ? $id : "$name ($id)", 'who' => $id, 'about' => trim($why.' '.($do === 'ban' ? $sent['time'] ?? '' : ''))]);

        return new JsonResponse(['ok' => true]);
    }

    /** Something big happens to everybody who plays, so it has a right of its own and the page asks before. */
    public function event(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'events', 'control.console');
        $do = $request->validate(['do' => ['required', 'in:'.implode(',', array_keys(self::EVENTS))]])['do'];
        $console = new Console($server);
        throw_if($console->state() !== 'running', Refused::class, 'offline');
        // heli.call and supply.call do nothing without somebody in the game. This one names what it started, and says nothing when it did not.
        $event = self::EVENTS[$do];
        try {
            $console->ask("eventschedule.triggerevent $event", fn (array $lines): ?bool => array_filter($lines, fn (string $line): bool => str_contains($line, "Triggered $event")) !== [] ? true : null, 6);
        } catch (Refused $problem) {
            throw $problem->getMessage() === 'silent' ? new Refused('event_none') : $problem;
        }
        $this->log($server, "event_$do");

        return new JsonResponse(['ok' => true]);
    }

    public function quick(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'quick', 'control.console');
        $sent = $request->validate(['do' => ['required', 'in:save,say,day,night'], 'text' => ['required_if:do,say', 'nullable', 'string', 'max:200']]);
        $text = Cfg::clean($sent['text'] ?? '');
        throw_if($sent['do'] === 'say' && $text === '', new Refused('empty', 422));
        (new Console($server))->say(match ($sent['do']) {
            'save' => 'server.save',
            'say' => "say $text",
            'day' => 'env.time 12',
            'night' => 'env.time 23',
        });
        $this->log($server, "quick_$sent[do]", ['name' => $text]);

        return new JsonResponse(['ok' => true]);
    }
}
