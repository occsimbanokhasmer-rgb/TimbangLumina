<?php
// ENDPOINT: tickets.php (weigh tickets)
//   GET ?q=&status=&page=&limit=   list (operators see only their own)
//   GET ?id=1                      one ticket
//   GET ?report=daily&date=YYYY-MM-DD   daily total per operator (printed tickets)
//   POST                           create draft (net and fee computed here)
//   PUT ?id=1                      edit a DRAFT ticket
//   PUT ?id=1 {"action":"print"}   print (locks the ticket)
//   PUT ?id=1 {"action":"void","reason":"..."}  supervisor only
//   DELETE ?id=1                   delete a DRAFT ticket only
define('API', true);
require __DIR__ . '/_db.php';
require __DIR__ . '/_auth.php';
require __DIR__ . '/_rules.php';

$user = require_role($pdo, ['operator', 'supervisor']);
$id   = (int)($_GET['id'] ?? 0);

// Checks that a truck / customer id really exists.
function must_exist(PDO $pdo, string $table, int $id, string $label): void {
    $allowed = ['trucks', 'customers'];
    if (!in_array($table, $allowed, true)) fail(500, 'Bad table');
    $st = $pdo->prepare("SELECT id FROM $table WHERE id = ?");
    $st->execute([$id]);
    if (!$st->fetch()) fail(422, "$label does not exist");
}

switch ($_SERVER['REQUEST_METHOD']) {

    // ---------------------------------------------------------- GET
    case 'GET':
        // Daily total per operator
        if (($_GET['report'] ?? '') === 'daily') {
            $date = $_GET['date'] ?? date('Y-m-d');
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) fail(422, 'date must be YYYY-MM-DD');
            $sql = "SELECT u.id AS operator_id, u.name AS operator_name,
                           COUNT(*) AS tickets, SUM(t.net_weight) AS total_net_weight,
                           SUM(t.fee) AS daily_total
                    FROM weigh_tickets t JOIN users u ON u.id = t.operator_id
                    WHERE t.status = 'printed' AND DATE(t.printed_at) = ?";
            $params = [$date];
            if ($user['role'] !== 'supervisor') {          // operators: own total only
                $sql .= ' AND t.operator_id = ?';
                $params[] = $user['id'];
            }
            $sql .= ' GROUP BY u.id, u.name ORDER BY u.name';
            $st = $pdo->prepare($sql);
            $st->execute($params);
            respond(200, ['date' => $date, 'data' => $st->fetchAll()]);
        }

        // One ticket
        if ($id) {
            $t = fetch_ticket($pdo, $id);
            if (!$t) fail(404, 'Ticket not found');
            require_owner_or_supervisor($user, $t);
            respond(200, format_ticket($t));
        }

        // List with search, filter, pagination
        [$page, $limit, $offset] = page_params();
        $where  = ['(tr.plate_number LIKE :q1 OR c.name LIKE :q2)'];
        $q      = '%' . trim($_GET['q'] ?? '') . '%';
        $params = [':q1' => $q, ':q2' => $q];

        $status = $_GET['status'] ?? '';
        if ($status !== '') {
            if (!in_array($status, ['draft', 'printed', 'voided'], true)) fail(422, 'Invalid status');
            $where[] = 't.status = :status';
            $params[':status'] = $status;
        }
        if ($user['role'] !== 'supervisor') {
            $where[] = 't.operator_id = :op';
            $params[':op'] = $user['id'];
        }
        $w = implode(' AND ', $where);
        $from = "FROM weigh_tickets t
                 JOIN trucks tr   ON tr.id = t.truck_id
                 JOIN customers c ON c.id  = t.customer_id
                 JOIN users u     ON u.id  = t.operator_id
                 WHERE $w";

        $st = $pdo->prepare("SELECT COUNT(*) $from");
        $st->execute($params);
        $total = (int)$st->fetchColumn();

        $st = $pdo->prepare(
            "SELECT t.*, tr.plate_number, c.name AS customer_name, u.name AS operator_name
             $from ORDER BY t.id DESC LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $v) $st->bindValue($k, $v);
        $st->bindValue(':lim', $limit, PDO::PARAM_INT);
        $st->bindValue(':off', $offset, PDO::PARAM_INT);
        $st->execute();
        respond(200, [
            'data'  => array_map('format_ticket', $st->fetchAll()),
            'page'  => $page, 'limit' => $limit,
            'total' => $total, 'pages' => (int)ceil($total / $limit),
        ]);

    // ---------------------------------------------------------- POST
    case 'POST':
        $in = input();
        $truckId    = (int)($in['truck_id'] ?? 0);
        $customerId = (int)($in['customer_id'] ?? 0);
        must_exist($pdo, 'trucks', $truckId, 'Truck');
        must_exist($pdo, 'customers', $customerId, 'Customer');

        [$gross, $tare] = validate_weights($in['gross_weight'] ?? null, $in['tare_weight'] ?? null);
        $net = compute_net($gross, $tare);       // client values for net/fee are ignored
        $fee = fee_for_net($pdo, $net);

        $st = $pdo->prepare(
            "INSERT INTO weigh_tickets
             (truck_id, customer_id, operator_id, gross_weight, tare_weight, net_weight, fee, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'draft')"
        );
        $st->execute([$truckId, $customerId, $user['id'], $gross, $tare, $net, $fee]);
        respond(201, format_ticket(fetch_ticket($pdo, (int)$pdo->lastInsertId())));

    // ---------------------------------------------------------- PUT
    case 'PUT':
        if (!$id) fail(400, 'id is required');
        $t = fetch_ticket($pdo, $id);
        if (!$t) fail(404, 'Ticket not found');
        $in = input();
        $action = $in['action'] ?? 'update';

        switch ($action) {
            case 'print':
                require_owner_or_supervisor($user, $t);
                if ($t['status'] !== 'draft') fail(409, 'Only a draft ticket can be printed');
                $pdo->prepare("UPDATE weigh_tickets SET status = 'printed', printed_at = NOW() WHERE id = ?")
                    ->execute([$id]);
                break;

            case 'void':
                if ($user['role'] !== 'supervisor') fail(403, 'Only a supervisor can void a ticket');
                $reason = trim($in['reason'] ?? '');
                if ($reason === '') fail(422, 'A reason is required to void a ticket');
                if (strlen($reason) > 255) fail(422, 'Reason is too long');
                if ($t['status'] === 'voided') fail(409, 'This ticket is already voided');
                // Record is kept: we only change its status and store who/why.
                $pdo->prepare(
                    "UPDATE weigh_tickets SET status = 'voided', void_reason = ?, voided_by = ? WHERE id = ?"
                )->execute([$reason, $user['id'], $id]);
                break;

            case 'update':
                require_owner_or_supervisor($user, $t);
                require_editable($t);            // printed/voided tickets are locked
                $truckId    = (int)($in['truck_id']    ?? $t['truck_id']);
                $customerId = (int)($in['customer_id'] ?? $t['customer_id']);
                must_exist($pdo, 'trucks', $truckId, 'Truck');
                must_exist($pdo, 'customers', $customerId, 'Customer');
                [$gross, $tare] = validate_weights(
                    $in['gross_weight'] ?? $t['gross_weight'],
                    $in['tare_weight']  ?? $t['tare_weight']
                );
                $net = compute_net($gross, $tare);
                $fee = fee_for_net($pdo, $net);
                $pdo->prepare(
                    'UPDATE weigh_tickets SET truck_id = ?, customer_id = ?, gross_weight = ?,
                            tare_weight = ?, net_weight = ?, fee = ? WHERE id = ?'
                )->execute([$truckId, $customerId, $gross, $tare, $net, $fee, $id]);
                break;

            default:
                fail(422, 'Unknown action');
        }
        respond(200, format_ticket(fetch_ticket($pdo, $id)));

    // ---------------------------------------------------------- DELETE
    case 'DELETE':
        if (!$id) fail(400, 'id is required');
        $t = fetch_ticket($pdo, $id);
        if (!$t) fail(404, 'Ticket not found');
        require_owner_or_supervisor($user, $t);
        // Printed and voided tickets are kept as records.
        if ($t['status'] !== 'draft') fail(409, 'Only a draft ticket can be deleted');
        $pdo->prepare('DELETE FROM weigh_tickets WHERE id = ?')->execute([$id]);
        respond(200, ['message' => 'Draft ticket deleted']);

    default:
        fail(405, 'Method not allowed');
}