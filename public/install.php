<?php

/**
 * WatNexus installer & command console.
 *
 * Runs Artisan commands from the browser on hosting without SSH, in the
 * same PHP process (no shell_exec needed), so every command the app has is
 * available, including WatNexus's own (billing:*, whatsapp:*, watnexus:*).
 *
 * Security layers (all must pass):
 *  1. Off unless INSTALLER_PASSWORD (16+ chars, or a bcrypt/argon hash) is in .env. Otherwise a plain 404.
 *  2. Optional IP allow-list: INSTALLER_ALLOWED_IPS=1.2.3.4,5.6.7.8 (others get a 404).
 *  3. HTTPS required when APP_ENV=production.
 *  4. Password + optional authenticator-app code (INSTALLER_TOTP_SECRET).
 *  5. Brute-force lockout: 5 failures per IP → 15 min; 20 in total → 1 hour.
 *  6. Time window: closes INSTALLER_TTL_MINUTES (default 60) after the first login.
 *     To open it again, change INSTALLER_PASSWORD.
 *  7. Session bound to IP + browser, 15-minute idle timeout, CSRF token on every call.
 *  8. Destructive commands need a typed confirmation; long-running/interactive ones are blocked.
 *  9. Every login and command is written to storage/logs/installer.log.
 *
 * When you're done: remove INSTALLER_PASSWORD from .env.
 */

declare(strict_types=1);
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\Console\Output\BufferedOutput;

error_reporting(E_ALL);
ini_set('display_errors', '0');

define('WN_BASE', dirname(__DIR__));
define('WN_STATE', WN_BASE.'/storage/framework/installer-state.json');
define('WN_LOG', WN_BASE.'/storage/logs/installer.log');

/* ---------------------------------------------------------------------
 | Helpers that work before Laravel is installed
 * ------------------------------------------------------------------- */

/** Read KEY=value pairs from .env without Laravel. */
function wn_env(): array
{
    static $env;
    if ($env !== null) {
        return $env;
    }
    $env = [];
    foreach (@file(WN_BASE.'/.env', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)\s*$/', $line, $m)) {
            $value = trim($m[2]);
            if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) {
                // Quoted: take what's inside the quotes, ignore anything after.
                $end = strpos($value, $value[0], 1);
                $value = $end === false ? substr($value, 1) : substr($value, 1, $end - 1);
            } else {
                // Unquoted: " # ..." starts a comment, as in Laravel's .env parser.
                $value = trim((string) preg_replace('/(^|\s+)#.*$/', '', $value));
            }
            $env[$m[1]] = $value;
        }
    }

    return $env;
}

function wn_setting(string $key, string $default = ''): string
{
    return (string) (wn_env()[$key] ?? $default);
}

function wn_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function wn_log(string $message): void
{
    @file_put_contents(WN_LOG, sprintf("[%s] %s %s\n", date('c'), wn_ip(), $message), FILE_APPEND | LOCK_EX);
}

function wn_state(?array $write = null): array
{
    if ($write !== null) {
        @file_put_contents(WN_STATE, json_encode($write), LOCK_EX);
        @chmod(WN_STATE, 0600);

        return $write;
    }

    $state = json_decode((string) @file_get_contents(WN_STATE), true);

    return is_array($state) ? $state : [];
}

function wn_not_found(): never
{
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><title>404 Not Found</title><h1>Not Found</h1>';
    exit;
}

function wn_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/** RFC 6238 TOTP (30 s, 6 digits, SHA-1), ±1 step. */
function wn_totp_valid(string $secret, string $code): bool
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $secret))) as $char) {
        $bits .= str_pad(decbin(strpos($alphabet, $char)), 5, '0', STR_PAD_LEFT);
    }
    $key = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $key .= chr(bindec($byte));
        }
    }
    if ($key === '' || ! preg_match('/^\d{6}$/', $code)) {
        return false;
    }
    $step = intdiv(time(), 30);
    for ($i = -1; $i <= 1; $i++) {
        $hash = hash_hmac('sha1', pack('J', $step + $i), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = (unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF) % 1000000;
        if (hash_equals(str_pad((string) $value, 6, '0', STR_PAD_LEFT), $code)) {
            return true;
        }
    }

    return false;
}

function wn_random_base32(int $length = 32): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $alphabet[random_int(0, 31)];
    }

    return $out;
}

/* ---------------------------------------------------------------------
 | Layer 1-3: is the installer open to this request at all?
 * ------------------------------------------------------------------- */

$password = wn_setting('INSTALLER_PASSWORD');
$isHash = (bool) preg_match('/^\$(2y|2a|argon2i|argon2id)\$/', $password);

if ($password === '' || (! $isHash && strlen($password) < 16)) {
    wn_not_found();
}

$allowedIps = array_filter(array_map('trim', explode(',', wn_setting('INSTALLER_ALLOWED_IPS'))));
if ($allowedIps && ! in_array(wn_ip(), $allowedIps, true)) {
    wn_not_found();
}

$https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['SERVER_PORT'] ?? '') === '443'
    || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
if (wn_setting('APP_ENV') === 'production' && ! $https && wn_setting('INSTALLER_ALLOW_HTTP') !== 'true') {
    http_response_code(403);
    exit('The installer only works over https.');
}

header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'");

/* ---------------------------------------------------------------------
 | Layer 5-6: lockout and time window (state survives restarts)
 * ------------------------------------------------------------------- */

$fingerprint = hash('sha256', $password.'|'.wn_setting('INSTALLER_TOTP_SECRET'));
$state = wn_state();
if (($state['fingerprint'] ?? null) !== $fingerprint) {
    // New password = new window.
    $state = wn_state(['fingerprint' => $fingerprint, 'first_login_at' => null, 'fails' => [], 'locked_until' => 0]);
}

$ttlMinutes = max(5, (int) (wn_setting('INSTALLER_TTL_MINUTES') ?: 60));
$closesAt = $state['first_login_at'] ? $state['first_login_at'] + $ttlMinutes * 60 : null;

if ($closesAt && time() > $closesAt) {
    http_response_code(410);
    exit('The installer window has closed. To open it again, set a new INSTALLER_PASSWORD in .env.');
}

$now = time();
$state['fails'] = array_filter(
    array_map(fn ($times) => array_values(array_filter($times, fn ($t) => $t > $now - 3600)), $state['fails'] ?? []),
);
$ipFails = count(array_filter($state['fails'][wn_ip()] ?? [], fn ($t) => $t > $now - 900));
$totalFails = array_sum(array_map('count', $state['fails']));
$lockedUntil = max((int) ($state['locked_until'] ?? 0), $ipFails >= 5 ? max($state['fails'][wn_ip()]) + 900 : 0);
$locked = $lockedUntil > $now || $totalFails >= 20;

/* ---------------------------------------------------------------------
 | Layer 7: session
 * ------------------------------------------------------------------- */

session_name('wn_installer');
session_set_cookie_params(['lifetime' => 0, 'path' => '/install.php', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
session_start();

$binding = hash('sha256', wn_ip().'|'.($_SERVER['HTTP_USER_AGENT'] ?? ''));
$authed = ! empty($_SESSION['wn_ok'])
    && hash_equals((string) ($_SESSION['wn_bind'] ?? ''), $binding)
    && ($_SESSION['wn_fp'] ?? '') === $fingerprint
    && ($now - (int) ($_SESSION['wn_last'] ?? 0)) < 900;

if (! $authed && ! empty($_SESSION['wn_ok'])) {
    $_SESSION = [];
    session_regenerate_id(true);
}

$_SESSION['wn_csrf'] ??= bin2hex(random_bytes(32));
$totpSecret = wn_setting('INSTALLER_TOTP_SECRET');
$loginError = null;

// Log in
if (($_POST['action'] ?? '') === 'login') {
    if ($locked) {
        $loginError = 'Too many failed attempts. Try again later.';
    } elseif (! hash_equals($_SESSION['wn_csrf'], (string) ($_POST['csrf'] ?? ''))) {
        $loginError = 'Your session expired. Please try again.';
    } else {
        $given = (string) ($_POST['password'] ?? '');
        $ok = $isHash ? password_verify($given, $password) : hash_equals($password, $given);
        if ($ok && $totpSecret !== '') {
            $ok = wn_totp_valid($totpSecret, trim((string) ($_POST['code'] ?? '')));
        }

        if ($ok) {
            session_regenerate_id(true);
            $_SESSION['wn_ok'] = true;
            $_SESSION['wn_bind'] = $binding;
            $_SESSION['wn_fp'] = $fingerprint;
            $_SESSION['wn_last'] = $now;
            $_SESSION['wn_csrf'] = bin2hex(random_bytes(32));
            $state['first_login_at'] ??= $now;
            $state['fails'][wn_ip()] = [];
            wn_state($state);
            wn_log('login ok');
            header('Location: install.php');
            exit;
        }

        $state['fails'][wn_ip()][] = $now;
        if (array_sum(array_map('count', $state['fails'])) >= 20) {
            $state['locked_until'] = $now + 3600;
        }
        wn_state($state);
        wn_log('login FAILED');
        usleep(random_int(400000, 1200000));
        $loginError = 'Wrong password'.($totpSecret !== '' ? ' or code' : '').'.';
    }
}

if (($_GET['logout'] ?? '') === '1' && $authed && hash_equals($_SESSION['wn_csrf'], (string) ($_GET['csrf'] ?? ''))) {
    wn_log('logout');
    $_SESSION = [];
    session_destroy();
    header('Location: install.php');
    exit;
}

/* ---------------------------------------------------------------------
 | API (logged in only)
 * ------------------------------------------------------------------- */

const WN_BLOCKED = [
    // Interactive or never-ending: they would hang the web request.
    'tinker', 'serve', 'queue:work', 'queue:listen', 'schedule:work', 'pail', 'horizon', 'reverb:start',
    'octane:start', 'octane:frankenphp', 'octane:roadrunner', 'octane:swoole', 'install:api', 'install:broadcasting',
    'db', 'docs', 'completion', '_complete',
];

const WN_DESTRUCTIVE = [
    'migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'db:wipe', 'key:generate',
    'model:prune', 'queue:flush', 'queue:clear', 'permission:create-role', 'down',
];

const WN_CONFIRM_PHRASE = 'yes, I understand';

function wn_laravel()
{
    static $kernel;
    if ($kernel) {
        return $kernel;
    }
    if (! is_file(WN_BASE.'/vendor/autoload.php')) {
        throw new RuntimeException('Dependencies are not installed. Run "composer install" first.');
    }
    if (! is_file(WN_BASE.'/.env')) {
        throw new RuntimeException('.env is missing.');
    }
    if (! defined('LARAVEL_START')) {
        define('LARAVEL_START', microtime(true));
    }
    $_SERVER['argv'] ??= ['artisan'];
    require_once WN_BASE.'/vendor/autoload.php';
    $app = require WN_BASE.'/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();

    return $kernel;
}

/** @return array<int, string> */
function wn_tokens(string $line): array
{
    preg_match_all('/"((?:\\\\.|[^"\\\\])*)"|\'([^\']*)\'|(\S+)/', $line, $m, PREG_SET_ORDER);

    return array_map(fn ($t) => isset($t[3]) && $t[3] !== '' ? $t[3] : (($t[2] ?? '') !== '' ? $t[2] : stripcslashes($t[1])), $m);
}

function wn_run_artisan(string $line, string $confirm): array
{
    $tokens = wn_tokens(trim(preg_replace('/^(php\s+)?artisan\s+/', '', trim($line))));
    $name = $tokens[0] ?? '';

    if ($name === '' || ! preg_match('/^[a-z0-9:_\-]+$/i', $name)) {
        return ['ok' => false, 'output' => 'Type an Artisan command, e.g. migrate --force'];
    }
    if (in_array($name, WN_BLOCKED, true)) {
        return ['ok' => false, 'output' => "\"{$name}\" is interactive or runs forever, so it can't run from the browser. Use the scheduler/cron or SSH for it."];
    }

    $kernel = wn_laravel();
    $commands = $kernel->all();
    if (! isset($commands[$name])) {
        $close = array_filter(array_keys($commands), fn ($c) => levenshtein($c, $name) <= 3 || str_contains($c, $name));

        return ['ok' => false, 'output' => "Command \"{$name}\" not found.".($close ? ' Did you mean: '.implode(', ', array_slice($close, 0, 6)).'?' : '')];
    }

    $destructive = in_array($name, WN_DESTRUCTIVE, true)
        || ($name === 'db:seed' && wn_setting('APP_ENV') === 'production')
        || ($name === 'migrate' && in_array('--seed', $tokens, true) && wn_setting('APP_ENV') === 'production');
    // Regenerating an existing APP_KEY makes saved WhatsApp tokens unreadable.
    if ($name === 'key:generate' && wn_setting('APP_KEY') === '') {
        $destructive = false;
    }

    if ($destructive && $confirm !== WN_CONFIRM_PHRASE) {
        return ['ok' => false, 'needs_confirm' => true, 'output' => match ($name) {
            'key:generate' => 'APP_KEY is already set. A new key makes saved WhatsApp tokens, sessions and encrypted data unreadable.',
            'migrate:fresh', 'db:wipe', 'migrate:reset' => 'This DELETES ALL DATA in the database.',
            'migrate:rollback', 'migrate:refresh' => 'This undoes migrations and can delete data.',
            'down' => 'This takes the site offline for everyone.',
            default => 'This command can change or delete data.',
        }];
    }

    // Dangerous commands were confirmed above, so answer Laravel's
    // "are you sure? (production)" prompt that a browser can't show.
    $definition = $commands[$name]->getDefinition();
    if ($definition->hasOption('force') && ! in_array('--force', $tokens, true)) {
        $tokens[] = '--force';
    }
    $tokens[] = '--no-interaction';

    @set_time_limit(600);
    @ignore_user_abort(true);
    $output = new BufferedOutput;

    $started = microtime(true);
    try {
        $status = $kernel->call($name, wn_parse_args($definition, array_slice($tokens, 1)), $output);
    } catch (Throwable $e) {
        $status = 1;
        $output->writeln(get_class($e).': '.$e->getMessage());
    }

    $shown = 'php artisan '.implode(' ', array_map(fn ($t) => preg_match('/\s/', $t) ? escapeshellarg($t) : $t, $tokens));
    wn_log(sprintf('%s → exit %d (%.1fs)', $shown, $status, microtime(true) - $started));

    return ['ok' => $status === 0, 'command' => $shown, 'exit' => $status, 'output' => rtrim($output->fetch()) ?: '(no output)'];
}

/** Turn ["--seed", "--class=X", "arg"] into Artisan::call parameters. */
function wn_parse_args($definition, array $tokens): array
{
    $params = [];
    $arguments = array_values(array_filter($definition->getArguments(), fn ($a) => $a->getName() !== 'command'));
    $position = 0;

    foreach ($tokens as $token) {
        if (str_starts_with($token, '--')) {
            [$key, $value] = array_pad(explode('=', substr($token, 2), 2), 2, null);
            if (! $definition->hasOption($key) && ! in_array($key, ['no-interaction', 'no-ansi', 'ansi', 'quiet', 'verbose', 'env'], true)) {
                throw new InvalidArgumentException("Unknown option --{$key}");
            }
            if ($value === null) {
                $params['--'.$key] = true;
            } elseif ($definition->hasOption($key) && $definition->getOption($key)->isArray()) {
                $params['--'.$key][] = $value;
            } else {
                $params['--'.$key] = $value;
            }
        } elseif (preg_match('/^-[a-zA-Z]$/', $token)) {
            $option = $definition->hasShortcut(substr($token, 1)) ? $definition->getOptionForShortcut(substr($token, 1)) : null;
            if ($option) {
                $params['--'.$option->getName()] = true;
            }
        } else {
            $argument = $arguments[$position] ?? null;
            if (! $argument) {
                throw new InvalidArgumentException("Unexpected argument \"{$token}\"");
            }
            if ($argument->isArray()) {
                $params[$argument->getName()][] = $token;
            } else {
                $params[$argument->getName()] = $token;
                $position++;
            }
        }
    }

    return $params;
}

define('WN_COMPOSER_LOG', WN_BASE.'/storage/logs/installer-composer.log');
const WN_COMPOSER_DONE = '__WN_COMPOSER_EXIT__';

/** Remove cached service/package lists so stale entries (e.g. removed packages) can't break package:discover. */
function wn_clear_bootstrap_cache(): array
{
    $removed = [];
    foreach (array_merge(['packages.php', 'services.php', 'config.php', 'events.php'], array_map('basename', glob(WN_BASE.'/bootstrap/cache/routes-*.php') ?: [])) as $file) {
        if (is_file($path = WN_BASE.'/bootstrap/cache/'.$file) && @unlink($path)) {
            $removed[] = $file;
        }
    }

    return $removed;
}

/**
 * Start Composer in the background and return at once. The browser polls
 * wn_composer_status() for live output, so slow installs no longer hit the
 * web server's request timeout.
 */
function wn_run_composer(string $sub): array
{
    $allowed = [
        // --prefer-dist downloads release zips instead of cloning every package's git history.
        'install' => ['install', '--no-dev', '--prefer-dist', '--optimize-autoloader', '--no-interaction', '--no-progress', '--no-ansi'],
        'dump-autoload' => ['dump-autoload', '--optimize', '--no-dev', '--no-interaction', '--no-ansi'],
    ];
    if (! isset($allowed[$sub])) {
        return ['ok' => false, 'output' => 'Unknown composer action.'];
    }
    if (! function_exists('proc_open')) {
        return ['ok' => false, 'output' => 'proc_open is disabled on this server, so Composer can\'t run from the browser. Use "Upload vendor.zip" below instead.'];
    }
    if (wn_composer_status()['running']) {
        return ['ok' => false, 'output' => 'Composer is already running. Wait for it to finish.'];
    }

    $php = wn_setting('INSTALLER_PHP_BINARY') ?: (is_executable(PHP_BINDIR.'/php') ? PHP_BINDIR.'/php' : 'php');
    $composer = wn_setting('INSTALLER_COMPOSER_PATH');
    $cmd = match (true) {
        $composer !== '' && str_ends_with($composer, '.phar') => [$php, '-d', 'memory_limit=-1', $composer],
        $composer !== '' => [$composer],
        is_file(WN_BASE.'/composer.phar') => [$php, '-d', 'memory_limit=-1', WN_BASE.'/composer.phar'],
        default => ['composer'],
    };
    $cmd = array_merge($cmd, $allowed[$sub]);

    $cleared = wn_clear_bootstrap_cache();
    @mkdir(WN_BASE.'/storage/framework/composer/cache', 0775, true);
    $env = [
        'COMPOSER_HOME' => WN_BASE.'/storage/framework/composer',
        'COMPOSER_CACHE_DIR' => WN_BASE.'/storage/framework/composer/cache', // kept between runs: later installs reuse downloads
        'COMPOSER_MEMORY_LIMIT' => '-1',
        'COMPOSER_PROCESS_TIMEOUT' => '0',
        'COMPOSER_NO_INTERACTION' => '1',
        'COMPOSER_ALLOW_SUPERUSER' => '1',
        'HOME' => WN_BASE.'/storage/framework',
        'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
    ];
    $exports = implode(' ', array_map(fn ($k, $v) => $k.'='.escapeshellarg($v), array_keys($env), $env));
    $log = escapeshellarg(WN_COMPOSER_LOG);
    $line = implode(' ', array_map('escapeshellarg', $cmd));
    $script = 'cd '.escapeshellarg(WN_BASE).' && ( env '.$exports.' '.$line.' ; echo "'.WN_COMPOSER_DONE.'$?" ) > '.$log.' 2>&1';

    file_put_contents(WN_COMPOSER_LOG, '$ composer '.implode(' ', $allowed[$sub]).PHP_EOL.($cleared ? 'Cleared old bootstrap cache: '.implode(', ', $cleared).PHP_EOL : ''));
    $detach = trim((string) @shell_exec('command -v setsid 2>/dev/null')) !== '' ? 'setsid ' : '';
    $process = @proc_open(['sh', '-c', 'nohup '.$detach.'sh -c '.escapeshellarg($script).' > /dev/null 2>&1 &'], [], $pipes, WN_BASE);
    if (! is_resource($process)) {
        return ['ok' => false, 'output' => 'Could not start Composer. Set INSTALLER_COMPOSER_PATH in .env to the composer binary or composer.phar, or use "Upload vendor.zip".'];
    }
    proc_close($process);
    wn_state(['composer_started_at' => time()] + wn_state());
    wn_log('composer '.$sub.' started in background');

    return ['ok' => true, 'started' => true, 'output' => 'Composer started. Output appears below as it runs (usually 1–5 minutes).'];
}

function wn_composer_status(): array
{
    $log = is_file(WN_COMPOSER_LOG) ? (string) file_get_contents(WN_COMPOSER_LOG) : '';
    $done = preg_match('/'.WN_COMPOSER_DONE.'(\d+)/', $log, $m) === 1;
    $started = (int) (wn_state()['composer_started_at'] ?? 0);
    // A run that never reported back within 30 minutes was killed by the host.
    $running = $log !== '' && ! $done && $started > time() - 1800;
    $output = trim(preg_replace('/'.WN_COMPOSER_DONE.'\d+/', '', $log));

    return [
        'ok' => $done ? (int) $m[1] === 0 : null,
        'running' => $running,
        'done' => $done,
        'exit' => $done ? (int) $m[1] : null,
        'seconds' => $started ? time() - $started : null,
        'output' => strlen($output) > 12000 ? '…'.substr($output, -12000) : $output,
    ];
}

/** Replace vendor/ with an uploaded vendor.zip (built elsewhere with composer install --no-dev). */
function wn_vendor_upload(array $file): array
{
    if (! class_exists(ZipArchive::class)) {
        return ['ok' => false, 'output' => 'The PHP zip extension is not enabled, so the zip can\'t be opened here. Extract it with cPanel File Manager instead.'];
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $limit = ini_get('upload_max_filesize');

        return ['ok' => false, 'output' => match ($file['error'] ?? null) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "The file is larger than this server allows ({$limit}). Raise upload_max_filesize and post_max_size in cPanel → MultiPHP INI Editor, or extract the zip with File Manager.",
            UPLOAD_ERR_NO_FILE => 'Choose a vendor.zip file first.',
            default => 'Upload failed (error '.($file['error'] ?? '?').').',
        }];
    }

    $zip = new ZipArchive;
    if ($zip->open($file['tmp_name']) !== true) {
        return ['ok' => false, 'output' => 'That file is not a valid zip.'];
    }
    // The zip must contain vendor/autoload.php at its root, and nothing outside vendor/.
    if ($zip->locateName('vendor/autoload.php') === false) {
        $zip->close();

        return ['ok' => false, 'output' => 'The zip must contain a "vendor" folder with vendor/autoload.php inside.'];
    }
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        if (! str_starts_with($name, 'vendor/') || str_contains($name, '..')) {
            $zip->close();

            return ['ok' => false, 'output' => "Refusing to extract: unexpected path \"{$name}\" in the zip."];
        }
    }

    @set_time_limit(600);
    $tmp = WN_BASE.'/storage/framework/vendor-upload-'.bin2hex(random_bytes(4));
    if (! @mkdir($tmp, 0775, true) || ! $zip->extractTo($tmp)) {
        $zip->close();

        return ['ok' => false, 'output' => 'Could not extract the zip (check free disk space and that storage/ is writable).'];
    }
    $count = $zip->numFiles;
    $zip->close();

    $old = WN_BASE.'/vendor-old-'.date('YmdHis');
    if (is_dir(WN_BASE.'/vendor') && ! @rename(WN_BASE.'/vendor', $old)) {
        return ['ok' => false, 'output' => 'Could not move the current vendor folder aside. Check folder permissions.'];
    }
    if (! @rename($tmp.'/vendor', WN_BASE.'/vendor')) {
        is_dir($old) && @rename($old, WN_BASE.'/vendor');

        return ['ok' => false, 'output' => 'Could not put the new vendor folder in place; the old one was restored.'];
    }
    @rmdir($tmp);
    $cleared = wn_clear_bootstrap_cache();
    wn_log("vendor.zip installed ({$count} files)");

    return ['ok' => true, 'output' => "Installed vendor/ from the zip ({$count} files).".($cleared ? ' Cleared old bootstrap cache: '.implode(', ', $cleared).'.' : '')
        .(is_dir($old) ? ' The previous folder was kept as '.basename($old).'/ — delete it once the site works.' : '').' Now run "Update" to migrate and rebuild caches.'];
}

function wn_checks(): array
{
    $writable = fn ($p) => is_dir(WN_BASE.'/'.$p) && is_writable(WN_BASE.'/'.$p);
    $checks = [
        ['PHP '.PHP_VERSION, version_compare(PHP_VERSION, '8.2.0', '>='), 'WatNexus needs PHP 8.2 or newer.'],
    ];
    foreach (['pdo', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'json', 'bcmath', 'fileinfo', 'curl', 'intl', 'zip', 'gd'] as $ext) {
        $checks[] = ["ext-{$ext}", extension_loaded($ext), "Enable the {$ext} PHP extension."];
    }
    $checks[] = ['storage/ writable', $writable('storage'), 'Make storage/ writable (775).'];
    $checks[] = ['bootstrap/cache/ writable', $writable('bootstrap/cache'), 'Make bootstrap/cache/ writable (775).'];
    $checks[] = ['vendor/ installed', is_file(WN_BASE.'/vendor/autoload.php'), 'Run Composer install.'];
    $checks[] = ['APP_KEY set', wn_setting('APP_KEY') !== '', 'Run key:generate.'];
    $checks[] = ['APP_DEBUG off', wn_setting('APP_ENV') !== 'production' || in_array(strtolower(wn_setting('APP_DEBUG')), ['false', '0', ''], true), 'Set APP_DEBUG=false in production.'];
    $checks[] = ['public/storage link', is_link(__DIR__.'/storage') || is_dir(__DIR__.'/storage'), 'Run storage:link.'];
    $checks[] = ['Built assets (public/build)', is_file(__DIR__.'/build/manifest.json'), 'Upload public/build or run npm run build.'];
    $checks[] = ['proc_open (for Composer)', function_exists('proc_open'), 'Optional. Without it, use "Upload vendor.zip".'];
    $unzip = function_exists('shell_exec') && trim((string) @shell_exec('command -v unzip 2>/dev/null')) !== '';
    $checks[] = ['Composer can download zips', extension_loaded('zip') || $unzip, 'Without the zip extension or the unzip command, Composer clones every package with git, which is very slow. Enable ext-zip or use "Upload vendor.zip".'];
    $checks[] = ['vendor/ matches composer.lock', wn_vendor_in_sync(), 'Packages are out of date: run composer install, or upload a vendor.zip built from the same composer.lock.'];

    return array_map(fn ($c) => ['label' => $c[0], 'ok' => (bool) $c[1], 'fix' => $c[2]], $checks);
}

/** Compare the packages composer.lock wants with those installed in vendor/. */
function wn_vendor_in_sync(): bool
{
    $lock = json_decode((string) @file_get_contents(WN_BASE.'/composer.lock'), true);
    $installed = json_decode((string) @file_get_contents(WN_BASE.'/vendor/composer/installed.json'), true);
    if (! is_array($lock) || ! is_array($installed)) {
        return false;
    }
    $want = array_column($lock['packages'] ?? [], 'version', 'name');
    $have = array_column($installed['packages'] ?? $installed, 'version', 'name');
    foreach ($want as $name => $version) {
        if (($have[$name] ?? null) !== $version) {
            return false;
        }
    }

    return true;
}

function wn_command_list(): array
{
    try {
        $list = [];
        foreach (wn_laravel()->all() as $name => $command) {
            if ($command->isHidden() || $name === '_complete') {
                continue;
            }
            $list[] = [
                'name' => $name,
                'description' => $command->getDescription(),
                'blocked' => in_array($name, WN_BLOCKED, true),
                'destructive' => in_array($name, WN_DESTRUCTIVE, true),
                'usage' => $command->getSynopsis(true),
            ];
        }
        usort($list, fn ($a, $b) => strcmp($a['name'], $b['name']));

        return $list;
    } catch (Throwable $e) {
        return [];
    }
}

function wn_set_super_admin(string $email, string $name, string $pass): array
{
    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'output' => 'Enter a valid email address.'];
    }
    if (strlen($pass) < 12) {
        return ['ok' => false, 'output' => 'Use a password of at least 12 characters.'];
    }
    wn_laravel();
    $role = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    $user = User::firstOrNew(['email' => strtolower($email)]);
    $created = ! $user->exists;
    $user->name = $name !== '' ? $name : ($user->name ?: 'Super Admin');
    $user->password = Hash::make($pass);
    $user->email_verified_at ??= now();
    $user->save();
    $user->assignRole($role);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    wn_log(($created ? 'created' : 'updated').' super admin '.$user->email);

    return ['ok' => true, 'output' => ($created ? 'Created' : 'Updated')." super admin {$user->email}. Sign in at /super-admin."];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && str_starts_with((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data') && ($_POST['type'] ?? '') === 'vendor_zip') {
    if (! $authed) {
        wn_json(['ok' => false, 'output' => 'Your installer session ended. Reload the page and sign in again.', 'logout' => true], 401);
    }
    if (! hash_equals($_SESSION['wn_csrf'], (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
        wn_json(['ok' => false, 'output' => 'Security token mismatch. Reload the page.'], 419);
    }
    $_SESSION['wn_last'] = $now;
    session_write_close();
    try {
        wn_json(wn_vendor_upload($_FILES['file'] ?? []));
    } catch (Throwable $e) {
        wn_log('error: '.$e->getMessage());
        wn_json(['ok' => false, 'output' => $e->getMessage()]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_SERVER['CONTENT_TYPE'] ?? '') === 'application/json') {
    if (! $authed) {
        wn_json(['ok' => false, 'output' => 'Your installer session ended. Reload the page and sign in again.', 'logout' => true], 401);
    }
    if (! hash_equals($_SESSION['wn_csrf'], (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
        wn_json(['ok' => false, 'output' => 'Security token mismatch. Reload the page.'], 419);
    }
    $_SESSION['wn_last'] = $now;
    $body = json_decode((string) file_get_contents('php://input'), true) ?: [];
    session_write_close(); // don't block other requests during long commands

    try {
        wn_json(match ($body['type'] ?? '') {
            'artisan' => wn_run_artisan((string) ($body['command'] ?? ''), (string) ($body['confirm'] ?? '')),
            'composer' => wn_run_composer((string) ($body['command'] ?? '')),
            'composer_status' => wn_composer_status(),
            'checks' => ['ok' => true, 'checks' => wn_checks()],
            'commands' => ['ok' => true, 'commands' => wn_command_list()],
            'super_admin' => wn_set_super_admin(trim((string) ($body['email'] ?? '')), trim((string) ($body['name'] ?? '')), (string) ($body['password'] ?? '')),
            default => ['ok' => false, 'output' => 'Unknown request.'],
        });
    } catch (Throwable $e) {
        wn_log('error: '.$e->getMessage());
        wn_json(['ok' => false, 'output' => $e->getMessage()]);
    }
}

if ($authed) {
    $_SESSION['wn_last'] = $now;
}

$csrf = $_SESSION['wn_csrf'];
$minutesLeft = $closesAt ? max(0, (int) ceil(($closesAt - $now) / 60)) : $ttlMinutes;
$suggestedTotp = $authed && $totpSecret === '' ? wn_random_base32() : null;
$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>WatNexus installer</title>
<style>
    :root { --bg: #0b141a; --panel: #111b21; --line: #233138; --text: #e9edef; --muted: #8696a0; --green: #25d366; --red: #f15c6d; --amber: #f5a623; }
    * { box-sizing: border-box; }
    body { margin: 0; font: 15px/1.5 system-ui, -apple-system, Segoe UI, Roboto, sans-serif; background: var(--bg); color: var(--text); }
    a { color: var(--green); }
    code, pre, input.mono { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
    .wrap { max-width: 1180px; margin: 0 auto; padding: 24px 16px 60px; }
    header { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; margin-bottom: 20px; }
    header h1 { margin: 0; font-size: 1.25rem; }
    header h1 span { color: var(--green); }
    .pill { display: inline-block; padding: 3px 10px; border-radius: 999px; background: rgba(245, 166, 35, .15); color: var(--amber); font-size: .8rem; font-weight: 600; }
    .panel { background: var(--panel); border: 1px solid var(--line); border-radius: 12px; padding: 16px; }
    .panel h2 { margin: 0 0 10px; font-size: .8rem; text-transform: uppercase; letter-spacing: .08em; color: var(--muted); }
    .grid { display: grid; grid-template-columns: 300px minmax(0, 1fr); gap: 16px; align-items: start; }
    .side { display: grid; gap: 16px; }
    .btns { display: grid; gap: 6px; }
    button, .btn { font: inherit; border: 1px solid var(--line); background: #1a262d; color: var(--text); padding: 8px 12px; border-radius: 8px; cursor: pointer; text-align: left; }
    button:hover { border-color: var(--green); }
    button.primary { background: var(--green); border-color: var(--green); color: #052e16; font-weight: 700; text-align: center; }
    button.danger:hover { border-color: var(--red); }
    button small { display: block; color: var(--muted); font-size: .78rem; }
    button:disabled { opacity: .5; cursor: wait; }
    input { font: inherit; width: 100%; padding: 10px 12px; border-radius: 8px; border: 1px solid var(--line); background: #0b141a; color: var(--text); }
    input:focus { outline: 2px solid var(--green); outline-offset: -1px; }
    label { display: grid; gap: 4px; font-size: .85rem; color: var(--muted); }
    .term { display: grid; grid-template-rows: auto minmax(360px, 60vh) auto; gap: 10px; }
    .runbar { display: flex; gap: 8px; }
    .runbar .prefix { align-self: center; color: var(--muted); white-space: nowrap; font-family: ui-monospace, monospace; }
    .runbar button { white-space: nowrap; }
    #out { margin: 0; overflow: auto; padding: 14px; background: #060b0e; border: 1px solid var(--line); border-radius: 10px; font-size: .84rem; white-space: pre-wrap; word-break: break-word; }
    #out .cmd { color: var(--green); }
    #out .err { color: var(--red); }
    #out .note { color: var(--muted); }
    .checks { list-style: none; margin: 0; padding: 0; display: grid; gap: 4px; font-size: .85rem; }
    .checks li::before { content: '✓ '; color: var(--green); font-weight: 700; }
    .checks li.bad::before { content: '✗ '; color: var(--red); }
    .checks li.bad span { display: block; color: var(--muted); font-size: .78rem; margin-left: 1.1em; }
    .muted { color: var(--muted); font-size: .85rem; }
    .login { max-width: 420px; margin: 10vh auto; display: grid; gap: 14px; }
    .error { padding: 10px 12px; border-radius: 8px; background: rgba(241, 92, 109, .12); color: var(--red); }
    .warn { padding: 10px 12px; border-radius: 8px; background: rgba(245, 166, 35, .12); color: var(--amber); font-size: .85rem; }
    #cmdlist { max-height: 360px; overflow: auto; display: grid; gap: 2px; }
    #cmdlist button { border: 0; background: transparent; padding: 5px 6px; font-size: .82rem; }
    #cmdlist button:hover { background: #1a262d; }
    #cmdlist b { font-family: ui-monospace, monospace; font-weight: 600; }
    #cmdlist .tag { font-size: .7rem; padding: 0 6px; border-radius: 4px; margin-left: 4px; }
    #cmdlist .tag.d { background: rgba(241, 92, 109, .15); color: var(--red); }
    #cmdlist .tag.b { background: rgba(134, 150, 160, .2); color: var(--muted); }
    dialog { background: var(--panel); color: var(--text); border: 1px solid var(--line); border-radius: 12px; max-width: 460px; }
    dialog::backdrop { background: rgba(0, 0, 0, .6); }
    @media (max-width: 900px) { .grid { grid-template-columns: minmax(0, 1fr); } .term { grid-template-rows: auto minmax(300px, 55vh) auto; } }
</style>
</head>
<body>
<div class="wrap">
<?php if (! $authed) { ?>
    <form class="panel login" method="post" autocomplete="off">
        <h1 style="margin:0;font-size:1.3rem">WatNexus <span style="color:var(--green)">installer</span></h1>
        <p class="muted" style="margin:0">Sign in with INSTALLER_PASSWORD from .env.</p>
        <?php if ($locked) { ?><div class="error">Too many failed attempts. Try again later.</div>
        <?php } elseif ($loginError) { ?><div class="error"><?= $h($loginError) ?></div><?php } ?>
        <input type="hidden" name="action" value="login">
        <input type="hidden" name="csrf" value="<?= $h($csrf) ?>">
        <label>Password <input type="password" name="password" required autofocus <?= $locked ? 'disabled' : '' ?>></label>
        <?php if ($totpSecret !== '') { ?>
            <label>Authenticator code <input class="mono" name="code" inputmode="numeric" pattern="\d{6}" maxlength="6" required placeholder="123 456" <?= $locked ? 'disabled' : '' ?>>
                <small>The 6-digit code from your authenticator app for the INSTALLER_TOTP_SECRET in .env. Not set one up? Clear that line in .env.</small></label>
        <?php } ?>
        <button class="primary" <?= $locked ? 'disabled' : '' ?>>Sign in</button>
        <p class="muted" style="margin:0">
            <?= $state['first_login_at'] ? 'Closes in '.$minutesLeft.' min.' : 'Opens for '.$ttlMinutes.' min after the first sign-in.' ?>
        </p>
    </form>
<?php } else { ?>
    <header>
        <h1>WatNexus <span>installer</span></h1>
        <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
            <span class="pill" title="Change INSTALLER_PASSWORD to open a new window">Closes in <span id="left"><?= $minutesLeft ?></span> min</span>
            <a href="?logout=1&amp;csrf=<?= $h($csrf) ?>">Sign out</a>
        </div>
    </header>

    <?php if ($totpSecret === '') { ?>
        <div class="warn" style="margin-bottom:16px">
            <strong>Add a second factor:</strong> put <code>INSTALLER_TOTP_SECRET=<?= $h($suggestedTotp) ?></code> in .env and add the same secret to Google Authenticator / Authy (key type: time-based).
            Sign-in will then also ask for the 6-digit code. <?= $allowedIps ? '' : 'You can also limit the installer to your IP with INSTALLER_ALLOWED_IPS='.$h(wn_ip()).'.' ?>
        </div>
    <?php } ?>

    <div class="grid">
        <div class="side">
            <div class="panel">
                <h2>Common tasks</h2>
                <div class="btns">
                    <button class="primary" data-flow="install">First install<small style="color:#064e2b">checks → key → migrate → seed → link → cache</small></button>
                    <button data-flow="update">Deploy update<small>migrate → clear → cache → restart queue</small></button>
                    <button data-run="migrate">Run migrations<small>migrate --force</small></button>
                    <button data-run="optimize:clear">Clear all caches<small>optimize:clear</small></button>
                    <button data-flow="cache">Rebuild caches<small>optimize + views</small></button>
                    <button data-run="storage:link">Storage link<small>storage:link</small></button>
                    <button data-run="watnexus:check --offline">Check setup<small>watnexus:check</small></button>
                    <button data-run="queue:restart">Restart queue workers<small>queue:restart</small></button>
                    <button data-run="queue:retry all">Retry failed jobs<small>queue:retry all</small></button>
                    <button data-run="schedule:list">Show scheduled tasks<small>schedule:list</small></button>
                </div>
            </div>

            <div class="panel">
                <h2>WatNexus</h2>
                <div class="btns">
                    <button data-run="billing:register-c2b-urls">Register M-Pesa Paybill URLs<small>billing:register-c2b-urls</small></button>
                    <button data-run="billing:check-subscriptions">Check subscriptions now<small>billing:check-subscriptions</small></button>
                    <button data-run="whatsapp:sync-templates">Sync WhatsApp templates<small>whatsapp:sync-templates</small></button>
                    <button data-run="campaigns:dispatch-scheduled">Send due campaigns<small>campaigns:dispatch-scheduled</small></button>
                    <button data-run="permissions:generate-models">Generate permissions<small>permissions:generate-models</small></button>
                    <button data-run="up">Bring site online<small>up</small></button>
                </div>
            </div>

            <div class="panel">
                <h2>Composer</h2>
                <div class="btns">
                    <button data-composer="install">composer install<small>runs in the background · 1–5 min</small></button>
                    <button data-composer="dump-autoload">composer dump-autoload<small>--optimize</small></button>
                </div>
                <form id="vendor-zip" class="btns" style="margin-top:.75rem">
                    <label>Fastest: upload vendor.zip <input name="file" type="file" accept=".zip,application/zip" required></label>
                    <button>Upload &amp; install<small>replaces vendor/ in seconds · max <?= htmlspecialchars((string) ini_get('upload_max_filesize')) ?></small></button>
                </form>
            </div>

            <div class="panel">
                <h2>Super admin account</h2>
                <form id="admin" class="btns" autocomplete="off">
                    <label>Email <input name="email" type="email" required></label>
                    <label>Name <input name="name" placeholder="Super Admin"></label>
                    <label>New password (12+ characters) <input name="password" type="password" minlength="12" required autocomplete="new-password"></label>
                    <button>Create or reset</button>
                </form>
            </div>

            <div class="panel">
                <h2>Server checks</h2>
                <ul class="checks" id="checks"><li class="note">Loading…</li></ul>
            </div>
        </div>

        <div class="term">
            <form class="runbar" id="run">
                <span class="prefix">php artisan</span>
                <input class="mono" id="cmd" list="cmds" placeholder="any command, e.g. migrate:status" autocomplete="off" spellcheck="false" autocapitalize="off">
                <datalist id="cmds"></datalist>
                <button class="primary">Run</button>
            </form>
            <pre id="out"><span class="note">Ready. Pick a task, or type any Artisan command above (Tab/↑ for history).
Production prompts are answered with --force automatically; commands that delete data ask you to confirm first.</span></pre>
            <div class="panel">
                <h2>All Artisan commands <input id="filter" placeholder="filter…" style="width:auto;display:inline-block;padding:3px 8px;margin-left:8px;font-size:.8rem"></h2>
                <div id="cmdlist" class="muted">Loading…</div>
            </div>
        </div>
    </div>

    <dialog id="confirm">
        <form method="dialog" style="display:grid;gap:12px">
            <strong id="confirm-title">Are you sure?</strong>
            <p id="confirm-text" class="muted" style="margin:0"></p>
            <label>Type <code><?= $h(WN_CONFIRM_PHRASE) ?></code> to continue <input id="confirm-input" autocomplete="off"></label>
            <div style="display:flex;gap:8px;justify-content:flex-end">
                <button value="cancel">Cancel</button>
                <button value="ok" class="primary">Run it</button>
            </div>
        </form>
    </dialog>

<script>
(() => {
    const CSRF = <?= json_encode($csrf) ?>;
    const PHRASE = <?= json_encode(WN_CONFIRM_PHRASE) ?>;
    const out = document.getElementById('out');
    const cmd = document.getElementById('cmd');
    const history = [];
    let hIndex = 0, busy = false;

    const FLOWS = {
        install: ['@checks', 'key:generate', 'migrate', 'db:seed', 'storage:link', 'optimize:clear', 'optimize', 'watnexus:check --offline'],
        update: ['migrate', 'optimize:clear', 'optimize', 'queue:restart'],
        cache: ['optimize', 'view:cache'],
    };

    function write(text, cls) {
        const span = document.createElement('span');
        if (cls) span.className = cls;
        span.textContent = text + '\n';
        out.appendChild(span);
        out.scrollTop = out.scrollHeight;
        return span;
    }

    async function api(payload) {
        const res = await fetch('install.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF },
            body: JSON.stringify(payload),
            credentials: 'same-origin',
        });
        let data;
        try { data = await res.json(); } catch { data = { ok: false, output: 'Server error (HTTP ' + res.status + '). Check storage/logs.' }; }
        if (data.logout) setTimeout(() => location.reload(), 1500);
        return data;
    }

    function setBusy(on) {
        busy = on;
        document.querySelectorAll('button').forEach(b => { if (!b.closest('dialog')) b.disabled = on; });
    }

    function askConfirm(command, reason) {
        const dialog = document.getElementById('confirm');
        document.getElementById('confirm-title').textContent = 'php artisan ' + command;
        document.getElementById('confirm-text').textContent = reason;
        const input = document.getElementById('confirm-input');
        input.value = '';
        dialog.showModal();
        return new Promise(resolve => dialog.addEventListener('close', () => resolve(dialog.returnValue === 'ok' ? input.value.trim() : null), { once: true }));
    }

    async function runArtisan(command, { skipConfirmFor = [] } = {}) {
        write('$ php artisan ' + command, 'cmd');
        let data = await api({ type: 'artisan', command });
        if (data.needs_confirm) {
            if (skipConfirmFor.includes(command.split(' ')[0])) {
                write('Skipped: ' + data.output, 'note');
                return true;
            }
            const typed = await askConfirm(command, data.output);
            if (typed === null) { write('Cancelled.', 'note'); return false; }
            if (typed !== PHRASE) { write('Confirmation text did not match. Not run.', 'err'); return false; }
            data = await api({ type: 'artisan', command, confirm: typed });
        }
        write(data.output, data.ok ? '' : 'err');
        if (data.exit !== undefined) write('exit ' + data.exit, data.ok ? 'note' : 'err');
        return data.ok;
    }

    async function runFlow(name) {
        if (busy) return;
        setBusy(true);
        write('── ' + name + ' ──', 'note');
        for (const step of FLOWS[name]) {
            if (step === '@checks') {
                const failed = await loadChecks();
                if (failed.some(c => c.label.startsWith('vendor'))) { write('Install Composer dependencies first.', 'err'); break; }
                continue;
            }
            // In "install", an existing APP_KEY must be kept, so skip instead of asking.
            const ok = await runArtisan(step, { skipConfirmFor: name === 'install' ? ['key:generate'] : [] });
            if (!ok && !['watnexus:check'].includes(step.split(' ')[0])) {
                write('Stopped at "' + step + '". Fix the error above, then continue.', 'err');
                break;
            }
        }
        write('── done ──', 'note');
        setBusy(false);
    }

    async function loadChecks() {
        const data = await api({ type: 'checks' });
        const list = document.getElementById('checks');
        list.innerHTML = '';
        (data.checks || []).forEach(c => {
            const li = document.createElement('li');
            li.className = c.ok ? '' : 'bad';
            li.textContent = c.label;
            if (!c.ok) { const s = document.createElement('span'); s.textContent = c.fix; li.appendChild(s); }
            list.appendChild(li);
        });
        return (data.checks || []).filter(c => !c.ok);
    }

    let allCommands = [];
    async function loadCommands() {
        const data = await api({ type: 'commands' });
        allCommands = data.commands || [];
        document.getElementById('cmds').innerHTML = allCommands.filter(c => !c.blocked).map(c => `<option value="${c.name}">`).join('');
        renderCommands('');
    }

    function renderCommands(filter) {
        const box = document.getElementById('cmdlist');
        const f = filter.toLowerCase();
        const items = allCommands.filter(c => !f || c.name.includes(f) || (c.description || '').toLowerCase().includes(f));
        box.innerHTML = '';
        if (!items.length) { box.textContent = allCommands.length ? 'No match.' : 'Commands appear once dependencies are installed.'; return; }
        items.forEach(c => {
            const b = document.createElement('button');
            b.type = 'button';
            b.title = c.usage;
            b.innerHTML = '<b></b><span class="tag"></span> <span class="muted"></span>';
            b.querySelector('b').textContent = c.name;
            const tag = b.querySelector('.tag');
            if (c.blocked) { tag.textContent = 'SSH only'; tag.classList.add('b'); } else if (c.destructive) { tag.textContent = 'confirm'; tag.classList.add('d'); } else tag.remove();
            b.querySelector('.muted').textContent = c.description;
            b.addEventListener('click', () => { cmd.value = c.name + ' '; cmd.focus(); });
            box.appendChild(b);
        });
    }

    document.getElementById('filter').addEventListener('input', e => renderCommands(e.target.value));

    document.getElementById('run').addEventListener('submit', async e => {
        e.preventDefault();
        const value = cmd.value.trim().replace(/^(php\s+)?artisan\s+/, '');
        if (!value || busy) return;
        history.push(value); hIndex = history.length;
        cmd.value = '';
        setBusy(true);
        await runArtisan(value);
        setBusy(false);
        cmd.focus();
    });

    cmd.addEventListener('keydown', e => {
        if (e.key === 'ArrowUp' && hIndex > 0) { cmd.value = history[--hIndex]; e.preventDefault(); }
        if (e.key === 'ArrowDown') { hIndex = Math.min(history.length, hIndex + 1); cmd.value = history[hIndex] || ''; e.preventDefault(); }
        if (e.key === 'Tab' && cmd.value) {
            const match = allCommands.find(c => !c.blocked && c.name.startsWith(cmd.value.trim()));
            if (match) { cmd.value = match.name + ' '; e.preventDefault(); }
        }
    });

    document.querySelectorAll('[data-run]').forEach(b => b.addEventListener('click', async () => {
        if (busy) return;
        setBusy(true); await runArtisan(b.dataset.run); setBusy(false);
    }));
    document.querySelectorAll('[data-flow]').forEach(b => b.addEventListener('click', () => runFlow(b.dataset.flow)));
    // Composer runs in the background; poll its log so slow installs never hit a request timeout.
    async function followComposer() {
        const box = write('', '');
        while (true) {
            await new Promise(r => setTimeout(r, 2000));
            const s = await api({ type: 'composer_status' });
            box.textContent = (s.output || '') + (s.running ? '\n… still running (' + (s.seconds || 0) + 's)' : '');
            box.className = s.done && !s.ok ? 'err' : '';
            out.scrollTop = out.scrollHeight;
            if (!s.running) {
                write(s.done ? (s.ok ? 'Composer finished in ' + s.seconds + 's.' : 'Composer failed (exit ' + s.exit + '). See the output above.') : 'Composer stopped without finishing (the host may have killed it). Try "Upload vendor.zip".', s.ok ? '' : 'err');
                return;
            }
        }
    }
    document.querySelectorAll('[data-composer]').forEach(b => b.addEventListener('click', async () => {
        if (busy) return;
        setBusy(true);
        const data = await api({ type: 'composer', command: b.dataset.composer });
        write(data.output, data.ok ? '' : 'err');
        if (data.started) await followComposer();
        setBusy(false);
        loadChecks(); loadCommands();
    }));
    document.getElementById('vendor-zip').addEventListener('submit', async e => {
        e.preventDefault();
        if (busy) return;
        setBusy(true);
        write('Uploading vendor.zip…', 'cmd');
        const form = new FormData(e.target);
        form.append('type', 'vendor_zip');
        let data;
        try {
            const res = await fetch('install.php', { method: 'POST', headers: { 'X-CSRF-Token': CSRF }, body: form, credentials: 'same-origin' });
            data = await res.json().catch(() => ({ ok: false, output: 'Server error (HTTP ' + res.status + '). The file may be larger than the server allows.' }));
        } catch (err) { data = { ok: false, output: 'Upload failed: ' + err.message }; }
        write(data.output, data.ok ? '' : 'err');
        if (data.logout) setTimeout(() => location.reload(), 1500);
        if (data.ok) e.target.reset();
        setBusy(false);
        loadChecks(); loadCommands();
    });

    document.getElementById('admin').addEventListener('submit', async e => {
        e.preventDefault();
        if (busy) return;
        const f = new FormData(e.target);
        setBusy(true);
        write('Setting super admin ' + f.get('email') + '…', 'cmd');
        const data = await api({ type: 'super_admin', email: f.get('email'), name: f.get('name'), password: f.get('password') });
        write(data.output, data.ok ? '' : 'err');
        if (data.ok) e.target.reset();
        setBusy(false);
    });

    let left = <?= (int) $minutesLeft ?>;
    setInterval(() => { left = Math.max(0, left - 1); document.getElementById('left').textContent = left; if (!left) location.reload(); }, 60000);

    loadChecks();
    loadCommands();
})();
</script>
<?php } ?>
</div>
</body>
</html>
