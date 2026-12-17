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
        'extensions' => ['pdo', 'mbstring', 'openssl', 'json', 'fileinfo', 'gd', 'zip', 'ctype', 'tokenizer', 'xml', 'curl'],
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

];
