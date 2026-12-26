<?php

declare(strict_types=1);

namespace ToolsforRust;

use GdImage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Pterodactyl\Services\Extensions\ExtensionAssetPublisher;
use Throwable;

/**
 * The pictures plugins have on umod.org, fetched once by the panel, drawn anew in small and then given out by the web server itself. The browser of
 * a visitor never asks another site, and a list of 100 plugins starts the panel once.
 */
final class Pictures
{
    private const string FOLDER = 'pictures';

    private const array HOSTS = ['oxidemodusercontent.com', 'assets.umod.org'];

    private const int WIDE = 96;

    private const int LARGEST = 3_000_000;

    private const int MOST_PIXELS = 6_000_000;

    private const int MOST_FILES = 4000;

    public static function allowed(string $address): bool
    {
        $parts = parse_url($address);

        return ($parts['scheme'] ?? '') === 'https' && in_array(strtolower($parts['host'] ?? ''), self::HOSTS, true) && ! isset($parts['port']) && strlen($address) < 500;
    }

    /**
     * @param  array<int, string>  $addresses
     * @return array<string, string|null> where each lies now; null for one that cannot be had, '' for "ask again"
     */
    public static function of(array $addresses, int $most = 10, int $seconds = 6): array
    {
        $end = microtime(true) + $seconds;
        $said = [];
        foreach (array_unique($addresses) as $address) {
            $name = substr(hash_hmac('sha256', "rusttools-picture:1:$address", (string) config('app.key')), 0, 40).'.webp';
            if (is_file(self::folder().'/'.$name)) {
                $said[$address] = '/assets/extensions/rusttools/'.self::FOLDER.'/'.$name;
            } elseif (Cache::has("rusttools:nopicture:$name")) {
                $said[$address] = null;
            } elseif ($most-- <= 0 || microtime(true) > $end) {
                $said[$address] = '';
            } else {
                $said[$address] = self::fetch($address, $name) ? '/assets/extensions/rusttools/'.self::FOLDER.'/'.$name : null;
                $said[$address] === null && Cache::put("rusttools:nopicture:$name", 1, 86400);
            }
        }

        return $said;
    }

    public static function folder(): string
    {
        return app(ExtensionAssetPublisher::class)->publishedPath('rusttools').'/'.self::FOLDER;
    }

    private static function fetch(string $address, string $name): bool
    {
        try {
            $body = Outside::to($address, 5)->withOptions(['progress' => function (int $all, int $now): void {
                throw_if(max($all, $now) > self::LARGEST, \RuntimeException::class, 'too large');
            }])->get($address)->throw()->body();

            return self::draw($body, $name);
        } catch (Throwable) {
            return false;
        }
    }

    private static function draw(string $body, string $name): bool
    {
        // The size is read from the first bytes, before anything is unpacked.
        $about = @getimagesizefromstring($body);
        if ($about === false || $about[0] < 1 || $about[1] < 1 || $about[0] * $about[1] > self::MOST_PIXELS || ! function_exists('imagewebp')) {
            return false;
        }
        $folder = self::folder();
        if (! is_dir(dirname($folder)) || (! is_dir($folder) && ! @mkdir($folder, 0755)) || ! is_writable($folder) || count(scandir($folder) ?: []) > self::MOST_FILES) {
            return false;
        }
        $from = @imagecreatefromstring($body);
        if (! $from instanceof GdImage) {
            return false;
        }
        $part = min(1, self::WIDE / max($about[0], $about[1]));
        $to = imagecreatetruecolor($width = max(1, (int) round($about[0] * $part)), $height = max(1, (int) round($about[1] * $part)));
        imagealphablending($to, false);
        imagesavealpha($to, true);
        imagecopyresampled($to, $from, 0, 0, 0, 0, $width, $height, $about[0], $about[1]);
        // A name with a dot in front is never given out: nobody sees half a picture.
        $half = "$folder/.".Str::random(20);
        if (@imagewebp($to, $half, 82) && filesize($half) > 0 && @rename($half, "$folder/$name")) {
            // Browsers keep a file for a tenth of its age when nobody says how long. The name never means another picture.
            @touch("$folder/$name", time() - 300 * 86400);

            return true;
        }
        @unlink($half);

        return false;
    }

    /** Pictures nobody made anew for a month go. */
    public static function tidy(): void
    {
        foreach (is_dir(self::folder()) ? File::files(self::folder(), true) : [] as $picture) {
            $picture->getCTime() < time() - 30 * 86400 && @unlink($picture->getPathname());
        }
    }
}
