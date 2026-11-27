<?php
// ENDPOINT: customers.php (full CRUD)
//   GET ?q=&page=&limit=  list with search and pagination
//   GET ?id=1             one customer
//   POST / PUT ?id=1 / DELETE ?id=1
define('API', true);
require __DIR__ . '/_db.php';
require __DIR__ . '/_auth.php';
require __DIR__ . '/_rules.php';

$user = require_role($pdo, ['operator', 'supervisor']);
$id   = (int)($_GET['id'] ?? 0);

function customer_fields(array $in): array {
    $name    = trim($in['name'] ?? '');
    $contact = trim($in['contact_number'] ?? '');
    $address = trim($in['address'] ?? '');
    if ($name === '') fail(422, 'name is required');
    if (strlen($name) > 100 || strlen($contact) > 20 || strlen($address) > 255) {
        fail(422, 'A field is too long');
    }
    return [$name, $contact ?: null, $address ?: null];
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        if ($id) {
            $st = $pdo->prepare('SELECT * FROM customers WHERE id = ?');
            $st->execute([$id]);
            $row = $st->fetch();
            if (!$row) fail(404, 'Customer not found');
            respond(200, $row);
        }
        [$page, $limit, $offset] = page_params();
        $q = '%' . trim($_GET['q'] ?? '') . '%';

        $st = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE name LIKE ? OR address LIKE ?');
        $st->execute([$q, $q]);
        $total = (int)$st->fetchColumn();

        $st = $pdo->prepare(
            'SELECT * FROM customers WHERE name LIKE :q1 OR address LIKE :q2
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
        [$name, $contact, $address] = customer_fields(input());
        $st = $pdo->prepare('INSERT INTO customers (name, contact_number, address) VALUES (?, ?, ?)');
        $st->execute([$name, $contact, $address]);
        respond(201, ['id' => (int)$pdo->lastInsertId(), 'name' => $name,
                      'contact_number' => $contact, 'address' => $address]);

    case 'PUT':
        if (!$id) fail(400, 'id is required');
        [$name, $contact, $address] = customer_fields(input());
        $st = $pdo->prepare('UPDATE customers SET name = ?, contact_number = ?, address = ? WHERE id = ?');
        $st->execute([$name, $contact, $address, $id]);
        $st = $pdo->prepare('SELECT * FROM customers WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) fail(404, 'Customer not found');
        respond(200, $row);

    case 'DELETE':
        if (!$id) fail(400, 'id is required');
        try {
            $st = $pdo->prepare('DELETE FROM customers WHERE id = ?');
            $st->execute([$id]);
        } catch (PDOException $e) { db_conflict($e); }
        if ($st->rowCount() === 0) fail(404, 'Customer not found');
        respond(200, ['message' => 'Customer deleted']);

    default:
        fail(405, 'Method not allowed');
}