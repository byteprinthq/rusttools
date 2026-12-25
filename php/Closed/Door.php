<?php

declare(strict_types=1);

namespace ToolsforRust\Closed;

use Illuminate\Routing\Events\RouteMatched;
use Pterodactyl\Contracts\Files;
use Pterodactyl\Http\Controllers\Api\Client\Servers\FileController;
use ToolsforRust\ServerFiles;

/**
 * Old worlds and old plugin files are moved, brought back and deleted by the page, which has rights for it. So the file manager of the panel does not
 * get at their folder by its path. A class of this folder stands in front of each thing the file manager can do.
 *
 * They are not one class with eleven interfaces: Laravel gives a controller that asks for two of them the same object twice then.
 */
final class Door
{
    /** @var array<class-string, class-string> */
    public const array ACTIONS = [
        Files\ChangesFilePermissions::class => Permissions::class,
        Files\CompressesFiles::class => Compress::class,
        Files\CopiesFiles::class => Copy::class,
        Files\CreatesDirectories::class => Create::class,
        Files\DecompressesFiles::class => Decompress::class,
        Files\DeletesFiles::class => Delete::class,
        Files\ListsDirectories::class => Listing::class,
        Files\PullsFiles::class => Pull::class,
        Files\ReadsFileContents::class => Read::class,
        Files\RenamesFiles::class => Rename::class,
        Files\WritesFileContents::class => Write::class,
    ];

    public static function check(?string ...$parts): void
    {
        $path = strtolower(self::clean(...array_map(strval(...), $parts)));
        abort_if($path === ServerFiles::OURS || str_starts_with($path, ServerFiles::OURS.'/'), 403, (string) trans('ext-rusttools::ui.closed', [], request()->user()?->language));
    }

    /** A download is a signed address, which the panel makes without asking any of the classes here. */
    public static function download(RouteMatched $event): void
    {
        $file = $event->request->input('file');
        if (is_string($file) && $event->route->getActionName() === FileController::class.'@download') {
            // The panel decodes the path once more before it signs it.
            self::check(rawurldecode($file));
        }
    }

    public static function clean(string ...$parts): string
    {
        $path = [];
        foreach (explode('/', implode('/', $parts)) as $part) {
            if ($part === '..') {
                array_pop($path);
            } elseif ($part !== '' && $part !== '.') {
                $path[] = $part;
            }
        }

        return implode('/', $path);
    }
}
