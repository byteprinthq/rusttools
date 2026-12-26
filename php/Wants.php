<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Validation\Rule;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** What somebody wants from a wipe. Checked here for a plan and for "now" alike. */
final class Wants
{
    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'kind' => ['required', 'in:map,both,all'],
            // What goes, ticked by a person who saw the list of the files.
            'kinds' => ['present', 'array', 'list', 'max:20'],
            'kinds.*' => ['string', 'distinct', Rule::in(array_keys(World::KINDS))],
            'others' => ['present', 'array', 'list', 'max:200'],
            'others.*' => ['string', 'max:255', 'regex:~^[^/\\\\\x00-\x1f]+$~'],
            'data' => ['present', 'array', 'list', 'max:500'],
            'data.*' => ['string', 'max:255', 'regex:~^[^/\\\\\x00-\x1f]+$~'],
            // keep: as it is; new: by chance; this: seed; list: one of seeds; own: a map from an address.
            'map' => ['required', 'array'],
            'map.mode' => ['required', 'in:keep,new,this,list,own'],
            'map.seed' => ['nullable', 'required_if:map.mode,this', 'integer', 'between:0,2147483647'],
            'map.size' => ['nullable', 'integer', 'between:1000,6000'],
            'map.seeds' => ['nullable', 'required_if:map.mode,list', 'array', 'list', 'min:1', 'max:200'],
            'map.seeds.*' => ['array'],
            'map.seeds.*.seed' => ['required', 'integer', 'between:0,2147483647'],
            'map.seeds.*.size' => ['nullable', 'integer', 'between:1000,6000'],
            'map.order' => ['nullable', 'in:turn,chance'],
            'map.url' => ['nullable', 'required_if:map.mode,own', 'string', 'max:500', 'url:http,https', 'regex:/^[^\s"\'\\\\$`<>]+$/D'],
            // More files by a pattern of one's own (* is anything), and what the console is told before the server stops.
            'patterns' => ['sometimes', 'array', 'list', 'max:20'],
            'patterns.*' => ['string', 'distinct', 'max:120', 'regex:~^(data/)?[^/\\\\\x00-\x1f]+$~D', 'regex:/[^*?.\s]/'],
            'commands' => ['sometimes', 'array', 'list', 'max:5'],
            'commands.*' => ['string', 'max:200', 'regex:/^[^\x00-\x1f\x7f]*\S[^\x00-\x1f\x7f]*$/D'],
            'minutes' => ['present', 'array', 'list', 'max:10'],
            'minutes.*' => ['integer', 'distinct', 'between:1,1440'],
            'text' => ['nullable', 'required_with:minutes.0', 'string', 'max:200'],
            'backup' => ['required', 'boolean'],
            // When there is no room for one more: stop, wipe without it, or let one go, by name or the oldest that is not locked.
            'full' => ['nullable', 'in:stop,without,oldest,named'],
            'free' => ['nullable', 'required_if:full,named', 'uuid'],
            // The files that stood in the list, so that the history can say which came later.
            'seen' => ['present', 'array', 'list', 'max:2000'],
            'seen.*' => ['string', 'max:255'],
            'start' => ['required', 'boolean'],
        ];
    }

    /** @param array<string, mixed> $sent @return array<string, mixed> only what we know, in one form */
    public static function tidy(array $sent): array
    {
        $map = $sent['map'];
        $minutes = array_map(intval(...), $sent['minutes']);
        rsort($minutes);

        return [
            'kinds' => $sent['kinds'], 'others' => array_values(array_filter($sent['others'], fn (string $name): bool => ! World::stays($name))),
            'data' => array_values(array_filter($sent['data'], fn (string $name): bool => trim($name, '.') !== '' && ! Mods::holdsRights($name))),
            'map' => array_filter([
                'mode' => $map['mode'], 'seed' => $map['mode'] === 'this' ? (int) $map['seed'] : null, 'size' => isset($map['size']) && $map['mode'] !== 'own' ? (int) $map['size'] : null,
                'seeds' => $map['mode'] === 'list' ? array_map(fn (array $one): array => ['seed' => (int) $one['seed'], 'size' => isset($one['size']) ? (int) $one['size'] : null], $map['seeds']) : null,
                'order' => $map['mode'] === 'list' ? $map['order'] ?? 'turn' : null, 'url' => $map['mode'] === 'own' ? $map['url'] : null,
            ], fn (mixed $x): bool => $x !== null),
            'minutes' => $minutes, 'text' => Cfg::clean((string) ($sent['text'] ?? '')), 'backup' => (bool) $sent['backup'], 'start' => (bool) $sent['start'],
            'full' => $sent['full'] ?? 'stop', 'free' => ($sent['full'] ?? '') === 'named' ? $sent['free'] : null,
            'seen' => array_values(array_unique($sent['seen'])),
            'patterns' => array_values(array_map(trim(...), $sent['patterns'] ?? [])), 'commands' => array_values(array_map(trim(...), $sent['commands'] ?? [])),
        ];
    }

    /** The rights of the panel a person needs for this. @param array<string, mixed> $wants @return list<string> */
    public static function rights(array $wants): array
    {
        if ($wants['restart'] ?? false) {
            return ['ext.rusttools.updates', 'control.stop', 'control.start', ...($wants['minutes'] !== [] ? ['control.console'] : [])];
        }

        return array_values(array_filter([
            'ext.rusttools.wipe', 'control.stop', 'file.read', 'file.create', 'file.update', 'file.delete',
            $wants['start'] ? 'control.start' : null, $wants['backup'] ? 'backup.create' : null, $wants['backup'] && in_array($wants['full'] ?? 'stop', ['oldest', 'named'], true) ? 'backup.delete' : null, $wants['minutes'] !== [] || ($wants['commands'] ?? []) !== [] ? 'control.console' : null,
            ($wants['map']['mode'] ?? 'keep') !== 'keep' || isset($wants['map']['size']) ? 'startup.update' : null,
        ]));
    }

    /** @param array<string, mixed> $wants @return list<string> what this person may not do any more; everything when the person is gone */
    public static function missing(?User $user, Server $server, array $wants): array
    {
        return array_values(array_filter(self::rights($wants), fn (string $right): bool => $user === null || ! $user->can($right, $server)));
    }
}
