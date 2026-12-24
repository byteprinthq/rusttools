<?php

declare(strict_types=1);

namespace ToolsforRust;

use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Server;

/** Whether one more backup fits, counted as the panel counts. */
final readonly class Room
{
    /** @param list<Backup> $free those that are whole and not locked, the oldest first */
    private function __construct(public bool $off, public bool $full, public int $over, public array $free) {}

    public static function of(Server $server): self
    {
        $limit = (int) $server->backup_limit;
        $count = $server->backups()->nonFailed()->count();

        return new self($limit <= 0, $count >= $limit, max(0, $count - $limit), array_values($server->backups()->where('is_successful', true)->where('is_locked', false)->orderBy('created_at')->orderBy('id')->get()->all()));
    }
}
