<?php

declare(strict_types=1);

namespace ToolsforRust;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * Wipes that come by themselves.
 *
 * @property int $id
 * @property int $server_id
 * @property int|null $user_id
 * @property string $user_name
 * @property bool $on
 * @property string $kind map, both (with blueprints) or all
 * @property array<string, mixed> $rule see Dates
 * @property array<string, mixed> $wants see Wants
 * @property int $turn
 * @property string|null $note why it was switched off
 * @property \Carbon\CarbonImmutable|null $next_at
 */
final class Plan extends Model
{
    /** Two plans within these hours are the same day for the people who play. */
    private const int DAY = 12 * 3600;

    protected $table = 'rusttools_plans';

    protected $guarded = [];

    protected $attributes = ['turn' => 0];

    protected function casts(): array
    {
        return ['on' => 'boolean', 'rule' => 'array', 'wants' => 'array', 'next_at' => 'immutable_datetime'];
    }

    /** Dates come in UTC. The panel reads what is stored in its own time zone, so they are written down in that one. */
    public static function stored(\DateTimeInterface $at): string
    {
        return now()->setTimestamp($at->getTimestamp())->format('Y-m-d H:i:s');
    }

    public function setNextAtAttribute(?\DateTimeInterface $at): void
    {
        $this->attributes['next_at'] = $at === null ? null : self::stored($at);
    }

    public function server(): ?Server
    {
        return Server::query()->find($this->server_id);
    }

    public function user(): ?User
    {
        return User::query()->find($this->user_id);
    }

    public function forward(?DateTimeImmutable $after = null): void
    {
        $this->next_at = $this->on ? Dates::next($this->rule, $after ?? now()->toImmutable()) : null;
    }

    /** When two fall on one day, only the one that clears more happens; of two alike the older plan. */
    public static function givesWay(string $kind, int $id, int $at, string $otherKind, int $otherId, int $otherAt): bool
    {
        $rank = ['map' => 1, 'both' => 2, 'all' => 3];

        return $id !== $otherId && abs($at - $otherAt) < self::DAY && [$rank[$otherKind], -$otherId] > [$rank[$kind], -$id];
    }

    /** @return array<string, mixed> */
    public function shown(): array
    {
        return ['id' => $this->id, 'on' => $this->on, 'kind' => $this->kind, 'rule' => $this->rule, 'wants' => $this->wants, 'note' => $this->note, 'by' => $this->user_name, 'next' => $this->next_at?->toAtomString()];
    }
}
