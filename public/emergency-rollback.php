<?php

/*
 * Plastic and Glass – EMERGENCY ROLLBACK (standalone, does not boot the application).
 *
 * Use only when an update left the site unusable AND the admin panel cannot be opened.
 * DISABLED by default: it does nothing unless the file
 *     <application>/storage/app/emergency-rollback.token
 * exists. That file is created either from Admin → Sistem → Actualizări („Activează rollback-ul de
 * urgență”, stores only a SHA-256 hash) or by hand with the File Manager (one line, a secret of at
 * least 20 characters). The token works ONCE: the file is deleted as soon as a rollback starts, and
 * also after 5 wrong attempts.
 *
 * What it does: restores the files replaced by the most recent update from its snapshot, restores the
 * database export taken right before that update (when the update had touched the database), removes
 * the framework caches and the maintenance flag. See docs/UPDATE_SYSTEM_GUIDE.md.
 */

error_reporting(0);
@ini_set('display_errors', '0');
@set_time_limit(300);

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

function pg_page($title, $bodyHtml, $status = 200)
{
    http_response_code($status);
    echo '<!DOCTYPE html><html lang="ro"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        .'<title>'.htmlspecialchars($title, ENT_QUOTES, 'UTF-8').'</title><style>body{margin:0;font-family:system-ui,-apple-system,"Segoe UI",sans-serif;background:#f3f4f6;color:#111827;line-height:1.55}'
        .'main{max-width:640px;margin:8vh auto;padding:32px;background:#fff;border:1px solid #e5e7eb;border-radius:12px}h1{font-size:1.3rem;margin:0 0 16px}'
        .'input{width:100%;box-sizing:border-box;padding:10px;border:1px solid #9ca3af;border-radius:8px;font:inherit;margin:6px 0 14px}'
        .'button{padding:10px 18px;border:0;border-radius:8px;background:#b91c1c;color:#fff;font:inherit;font-weight:600;cursor:pointer}li{margin-bottom:6px}.err{color:#b91c1c;font-weight:600}</style></head><body><main>'
        .'<h1>'.htmlspecialchars($title, ENT_QUOTES, 'UTF-8').'</h1>'.$bodyHtml.'</main></body></html>';
    exit;
}

function pg_e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// --- locate the application (same rules as index.php) ------------------------------------------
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

    if (is_file($pgCandidate.'/bootstrap/app.php') && is_file($pgCandidate.'/app/Platform/Backup/DatabaseRestorer.php')) {
        $pgBase = $pgCandidate;
        break;
    }
}

$pgTokenFile = $pgBase === null ? null : $pgBase.'/storage/app/emergency-rollback.token';

// Disabled (default): behave exactly like a missing page.
if ($pgBase === null || ! is_file($pgTokenFile) || PHP_VERSION_ID < 80100) {
    pg_page('Pagina nu a fost găsită', '<p>Pagina solicitată nu există.</p>', 404);
}

$pgStored = trim((string) file_get_contents($pgTokenFile));
$pgAttemptsFile = $pgBase.'/storage/app/emergency-rollback.attempts';

if (strlen($pgStored) < 20) {
    @unlink($pgTokenFile);
    pg_page('Pagina nu a fost găsită', '<p>Pagina solicitată nu există.</p>', 404);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    pg_page('Rollback de urgență', '<p>Această operațiune readuce aplicația la versiunea dinaintea ultimei actualizări: fișierele înlocuite și, dacă actualizarea a modificat-o, baza de date (datele introduse după actualizare se pierd).</p>'
        .'<p>Folosiți-o doar dacă panoul de administrare nu mai poate fi deschis. Codul este valabil o singură dată.</p>'
        .'<form method="post" autocomplete="off"><label for="t">Cod de urgență</label><input id="t" name="token" type="password" required minlength="20" autocomplete="off">'
        .'<label for="c">Tastați ROLLBACK pentru confirmare</label><input id="c" name="confirm" type="text" required autocomplete="off">'
        .'<button type="submit">Pornește rollback-ul</button></form>');
}

// --- token check (constant time; limited attempts) -------------------------------------------
$pgGiven = isset($_POST['token']) && is_string($_POST['token']) ? trim($_POST['token']) : '';
$pgValid = false;

if (strlen($pgGiven) >= 20 && strlen($pgGiven) <= 200) {
    if (preg_match('/^sha256:([a-f0-9]{64})$/D', $pgStored, $pgMatch)) {
        $pgValid = hash_equals($pgMatch[1], hash('sha256', $pgGiven));
    } else {
        $pgValid = hash_equals(hash('sha256', $pgStored), hash('sha256', $pgGiven));
    }
}

if (! $pgValid || ! isset($_POST['confirm']) || $_POST['confirm'] !== 'ROLLBACK') {
    if (! $pgValid) {
        $pgAttempts = (int) @file_get_contents($pgAttemptsFile) + 1;
        @file_put_contents($pgAttemptsFile, (string) $pgAttempts, LOCK_EX);

        if ($pgAttempts >= 5) {
            @unlink($pgTokenFile);
            @unlink($pgAttemptsFile);
        }

        sleep(2);
    }

    pg_page('Rollback de urgență', '<p class="err">Cod incorect sau confirmare lipsă. După 5 coduri greșite, rollback-ul de urgență se dezactivează.</p><p><a href="">Înapoi</a></p>', 403);
}

// One-time: the token is consumed BEFORE anything is changed.
@unlink($pgTokenFile);
@unlink($pgAttemptsFile);

if (is_file($pgTokenFile)) {
    pg_page('Rollback de urgență', '<p class="err">Codul nu a putut fi invalidat (fișierul nu poate fi șters), așa că operațiunea a fost oprită. Ștergeți manual fișierul storage/app/emergency-rollback.token.</p>', 500);
}

// --- find the most recent update that still has a snapshot ----------------------------------
$pgState = null;
$pgDir = null;

foreach (glob($pgBase.'/storage/app/private/updates/*/state.json') ?: array() as $pgFile) {
    $pgCandidateState = json_decode((string) file_get_contents($pgFile), true);

    if (! is_array($pgCandidateState) || ! is_file(dirname($pgFile).'/snapshot/index.json')) {
        continue;
    }

    if (in_array(isset($pgCandidateState['status']) ? $pgCandidateState['status'] : '', array('rolled_back', 'staged', 'discarded'), true) && empty($pgCandidateState['applied'])) {
        continue;
    }

    $pgWhen = max((int) (isset($pgCandidateState['finished_at']) ? $pgCandidateState['finished_at'] : 0), (int) (isset($pgCandidateState['started_at']) ? $pgCandidateState['started_at'] : 0), (int) filemtime($pgFile));

    if ($pgState === null || $pgWhen > $pgState['__when']) {
        $pgCandidateState['__when'] = $pgWhen;
        $pgState = $pgCandidateState;
        $pgDir = dirname($pgFile);
    }
}

if ($pgState === null || (isset($pgState['status']) && $pgState['status'] === 'rolled_back')) {
    pg_page('Rollback de urgență', '<p class="err">Nu există nicio actualizare cu instantaneu disponibil pentru rollback. Nu a fost modificat nimic.</p><p>Restaurați o copie de siguranță (docs/BACKUP_RESTORE_GUIDE.md).</p>', 409);
}

$pgIndex = json_decode((string) file_get_contents($pgDir.'/snapshot/index.json'), true);
$pgLog = array();
$pgErrors = array();

$pgTarget = function ($path) use ($pgBase) {
    return strpos($path, 'public/') === 0 ? __DIR__.'/'.substr($path, 7) : $pgBase.'/'.$path;
};

$pgSafe = function ($path) {
    return is_string($path) && $path !== '' && $path[0] !== '/' && strpos($path, '\\') === false && strpos($path, "\0") === false
        && ! preg_match('#(^|/)\.\.?(/|$)#', $path) && ! preg_match('#^(storage/|\.env|bootstrap/cache/)#i', $path);
};

// --- 1. files ----------------------------------------------------------------------------------
$pgRestored = 0;
$pgRemoved = 0;

foreach (isset($pgIndex['existing']) && is_array($pgIndex['existing']) ? $pgIndex['existing'] : array() as $pgPath) {
    if (! $pgSafe($pgPath) || ! is_file($pgDir.'/snapshot/files/'.$pgPath)) {
        $pgErrors[] = 'Fișier omis: '.$pgPath;

        continue;
    }

    $pgTo = $pgTarget($pgPath);

    if (! is_dir(dirname($pgTo))) {
        @mkdir(dirname($pgTo), 0755, true);
    }

    $pgTmp = $pgTo.'.pgrb-'.bin2hex(random_bytes(4));

    if (@copy($pgDir.'/snapshot/files/'.$pgPath, $pgTmp) && @rename($pgTmp, $pgTo)) {
        $pgRestored++;

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($pgTo, true);
        }
    } else {
        @unlink($pgTmp);
        $pgErrors[] = 'Fișierul nu a putut fi restaurat: '.$pgPath;
    }
}

foreach (isset($pgIndex['created']) && is_array($pgIndex['created']) ? $pgIndex['created'] : array() as $pgPath) {
    if ($pgSafe($pgPath) && is_file($pgTarget($pgPath)) && ! is_link($pgTarget($pgPath)) && @unlink($pgTarget($pgPath))) {
        $pgRemoved++;
    }
}

$pgLog[] = $pgRestored.' fișiere restaurate, '.$pgRemoved.' fișiere noi eliminate.';

// --- 2. database (only when the update had started migrating) -----------------------------------
if (! empty($pgState['migrated'])) {
    $pgSql = $pgDir.'/snapshot/database.sql';

    if (! is_file($pgSql)) {
        $pgErrors[] = 'Exportul bazei de date dinaintea actualizării lipsește – baza de date NU a fost restaurată.';
    } else {
        try {
            require_once $pgBase.'/app/Platform/Support/EnvWriter.php';
            require_once $pgBase.'/app/Platform/Backup/SqlScript.php';
            require_once $pgBase.'/app/Platform/Backup/DatabaseRestorer.php';

            $pgEnv = \App\Platform\Support\EnvWriter::parse((string) file_get_contents($pgBase.'/.env'));
            $pgDriver = isset($pgEnv['DB_CONNECTION']) ? $pgEnv['DB_CONNECTION'] : 'mysql';

            if ($pgDriver === 'sqlite') {
                $pgDbFile = isset($pgEnv['DB_DATABASE']) && $pgEnv['DB_DATABASE'] !== '' ? $pgEnv['DB_DATABASE'] : $pgBase.'/database/database.sqlite';
                $pgPdo = new PDO('sqlite:'.$pgDbFile);
            } else {
                $pgDsn = ! empty($pgEnv['DB_SOCKET'])
                    ? 'mysql:unix_socket='.$pgEnv['DB_SOCKET']
                    : 'mysql:host='.(isset($pgEnv['DB_HOST']) ? $pgEnv['DB_HOST'] : '127.0.0.1').';port='.(isset($pgEnv['DB_PORT']) && $pgEnv['DB_PORT'] !== '' ? $pgEnv['DB_PORT'] : '3306');
                $pgPdo = new PDO($pgDsn.';dbname='.(isset($pgEnv['DB_DATABASE']) ? $pgEnv['DB_DATABASE'] : '').';charset=utf8mb4',
                    isset($pgEnv['DB_USERNAME']) ? $pgEnv['DB_USERNAME'] : '', isset($pgEnv['DB_PASSWORD']) ? $pgEnv['DB_PASSWORD'] : '');
                $pgPdo->exec("SET time_zone = '+00:00'");
            }

            $pgResult = (new \App\Platform\Backup\DatabaseRestorer($pgPdo, $pgDriver))->restore($pgSql);
            $pgLog[] = 'Bază de date restaurată ('.$pgResult['statements'].' instrucțiuni).';
        } catch (Throwable $pgException) {
            // No technical details in the browser; they go to the update state file.
            $pgErrors[] = 'Restaurarea bazei de date a eșuat. Restaurați manual copia „pre-update” din storage/app/backups.';
            $pgState['emergency_db_error'] = $pgException->getMessage();
        }
    }
} else {
    $pgLog[] = 'Baza de date nu fusese modificată de actualizare – nu a fost atinsă.';
}

// --- 3. caches + maintenance -------------------------------------------------------------------
foreach (array('config.php', 'routes-v7.php', 'events.php', 'packages.php', 'services.php') as $pgCache) {
    @unlink($pgBase.'/bootstrap/cache/'.$pgCache);
}

foreach (glob($pgBase.'/storage/framework/views/*.php') ?: array() as $pgView) {
    @unlink($pgView);
}

@unlink($pgBase.'/storage/framework/maintenance.php');
@unlink($pgBase.'/storage/framework/down');

if (function_exists('opcache_reset')) {
    @opcache_reset();
}

$pgLog[] = 'Cache-urile aplicației au fost golite, modul de mentenanță a fost dezactivat.';

// --- 4. record the outcome -----------------------------------------------------------------------
unset($pgState['__when']);
$pgState['status'] = 'rolled_back';
$pgState['mode'] = 'rollback';
$pgState['rollback_reason'] = 'emergency';
$pgState['finished_at'] = time();
$pgState['log'] = isset($pgState['log']) && is_array($pgState['log']) ? $pgState['log'] : array();

foreach (array_merge(array('Rollback de urgență rulat din public/emergency-rollback.php.'), $pgLog, $pgErrors) as $pgLine) {
    $pgState['log'][] = '['.date('Y-m-d H:i:s').'] '.$pgLine;
}

@file_put_contents($pgDir.'/state.json', json_encode($pgState, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
@unlink($pgBase.'/storage/app/private/updates/current.json');

$pgHtml = '<p>Versiunea '.pg_e(isset($pgState['from_version']) ? $pgState['from_version'] : '?').' a fost readusă.</p><ul>';

foreach ($pgLog as $pgLine) {
    $pgHtml .= '<li>'.pg_e($pgLine).'</li>';
}

foreach ($pgErrors as $pgLine) {
    $pgHtml .= '<li class="err">'.pg_e($pgLine).'</li>';
}

$pgHtml .= '</ul><p>Codul de urgență a fost consumat și nu mai poate fi folosit. Deschideți site-ul și verificați panoul de administrare.</p>';

pg_page($pgErrors === array() ? 'Rollback încheiat' : 'Rollback încheiat cu avertismente', $pgHtml, 200);
