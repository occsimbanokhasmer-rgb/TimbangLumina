<?php
// ENDPOINT: auth.php
//   POST                  {username, password} -> log in
//   GET                   -> who am I (me)
//   POST ?action=logout   -> log out
define('API', true);
require __DIR__ . '/_db.php';
require __DIR__ . '/_auth.php';

switch ($_SERVER['REQUEST_METHOD']) {
    case 'POST':
        if (($_GET['action'] ?? '') === 'logout') {
            $_SESSION = [];
            session_destroy();
            respond(200, ['message' => 'Logged out']);
        }
        $in = input();
        $username = trim($in['username'] ?? '');
        $password = (string)($in['password'] ?? '');
        if ($username === '' || $password === '') {
            fail(422, 'username and password are required');
        }
        $st = $pdo->prepare('SELECT id, name, username, role, password_hash FROM users WHERE username = ?');
        $st->execute([$username]);
        $u = $st->fetch();
        if (!$u || !password_verify($password, $u['password_hash'])) {
            fail(401, 'Wrong username or password');
        }
        session_regenerate_id(true);
        $_SESSION['uid'] = $u['id'];
        unset($u['password_hash']);
        respond(200, $u);

    case 'GET':
        respond(200, require_login($pdo));

    default:
        fail(405, 'Method not allowed');
}