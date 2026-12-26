<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Contracts\Backups\DeletesBackups;
use Pterodactyl\Contracts\Backups\InitiatesBackups;
use Pterodactyl\Contracts\Servers\SendsServerPower;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Exceptions\Service\Backup\TooManyBackupsException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Server;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Throwable;

/**
 * The work of a wipe, step by step. Every step can run again without harm: it looks at what is there and does only what is missing.
 * Nothing is deleted. The old files move into a folder of ours on the same disk, which takes a moment, and can move back.
 */
final class Steps
{
    /** Only the world, the people and the plugins go into the backup. The game itself is many gigabytes and comes from Steam again. */
    public const array BACKUP = ['/*', '!/server', '!/oxide', '!/carbon'];

    private const int NEXT = 0;

    /** Seconds between two looks, and until something is given up. Saving a big world while stopping takes its time, making a map even more. */
    private const int WAIT = 3;

    private const int STOP = 600;

    /**
     * A node kills what the panel told it to stop when it is not off after ten minutes (wings, server/power.go: WaitForStop with terminate), in the
     * middle of saving too. So the server is told by its own command, which no clock follows. Where the egg stops it by a signal there is only the
     * way of the node; a server that went off that late was killed, and nothing is wiped then.
     */
    private const int KILL = 590;

    /** Called off while it stops: so long it is waited for, to start it again. */
    private const int CALLED_OFF = 120;

    private const int START = 3600;

    private const int COPY = 4 * 3600;

    /** Seconds a node may be away before a wipe is given up, and before putting everything back is given up. Nodes restart. */
    private const int AWAY = 1800;

    private const int MEND = 6 * 3600;

    /** From here on the world is new. What goes wrong now is said, but nothing is turned back by itself. */
    private const array AFTER = ['start', 'watch'];

    /** A message that is later than this is not said any more. */
    private const int LATE = 90;

    private Server $server;

    private ServerFiles $files;

    private Console $console;

    public function __construct(private readonly SendsServerPower $power, private readonly InitiatesBackups $backups, private readonly DeletesBackups $gone, private readonly Map $map) {}

    /** @return int seconds to wait before the next step */
    public function run(Wipe $wipe): int
    {
        $server = $wipe->server();
        if ($server === null) {
            return self::NEXT;
        }
        $this->server = $server;
        $this->files = new ServerFiles($server);
        $this->console = new Console($server);
        // What is written down on the way belongs to the person who asked for it.
        if (($user = $wipe->user()) !== null) {
            Auth::setUser($user);
        }
        if ($wipe->step === 'mend') {
            try {
                return $this->mend($wipe);
            } finally {
                Auth::forgetGuards();
            }
        }
        try {
            if ($wipe->cancel && $wipe->cancellable()) {
                // What is stopping cannot be held; it is started again as soon as it is off.
                $going = $wipe->step === 'stop' && isset($wipe->data['stopping']) && $this->console->state() !== 'offline';
                if (! $going || time() - $wipe->data['stopping'] > self::CALLED_OFF) {
                    return $this->undo($wipe, 'cancelled', $going ? 'going' : null);
                }

                return self::WAIT;
            }
            throw_if($server->isSuspended() || $server->transfer !== null || $server->status !== null, Refused::class, 'busy');
            // Between the click and the files there can be an hour of messages and a long backup.
            if (in_array($wipe->step, ['stop', 'backup', 'move'], true) && ! isset($wipe->data['moves'])) {
                throw_if(Wants::missing($user, $server, $wipe->wants) !== [], Refused::class, 'rights');
            }
            $step = $wipe->step;
            $wait = $this->{$step}($wipe);
            if (isset($wipe->data['away'])) {
                // The time without a node does not count against the server.
                $gone = time() - $wipe->data['away'];
                $later = array_map(fn (int $at): int => $at + $gone, array_intersect_key($wipe->data, ['stopping' => 0, 'since' => 0, 'starting' => 0, 'said_again' => 0]));
                $this->remember($wipe, ['away' => null] + ($wipe->step === $step ? $later : []));
            }

            return $wait;
        } catch (Refused $problem) {
            return $this->undo($wipe, 'failed', $problem->getMessage());
        } catch (Throwable $problem) {
            if (self::told($wipe, $problem)) {
                return self::NEXT;
            }
            if (self::isAway($problem) && time() - ($wipe->data['away'] ?? time()) < self::AWAY) {
                $this->remember($wipe, ['away' => $wipe->data['away'] ?? time()]);

                return 15;
            }
            $again = ($wipe->data['again'] ?? 0) + 1;
            if (! self::isAway($problem) && $again <= 6) {
                $this->remember($wipe, ['again' => $again]);

                return self::WAIT * $again;
            }
            report($problem);

            return in_array($wipe->step, self::AFTER, true) ? $this->finish($wipe, 'unseen') : $this->undo($wipe, 'failed', self::isAway($problem) ? 'node' : 'refused');
        } finally {
            Auth::forgetGuards();
        }
    }

    /** The same step has ended the worker again and again. It is not tried for ever: what was moved goes back, in a step with tries of its own. @return int seconds to wait */
    public function giveUp(Wipe $wipe): int
    {
        $server = $wipe->server();
        if ($server === null) {
            return self::NEXT;
        }
        $this->server = $server;
        if (in_array($wipe->step, self::AFTER, true)) {
            return $this->finish($wipe, 'unseen');
        }
        if ($wipe->step === 'mend') {
            return $this->stuck($wipe);
        }
        $this->remember($wipe, ['end' => ['status' => 'failed', 'note' => 'refused'], 'mending' => time(), 'again' => 0, 'away' => null]);
        $wipe->steps = array_values(array_unique([...$wipe->steps, 'mend']));
        $wipe->step = 'mend';

        return self::NEXT;
    }

    /** @return array{int, string}|null when the step of now is given up, and what comes then */
    public static function end(Wipe $wipe): ?array
    {
        $data = $wipe->data;

        return match (true) {
            $wipe->step === 'stop' && isset($data['stopping']) => match (true) {
                $wipe->cancel => [$data['stopping'] + self::CALLED_OFF, 'cancel'],
                isset($data['by_node']) => [$data['by_node'] + 600, 'killed'],
                default => [$data['stopping'] + self::STOP, 'stop'],
            },
            $wipe->step === 'watch' && isset($data['starting']) => [$data['starting'] + self::START, 'watch'],
            default => null,
        };
    }

    /** The node itself does not answer, or what stands in front of it says so. */
    private static function isAway(Throwable $problem): bool
    {
        if (! $problem instanceof DaemonConnectionException) {
            return false;
        }
        // The panel says 502 for every error of a node, also when the node did answer and only could not do it.
        $before = $problem->getPrevious();

        return ! $before instanceof RequestException || in_array($before->response->status(), [502, 503, 504], true);
    }

    /** Says in the game how long it still takes. */
    private function wait(Wipe $wipe): int
    {
        $due = $wipe->due_at->getTimestamp();
        $said = $wipe->data['said'] ?? [];
        $missing = array_values(array_filter($wipe->wants['minutes'], fn (int $minutes): bool => ! in_array($minutes, $said, true) && $due - $minutes * 60 <= time()));
        if ($missing !== []) {
            // After a pause of the panel several may be due at once: only the one that is true now.
            $now = min($missing);
            $this->remember($wipe, ['said' => [...$said, ...$missing]]);
            $wipe->save();
            if (time() - ($due - $now * 60) <= self::LATE) {
                rescue(function () use ($wipe, $now): void {
                    if ($this->console->state() === 'running') {
                        $this->console->say('say '.self::message($wipe->wants['text'], $now));
                    }
                }, report: false);
            }
        }
        if (time() >= $due) {
            return $this->forward($wipe);
        }
        $next = min([$due, ...array_filter(array_map(fn (int $minutes): int => $due - $minutes * 60, $wipe->wants['minutes']), fn (int $at): bool => $at > time())]);

        // Short, so that "stop" is heard soon.
        return max(1, min(10, $next - time()));
    }

    public static function message(string $text, int $minutes): string
    {
        return Cfg::clean(str_replace('{minutes}', (string) $minutes, $text));
    }

    private function stop(Wipe $wipe): int
    {
        // Asked before anything is stopped: it could not come up again, with the new world or with the old one.
        throw_if(! isset($wipe->data['saving']) && $wipe->wants['start'] && $this->console->diskFull(), Refused::class, 'disk');
        if ($this->console->state() === 'offline') {
            throw_if(isset($wipe->data['by_node']) && time() - $wipe->data['by_node'] >= self::KILL, Refused::class, 'killed');

            return $this->forward($wipe);
        }
        if (! isset($wipe->data['saving']) && $this->console->state() === 'running') {
            $this->remember($wipe, ['saving' => true]);
            $wipe->save();
            foreach ($wipe->wants['commands'] ?? [] as $command) {
                rescue(fn () => $this->console->say($command), report: false);
            }
            rescue(fn () => $this->console->say('server.save'), report: false);

            return self::WAIT * 2;
        }
        if (! isset($wipe->data['stopping'])) {
            $word = trim((string) $this->server->egg->inherit_config_stop);
            $own = $word !== '' && $word[0] !== '^';
            $own ? $this->console->say($word) : $this->power->send($this->server, 'stop');
            $this->remember($wipe, ['stopping' => time(), 'was_running' => true, 'said_again' => null, 'by_node' => $own ? null : time()]);
            $wipe->save();
        } elseif (! isset($wipe->data['by_node']) && time() - ($wipe->data['said_again'] ?? $wipe->data['stopping']) >= 60) {
            // Two lines that arrive together become one for the usual image, and then nobody understood the word: seen on a real server.
            $word = trim((string) $this->server->egg->inherit_config_stop);
            $this->remember($wipe, ['said_again' => time()]);
            $wipe->save();
            $word !== '' && $word[0] !== '^' && rescue(fn () => $this->console->say($word), report: false);
        }
        // A server that is killed while it saves may lose what the way back needs. So: say so, and leave it to the person.
        throw_if(time() - $wipe->data['stopping'] > self::STOP + (isset($wipe->data['by_node']) ? 120 : 0), Refused::class, 'stop');

        return self::WAIT;
    }

    /** One wipe makes at most one backup, whatever happens on the way, and deletes one only when a person said so. */
    private function backup(Wipe $wipe): int
    {
        if (! isset($wipe->data['backup'])) {
            if (isset($wipe->data['backup_name'])) {
                // It was asked for, and then this worker went away. The number of the wipe is in the name, so it is ours or it is not there.
                $backup = $this->server->backups()->where('name', $wipe->data['backup_name'])->first();
                throw_if($backup === null, Refused::class, 'backup');
                $this->remember($wipe, ['backup' => $backup->id]);

                return self::WAIT;
            }
            $room = Room::of($this->server);
            throw_if($room->off, Refused::class, 'backup_off');
            $goes = null;
            if ($room->full) {
                $what = $wipe->wants['full'] ?? 'stop';
                if ($what === 'without') {
                    $this->remember($wipe, ['no_backup' => true]);

                    return $this->forward($wipe);
                }
                $goes = match ($what) {
                    'oldest' => $room->free[0] ?? null,
                    'named' => collect($room->free)->firstWhere('uuid', $wipe->wants['free'] ?? ''),
                    default => null,
                };
                throw_if($goes === null || $room->over > 0, Refused::class, 'backup_full');
            }
            // A node that is away just now is waited for, as in every other step. Asked for a backup then, the panel would only write down a failed one.
            $this->console->state();
            $name = 'Before wipe '.$wipe->id.', '.now()->format('Y-m-d H:i').' UTC';
            $this->remember($wipe, ['backup_name' => $name, 'since' => time(), 'frees' => $goes === null ? null : ['uuid' => $goes->uuid, 'name' => $goes->name]]);
            $wipe->save();
            // The chosen one goes only after the new one is whole, so for that time there is one more than the limit.
            $server = clone $this->server;
            $server->backup_limit += $goes === null ? 0 : 1;
            try {
                $backup = $this->backups->setIgnoredFiles(self::BACKUP)->initiate($server, $name);
            } catch (TooManyBackupsException) {
                throw new Refused('backup_full');
            } catch (TooManyRequestsHttpException) {
                throw new Refused('backup_often');
            } catch (Throwable $problem) {
                report($problem);
                throw new Refused('backup');
            }
            $this->remember($wipe, ['backup' => $backup->id]);

            return self::WAIT;
        }
        $backup = Backup::query()->find($wipe->data['backup']);
        if ($backup?->is_successful && $backup->completed_at !== null) {
            $this->free($wipe);

            return $this->forward($wipe);
        }
        throw_if($backup === null || $backup->completed_at !== null || time() - $wipe->data['since'] > self::COPY, Refused::class, 'backup');

        return self::WAIT;
    }

    /** The backup somebody named makes room now. Not when it was locked in the meantime, or when there is room again without it. */
    private function free(Wipe $wipe): void
    {
        $old = isset($wipe->data['frees']) ? $this->server->backups()->where('uuid', $wipe->data['frees']['uuid'])->first() : null;
        if ($old !== null && ! $old->is_locked && Room::of($this->server)->over > 0) {
            rescue(function () use ($wipe, $old): void {
                $this->gone->delete($old);
                $this->remember($wipe, ['freed' => $old->name]);
            });
        }
    }

    private function move(Wipe $wipe): int
    {
        // Somebody may have started it again during a long backup.
        if ($this->console->state() !== 'offline') {
            throw_if(($wipe->data['restarted'] ?? 0) > 0, Refused::class, 'started');
            $this->remember($wipe, ['restarted' => 1, 'stopping' => null, 'said_again' => null, 'saving' => null, 'by_node' => null]);
            $wipe->step = 'stop';

            return self::NEXT;
        }
        if (! isset($wipe->data['moves'])) {
            $wipe->kind === 'back' ? $this->planBack($wipe) : $this->plan($wipe);
            if ($this->console->state() !== 'offline') {
                // Started while the files were listed: nothing has moved yet, so it begins again above.
                $this->remember($wipe, ['moves' => null, 'left' => null]);

                return self::NEXT;
            }
            $wipe->save();
        }
        foreach ([1, 2] as $part) {
            $moves = array_values(array_filter($wipe->data['moves'], fn (array $one): bool => $one['part'] === $part));
            $this->carry($moves);
        }
        $this->remember($wipe, ['moved' => true]);

        return $this->forward($wipe);
    }

    private function plan(Wipe $wipe): void
    {
        $found = Selection::of($this->server, $this->files, $wipe->wants);
        $moves = array_map(fn (array $one): array => ['part' => 1, 'from' => $one['from'], 'to' => $wipe->folder().'/'.$one['place'], 'size' => $one['size']] + ($one['new'] ? ['new' => true] : []), $found['moves']);
        $this->remember($wipe, ['moves' => $moves, 'left' => $found['left']]);
    }

    /** First what is there now goes aside, then the old files come back. */
    private function planBack(Wipe $wipe): void
    {
        $old = Wipe::query()->find($wipe->data['of']);
        throw_if($old === null || ! $old->kept, Refused::class, 'gone');
        $moves = [];
        $found = Selection::back($this->server, $this->files, $old, $wipe->wants['seen'] ?? []);
        foreach ($found['moves'] as $one) {
            $moves[] = ['part' => 1, 'from' => $one['from'], 'to' => $wipe->folder().'/'.$one['place'], 'size' => $one['size']] + ($one['new'] ? ['new' => true] : []);
        }
        foreach ($old->data['moves'] as $one) {
            if ($one['part'] === 1) {
                $moves[] = ['part' => 2, 'from' => $one['to'], 'to' => $one['from'], 'size' => $one['size'] ?? 0];
            }
        }
        $this->remember($wipe, ['moves' => $moves, 'left' => $found['left']]);
    }

    /** @param list<array{from: string, to: string}> $moves */
    private function carry(array $moves): void
    {
        $open = $this->open($moves);
        if ($open === []) {
            return;
        }
        foreach (array_unique(array_map(fn (array $one): string => dirname($one['to']), $open)) as $folder) {
            $this->files->folder($folder);
        }
        $this->files->move(array_map(fn (array $one): array => ['from' => $one['from'], 'to' => $one['to']], $open));
        throw_if($this->open($moves) !== [], \RuntimeException::class, 'Some files did not move.');
    }

    /** What still lies at its old place and is not yet at the new one. @param list<array{from: string, to: string}> $moves @return list<array{from: string, to: string}> */
    private function open(array $moves): array
    {
        $seen = [];
        $has = function (string $path) use (&$seen): bool {
            $seen[dirname($path)] ??= $this->files->in(dirname($path));

            return isset($seen[dirname($path)][basename($path)]);
        };

        return array_values(array_filter($moves, fn (array $one): bool => $has($one['from']) && ! $has($one['to'])));
    }

    private function map(Wipe $wipe): int
    {
        if (! isset($wipe->data['was'])) {
            // Started by hand just now: then it makes its world with the map from before, and whoever looks has to know.
            if ($this->console->state() !== 'offline') {
                $this->remember($wipe, ['early' => true]);
            }
            $now = $this->map->now($this->server);
            $this->remember($wipe, ['was' => $this->map->remember($this->server), 'from' => array_intersect_key($now, ['seed' => 0, 'size' => 0, 'url' => 0])]);
            if ($wipe->kind !== 'back') {
                $this->remember($wipe, ['new' => Map::choose($wipe->wants['map'], $wipe->data['turn'] ?? 0, $now['seed'])]);
            }
            $wipe->save();
        }
        $wipe->kind === 'back'
            ? $this->map->restore($this->server, Wipe::query()->findOrFail($wipe->data['of'])->data['was'] ?? $wipe->data['was'])
            : $this->map->write($this->server, $wipe->data['new'], $wipe->user());
        $this->server = Server::query()->findOrFail($this->server->id);
        $this->remember($wipe, ['to' => array_intersect_key($this->map->now($this->server), ['seed' => 0, 'size' => 0, 'url' => 0])]);

        return $this->forward($wipe);
    }

    private function start(Wipe $wipe): int
    {
        if ($this->console->state() === 'offline') {
            $this->power->send($this->server, 'start');
        }
        $this->remember($wipe, ['starting' => time()]);

        return $this->forward($wipe);
    }

    /** Whether it really comes up. If not, nothing is turned back by itself: the console says more than we know. */
    private function watch(Wipe $wipe): int
    {
        $state = $this->console->state();
        $since = time() - $wipe->data['starting'];
        if ($state === 'running') {
            return $this->finish($wipe, isset($wipe->data['early']) ? 'early' : null);
        }
        if ($state === 'offline' && ($since > 60 || ($wipe->data['seen'] ?? false))) {
            return $this->finish($wipe, 'crashed');
        }
        if ($state !== 'offline') {
            $this->remember($wipe, ['seen' => true]);
        }

        return $since > self::START ? $this->finish($wipe, 'slow') : self::WAIT * 2;
    }

    private function forward(Wipe $wipe): int
    {
        $this->remember($wipe, ['again' => 0]);
        $next = $wipe->steps[array_search($wipe->step, $wipe->steps, true) + 1] ?? null;
        if ($next === null) {
            return $this->finish($wipe, null);
        }
        $wipe->step = $next;

        return self::NEXT;
    }

    private function finish(Wipe $wipe, ?string $note): int
    {
        $kept = array_filter($wipe->data['moves'] ?? [], fn (array $one): bool => $one['part'] === 1) !== [];
        $wipe->forceFill(['status' => 'done', 'note' => $note, 'kept' => $kept, 'finished_at' => now()]);
        Activity::event('server:rusttools.'.match ($wipe->kind) { 'back' => 'back', 'restart' => 'restart', default => 'wipe' })->subject($this->server)->property(['kind' => $wipe->kind, 'count' => count($wipe->data['moves'] ?? []), 'seed' => $wipe->data['to']['seed'] ?? null])->log();
        if ($wipe->kind === 'back') {
            Wipe::query()->whereKey($wipe->data['of'])->update(['kept' => false]);
            rescue(fn () => $this->files->remove(ServerFiles::OURS.'/wipes/'.$wipe->data['of']));
        }
        $wipe->save();
        rescue(fn () => Tidy::server($this->server), report: false);
        // The page shows seed and size out of this.
        Cache::forget("rusttools:map:{$this->server->id}");

        return self::NEXT;
    }

    /** Puts everything back as it was and says why. That is a step of its own: when the node is away just then, it goes on later. */
    private function undo(Wipe $wipe, string $status, ?string $note): int
    {
        $this->remember($wipe, ['end' => ['status' => $status, 'note' => $note], 'mending' => time(), 'again' => 0, 'away' => null]);
        $wipe->steps = array_values(array_unique([...$wipe->steps, 'mend']));
        $wipe->step = 'mend';
        $wipe->save();

        return $this->mend($wipe);
    }

    private function mend(Wipe $wipe): int
    {
        ['status' => $status, 'note' => $note] = $wipe->data['end'];
        try {
            if (isset($wipe->data['moves'])) {
                $back = fn (int $part): array => array_values(array_map(fn (array $one): array => ['from' => $one['to'], 'to' => $one['from']], array_filter($wipe->data['moves'], fn (array $one): bool => $one['part'] === $part)));
                if ($this->meanwhile([...$back(2), ...$back(1)])) {
                    // Nothing may be put under a running world, and nothing over a new one. The old files wait, as after any wipe.
                    throw_if($wipe->kind === 'back', \RuntimeException::class, 'The server was started in between.');
                    $aside = $this->files->names(array_column($back(1), 'from'));
                    $this->remember($wipe, ['moves' => array_values(array_filter($wipe->data['moves'], fn (array $one): bool => in_array($one['to'], $aside, true)))]);
                    if (($wipe->data['was_running'] ?? false) && $this->console->state() === 'offline') {
                        $this->power->send($this->server, 'start');
                    }

                    return $this->finish($wipe, 'meanwhile');
                }
                foreach ([2, 1] as $part) {
                    $this->carry($back($part));
                }
                if (isset($wipe->data['was'])) {
                    $this->map->restore($this->server, $wipe->data['was']);
                }
                $this->files->remove($wipe->folder());
            }
            if (($wipe->data['was_running'] ?? false) && $this->console->state() === 'offline') {
                $this->power->send($this->server, 'start');
            }
        } catch (Throwable $problem) {
            if (self::told($wipe, $problem)) {
                return self::NEXT;
            }
            $again = ($wipe->data['again'] ?? 0) + 1;
            $this->remember($wipe, ['again' => $again]);
            if (self::isAway($problem) ? time() - $wipe->data['mending'] < self::MEND : $again <= 6) {
                return self::isAway($problem) ? 30 : self::WAIT * $again;
            }
            report($problem);

            return $this->stuck($wipe);
        }
        $wipe->forceFill(['status' => $status, 'note' => $note, 'kept' => false, 'finished_at' => now()]);
        if ($status === 'failed') {
            Activity::event('server:rusttools.failed')->subject($this->server)->property(['kind' => $wipe->kind])->log();
        }

        return self::NEXT;
    }

    /** Some files may still wait in the folder of this wipe. The page says so and lets a person try again. */
    private function stuck(Wipe $wipe): int
    {
        $wipe->forceFill(['status' => 'failed', 'note' => 'stuck', 'kept' => isset($wipe->data['moves']), 'finished_at' => now()]);
        Activity::event('server:rusttools.failed')->subject($this->server)->property(['kind' => $wipe->kind])->log();

        return self::NEXT;
    }

    /**
     * Whether somebody started the server after files had been moved: it runs, or it made new ones with the same names.
     *
     * @param list<array{from: string, to: string}> $moves the way back
     */
    private function meanwhile(array $moves): bool
    {
        $away = $this->files->names(array_column($moves, 'from'));
        $open = array_values(array_filter($moves, fn (array $one): bool => in_array($one['from'], $away, true)));

        return $open !== [] && ($this->console->state() !== 'offline' || $this->files->names(array_column($open, 'to')) !== []);
    }

    /** Trying again hides what went wrong. A fault in our own code is written down at the first try, and one after the end always. @return bool whether it was over already */
    private static function told(Wipe $wipe, Throwable $problem): bool
    {
        $over = $wipe->status !== 'running';
        if ($over || ($problem instanceof \Error && ($wipe->data['again'] ?? 0) === 0)) {
            report($problem);
        }

        return $over;
    }

    /** @param array<string, mixed> $facts */
    private function remember(Wipe $wipe, array $facts): void
    {
        $wipe->data = array_filter($facts + $wipe->data, fn (mixed $x): bool => $x !== null);
    }
}
