<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\Server;

/**
 * Who may use what of the plugins. Only commands: the files of the framework belong to it while it runs.
 * docs.oxidemod.com and carbonmod.gg describe the same commands with another word in front.
 */
final class RightsController
{
    use Guards;

    private const string GROUP = 'regex:/^[A-Za-z0-9_\-]{1,60}$/D';

    public function index(Request $request, Server $server): JsonResponse
    {
        [$mods, $console] = $this->ready($request, $server);

        return new JsonResponse([
            'mods' => $mods->id,
            'groups' => $console->ask($mods->say.'show groups', self::patient(fn (array $lines): ?array => Answers::named($lines, 'Groups'), 'Groups')),
            'permissions' => $console->ask($mods->say.'show perms', self::patient(fn (array $lines): ?array => Answers::named($lines, 'Permissions'), 'Permissions')),
        ]);
    }

    public function group(Request $request, Server $server, string $group): JsonResponse
    {
        [$mods, $console] = $this->ready($request, $server);

        return new JsonResponse($console->ask($mods->say."show group $group", fn (array $lines): ?array => Answers::group($lines, $group)));
    }

    /** Answers with the sentence of the server itself: it knows best whether it worked. */
    public function change(Request $request, Server $server): JsonResponse
    {
        [$mods, $console] = $this->ready($request, $server);
        $sent = $request->validate([
            'do' => ['required', 'in:grant,revoke,add,remove,join,leave'],
            'group' => ['required', 'string', self::GROUP],
            'permission' => ['required_if:do,grant,revoke', 'nullable', 'string', 'regex:/^[A-Za-z0-9_.\-*]{1,120}$/D'],
            'person' => ['required_if:do,join,leave', 'nullable', 'string', 'regex:/^7656119\d{10}$/D'],
            // Said yes to the question below.
            'sure' => ['nullable', 'boolean'],
        ]);
        $group = $sent['group'];
        if (! ($sent['sure'] ?? false) && ($why = $this->risk($sent, $mods, $console)) !== null) {
            throw new Refused($why, 409, ['name' => $group]);
        }
        $command = $mods->say.match ($sent['do']) {
            'grant', 'revoke' => "$sent[do] group $group $sent[permission]",
            'add', 'remove' => "group $sent[do] $group",
            'join' => "usergroup add $sent[person] $group",
            'leave' => "usergroup remove $sent[person] $group",
        };
        $said = $console->ask($command, function (array $lines) use ($command): ?string {
            foreach ($lines as $line) {
                if (! str_contains($line, $command) && preg_match('/\b(group|player|permission|user)\b.*\b(granted|revoked|already|exist|created|deleted|removed|added|has|not|doesn\'t|couldn\'t)\b|^(granted|revoked|added|removed|created|couldn\'t)\b/i', $line) === 1) {
                    return mb_substr(trim($line), 0, 300);
                }
            }

            return null;
        });
        $this->log($server, 'rights', ['name' => trim("$group: $sent[do] ".($sent['permission'] ?? $sent['person'] ?? ''), ': ')]);

        return new JsonResponse(['said' => $said]);
    }

    /** Some of this makes a person as strong as the owner, and one letter is easily typed. @param array<string, mixed> $sent */
    private function risk(array $sent, Mods $mods, Console $console): ?string
    {
        if ($sent['do'] === 'grant') {
            return match (true) {
                $sent['permission'] === '*' && $sent['group'] === 'default' => 'sure_everybody',
                str_contains($sent['permission'], '*') => 'sure_all',
                self::isAdmin($sent['group']) => 'sure_admin',
                default => null,
            };
        }
        if ($sent['do'] !== 'join') {
            return null;
        }
        if (self::isAdmin($sent['group'])) {
            return 'sure_admin';
        }
        // A group that is not there gives no answer here; the command itself says so then.
        $rights = rescue(fn (): array => $console->ask($mods->say."show group $sent[group]", fn (array $lines): ?array => Answers::group($lines, $sent['group']), 4)['rights'], [], false);

        return array_filter($rights, fn (string $right): bool => str_contains($right, '*')) !== [] ? 'sure_admin' : null;
    }

    /**
     * With nothing to list, the heading is the last thing the server says. After a moment that counts as an empty list.
     *
     * @param callable(list<string>): (list<string>|null) $read
     * @return callable(list<string>): (list<string>|null)
     */
    private static function patient(callable $read, string $title): callable
    {
        $since = null;

        return function (array $lines) use ($read, $title, &$since): ?array {
            $found = $read($lines);
            if ($found === null && in_array("$title:", array_map(trim(...), $lines), true)) {
                $since ??= microtime(true);

                return microtime(true) - $since > 1.5 ? [] : null;
            }

            return $found;
        };
    }

    private static function isAdmin(string $group): bool
    {
        return preg_match('/admin|owner|root/i', $group) === 1;
    }

    /** @return array{Mods, Console} */
    private function ready(Request $request, Server $server): array
    {
        $this->may($request, $server, 'permissions', 'control.console');
        $console = new Console($server);
        throw_if($console->state() !== 'running', Refused::class, 'offline');

        return [Mods::on($server) ?? throw new Refused('no_mods'), $console];
    }
}
