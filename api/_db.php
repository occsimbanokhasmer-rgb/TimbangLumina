<?php
// HELPER: database connection, CORS and JSON helpers.
// Never called directly by React or Postman.
if (!defined('API')) { http_response_code(403); exit; }

// --- CORS (React dev server) ---
$origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = ['http://localhost:5173', 'http://127.0.0.1:5173', 'http://localhost'];
if (in_array($origin, $allowed, true)) {
    header("Access-Control-Allow-Origin: $origin");
    header('Access-Control-Allow-Credentials: true');
    header('Vary: Origin');
}
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

// --- Database settings ---
// Where the settings come from, first match wins:
//   1. config.php one folder above api/ (the staging/live server puts its real login there)
//   2. environment variables, or a .env file
//   3. XAMPP defaults (your laptop)
// Never put a real password in this file or in git.

// Loads the server's config.php in any common style and returns its values by lowercase key.
// Styles understood: "return [...]", define('DB_HOST', ...), plain variables like $db_host,
// or a file that already builds its own $pdo.
function load_server_config(): array {
    // The server may keep config.php one, two or three folders above api/.
    $file = '';
    foreach ([dirname(__DIR__), dirname(__DIR__, 2), dirname(__DIR__, 3)] as $dir) {
        if (is_readable($dir . '/config.php')) { $file = $dir . '/config.php'; break; }
    }
    if ($file === '') return [];

    $before   = get_defined_constants(true)['user'] ?? [];
    $varsPre  = array_keys(get_defined_vars());
    ob_start();
    $returned = (static function () use ($file) {
        $r = include $file;
        $vars = get_defined_vars();
        unset($vars['file'], $vars['r']);
        return [$r, $vars];
    })();
    ob_end_clean();
    [$ret, $vars] = $returned;

    $found = [];
    $take = function ($arr) use (&$found, &$take) {
        foreach ($arr as $k => $v) {
            if (is_array($v)) { $take($v); continue; }
            if ($v instanceof PDO) { $found['__pdo'] = $v; continue; }
            if (is_scalar($v) || $v === null) $found[strtolower((string)$k)] = $v;
        }
    };
    if (is_array($ret)) $take($ret);
    if ($ret instanceof PDO) $found['__pdo'] = $ret;
    $take($vars);
    $take(array_diff_key(get_defined_constants(true)['user'] ?? [], $before));
    return $found;
}

// Reads KEY=VALUE lines from the first .env file that exists.
function load_env_file(): array {
    foreach ([__DIR__ . '/.env', dirname(__DIR__) . '/.env', dirname(__DIR__, 2) . '/.env'] as $file) {
        if (!is_readable($file)) continue;
        $vars = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
            [$k, $v] = explode('=', $line, 2);
            $vars[trim($k)] = trim($v, " \t\"'");
        }
        return $vars;
    }
    return [];
}

// First non-empty value among these names, looking in config.php values, then env, then .env.
function setting(array $names, array $cfg, array $fileVars): ?string {
    foreach ($names as $n) {
        $candidates = [$cfg[strtolower($n)] ?? null];
        // Environment variables and .env are read only for database-specific names.
        // Generic names such as USERNAME or HOST exist on every Windows PC and must be ignored.
        if (preg_match('/^(DB_|DBHOST|DBPORT|DBNAME|DBUSER|DBPASS|MYSQL|DATABASE_)/', $n)) {
            array_push($candidates, getenv($n), $_SERVER[$n] ?? null, $_ENV[$n] ?? null, $fileVars[$n] ?? null);
        }
        foreach ($candidates as $v) {
            if ($v !== false && $v !== null && $v !== '' && !is_object($v)) return (string)$v;
        }
    }
    return null;
}

$cfg      = load_server_config();
$fileVars = load_env_file();

// A single DATABASE_URL like mysql://user:pass@host:3306/dbname is also understood.
$url = [];
$dbUrl = setting(['DATABASE_URL', 'DB_URL', 'MYSQL_URL'], $cfg, $fileVars);
if ($dbUrl && ($p = parse_url($dbUrl))) {
    $url = [
        'host' => $p['host'] ?? null,
        'port' => isset($p['port']) ? (string)$p['port'] : null,
        'name' => isset($p['path']) ? ltrim($p['path'], '/') : null,
        'user' => isset($p['user']) ? urldecode($p['user']) : null,
        'pass' => isset($p['pass']) ? urldecode($p['pass']) : null,
    ];
}

$DB_HOST = setting(['DB_HOST', 'DB_HOSTNAME', 'DBHOST', 'HOST', 'HOSTNAME', 'SERVER', 'MYSQL_HOST', 'DATABASE_HOST'], $cfg, $fileVars) ?? ($url['host'] ?? null) ?? 'localhost';
$DB_PORT = setting(['DB_PORT', 'DBPORT', 'PORT', 'MYSQL_PORT', 'DATABASE_PORT'], $cfg, $fileVars) ?? ($url['port'] ?? null) ?? '3306';
$DB_NAME = setting(['DB_NAME', 'DB_DATABASE', 'DBNAME', 'DATABASE', 'DB', 'DATABASE_NAME', 'MYSQL_DATABASE', 'NAME'], $cfg, $fileVars) ?? ($url['name'] ?? null) ?? 'khasmer_timbanglumina';
$DB_USER = setting(['DB_USER', 'DB_USERNAME', 'DBUSER', 'USER', 'USERNAME', 'MYSQL_USER', 'DATABASE_USER'], $cfg, $fileVars) ?? ($url['user'] ?? null) ?? 'root';
$DB_PASS = setting(['DB_PASS', 'DB_PASSWORD', 'DBPASS', 'PASS', 'PASSWORD', 'MYSQL_PASSWORD', 'DATABASE_PASSWORD'], $cfg, $fileVars) ?? ($url['pass'] ?? null) ?? '';

$pdo = (isset($cfg['__pdo']) && $cfg['__pdo'] instanceof PDO) ? $cfg['__pdo'] : null;
$dbError = '';
// "localhost" uses a socket on some servers; if that fails, try 127.0.0.1 over TCP.
$hosts = ($DB_HOST === 'localhost') ? ['localhost', '127.0.0.1'] : [$DB_HOST];
foreach ($pdo ? [] : $hosts as $h) {
    try {
        $pdo = new PDO(
            "mysql:host=$h;port=$DB_PORT;dbname=$DB_NAME;charset=utf8mb4",
            $DB_USER,
            $DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
        break;
    } catch (PDOException $e) {
        $dbError = $e->getMessage();
    }
}
if (!$pdo) {
    http_response_code(500);
    // The reason is shown only on your laptop and on the -dev staging site, never on the live site.
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $showWhy = strpos($host, '-dev.') !== false || strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false;
    $msg = 'Database connection failed';
    if ($showWhy) {
        $msg .= ' (' . $dbError . ') [host=' . $DB_HOST . ', db=' . $DB_NAME . ', user=' . $DB_USER . ']';
    }
    echo json_encode(['error' => $msg]);
    exit;
}

// --- JSON helpers ---
function respond(int $code, $data): void {
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function fail(int $code, string $message): void {
    respond($code, ['error' => $message]);
}

// Reads a JSON body (Postman: Body > raw > JSON), falls back to form data.
function input(): array {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $_POST;
}

// Turns a database constraint error into a clean 409.
function db_conflict(PDOException $e): void {
    if ($e->getCode() === '23000') {
        $msg = (strpos($e->getMessage(), 'Duplicate') !== false)
            ? 'That value already exists'
            : 'Record is in use by other records and cannot be removed';
        fail(409, $msg);
    }
    throw $e;
}

// Reads ?page= and ?limit= (default 20 per page, max 100).
function page_params(): array {
    $page  = max(1, (int)($_GET['page'] ?? 1));
    $limit = min(100, max(1, (int)($_GET['limit'] ?? 20)));
    return [$page, $limit, ($page - 1) * $limit];
}