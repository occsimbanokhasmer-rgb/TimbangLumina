<?php
// ENDPOINT: trucks.php (full CRUD)
//   GET ?q=&page=&limit=  list with search and pagination
//   GET ?id=1             one truck
//   POST / PUT ?id=1 / DELETE ?id=1
define('API', true);
require __DIR__ . '/_db.php';
require __DIR__ . '/_auth.php';
require __DIR__ . '/_rules.php';

$user = require_role($pdo, ['operator', 'supervisor']);
$id   = (int)($_GET['id'] ?? 0);

function truck_fields(array $in): array {
    $plate = strtoupper(trim($in['plate_number'] ?? ''));
    $owner = trim($in['owner_name'] ?? '');
    if ($plate === '' || $owner === '') {
        fail(422, 'plate_number and owner_name are required');
    }
    if (strlen($plate) > 20 || strlen($owner) > 100) {
        fail(422, 'plate_number or owner_name is too long');
    }
    return [$plate, $owner];
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        if ($id) {
            $st = $pdo->prepare('SELECT * FROM trucks WHERE id = ?');
            $st->execute([$id]);
            $row = $st->fetch();
            if (!$row) fail(404, 'Truck not found');
            respond(200, $row);
        }
        [$page, $limit, $offset] = page_params();
        $q = '%' . trim($_GET['q'] ?? '') . '%';

        $st = $pdo->prepare('SELECT COUNT(*) FROM trucks WHERE plate_number LIKE ? OR owner_name LIKE ?');
        $st->execute([$q, $q]);
        $total = (int)$st->fetchColumn();

        $st = $pdo->prepare(
            'SELECT * FROM trucks WHERE plate_number LIKE :q1 OR owner_name LIKE :q2
             ORDER BY id DESC LIMIT :lim OFFSET :off'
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
        [$plate, $owner] = truck_fields(input());
        try {
            $st = $pdo->prepare('INSERT INTO trucks (plate_number, owner_name) VALUES (?, ?)');
            $st->execute([$plate, $owner]);
        } catch (PDOException $e) { db_conflict($e); }
        respond(201, ['id' => (int)$pdo->lastInsertId(), 'plate_number' => $plate, 'owner_name' => $owner]);

    case 'PUT':
        if (!$id) fail(400, 'id is required');
        [$plate, $owner] = truck_fields(input());
        try {
            $st = $pdo->prepare('UPDATE trucks SET plate_number = ?, owner_name = ? WHERE id = ?');
            $st->execute([$plate, $owner, $id]);
        } catch (PDOException $e) { db_conflict($e); }
        $st = $pdo->prepare('SELECT * FROM trucks WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) fail(404, 'Truck not found');
        respond(200, $row);

    case 'DELETE':
        if (!$id) fail(400, 'id is required');
        try {
            $st = $pdo->prepare('DELETE FROM trucks WHERE id = ?');
            $st->execute([$id]);
        } catch (PDOException $e) { db_conflict($e); }
        if ($st->rowCount() === 0) fail(404, 'Truck not found');
        respond(200, ['message' => 'Truck deleted']);

    default:
        fail(405, 'Method not allowed');
}