<?php
/**
 * BulaoJi core bootstrap: config, session, database, helpers.
 * Every page starts with: require_once __DIR__ . '/core/bootstrap.php';  (adjust the path)
 */
declare(strict_types=1);

define('BJ_ROOT', dirname(__DIR__));
define('BJ_CORE', __DIR__);
define('BJ_SCHEMA_VERSION', 14);

// ---------------------------------------------------------------- config
$bjDefaults = require BJ_CORE . '/config.example.php';
$bjLocal = is_file(BJ_CORE . '/config.local.php') ? require BJ_CORE . '/config.local.php' : [];
$GLOBALS['BJ_CONFIG'] = array_merge($bjDefaults, is_array($bjLocal) ? $bjLocal : []);
foreach (['db_host' => 'BULAOJI_DB_HOST', 'db_name' => 'BULAOJI_DB_NAME', 'db_user' => 'BULAOJI_DB_USER', 'db_pass' => 'BULAOJI_DB_PASS'] as $k => $env) {
    $v = getenv($env);
    if (is_string($v) && $v !== '') {
        $GLOBALS['BJ_CONFIG'][$k] = $v;
    }
}

function config(string $key, $default = null)
{
    return $GLOBALS['BJ_CONFIG'][$key] ?? $default;
}

ini_set('display_errors', config('debug') ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', BJ_ROOT . '/storage/logs/php-error.log');
error_reporting(E_ALL);
date_default_timezone_set('Asia/Karachi');
mb_internal_encoding('UTF-8');

// ---------------------------------------------------------------- base url
function bj_detect_base_url(): string
{
    $configured = (string)config('base_url', '');
    if ($configured !== '') {
        return rtrim($configured, '/') . '/';
    }
    if (PHP_SAPI === 'cli') {
        return 'http://localhost/';
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host);
    $docRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? '')) ?: '';
    $root = realpath(BJ_ROOT) ?: BJ_ROOT;
    $path = '/';
    if ($docRoot !== '' && strpos($root, $docRoot) === 0) {
        $path = '/' . trim(str_replace('\\', '/', substr($root, strlen($docRoot))), '/') . '/';
        $path = str_replace('//', '/', $path);
    }
    return ($https ? 'https://' : 'http://') . $host . $path;
}
define('BASE_URL', bj_detect_base_url());
define('APP_NAME', 'BulaoJi');

// ---------------------------------------------------------------- security headers + session
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(self), microphone=(self), camera=()');
    // HSTS: force HTTPS for a year once the site is served over SSL. Harmless on HTTP (ignored by browsers).
    if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
    // Content-Security-Policy. Blocks plugins/base-tag hijack/clickjacking and limits where scripts may load
    // from, so a stored-XSS payload has far less room to run. Inline handlers still work ('unsafe-inline').
    // Override with config('csp'), or set it to '' to turn CSP off if a feature breaks.
    $csp = config('csp', "default-src 'self'; img-src 'self' data: blob: https:; media-src 'self' https:; "
        . "style-src 'self' 'unsafe-inline' https:; script-src 'self' 'unsafe-inline' 'unsafe-eval' https:; "
        . "font-src 'self' data: https:; connect-src 'self' https: wss:; frame-src 'self' https:; "
        . "object-src 'none'; base-uri 'self'; form-action 'self' https:; frame-ancestors 'self'");
    if (is_string($csp) && $csp !== '') {
        header('Content-Security-Policy: ' . $csp);
    }
}

if (PHP_SAPI !== 'cli' && !defined('BJ_NO_SESSION') && session_status() === PHP_SESSION_NONE) {
    $secure = strpos(BASE_URL, 'https://') === 0;
    session_name('BULAOJISESS');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30,
        'path' => parse_url(BASE_URL, PHP_URL_PATH) ?: '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string)(60 * 60 * 24 * 30));
    session_start();
}

// ---------------------------------------------------------------- database
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $hosts = array_unique(array_filter([(string)config('db_host'), '127.0.0.1', 'localhost']));
    $errors = [];
    foreach ($hosts as $host) {
        try {
            $pdo = new PDO(
                'mysql:host=' . $host . ';dbname=' . config('db_name') . ';charset=utf8mb4',
                (string)config('db_user'),
                (string)config('db_pass'),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
            $pdo->exec("SET time_zone = '+05:00'");
            return $pdo;
        } catch (PDOException $e) {
            $errors[] = $host . ': ' . $e->getMessage();
        }
    }
    error_log('BulaoJi DB connection failed: ' . implode(' | ', $errors));
    throw new RuntimeException('Database connection failed. Check core/config.local.php.');
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function q_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function q_val(string $sql, array $params = [])
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

// ---------------------------------------------------------------- helpers
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $path = ''): string
{
    return BASE_URL . ltrim($path, '/');
}

function asset(string $path): string
{
    $file = BJ_ROOT . '/assets/' . ltrim($path, '/');
    $v = is_file($file) ? (string)filemtime($file) : '1';
    return url('assets/' . ltrim($path, '/')) . '?v=' . $v;
}

function redirect(string $path): void
{
    $target = preg_match('#^https?://#', $path) ? $path : url($path);
    header('Location: ' . $target);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

function input(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function input_int(string $key, int $default = 0): int
{
    $v = filter_var($_POST[$key] ?? $_GET[$key] ?? null, FILTER_VALIDATE_INT);
    return $v === false || $v === null ? $default : (int)$v;
}

function input_float(string $key): ?float
{
    $v = filter_var($_POST[$key] ?? $_GET[$key] ?? null, FILTER_VALIDATE_FLOAT);
    return ($v === false || $v === null || !is_finite((float)$v)) ? null : (float)$v;
}

function money($amount): string
{
    return 'Rs ' . number_format((float)$amount, 0);
}

function normalize_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone);
    if (strpos($digits, '92') === 0 && strlen($digits) === 12) {
        $digits = '0' . substr($digits, 2);
    }
    return $digits;
}

function valid_phone(string $phone): bool
{
    return (bool)preg_match('/^03\d{9}$/', $phone);
}

function time_ago(?string $datetime): string
{
    if (!$datetime) {
        return '';
    }
    $diff = time() - strtotime($datetime);
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . ' min ago';
    if ($diff < 86400) return floor($diff / 3600) . ' h ago';
    if ($diff < 86400 * 7) return floor($diff / 86400) . ' d ago';
    return date('d M Y', strtotime($datetime));
}

function distance_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

function slugify(string $text): string
{
    $text = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $text), '-'));
    return $text !== '' ? substr($text, 0, 120) : 'item-' . time();
}

/**
 * HTML cleaner for CMS content written by admins (blog, pages, home sections).
 * Allow-light / deny-heavy: strips every tag that can run code or load remote code, removes all
 * event handlers, and neutralises script-bearing URLs (including HTML-entity / whitespace obfuscation).
 * This is defence-in-depth on admin-only input; the site's CSP is the second layer.
 */
function clean_html(?string $html): string
{
    $html = (string)$html;
    // Decode numeric/hex entities so "j&#97;vascript:" style obfuscation can't slip past the URL filter.
    $decodeUrl = static function (string $s): string {
        return html_entity_decode(preg_replace('/[\x00-\x20\x7f]+/', '', $s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    };
    $bad = 'script|style|iframe|frame|frameset|object|embed|applet|form|input|button|textarea|select|option|meta|link|base|svg|math|template|noscript';
    // paired dangerous tags with their content
    $html = preg_replace('#<(' . $bad . ')\b[^>]*>.*?</\1\s*>#is', '', $html);
    // any remaining dangerous open/self-closing tags
    $html = preg_replace('#</?(' . $bad . ')\b[^>]*>#is', '', $html);
    // strip every event handler (onclick, onerror, onload, ...)
    $html = preg_replace('#\son[a-z0-9_]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
    // strip inline style attributes that smuggle script/expression/url(javascript:)
    $html = preg_replace_callback('#\sstyle\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', static function ($m) {
        return preg_match('#(expression\s*\(|javascript:|vbscript:|url\s*\(\s*["\']?\s*(javascript|data|vbscript):)#i', $m[0]) ? '' : $m[0];
    }, $html);
    // neutralise script-bearing URLs in any attribute (href, src, srcset, xlink:href, formaction, poster, ...)
    $html = preg_replace_callback('#\s(?:href|src|srcset|xlink:href|formaction|action|poster|data|background|cite)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', static function ($m) use ($decodeUrl) {
        $val = $decodeUrl(trim($m[1], "\"'"));
        if (preg_match('#^\s*(javascript|vbscript):#i', $val)
            || preg_match('#^\s*data:(?!image/(?:png|jpe?g|gif|webp)[;,])#i', $val)) {
            return ' href="#"';
        }
        return $m[0];
    }, $html);
    return $html;
}

// ---------------------------------------------------------------- flash + csrf
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_ok(): bool
{
    $sent = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return is_string($sent) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $sent);
}

function csrf_check(): void
{
    if (!csrf_ok()) {
        http_response_code(419);
        exit('Session expired. Go back, refresh the page and try again.');
    }
}

// ---------------------------------------------------------------- settings
function setting(string $key, $default = '')
{
    static $cache = null;
    if ($cache === null || $key === '__reload') {
        $cache = [];
        try {
            foreach (q('SELECT setting_key, setting_value FROM settings')->fetchAll() as $row) {
                $cache[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            $cache = [];
        }
        if ($key === '__reload') {
            return null;
        }
    }
    return array_key_exists($key, $cache) && $cache[$key] !== '' ? $cache[$key] : $default;
}

function set_setting(string $key, $value): void
{
    q('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', [$key, (string)$value]);
    setting('__reload');
}

// ---------------------------------------------------------------- auth
/** Returns ['type' => customer|technician|admin, 'id' => int, 'name' => string] or null. */
function auth(): ?array
{
    if (empty($_SESSION['user_id']) || empty($_SESSION['role'])) {
        return null;
    }
    return ['type' => (string)$_SESSION['role'], 'id' => (int)$_SESSION['user_id'], 'name' => (string)($_SESSION['user_name'] ?? '')];
}

function login_as(string $role, int $id, string $name): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $id;
    $_SESSION['role'] = $role;
    $_SESSION['user_name'] = $name;
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function home_for(string $role): string
{
    return ['admin' => 'admin/index.php', 'technician' => 'technician/index.php'][$role] ?? 'customer/index.php';
}

/** Protects a page. $roles: 'customer', 'technician', 'admin' or an array of them. */
function require_role($roles): array
{
    $roles = (array)$roles;
    // Admin secret gate: when enabled, /admin/* is invisible unless the visitor passed the secret
    // door (admin-gate.php). Returns a plain 404 so the panel's existence is not revealed — even to a
    // logged-in admin who skipped the gate, and even before any login.
    if ($roles === ['admin'] && admin_gate_enabled() && empty($_SESSION['admin_gate_ok'])) {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        exit('<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><title>404 Not Found</title><div style="font-family:system-ui;max-width:420px;margin:18vh auto;text-align:center"><h1 style="font-size:64px;margin:0">404</h1><p>The page you are looking for was not found.</p></div>');
    }
    $me = auth();
    if (!$me) {
        $_SESSION['after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect('login.php');
    }
    if (!web_login_allowed($me['type'])) {
        // website login switched off for this role (app only): end the website session
        $_SESSION = [];
        session_destroy();
        web_login_blocked_page($me['type']);
        exit;
    }
    if (!in_array($me['type'], $roles, true)) {
        http_response_code(403);
        exit('You are not allowed to open this page. <a href="' . e(url(home_for($me['type']))) . '">Go to your home</a>');
    }
    if ($me['type'] === 'customer') {
        $u = q_one('SELECT status FROM users WHERE id = ?', [$me['id']]);
        if (!$u || $u['status'] === 'deleted') {
            session_destroy();
            redirect('login.php');
        }
        if ($u['status'] === 'blocked') {
            session_destroy();
            exit('Your account is blocked. Please contact support.');
        }
    }
    if ($me['type'] === 'technician' && q_val('SELECT status FROM technicians WHERE id = ?', [$me['id']]) === 'deleted') {
        session_destroy();
        redirect('login.php');
    }
    if ($me['type'] === 'technician') {
        tv_technician_gate($me['id']);
    }
    if ($me['type'] === 'admin') {
        $u = q_one("SELECT status FROM users WHERE id = ? AND role = 'admin'", [$me['id']]);
        if (!$u || $u['status'] !== 'active') {
            session_destroy();
            redirect('login.php');
        }
        if (!empty($_SESSION['must_change_password']) && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'profile.php') {
            flash('error', 'Please change the default admin password first.');
            redirect('admin/profile.php');
        }
        fr_admin_gate();
    }
    return $me;
}

function current_technician(): ?array
{
    $me = auth();
    if (!$me || $me['type'] !== 'technician') {
        return null;
    }
    return q_one('SELECT t.*, c.name AS category_name FROM technicians t LEFT JOIN categories c ON c.id = t.category_id WHERE t.id = ?', [$me['id']]);
}

// ---------------------------------------------------------------- json helpers (api)
function json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function json_fail(string $message, int $status = 400): void
{
    json_out(['ok' => false, 'error' => $message], $status);
}

function api_auth($roles): array
{
    $me = auth();
    if (!$me) {
        json_fail('Please log in again.', 401);
    }
    if (!in_array($me['type'], (array)$roles, true)) {
        json_fail('Not allowed.', 403);
    }
    if (!web_login_allowed($me['type'])) {
        json_fail('Please use the BulaoJi app.', 401);
    }
    if (in_array($me['type'], ['customer', 'technician'], true)) {
        $st = $me['type'] === 'technician'
            ? q_val('SELECT status FROM technicians WHERE id = ?', [$me['id']])
            : q_val('SELECT status FROM users WHERE id = ?', [$me['id']]);
        if ($st === null || $st === false || $st === 'deleted') {
            session_destroy();
            json_fail('Please log in again.', 401);
        }
    }
    if (is_post() && !csrf_ok()) {
        json_fail('Session expired. Refresh the page.', 419);
    }
    return $me;
}

// ---------------------------------------------------------------- booting
require_once BJ_CORE . '/migrate.php';
require_once BJ_CORE . '/integrations.php';
require_once BJ_CORE . '/i18n.php';
require_once BJ_CORE . '/features.php';
require_once BJ_CORE . '/newfeatures.php';
require_once BJ_CORE . '/franchise.php';
require_once BJ_CORE . '/notify.php';
require_once BJ_CORE . '/payments.php';
require_once BJ_CORE . '/finance.php';
require_once BJ_CORE . '/fare.php';
require_once BJ_CORE . '/upload.php';
require_once BJ_CORE . '/booking.php';
require_once BJ_CORE . '/auth-helpers.php';
require_once BJ_CORE . '/account-delete.php';
require_once BJ_CORE . '/app-settings.php';
require_once BJ_CORE . '/app-features.php';
require_once BJ_CORE . '/content-english.php';
require_once BJ_CORE . '/developer-api.php';
require_once BJ_CORE . '/ai-verify.php';
require_once BJ_CORE . '/layout/common.php';
require_once BJ_CORE . '/home-render.php';

if (!defined('BJ_NO_DB')) {
    try {
        db();
        bj_auto_migrate();
        fr_migrate();
        bj_content_english_upgrade();
        if (PHP_SAPI !== 'cli') {
            finance_maybe_run();
        }
    } catch (Throwable $e) {
        error_log('BulaoJi boot error: ' . $e->getMessage());
        if (strpos($_SERVER['SCRIPT_NAME'] ?? '', '/api/') !== false || strpos($_SERVER['SCRIPT_NAME'] ?? '', '/mcp/') !== false) {
            json_fail('Service temporarily unavailable.', 503);
        }
        http_response_code(503);
        echo '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><div style="font-family:system-ui;max-width:480px;margin:15vh auto;padding:24px;text-align:center"><h2>BulaoJi is temporarily unavailable</h2><p>Database connection failed. If you are the owner, check <code>core/config.local.php</code> and open <code>install.php</code>.</p></div>';
        if (config('debug')) {
            echo '<pre>' . e($e->getMessage()) . '</pre>';
        }
        exit;
    }
}
