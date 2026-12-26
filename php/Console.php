<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;

/** Says something to the server and listens for the answer. */
final readonly class Console
{
    /** The node gives no more lines at once. */
    private const int LINES = 100;

    /** The usual image for this game writes everything the console says into this file as well. */
    private const string COPY = 'latest.log';

    /** Seconds between two lines. */
    private const float APART = 0.3;

    public function __construct(private Server $server) {}

    public function state(): string
    {
        // Files move only while it is off, so an answer without a state must never count as "off".
        $state = $this->details()['state'] ?? null;
        throw_unless(is_string($state) && $state !== '', \RuntimeException::class, 'The node did not say how the server is.');

        return $state;
    }

    /** A node does not start a server that uses more than its disk. */
    public function diskFull(): bool
    {
        return $this->server->disk > 0 && (int) ($this->details()['utilization']['disk_bytes'] ?? 0) >= $this->server->disk * 1024 * 1024;
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return (array) json_decode((string) json_encode(Daemon::server($this->server)->details()), true);
    }

    public function say(string ...$commands): void
    {
        foreach ($commands as $command) {
            $this->alone(function () use ($command): void {
                try {
                    Daemon::server($this->server)->commands($command);
                } catch (DaemonConnectionException $problem) {
                    throw $problem->getStatusCode() === 502 ? new Refused('offline') : $problem;
                }
            });
        }
    }

    /**
     * The usual image hands over what arrives together as one command, and the second is lost. So whoever says something, a person or the clock,
     * keeps a distance to the line before.
     */
    private function alone(callable $send): void
    {
        $key = 'rusttools:said:'.$this->server->id;
        $lock = Cache::lock("$key:turn", 40);
        try {
            $lock->block(8);
        } catch (LockTimeoutException) {
            // A node that hangs must not keep a word like "stop" back.
            $send();

            return;
        }
        try {
            $wait = self::APART - (microtime(true) - (float) Cache::get($key, 0));
            $wait > 0 && usleep((int) (min($wait, self::APART) * 1_000_000));
            $send();
        } finally {
            Cache::put($key, microtime(true), 5);
            $lock->release();
        }
    }

    /**
     * @template T
     *
     * @param  callable(list<string>): (T|null)  $read  gets the new lines; null: not complete yet
     * @return T
     */
    public function ask(string $command, callable $read, int $seconds = 8): mixed
    {
        // Two questions at once would read each other's answers.
        return Cache::lock('rusttools:ask:'.$this->server->id, $seconds + 10)->block($seconds + 4, function () use ($command, $read, $seconds): mixed {
            $before = $this->lines();
            $this->say($command);
            $until = microtime(true) + $seconds;
            do {
                usleep(350_000);
                $after = $this->lines();
                $answer = $read(Answers::fresh($before, $after));
                if ($answer !== null) {
                    return $answer;
                }
            } while (microtime(true) < $until);

            // A quiet server whose last hundred lines are all the same answer: nothing looks new, though it is.
            return ($after === $before ? $read($after) : null) ?? throw new Refused('silent');
        });
    }

    /** @return list<array{id: string, name: string, ping: int, seconds: int, health: int}> */
    public function players(): array
    {
        return $this->ask('playerlist', function (array $lines): ?array {
            $found = Answers::players(implode("\n", $lines));
            if ($found === null && count($lines) >= self::LINES - 10 && trim((string) end($lines)) === ']') {
                // More people than fit into what the node shows.
                $copy = (new ServerFiles($this->server))->text(self::COPY, 16_000_000);
                $found = $copy === null ? null : Answers::players(implode("\n", array_slice(explode("\n", substr($copy, -400_000)), 1)));
                $found ?? throw new Refused('too_many');
            }

            return $found;
        });
    }

    /** @return list<string> */
    public function lines(): array
    {
        return Answers::plain(array_values(array_map(strval(...), Daemon::server($this->server)->logs(self::LINES))));
    }
}
