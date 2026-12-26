<?php

declare(strict_types=1);

namespace ToolsforRust;

use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Server;

final class WipesController
{
    use Guards;

    /** Whether the page has a place on this server. Asked for the menu, so quick and without the node. */
    public function here(Request $request, Server $server): JsonResponse
    {
        abort_unless($request->user()->can('ext.rusttools.view', $server), 403);

        return new JsonResponse(['fits' => Place::fits($server), 'plugins' => Limits::plugins($server)]);
    }

    public function index(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');

        return new JsonResponse([
            'keeps' => Tidy::rule(),
            // What the plan of the server allows, and how much of the day is used.
            'limits' => ['wipes' => $most = Limits::wipes($server), 'wiped' => $most > 0 ? Limits::wiped($server) : 0, 'plans' => Limits::plans($server), 'free' => Limits::free($server)],
            'plans' => Plan::query()->where('server_id', $server->id)->orderBy('id')->get()->map(fn (Plan $plan): array => $plan->shown()),
            'running' => Wipe::runningOn($server)?->shown(),
            'history' => Wipe::query()->where('server_id', $server->id)->where('status', '!=', 'running')->where('kind', '!=', 'restart')->latest('id')->limit(30)->get()->map(fn (Wipe $wipe): array => $wipe->shown()),
        ]);
    }

    /** Every file that is really there, and what it is as far as we know. Nothing is chosen in secret. */
    public function look(Request $request, Server $server, Map $map): JsonResponse
    {
        $this->may($request, $server, 'wipe', 'file.read');
        $files = new ServerFiles($server);
        $identity = Place::identity($server);
        $rows = array_map(fn (array $kind): array => ['part' => $kind[0], 'for' => $kind[2], 'files' => []], World::KINDS);
        $others = $stays = [];
        $own = Selection::ownMap($server, $files);
        foreach ($files->in($identity) as $file) {
            $kind = $file['folder'] ? null : World::kind($file['name'], $own);
            $one = ['name' => $file['name'], 'size' => $file['size']];
            match (true) {
                $kind !== null => $rows[$kind]['files'][] = $one,
                $file['folder'] || World::stays($file['name']) => $stays[] = $file['name'],
                default => $others[] = $one,
            };
        }
        $mods = Mods::on($server, $files);
        $data = $mods === null ? [] : array_values(array_map(fn (array $file): array => ['name' => $file['name'], 'size' => $file['folder'] ? null : $file['size'], 'locked' => Mods::holdsRights($file['name'])], $files->in($mods->data)));
        $room = Room::of($server);

        return new JsonResponse([
            'folder' => $identity,
            'kinds' => array_values(array_map(fn (string $name, array $row): array => ['kind' => $name, 'disputed' => in_array($name, World::DISPUTED, true)] + $row, array_keys($rows), $rows)),
            'others' => $others, 'stays' => $stays,
            'data' => $mods === null ? null : ['folder' => $mods->data, 'files' => $data],
            'map' => $map->now($server, $request->user()),
            'state' => (new Console($server))->state(),
            'backup' => match (true) {
                ! $request->user()->can('backup.create', $server) => 'right',
                $room->off => 'off',
                $room->full => 'full',
                default => 'free',
            },
            // Which one could go instead. Names of backups are for those who may delete them.
            'backups' => $request->user()->can('backup.delete', $server) && $room->over === 0 ? array_map(fn (Backup $one): array => ['id' => $one->uuid, 'name' => $one->name, 'size' => $one->bytes, 'at' => $one->created_at->toAtomString()], $room->free) : [],
            'rights' => array_values(array_filter(['control.stop', 'control.start', 'control.console', 'file.create', 'file.update', 'file.delete', 'startup.update'], fn (string $right): bool => ! $request->user()->can($right, $server))),
        ]);
    }

    public function now(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'wipe', 'file.read');
        $sent = $request->validate(Wants::rules());
        $wants = Wants::tidy($sent);
        $this->allowed($request, $server, $wants);
        $new = array_filter(Selection::of($server, new ServerFiles($server), $wants)['moves'], fn (array $one): bool => $one['new']);
        throw_if($new !== [], Refused::class, 'files');
        throw_if($wants['backup'] && $wants['full'] === 'named' && collect(Room::of($server)->free)->doesntContain('uuid', $wants['free']), Refused::class, 'backup_gone');
        $console = new Console($server);
        throw_if($wants['start'] && $console->diskFull(), Refused::class, 'disk');
        if ($console->state() !== 'running') {
            $wants['minutes'] = [];
        }
        $user = $request->user();

        return $this->alone($server, function () use ($server, $sent, $wants, $user): Wipe {
            // Counted behind the lock, where the clock counts too: two at once cannot both be the last one of the day.
            throw_if(Limits::full($server), new Refused('limit_wipes', 409, ['num' => Limits::wipes($server)]));

            return Clock::begin($server, $sent['kind'], $wants, $user->id, $user->username, now()->addMinutes(max([0, ...$wants['minutes']]))->toDateTimeImmutable());
        });
    }

    public function back(Request $request, Server $server, int $wipe): JsonResponse
    {
        $sent = $request->validate(['backup' => ['required', 'boolean'], 'start' => ['required', 'boolean'], 'seen' => ['present', 'array', 'list', 'max:2000'], 'seen.*' => ['string', 'max:255']]);
        $old = $this->wipe($request, $server, $wipe);
        $wants = ['minutes' => [], 'text' => '', 'backup' => $sent['backup'], 'full' => 'stop', 'free' => null, 'start' => $sent['start'], 'seen' => $sent['seen'], 'patterns' => [], 'commands' => []] + (isset($old->data['was']) ? [] : ['map' => ['mode' => 'keep']]) + $old->wants;
        $this->allowed($request, $server, $wants);
        $user = $request->user();

        return $this->alone($server, function () use ($server, $old, $wants, $user): Wipe {
            // Asked behind the lock: a moment ago somebody may have deleted the old files.
            $this->kept($old);

            return Clock::begin($server, 'back', $wants, $user->id, $user->username, now()->toDateTimeImmutable(), null, ['of' => $old->id]);
        });
    }

    /** What would go aside when this old world comes back. */
    public function backLook(Request $request, Server $server, int $wipe): JsonResponse
    {
        $this->may($request, $server, 'wipe', 'file.read');
        $old = $this->wipe($request, $server, $wipe);
        $this->kept($old);
        $found = Selection::back($server, new ServerFiles($server), $old, []);
        $room = Room::of($server);

        return new JsonResponse(['files' => $this->names($found['moves']), 'left' => $found['left'], 'backup' => $room->off ? 'off' : ($room->full ? 'full' : 'free')]);
    }

    /** What a plan would move if it were due now. */
    public function planLook(Request $request, Server $server, int $plan): JsonResponse
    {
        $this->may($request, $server, 'view', 'file.read');
        $found = Selection::of($server, new ServerFiles($server), Plan::query()->where('server_id', $server->id)->findOrFail($plan)->wants);

        return new JsonResponse(['files' => $this->names($found['moves']), 'left' => $found['left']]);
    }

    /** Some files of a wipe that went wrong still lie in our folder: puts them back once more. */
    public function mend(Request $request, Server $server, int $wipe): JsonResponse
    {
        $one = $this->wipe($request, $server, $wipe);
        $this->allowed($request, $server, $one->wants);

        return $this->alone($server, function () use ($one): Wipe {
            $one->refresh();
            throw_unless($one->status === 'failed' && $one->note === 'stuck', Refused::class, 'gone');
            $one->forceFill(['status' => 'running', 'note' => null, 'finished_at' => null, 'tick' => $one->tick + 1, 'data' => ['mending' => time(), 'again' => 0] + $one->data])->save();
            Work::next($one, 0);

            return $one;
        });
    }

    /** @param list<array{from: string, place: string, size: int, new: bool}> $moves @return list<array{name: string, size: int, new: bool}> */
    private function names(array $moves): array
    {
        return array_map(fn (array $one): array => ['name' => str_starts_with($one['place'], 'data/') ? $one['from'] : basename($one['from']), 'size' => $one['size'], 'new' => $one['new']], $moves);
    }

    private function kept(Wipe $wipe): void
    {
        $wipe->refresh();
        throw_unless($wipe->kept && $wipe->status === 'done', Refused::class, 'gone');
    }

    public function cancel(Request $request, Server $server, int $wipe): JsonResponse
    {
        $one = $this->wipe($request, $server, $wipe);
        throw_unless($one->status === 'running' && $one->cancellable(), Refused::class, 'late');
        Wipe::query()->whereKey($one->id)->update(['cancel' => true]);
        $this->log($server, $one->kind === 'restart' ? 'cancel_restart' : 'cancel');

        return new JsonResponse(['running' => ['cancelling' => true] + $one->shown()]);
    }

    /** The old files are not wanted any more. */
    public function forget(Request $request, Server $server, int $wipe): Response
    {
        $one = $this->wipe($request, $server, $wipe);
        abort_unless($request->user()->can('file.delete', $server), 403);
        Alone::on($server->id, function () use ($server, $one): void {
            throw_if(Wipe::runningOn($server) !== null, Refused::class, 'other');
            $this->kept($one);
            (new ServerFiles($server))->remove($one->folder());
            $one->update(['kept' => false]);
        });
        $this->log($server, 'forget');

        return new Response(status: 204);
    }

    public function preview(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');
        $rule = $this->rule($request->validate($this->ruleRules())['rule']);

        return new JsonResponse(['dates' => array_map(fn (DateTimeInterface $date): string => $date->format(DATE_ATOM), Dates::several($rule, now()->toImmutable(), 12))]);
    }

    public function store(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'wipe');
        // Counted and saved behind one lock, so that two at once cannot pass it.
        return Alone::on($server->id, function () use ($request, $server): JsonResponse {
            $most = Limits::plans($server);
            if (Plan::query()->where('server_id', $server->id)->count() >= $most) {
                throw $most < Limits::PLANS ? new Refused('limit_plans', 409, ['num' => $most]) : new Refused('plans');
            }

            return $this->save($request, $server, new Plan(['server_id' => $server->id]));
        });
    }

    public function update(Request $request, Server $server, int $plan): JsonResponse
    {
        $this->may($request, $server, 'wipe');

        return $this->save($request, $server, Plan::query()->where('server_id', $server->id)->findOrFail($plan));
    }

    public function destroy(Request $request, Server $server, int $plan): Response
    {
        $this->may($request, $server, 'wipe');
        Plan::query()->where('server_id', $server->id)->findOrFail($plan)->delete();
        $this->log($server, 'plan_removed');

        return new Response(status: 204);
    }

    private function save(Request $request, Server $server, Plan $plan): JsonResponse
    {
        $sent = $request->validate(['on' => ['required', 'boolean']] + $this->ruleRules() + Wants::rules());
        $wants = Wants::tidy($sent);
        // A plan names no single backup: by the time it is due another one is there.
        throw_if($wants['full'] === 'named', new Refused('backup_gone', 422));
        $this->allowed($request, $server, $wants);
        $rule = $this->rule($sent['rule']);
        if (! $plan->exists || $rule != $plan->rule) {
            $plan->turn = 0;
        }
        // Whoever saves it last answers for it.
        $plan->fill(['on' => $sent['on'], 'kind' => $sent['kind'], 'rule' => $rule, 'wants' => $wants, 'note' => null, 'user_id' => $request->user()->id, 'user_name' => $request->user()->username]);
        $plan->forward();
        $plan->save();
        $this->log($server, 'plan');

        return new JsonResponse(['plan' => $plan->shown()]);
    }

    /** @return array<string, mixed> */
    private function ruleRules(): array
    {
        return [
            'rule' => ['required', 'array'],
            'rule.type' => ['required', 'in:weekly,biweekly,monthly,forced'],
            'rule.zone' => ['required_unless:rule.type,forced', 'nullable', 'timezone:all'],
            'rule.time' => ['required_unless:rule.type,forced', 'nullable', 'date_format:H:i'],
            'rule.weekday' => ['required_if:rule.type,weekly,monthly', 'nullable', 'integer', 'between:0,6'],
            'rule.nth' => ['required_if:rule.type,monthly', 'nullable', 'integer', 'in:1,2,3,4,-1'],
            'rule.first' => ['required_if:rule.type,biweekly', 'nullable', 'date_format:Y-m-d', 'after:2020-01-01', 'before:2100-01-01'],
            'rule.after' => ['nullable', 'integer', 'between:0,1440'],
        ];
    }

    /** @param array<string, mixed> $sent @return array<string, mixed> */
    private function rule(array $sent): array
    {
        return match ($sent['type']) {
            'forced' => ['type' => 'forced', 'after' => (int) ($sent['after'] ?? 0)],
            'biweekly' => ['type' => 'biweekly', 'zone' => $sent['zone'], 'time' => $sent['time'], 'first' => $sent['first']],
            'monthly' => ['type' => 'monthly', 'zone' => $sent['zone'], 'time' => $sent['time'], 'weekday' => (int) $sent['weekday'], 'nth' => (int) $sent['nth']],
            'weekly' => ['type' => 'weekly', 'zone' => $sent['zone'], 'time' => $sent['time'], 'weekday' => (int) $sent['weekday']],
        };
    }

    /** @param array<string, mixed> $wants */
    private function allowed(Request $request, Server $server, array $wants): void
    {
        foreach (Wants::missing($request->user(), $server, $wants) as $right) {
            throw new Refused('right', 403, ['right' => $right]);
        }
        throw_if($wants['backup'] && Room::of($server)->off, new Refused('backup_off', 422));
    }

    private function wipe(Request $request, Server $server, int $id): Wipe
    {
        $wipe = Wipe::query()->where('server_id', $server->id)->find($id);
        // Whoever may restart for an update may call that off, and nothing else here.
        $this->may($request, $server, $wipe?->kind === 'restart' ? 'updates' : 'wipe');

        return $wipe ?? abort(404);
    }

    /** @param callable(): Wipe $begin */
    private function alone(Server $server, callable $begin): JsonResponse
    {
        return Alone::on($server->id, function () use ($server, $begin): JsonResponse {
            throw_if(Wipe::runningOn($server) !== null, Refused::class, 'other');

            return new JsonResponse(['running' => $begin()->shown()], 202);
        });
    }
}
