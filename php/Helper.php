<?php

declare(strict_types=1);

namespace ToolsforRust;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Pterodactyl\Models\Server;

/**
 * Our own plugin in the game, for what the plain game does not offer to a console. It is there only when somebody pressed the button, and it
 * answers one command. Its answer carries the mark of the question, so nothing written in the chat can pass for one.
 */
final readonly class Helper
{
    public const string NAME = 'ZrzurDesk';

    private Console $console;

    public function __construct(private Server $server)
    {
        $this->console = new Console($server);
    }

    /** The file as it goes onto the server. */
    public static function code(): string
    {
        return (string) file_get_contents(dirname(__DIR__).'/resources/helper/'.self::NAME.'.cs');
    }

    public static function newest(): string
    {
        return (string) Answers::plugin(self::code())['version'];
    }

    /** Whether the file lies on the server, from the listing of its folder: quick, and also while the server is off. Plans may have closed plugins. */
    public static function lies(Server $server, ?ServerFiles $files = null): bool
    {
        $files ??= new ServerFiles($server);
        $mods = Mods::on($server, $files);

        return $mods !== null && isset($files->in($mods->plugins)[self::NAME.'.cs']);
    }

    /** What the pages show about it. @return array{there: bool, possible: bool, version: string|null, newest: string} */
    public static function shown(Server $server): array
    {
        $files = new ServerFiles($server);
        $mods = Mods::on($server, $files);
        $file = $mods === null ? null : $files->in($mods->plugins)[self::NAME.'.cs'] ?? null;
        $version = $file === null ? null : Cache::remember('rusttools:helper:'.hash('sha256', $server->uuid.$file['size'].$file['changed']), 86400,
            fn (): string => (string) (Answers::plugin((string) $files->text("$mods->plugins/$file[name]"))['version'] ?? ''));

        return ['there' => $file !== null, 'possible' => $mods !== null && Limits::plugins($server), 'version' => $version, 'newest' => self::newest()];
    }

    /**
     * Asks and waits. A word it says no with becomes a Refused with the same word.
     *
     * @param  array<string, mixed>  $sent
     * @return array<string, mixed>
     */
    public function ask(string $what, array $sent = [], int $seconds = 8): array
    {
        $mark = Str::lower(Str::random(16));
        $command = "zrzurdesk $mark $what".($sent === [] ? '' : ' '.base64_encode(json_encode($sent, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)));
        try {
            $said = $this->console->ask($command, fn (array $lines): ?array => self::read($lines, $mark), $seconds);
        } catch (Refused $problem) {
            throw $problem->getMessage() === 'silent' ? new Refused('helper_silent') : $problem;
        }
        throw_if(isset($said['no']), new Refused('desk_'.preg_replace('/[^a-z]/', '', (string) ($said['no'] ?? '')), 409));

        return $said;
    }

    /** Puts the pieces of an answer together. Null: not all of them are here yet. @param list<string> $lines @return array<string, mixed>|null */
    public static function read(array $lines, string $mark): ?array
    {
        $pieces = [];
        $count = null;
        foreach ($lines as $line) {
            if (preg_match('~zrzurdesk:'.$mark.':(\d{1,3})/(\d{1,3}):(.*)$~D', $line, $part) === 1) {
                $pieces[(int) $part[1]] = $part[3];
                $count = (int) $part[2];
            }
        }
        if ($count === null || count($pieces) < $count) {
            return null;
        }
        ksort($pieces);
        $said = json_decode(implode('', $pieces), true, 32);

        return is_array($said) ? $said : ['no' => 'helper'];
    }
}
