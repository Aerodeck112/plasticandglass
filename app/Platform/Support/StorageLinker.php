<?php

namespace App\Platform\Support;

use App\Platform\Install\RequirementsChecker;

/**
 * public/storage → storage/app/public, with graceful degradation when symlink() is disabled
 * (the /storage/{path} fallback route in routes/platform.php then serves the files through PHP),
 * plus the protective .htaccess files inside storage/.
 */
class StorageLinker
{
    public function linkPath(): string
    {
        return public_path('storage');
    }

    public function target(): string
    {
        return storage_path('app/public');
    }

    /**
     * @return 'symlink'|'exists'|'route'
     */
    public function link(): string
    {
        $link = $this->linkPath();
        $target = $this->target();

        if (! is_dir($target)) {
            @mkdir($target, 0755, true);
        }

        if (is_link($link)) {
            if (realpath($link) === realpath($target)) {
                return 'exists';
            }

            @unlink($link); // stale link (e.g. application moved)
        } elseif (file_exists($link)) {
            // A real directory/file is in the way (FTP upload of a dereferenced link): leave it, use the route.
            return 'route';
        }

        if (RequirementsChecker::functionAvailable('symlink')) {
            try {
                if (@symlink($target, $link) && is_link($link)) {
                    return 'symlink';
                }
            } catch (\Throwable) {
                // fall through
            }
        }

        return 'route';
    }

    public function isLinked(): bool
    {
        return is_link($this->linkPath()) && realpath($this->linkPath()) === realpath($this->target());
    }

    /**
     * Defence in depth for Apache/LiteSpeed when storage/ happens to be web-reachable (layout C)
     * and for the public upload directory (no script execution, no directory listing).
     */
    public function writeProtections(): void
    {
        $deny = "# Plastic and Glass – acces web interzis\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n";

        $noScripts = "# Plastic and Glass – fișiere încărcate: fără execuție de scripturi, fără listare\nOptions -Indexes -ExecCGI\n"
            ."<FilesMatch \"(?i)\\.(php\\d?|phtml|phar|pht|phps|cgi|pl|py|sh|asp|aspx|jsp|htaccess)$\">\n"
            ."    <IfModule mod_authz_core.c>\n        Require all denied\n    </IfModule>\n    <IfModule !mod_authz_core.c>\n        Order allow,deny\n        Deny from all\n    </IfModule>\n</FilesMatch>\n"
            ."<IfModule mod_headers.c>\n    Header set X-Content-Type-Options \"nosniff\"\n</IfModule>\n";

        foreach ([storage_path('.htaccess') => $deny, config('platform.backup.directory').'/.htaccess' => $deny, $this->target().'/.htaccess' => $noScripts] as $file => $contents) {
            try {
                if (! is_dir(dirname($file))) {
                    @mkdir(dirname($file), 0755, true);
                }

                if (! is_file($file) || file_get_contents($file) !== $contents) {
                    EnvWriter::atomicWrite($file, $contents, 0644);
                }
            } catch (\Throwable) {
                // best effort – reported by platform:doctor
            }
        }
    }

    /**
     * Remember the real public directory (layout B: public_html) for CLI/cron, where it cannot be
     * derived from the front controller. Read by bootstrap/app.php.
     */
    public function rememberPublicPath(): void
    {
        $file = (string) config('platform.install.public_path_file');
        $public = realpath(public_path()) ?: public_path();

        try {
            if ($public !== (realpath(base_path('public')) ?: base_path('public'))) {
                EnvWriter::atomicWrite($file, $public."\n", 0644);
            } elseif (is_file($file)) {
                @unlink($file);
            }
        } catch (\Throwable) {
            // best effort
        }
    }
}
