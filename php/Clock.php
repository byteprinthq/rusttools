<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;

/** Every minute: starts the plans that are due, early enough for their first message. */
final class Clock
{
    /** The panel was away for longer than this: then the wipe is left out. Nobody expects it hours later. */
    private const int LATE = 3600;

    /** One question: is any wipe under way, or any plan due within the day its longest warning can reach? False while the tables are missing. */
    public static function waits(): bool
    {
        return self::any(fn () => self::wipes());
    }

    /** The one question of the scheduler. With nothing of Rust set up the clock does not even start. */
    public static function due(): bool
    {
        return self::any(fn () => self::wipes()->union(Updates::due()->select('server_id')));
    }

    /** Whether old figures, people or pictures may lie anywhere. */
    public static function old(): bool
    {
        return self::any(fn () => DB::table('rusttools_figures')->select('server_id')->union(DB::table('rusttools_people')->select('server_id'))) || (glob(Pictures::folder().'/*') ?: []) !== [];
    }

    /** Whether any old world is kept. */
    public static function kept(): bool
    {
        return self::any(fn () => Wipe::query()->where('kept', true));
    }

    private static function wipes(): Builder
    {
        return Wipe::query()->where('status', 'running')->select('server_id')
            ->union(Plan::query()->where('on', true)->where('next_at', '<=', now()->addMinutes(1441))->select('server_id'));
    }

    private static function any(callable $query): bool
    {
        try {
            return $query()->exists();
        } catch (QueryException) {
            return false;
        }
    }

    public static function tick(): void
    {
        Updates::tick();
        if (! self::waits()) {
            return;
        }
        Work::wake();
        foreach (Plan::query()->where('on', true)->where('next_at', '<=', now()->addMinutes(1441))->orderBy('next_at')->get() as $plan) {
            // Somebody may press the button at this very second. If the lock is not free soon, the next minute comes.
            rescue(fn () => Alone::on($plan->server_id, fn () => self::look($plan->id), 20));
        }
    }

    private static function look(int $id): void
    {
        // Read again behind the lock: it may have been changed, or have had its turn.
        $plan = Plan::query()->where('on', true)->find($id);
        $due = $plan?->next_at;
        $ahead = max([0, ...$plan->wants['minutes']]) * 60;
        if ($due === null || $due->getTimestamp() - $ahead > time() + 30) {
            return;
        }
        $server = $plan->server();
        if ($server === null) {
            return;
        }
        $user = $plan->user();
        $note = match (true) {
            Wants::missing($user, $server, $plan->wants) !== [] => 'rights',
            ! Place::fits($server) => 'egg',
            // Plans closed the page here: the plan stays, this turn is left out.
            ! Allowed::open($server) => 'closed',
            time() - $due->getTimestamp() > self::LATE => 'missed',
            $server->status !== null || $server->transfer !== null => 'busy',
            Wipe::runningOn($server) !== null => 'other',
            self::givesWay($plan) => 'same_day',
            Limits::full($server) => 'limit',
            default => null,
        };
        if ($note === null) {
            self::begin($server, $plan->kind, $plan->wants, $user->id, $user->username, $due->toDateTimeImmutable(), $plan);
            $plan->turn++;
        } else {
            Wipe::query()->create(['server_id' => $server->id, 'user_id' => $plan->user_id, 'user_name' => $plan->user_name, 'plan_id' => $plan->id, 'kind' => $plan->kind, 'status' => 'skipped',
                'step' => 'wait', 'steps' => ['wait'], 'wants' => $plan->wants, 'data' => [], 'note' => $note, 'due_at' => $due, 'finished_at' => now()]);
            if (in_array($note, ['rights', 'egg'], true)) {
                $plan->on = false;
                $plan->note = $note;
            }
        }
        $plan->forward(max($due, now()->toImmutable()));
        $plan->save();
    }

    private static function givesWay(Plan $plan): bool
    {
        $at = $plan->next_at->getTimestamp();
        $others = Plan::query()->where('server_id', $plan->server_id)->where('on', true)->whereKeyNot($plan->id)->whereNotNull('next_at')->get()
            ->map(fn (Plan $other): array => [$other->kind, $other->id, $other->next_at->getTimestamp()]);
        // One that has begun already looks at its next date by now.
        $begun = Wipe::query()->where('server_id', $plan->server_id)->whereNotNull('plan_id')->where('plan_id', '!=', $plan->id)->whereIn('status', ['running', 'done'])->where('due_at', '>', now()->subDay())->get()
            ->map(fn (Wipe $other): array => [$other->kind, $other->plan_id, $other->due_at->getTimestamp()]);

        return $others->concat($begun)->contains(fn (array $other): bool => Plan::givesWay($plan->kind, $plan->id, $at, ...$other));
    }

    /** @param array<string, mixed> $wants @param array<string, mixed> $data */
    public static function begin(Server $server, string $kind, array $wants, int $user, string $name, \DateTimeImmutable $due, ?Plan $plan = null, array $data = []): Wipe
    {
        $map = $kind === 'back' ? isset(Wipe::query()->find($data['of'])?->data['was']) : $wants['map']['mode'] !== 'keep' || isset($wants['map']['size']);
        $steps = array_keys(array_filter(['wait' => $wants['minutes'] !== [], 'stop' => true, 'backup' => $wants['backup'], 'move' => true, 'map' => $map, 'start' => $wants['start'], 'watch' => $wants['start']]));
        $wipe = Wipe::query()->create(['server_id' => $server->id, 'user_id' => $user, 'user_name' => $name, 'plan_id' => $plan?->id, 'kind' => $kind, 'status' => 'running',
            'step' => $steps[0], 'steps' => $steps, 'wants' => $wants, 'data' => $data + ['turn' => $plan->turn ?? 0], 'due_at' => $due]);
        Work::next($wipe, 0);

        return $wipe;
    }

    /** A restart goes the way of a wipe that moves nothing: the same messages, the same patience while it stops, and never both at once. @param list<int> $minutes @param array<string, mixed> $data */
    public static function restart(Server $server, int $user, string $name, array $minutes, string $text, array $data = [], ?\DateTimeImmutable $due = null): Wipe
    {
        rsort($minutes);
        $steps = [...($minutes === [] && ($due === null || $due->getTimestamp() <= time() + 5) ? [] : ['wait']), 'stop', 'start', 'watch'];
        $wipe = Wipe::query()->create(['server_id' => $server->id, 'user_id' => $user, 'user_name' => $name, 'plan_id' => null, 'kind' => 'restart', 'status' => 'running', 'step' => $steps[0], 'steps' => $steps,
            'wants' => ['restart' => true, 'minutes' => $minutes, 'text' => $text, 'start' => true, 'backup' => false, 'kinds' => [], 'others' => [], 'data' => [], 'map' => ['mode' => 'keep']],
            'data' => $data, 'due_at' => $due ?? now()->addMinutes(max([0, ...$minutes]))]);
        Work::next($wipe, 0);

        return $wipe;
    }
}
