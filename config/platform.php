<?php

/*
|--------------------------------------------------------------------------
| Platform configuration (installer, updater, backups, reference numbers)
|--------------------------------------------------------------------------
| Static, code-level configuration. Anything an administrator may change at
| runtime lives in the `settings` table (see App\Support\Settings).
*/

return [

    // Semantic version of the installed code base. Mirrored in CHANGELOG.md.
    'version' => '1.0.0',

    'name' => 'Plastic and Glass',

    // Written by the web installer when installation completes. While it is
    // missing, the application redirects to /install.
    'installed_lock' => storage_path('app/installed.lock'),

    'requirements' => [
        'php' => '8.3.0',
        'extensions' => ['pdo', 'pdo_mysql', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'json', 'fileinfo', 'gd', 'zip', 'curl', 'intl', 'sodium'],
        'optional_extensions' => ['bcmath', 'ftp', 'exif', 'opcache'],
        'functions' => ['symlink' => false, 'proc_open' => false, 'set_time_limit' => false, 'file_put_contents' => true, 'rename' => true], // name => required?
        'memory_limit_mb' => 128,
        'upload_max_filesize_mb' => 8,
        'max_execution_time' => 30,
        'writable' => ['storage', 'bootstrap/cache'],
    ],

    'disks' => [
        'private' => 'private', // attachments, claim documents, quote PDFs
        'media' => 'public',    // public CMS media
        'backups' => 'private',
    ],

    'paths' => [
        'backups' => 'backups',     // relative to the backups disk
        'updates' => 'updates',     // uploaded update packages (private disk)
        'attachments' => 'attachments',
    ],

    // Reference numbers: PG-<letter>-<year>-<6 digit sequence>, see App\Support\ReferenceNumber.
    'reference' => [
        'prefix' => 'PG',
        'pad' => 6,
        'types' => [
            'lead' => 'L',
            'request' => 'C',     // form submission / cerere
            'quote' => 'O',       // ofertă
            'work_order' => 'W',
            'claim' => 'D',       // daună
            'gdpr' => 'G',
        ],
    ],

    // Shared hosting: the queue is drained by cron (schedule:run), never by a daemon.
    'queue' => [
        'max_time' => 50,
    ],

    // Client portal magic links (App\Models\PortalToken::issue()).
    'portal' => [
        'token_ttl_days' => 30,
    ],

    'settings_cache_key' => 'platform.settings.all',

    /*
    |--------------------------------------------------------------------------
    | Platform module (installer, security, backups, updater, PWA)
    |--------------------------------------------------------------------------
    */

    // Ed25519 public key (base64) of the update publisher. Update packages must carry a detached
    // signature over manifest.json made with the matching private key (kept OUT of the repository,
    // see docs/UPDATE_SYSTEM_GUIDE.md). Generate a pair with `php artisan platform:keygen`.
    'update_public_key' => env('PLATFORM_UPDATE_PUBLIC_KEY', 'iArQRQUVuwm3WtguQQbgfhh1OVwDfhNtfMhJqmkHQLo='),

    // Unsigned (development) packages are rejected unless this is true. Never enable in production.
    'allow_unsigned_updates' => (bool) env('PLATFORM_ALLOW_UNSIGNED_UPDATES', false),

    'install' => [
        // While the lock is missing every non-install request is redirected to /install.
        // Enforced by default only in production (a freshly unpacked ZIP gets APP_ENV=production from the
        // pre-boot guard). Local development and PHPUnit are never gated; override with PLATFORM_ENFORCE_INSTALL.
        'enforce' => (bool) env('PLATFORM_ENFORCE_INSTALL', env('APP_ENV') === 'production'),
        'token_file' => storage_path('app/install-token.txt'),
        'state_file' => storage_path('app/install-state.json'),
        'public_path_file' => storage_path('app/public-path.txt'),
        'env_path' => null, // null = base_path('.env'); overridable for tests
        'allow_sqlite' => (bool) env('PLATFORM_INSTALL_ALLOW_SQLITE', in_array(env('APP_ENV'), ['local', 'testing'], true)),
        'min_mysql' => '5.7.0',
        'min_mariadb' => '10.4.0',
    ],

    'security' => [
        // Comma separated list of proxy IPs/CIDRs ("*" = trust the connecting proxy, e.g. Cloudflare in front of cPanel).
        'trusted_proxies' => env('TRUSTED_PROXIES', ''),
        // Extra host names accepted besides the APP_URL host and its www/non-www twin (comma separated).
        'trusted_hosts' => env('TRUSTED_HOSTS', ''),
        'force_https' => (bool) env('PLATFORM_FORCE_HTTPS', true),          // only acts in production with an https APP_URL
        'canonical_host' => (bool) env('PLATFORM_CANONICAL_HOST', true),    // only acts in production
        'hsts_max_age' => (int) env('PLATFORM_HSTS_MAX_AGE', 15552000),     // 180 days
        'csp' => [
            'enabled' => (bool) env('PLATFORM_CSP_ENABLED', true),
            // Static extra sources per directive, merged into the public-site policy.
            'extra' => [],
        ],
        'rate' => [ // requests per minute
            'global' => 600,
            'forms' => 6,
            'login' => 5,
            'api' => 60,
            'ai' => 12,
            'portal' => 30,          // portal sign-in / magic-link exchange, per IP
            'portal_session' => 120, // signed-in portal browsing, per portal session
            'tracking' => 120,
            'install' => 240,
            'cron' => 4,
        ],
        'uploads' => [
            // Default caps (KB) when the matching settings('security.upload_max_*_kb') keys are empty.
            'max_image_kb' => 10240,
            'max_document_kb' => 15360,
        ],
    ],

    'backup' => [
        'directory' => storage_path('app/backups'),
        'work_directory' => storage_path('app/backups/.work'),
        'chunk_rows' => 500,
        'files_per_slice' => 400,
        'bytes_per_slice' => 96 * 1024 * 1024,
        'web_time_budget' => 15,   // seconds per web request slice
        'cron_time_budget' => 40,  // seconds per scheduler slice
        // Table data that is never dumped (structure is).
        'skip_data' => ['cache', 'cache_locks', 'sessions'],
        's3_multipart_threshold' => 16 * 1024 * 1024,
        's3_part_size' => 8 * 1024 * 1024,
    ],

    'update' => [
        'directory' => storage_path('app/private/updates'),
        'max_package_mb' => 256,
        // Top-level payload paths an update may write to. Everything else is rejected.
        'allowed_roots' => ['app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources', 'routes', 'vendor', 'scripts', 'docs'],
        'allowed_files' => ['artisan', 'composer.json', 'composer.lock', 'CHANGELOG.md', 'README.md', 'README-INSTALARE.txt'],
        // Never written or removed by an update, even inside an allowed root.
        'forbidden' => [
            '.env', 'storage', 'bootstrap/cache', 'public/storage', 'public/uploads', 'public/.htaccess',
            'public/app-path.php', 'public/emergency-rollback.token', 'database/database.sqlite',
        ],
        'files_per_step' => 1500,
        'keep_snapshots' => 2,
    ],

    'cron' => [
        'heartbeat_retention_hours' => 48,
        'frequent_retention_hours' => 48, // successful runs of every-minute tasks
        'runs_retention_days' => 30,
        'web_time_limit' => 45,
    ],

    'pwa' => [
        'name' => 'Plastic and Glass CRM',
        'short_name' => 'P&G CRM',
        'theme_color' => '#111827',
        'background_color' => '#111827',
        'icons_path' => 'pwa/icons',
    ],

];
