<?php
// ENDPOINT: users.php (supervisor only) - manage operator and supervisor accounts
//   GET ?q=&page=&limit=  list (never returns password hashes)
//   POST                  create { name, username, password, role }
//   PUT ?id=2             update { name, username, role, password? } (password optional)
//   DELETE ?id=2          delete (blocked if the user has tickets, or is you)
define('API', true);
require __DIR__ . '/_db.php';
require __DIR__ . '/_auth.php';
require __DIR__ . '/_rules.php';

$me = require_role($pdo, ['supervisor']);   // 401 not logged in, 403 operators
$id = (int)($_GET['id'] ?? 0);

const ROLES = ['operator', 'supervisor'];

// Validates the body. $needPassword is true when creating an account.
function user_fields(array $in, bool $needPassword): array {
    $name     = trim($in['name'] ?? '');
    $username = strtolower(trim($in['username'] ?? ''));
    $role     = $in['role'] ?? '';
    $password = (string)($in['password'] ?? '');

    if ($name === '' || $username === '' || $role === '') {
        fail(422, 'name, username and role are required');
    }
    if (strlen($name) > 100 || strlen($username) > 50) {
        fail(422, 'name or username is too long');
    }
    if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) {
        fail(422, 'username must be 3-50 characters: letters, numbers, dot, dash or underscore');
    }
    if (!in_array($role, ROLES, true)) {
        fail(422, 'role must be operator or supervisor');
    }
    if ($needPassword && $password === '') {
        fail(422, 'password is required');
    }
    if ($password !== '' && strlen($password) < 8) {
        fail(422, 'password must be at least 8 characters');
    }
    return [$name, $username, $role, $password];
}

function supervisor_count(PDO $pdo): int {
    return (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'supervisor'")->fetchColumn();
}

function fetch_user(PDO $pdo, int $id): array {
    $st = $pdo->prepare('SELECT id, name, username, role, created_at FROM users WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    if (!$row) fail(404, 'User not found');
    return $row;
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        if ($id) respond(200, fetch_user($pdo, $id));

        [$page, $limit, $offset] = page_params();
        $q = '%' . trim($_GET['q'] ?? '') . '%';

        $st = $pdo->prepare('SELECT COUNT(*) FROM users WHERE name LIKE ? OR username LIKE ?');
        $st->execute([$q, $q]);
        $total = (int)$st->fetchColumn();

        $st = $pdo->prepare(
            'SELECT id, name, username, role, created_at FROM users
             WHERE name LIKE :q1 OR username LIKE :q2
             ORDER BY role DESC, name LIMIT :lim OFFSET :off'
        );
        $st->bindValue(':q1', $q);
        $st->bindValue(':q2', $q);
        $st->bindValue(':lim', $limit, PDO::PARAM_INT);
        $st->bindValue(':off', $offset, PDO::PARAM_INT);
        $st->execute();
        respond(200, [
            'data' => $st->fetchAll(), 'page' => $page, 'limit' => $limit,
            'total' => $total, 'pages' => (int)ceil($total / $limit),
        ]);

    case 'POST':
        [$name, $username, $role, $password] = user_fields(input(), true);
        try {
            $st = $pdo->prepare('INSERT INTO users (name, username, password_hash, role) VALUES (?, ?, ?, ?)');
            $st->execute([$name, $username, password_hash($password, PASSWORD_DEFAULT), $role]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') fail(409, 'That username is already taken');
            throw $e;
        }
        respond(201, fetch_user($pdo, (int)$pdo->lastInsertId()));

    case 'PUT':
        if (!$id) fail(400, 'id is required');
        $target = fetch_user($pdo, $id);
        [$name, $username, $role, $password] = user_fields(input(), false);

        // Keep at least one supervisor, and do not let you lock yourself out.
        if ($target['role'] === 'supervisor' && $role !== 'supervisor' && supervisor_count($pdo) <= 1) {
            fail(409, 'There must be at least one supervisor');
        }
        if ($id === (int)$me['id'] && $role !== 'supervisor') {
            fail(409, 'You cannot remove your own supervisor role');
        }
        try {
            if ($password !== '') {
                $st = $pdo->prepare('UPDATE users SET name = ?, username = ?, role = ?, password_hash = ? WHERE id = ?');
                $st->execute([$name, $username, $role, password_hash($password, PASSWORD_DEFAULT), $id]);
            } else {
                $st = $pdo->prepare('UPDATE users SET name = ?, username = ?, role = ? WHERE id = ?');
                $st->execute([$name, $username, $role, $id]);
            }
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') fail(409, 'That username is already taken');
            throw $e;
        }
        respond(200, fetch_user($pdo, $id));

    case 'DELETE':
        if (!$id) fail(400, 'id is required');
        $target = fetch_user($pdo, $id);
        if ($id === (int)$me['id']) fail(409, 'You cannot delete your own account');
        if ($target['role'] === 'supervisor' && supervisor_count($pdo) <= 1) {
            fail(409, 'There must be at least one supervisor');
        }
        try {
            $st = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $st->execute([$id]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                fail(409, 'This user has weigh tickets on record and cannot be deleted');
            }
            throw $e;
        }
        respond(200, ['message' => 'User deleted']);

    default:
        fail(405, 'Method not allowed');
}