<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * What somebody switched on for a server, and what was seen there last.
 *
 * @property int $server_id
 * @property bool $figures
 * @property array<string, mixed>|null $restart see Updates::rules()
 * @property array<string, mixed>|null $plugins
 * @property int|null $user_id
 * @property string $user_name
 * @property array<string, mixed>|null $seen versions, when it began, and for which new version it was restarted already
 * @property \Carbon\CarbonImmutable|null $looked_at
 */
final class Desk extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'rusttools_desks';

    protected $primaryKey = 'server_id';

    protected $guarded = [];

    protected $attributes = ['figures' => false, 'user_name' => ''];

    protected function casts(): array
    {
        return ['figures' => 'boolean', 'restart' => 'array', 'plugins' => 'array', 'seen' => 'array', 'looked_at' => 'immutable_datetime'];
    }

    public static function of(Server $server): self
    {
        return self::query()->find($server->id) ?? new self(['server_id' => $server->id]);
    }

    public function server(): ?Server
    {
        return Server::query()->find($this->server_id);
    }

    public function user(): ?User
    {
        return $this->user_id === null ? null : User::query()->find($this->user_id);
    }

    /**
     * Only when the row is there: looking at a page switches nothing on. The look of every minute and the daily turn of the plugins write at the same time,
     * so it goes on top of what stands there now, not of what this one read some seconds ago.
     *
     * @param array<string, mixed> $facts
     */
    public function note(array $facts): void
    {
        DB::transaction(function () use ($facts): void {
            $now = $this->exists ? self::query()->lockForUpdate()->find($this->server_id)?->seen : $this->seen;
            $this->seen = array_filter($facts + ($now ?? []), fn (mixed $one): bool => $one !== null);
            if ($this->exists) {
                self::query()->whereKey($this->server_id)->update(['seen' => json_encode($this->seen)]);
                $this->syncOriginalAttribute('seen');
            }
        }, 3);
    }
}
