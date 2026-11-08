<?php // api/requests.php
require __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_out(db()->query('SELECT * FROM requests ORDER BY id DESC')->fetchAll());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = json_in();
    db()->prepare('INSERT INTO requests (name, purpose) VALUES (?, ?)')
        ->execute([$in['name'] ?? '', $in['purpose'] ?? '']);
    json_out(['id' => (int) db()->lastInsertId()], 201);
}

json_out(['error' => 'Method not allowed'], 405);