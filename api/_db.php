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
//   1. environment variables (the server's own settings, used on staging and live)
//   2. a .env file in api/, in the repo root, or one folder above it
//   3. XAMPP defaults (your laptop)
// Never put a real password in this file or in git.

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

// Returns the first non-empty value among these names, or null.
function setting(array $names, array $fileVars): ?string {
    foreach ($names as $n) {
        foreach ([getenv($n), $_SERVER[$n] ?? null, $_ENV[$n] ?? null, $fileVars[$n] ?? null] as $v) {
            if ($v !== false && $v !== null && $v !== '') return (string)$v;
        }
    }
    return null;
}

$fileVars = load_env_file();

// A single DATABASE_URL like mysql://user:pass@host:3306/dbname is also understood.
$url = [];
$dbUrl = setting(['DATABASE_URL', 'DB_URL', 'MYSQL_URL', 'CLEARDB_DATABASE_URL', 'JAWSDB_URL'], $fileVars);
if ($dbUrl) {
    $p = parse_url($dbUrl);
    if ($p) {
        $url = [
            'host' => $p['host'] ?? null,
            'port' => isset($p['port']) ? (string)$p['port'] : null,
            'name' => isset($p['path']) ? ltrim($p['path'], '/') : null,
            'user' => isset($p['user']) ? urldecode($p['user']) : null,
            'pass' => isset($p['pass']) ? urldecode($p['pass']) : null,
        ];
    }
}

$DB_HOST = setting(['DB_HOST', 'DB_HOSTNAME', 'MYSQL_HOST', 'MYSQLHOST', 'DATABASE_HOST'], $fileVars) ?? ($url['host'] ?? null) ?? 'localhost';
$DB_PORT = setting(['DB_PORT', 'MYSQL_PORT', 'MYSQLPORT', 'DATABASE_PORT'], $fileVars) ?? ($url['port'] ?? null) ?? '3306';
$DB_NAME = setting(['DB_NAME', 'DB_DATABASE', 'MYSQL_DATABASE', 'MYSQLDATABASE', 'DATABASE_NAME'], $fileVars) ?? ($url['name'] ?? null) ?? 'khasmer_timbanglumina';
$DB_USER = setting(['DB_USER', 'DB_USERNAME', 'MYSQL_USER', 'MYSQLUSER', 'DATABASE_USER'], $fileVars) ?? ($url['user'] ?? null) ?? 'root';
$DB_PASS = setting(['DB_PASS', 'DB_PASSWORD', 'MYSQL_PASSWORD', 'MYSQLPASSWORD', 'DATABASE_PASSWORD'], $fileVars) ?? ($url['pass'] ?? null) ?? '';

$pdo = null;
$dbError = '';
// "localhost" uses a socket on some servers; if that fails, try 127.0.0.1 over TCP.
$hosts = ($DB_HOST === 'localhost') ? ['localhost', '127.0.0.1'] : [$DB_HOST];
foreach ($hosts as $h) {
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