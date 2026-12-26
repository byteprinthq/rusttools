<?php

declare(strict_types=1);

namespace ToolsforRust;

use Pterodactyl\Models\Server;

/** Oxide or Carbon: the same idea with other folders and another word in front of each command. */
final readonly class Mods
{
    private function __construct(public string $id, public string $plugins, public string $config, public string $data, public string $say) {}

    public static function oxide(): self
    {
        return new self('oxide', 'oxide/plugins', 'oxide/config', 'oxide/data', 'oxide.');
    }

    public static function carbon(): self
    {
        return new self('carbon', 'carbon/plugins', 'carbon/configs', 'carbon/data', 'c.');
    }

    /** What the egg installs at every start counts first, then the folders that are there. */
    public static function on(Server $server, ?ServerFiles $files = null): ?self
    {
        $chosen = Place::framework($server)?->server_value;
        if ($chosen === 'carbon') {
            return self::carbon();
        }
        if ($chosen === 'oxide') {
            return self::oxide();
        }
        // Back to the plain game: the folders of before stay, and nothing in them runs. Only an egg that brings nothing at its start leaves Oxide in the game.
        $plain = $chosen === 'vanilla';
        if ($plain && Versions::atStart($server) !== false) {
            return null;
        }
        $root = ($files ?? new ServerFiles($server))->in('/');

        return match (true) {
            isset($root['carbon']) && ! $plain => self::carbon(),
            isset($root['oxide']) => self::oxide(),
            default => null,
        };
    }

    /** Who may do what in the plugins. Clearing these with a world would surprise everybody. */
    public static function holdsRights(string $name): bool
    {
        return preg_match('/^(oxide|carbon)\.(users|groups|lang|covalence|perms)/i', $name) === 1;
    }
}
