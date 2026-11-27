<?php
// HELPER: sessions, login check and role check. Not called directly.
if (!defined('API')) { http_response_code(403); exit; }

session_start();

// Returns the logged-in user (fresh from the database) or null.
function current_user(PDO $pdo): ?array {
    if (empty($_SESSION['uid'])) return null;
    $st = $pdo->prepare('SELECT id, name, username, role FROM users WHERE id = ?');
    $st->execute([$_SESSION['uid']]);
    $u = $st->fetch();
    return $u ?: null;
}

// 401 if not logged in.
function require_login(PDO $pdo): array {
    $u = current_user($pdo);
    if (!$u) fail(401, 'Please log in first');
    return $u;
}

// 401 if not logged in, 403 if the role is not allowed.
function require_role(PDO $pdo, array $roles): array {
    $u = require_login($pdo);
    if (!in_array($u['role'], $roles, true)) {
        fail(403, 'Your role is not allowed to do this');
    }
    return $u;
}