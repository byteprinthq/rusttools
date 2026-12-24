<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * One wipe, or the way back from one; running or done.
 *
 * @property int $id
 * @property int $server_id
 * @property int|null $user_id
 * @property string $user_name
 * @property int|null $plan_id
 * @property string $kind map, both, all or back
 * @property string $status running, done, failed, cancelled or skipped
 * @property string $step
 * @property list<string> $steps
 * @property int $tick
 * @property array<string, mixed> $wants see Wants
 * @property array<string, mixed> $data what was found and done on the way
 * @property string|null $note
 * @property bool $kept the old files are still there
 * @property bool $cancel a column of its own, so that a running step does not write over it
 * @property \Carbon\CarbonImmutable $due_at
 */
final class Wipe extends Model
{
    protected $table = 'rusttools_wipes';

    protected $guarded = [];

    protected $attributes = ['tick' => 0, 'kept' => false, 'cancel' => false, 'data' => '{}'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'wants' => 'array', 'data' => 'array', 'kept' => 'boolean', 'cancel' => 'boolean', 'due_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];
    }

    public static function runningOn(Server $server): ?self
    {
        return self::query()->where('server_id', $server->id)->where('status', 'running')->first();
    }

    public function server(): ?Server
    {
        return Server::query()->find($this->server_id);
    }

    public function user(): ?User
    {
        return User::query()->find($this->user_id);
    }

    /** Where the old files wait. */
    public function folder(): string
    {
        return ServerFiles::OURS.'/wipes/'.$this->id;
    }

    /** Until the files are moved nothing has happened that would have to be undone. */
    public function cancellable(): bool
    {
        return in_array($this->step, ['wait', 'stop', 'backup'], true);
    }

    /** How long the step of now may take, and the word for what comes then. @return array{at: string, then: string}|null */
    private function ends(): ?array
    {
        $end = $this->status === 'running' ? Steps::end($this) : null;

        return $end === null ? null : ['at' => now()->setTimestamp($end[0])->toAtomString(), 'then' => $end[1]];
    }

    /** @return array<string, mixed> */
    public function shown(): array
    {
        $data = $this->data;
        // The world of a later day is always another one than on the day of the plan, so there it says nothing.
        $marks = $this->plan_id === null;

        return [
            'id' => $this->id, 'kind' => $this->kind, 'status' => $this->status, 'step' => $this->step, 'steps' => $this->steps, 'note' => $this->note, 'by' => $this->user_name,
            'planned' => $this->plan_id !== null, 'due' => $this->due_at->toAtomString(), 'finished' => $this->finished_at?->toAtomString(),
            'ends' => $this->ends(),
            'cancel' => $this->status === 'running' && $this->cancellable(), 'cancelling' => $this->cancel, 'kept' => $this->kept, 'folder' => $this->kept ? $this->folder() : null,
            'files' => array_map(fn (array $move): array => ['name' => basename($move['from']), 'size' => $move['size'] ?? 0, 'new' => $marks && ($move['new'] ?? false)], array_values(array_filter($data['moves'] ?? [], fn (array $move): bool => $move['part'] === 1))),
            'left' => $data['left'] ?? [], 'backup' => isset($data['backup']) ? $data['backup_name'] : null, 'freed' => $data['freed'] ?? null, 'without' => $data['no_backup'] ?? false, 'from' => $data['from'] ?? null, 'to' => $data['to'] ?? null,
        ];
    }
}
