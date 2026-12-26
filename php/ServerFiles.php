<?php

declare(strict_types=1);

namespace ToolsforRust;

use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Daemon\FilesClient;

/** The files of one server, through the node. Paths are always seen from the root of the server. */
final class ServerFiles
{
    /** Everything of ours lies in here, so that a person can find it and remove it. */
    public const string OURS = '.rusttools';

    private readonly FilesClient $files;

    /** @var array<string, true> folders that were seen */
    private array $known = ['' => true];

    public function __construct(private readonly Server $server)
    {
        $this->files = Daemon::server($server)->files();
    }

    /** @return array<string, array{name: string, size: int, changed: string, folder: bool}> empty when the folder is not there */
    public function in(string $folder): array
    {
        $folder = trim($folder, '/');
        if (! $this->there($folder)) {
            return [];
        }
        $all = [];
        try {
            Listing::each($this->server, '/'.trim($folder, '/'), function (array $file) use (&$all, $folder): void {
                // A link could lead anywhere, so it is not ours to move or read.
                if ($file['symlink'] ?? false) {
                    return;
                }
                $name = $file['name'];
                $all[$name] = ['name' => $name, 'size' => (int) ($file['size'] ?? 0), 'changed' => (string) ($file['modified'] ?? ''), 'folder' => ! ($file['file'] ?? true)];
                if ($all[$name]['folder']) {
                    $this->known[ltrim("$folder/$name", '/')] = true;
                }
            });
        } catch (DaemonConnectionException $problem) {
            throw_unless($this->missing($problem, $folder), $problem);

            return [];
        }

        return $all;
    }

    /** Which of these are there now. @param list<string> $paths @return list<string> */
    public function names(array $paths): array
    {
        $seen = [];
        foreach (array_unique(array_map(dirname(...), $paths)) as $folder) {
            $seen[$folder] = $this->in($folder);
        }

        return array_values(array_filter($paths, fn (string $path): bool => isset($seen[dirname($path)][basename($path)])));
    }

    /** The node writes an error into its log for every folder that is not there. So from the root on, one after the other. */
    private function there(string $folder): bool
    {
        if (! isset($this->known[$folder])) {
            $this->in(str_contains($folder, '/') ? dirname($folder) : '');
        }

        return isset($this->known[$folder]);
    }

    public function text(string $path, int $most = 1_000_000): ?string
    {
        $path = trim($path, '/');
        // The node breaks off when it is asked to read a folder, which looks as if it were away.
        if ($this->in(str_contains($path, '/') ? dirname($path) : '')[basename($path)]['folder'] ?? true) {
            return null;
        }
        try {
            return $this->files->getContent('/'.$path, $most);
        } catch (DaemonConnectionException $problem) {
            throw_unless($this->missing($problem, $path), $problem);

            return null;
        }
    }

    /** Wings answers 404 for what is not there, but 500 when already a folder above it is missing. */
    private function missing(DaemonConnectionException $problem, string $path): bool
    {
        if (in_array($problem->getStatusCode(), [400, 404], true)) {
            return true;
        }
        $path = trim($path, '/');
        $above = str_contains($path, '/') ? dirname($path) : '/';

        return $path !== '' && $problem->getStatusCode() === 500 && ! isset($this->in($above)[basename($path)]);
    }

    public function write(string $path, string $content): void
    {
        $this->files->putContent('/'.$path, $content);
    }

    /** With every folder above it. */
    public function folder(string $path): void
    {
        $above = '';
        foreach (explode('/', $path) as $part) {
            if (! $this->there($above.$part)) {
                $this->files->createDirectory($part, '/'.$above);
                $this->known[$above.$part] = true;
            }
            $above .= "$part/";
        }
    }

    /** @param list<array{from: string, to: string}> $moves */
    public function move(array $moves): void
    {
        foreach (array_chunk($moves, 50) as $some) {
            $this->files->renameFiles('/', $some);
        }
    }

    public function remove(string ...$paths): void
    {
        $this->files->deleteFiles('/', array_values($paths));
        $this->known = ['' => true];
    }
}
