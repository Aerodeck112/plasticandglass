<?php

/*
|--------------------------------------------------------------------------
| Mail configuration (owned by the System module)
|--------------------------------------------------------------------------
|
| The application always sends through one of two named mailers:
|
|   - "transactional" (default): quotes, notifications, invitations, GDPR …
|   - "marketing": campaigns / newsletters
|
| Both are (re)configured at runtime from the admin settings (Sistem → Setări → E-mail) by
| App\Services\System\MailConfigurator. Until SMTP is filled in there, they use the transport below
| (MAIL_MAILER from .env, "log" by default), so nothing crashes on a fresh install: messages are
| written to storage/logs instead of being sent.
|
*/

$fallbackTransport = env('MAIL_MAILER', 'log');

$envMailer = $fallbackTransport === 'smtp'
    ? [
        'transport' => 'smtp',
        'scheme' => env('MAIL_SCHEME'),
        'host' => env('MAIL_HOST', '127.0.0.1'),
        'port' => env('MAIL_PORT', 587),
        'username' => env('MAIL_USERNAME'),
        'password' => env('MAIL_PASSWORD'),
        'timeout' => 15,
        'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
    ]
    : ['transport' => in_array($fallbackTransport, ['log', 'array', 'sendmail'], true) ? $fallbackTransport : 'log'];

if (($envMailer['transport'] ?? null) === 'sendmail') {
    $envMailer['path'] = env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i');
}

if (($envMailer['transport'] ?? null) === 'log') {
    $envMailer['channel'] = env('MAIL_LOG_CHANNEL');
}

return [

    'default' => 'transactional',

    'mailers' => [

        'transactional' => $envMailer,

        'marketing' => $envMailer,

        // Plain building blocks (also used as fall-backs by MailConfigurator).
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => 15,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

    ],

    /*
    | Global "from". Overridden at runtime per mailer from settings (mail.from_address / mail.from_name,
    | mail.marketing_from_address / mail.marketing_from_name). The .env values are only a technical fall-back.
    */
    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'no-reply@localhost'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Plastic and Glass')),
    ],

    // SMTP connect/read timeout (seconds) for mailers configured from the admin settings.
    'smtp_timeout' => 15,

];
