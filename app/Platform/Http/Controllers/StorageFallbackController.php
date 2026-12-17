<?php

namespace App\Platform\Http\Controllers;

use Illuminate\Filesystem\ServeFile;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /storage/{path} when the web server did not find a real file there, i.e. public/storage is
 * not a symlink (symlink() disabled). Serves files of the PUBLIC disk only, with a strict
 * extension allow-list and inert content types. Requests carrying a signature are handed to the
 * framework's signed local-disk download (Storage::temporaryUrl on the `local` disk).
 */
class StorageFallbackController extends Controller
{
    /** extension => content type. Anything else is refused. */
    public const TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'avif' => 'image/avif',
        'gif' => 'image/gif', 'ico' => 'image/x-icon', 'pdf' => 'application/pdf', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
        'woff2' => 'font/woff2', 'txt' => 'text/plain; charset=utf-8', 'svg' => 'image/svg+xml',
    ];

    public function __invoke(Request $request, string $path): Response
    {
        if ($request->query('signature') !== null && is_array($config = config('filesystems.disks.local')) && ($config['serve'] ?? false)) {
            return (new ServeFile('local', $config, app()->isProduction()))($request, $path);
        }

        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\') || preg_match('#(^|/)\.#', $path)) {
            abort(404); // traversal, dotfiles (.htaccess …)
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (! isset(self::TYPES[$extension])) {
            abort(404);
        }

        $root = realpath(storage_path('app/public'));
        $file = $root !== false ? realpath($root.'/'.$path) : false;

        if ($root === false || $file === false || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || ! is_file($file)) {
            abort(404);
        }

        $headers = [
            'Content-Type' => self::TYPES[$extension],
            'Cache-Control' => 'public, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
            // Uploaded SVG/PDF must never run scripts in the site's origin.
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; sandbox",
        ];

        return response()->file($file, $headers);
    }
}
