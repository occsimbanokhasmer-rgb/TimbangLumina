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

// --- Database (XAMPP defaults; override with environment variables) ---
$DB_HOST = getenv('DB_HOST') ?: 'localhost';
$DB_NAME = getenv('DB_NAME') ?: 'khasmer_timbanglumina';
$DB_USER = getenv('DB_USER') ?: 'root';
$DB_PASS = getenv('DB_PASS') ?: '';

try {
    $pdo = new PDO(
        "mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection failed']);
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