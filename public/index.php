<?php

/*
 * Front controller.
 *
 * Works in three document-root layouts (see docs/INSTALLATION_CPANEL.md):
 *  A. the domain's document root points at <app>/public            → application = parent directory;
 *  B. the contents of public/ were copied into public_html and the application lives outside it
 *     (public_html/app-path.php returns its path, or a sibling "plasticandglass-app" is auto-detected);
 *  C. the whole project sits inside public_html and the root .htaccess rewrites into public/.
 *
 * Kept free of modern syntax so that an outdated PHP version gets a readable message, not a parse error.
 */

define('LARAVEL_START', microtime(true));

$pgBase = null;
$pgCandidates = array();

if (is_file(__DIR__.'/app-path.php')) {
    $pgCustom = require __DIR__.'/app-path.php';

    if (is_string($pgCustom) && $pgCustom !== '') {
        $pgCandidates[] = $pgCustom;
    }
}

$pgCandidates[] = dirname(__DIR__);
$pgCandidates[] = dirname(__DIR__).'/plasticandglass-app';
$pgCandidates[] = dirname(dirname(__DIR__)).'/plasticandglass-app';

foreach ($pgCandidates as $pgCandidate) {
    $pgCandidate = rtrim($pgCandidate, '/\\');

    if (is_file($pgCandidate.'/bootstrap/app.php') && is_file($pgCandidate.'/app/Platform/Install/Preboot.php')) {
        $pgBase = $pgCandidate;
        break;
    }
}

if ($pgBase === null) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('Retry-After: 300');
    echo '<!DOCTYPE html><html lang="ro"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Aplicația nu a fost găsită</title></head>'
        .'<body style="font-family:system-ui,sans-serif;max-width:640px;margin:10vh auto;padding:0 16px;line-height:1.5">'
        .'<h1 style="font-size:1.3rem">Aplicația nu a fost găsită</h1>'
        .'<p>Fișierele publice au fost încărcate, dar directorul aplicației nu a fost găsit. Dacă aplicația este în afara directorului public, '
        .'creați lângă acest fișier un „app-path.php” care returnează calea ei (vedeți docs/INSTALLATION_CPANEL.md, varianta B).</p></body></html>';
    exit;
}

require_once $pgBase.'/app/Platform/Install/Preboot.php';

$pgProblem = \App\Platform\Install\Preboot::check($pgBase);

if ($pgProblem !== null) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('Retry-After: 300');
    header('X-Robots-Tag: noindex');
    echo \App\Platform\Install\Preboot::render($pgProblem);
    exit;
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $pgBase.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require $pgBase.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var \Illuminate\Foundation\Application $app */
$app = require_once $pgBase.'/bootstrap/app.php';

if (realpath($pgBase.'/public') !== realpath(__DIR__)) {
    $app->usePublicPath(__DIR__);
}

$app->handleRequest(\Illuminate\Http\Request::capture());
