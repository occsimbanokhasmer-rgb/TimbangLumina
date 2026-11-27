<?php
// HELPER: business rules for weigh tickets. Not called directly.
if (!defined('API')) { http_response_code(403); exit; }

// Rule: weights must be valid numbers and gross must be heavier than tare.
// Returns [gross, tare] rounded to 2 decimals, or stops with 422.
function validate_weights($gross, $tare): array {
    if (!is_numeric($gross) || !is_numeric($tare)) {
        fail(422, 'gross_weight and tare_weight must be numbers');
    }
    $gross = round((float)$gross, 2);
    $tare  = round((float)$tare, 2);
    if ($gross <= 0 || $tare < 0) {
        fail(422, 'Gross weight must be above 0 and tare weight cannot be negative');
    }
    if ($gross <= $tare) {
        fail(422, 'Gross weight must be greater than tare weight (net would not be positive)');
    }
    return [$gross, $tare];
}

// Net weight = gross - tare (always computed on the server).
function compute_net(float $gross, float $tare): float {
    return round($gross - $tare, 2);
}

// Fee comes from the weight bracket table, never from the client.
function fee_for_net(PDO $pdo, float $net): float {
    $st = $pdo->prepare(
        'SELECT fee FROM fee_brackets WHERE ? BETWEEN min_net_kg AND max_net_kg LIMIT 1'
    );
    $st->execute([$net]);
    $row = $st->fetch();
    if (!$row) fail(422, 'No fee bracket covers this net weight');
    return (float)$row['fee'];
}

// Rule: only draft tickets can be edited or deleted. Printed and voided are locked.
function require_editable(array $ticket): void {
    if ($ticket['status'] !== 'draft') {
        fail(409, 'This ticket is ' . $ticket['status'] . ' and can no longer be changed');
    }
}

// Rule: operators can only touch their own tickets.
function require_owner_or_supervisor(array $user, array $ticket): void {
    if ($user['role'] !== 'supervisor' && (int)$ticket['operator_id'] !== (int)$user['id']) {
        fail(403, 'You can only work on your own tickets');
    }
}

// Reads one ticket with truck, customer and operator names.
function fetch_ticket(PDO $pdo, int $id): ?array {
    $st = $pdo->prepare(
        'SELECT t.*, tr.plate_number, c.name AS customer_name, u.name AS operator_name
         FROM weigh_tickets t
         JOIN trucks tr    ON tr.id = t.truck_id
         JOIN customers c  ON c.id  = t.customer_id
         JOIN users u      ON u.id  = t.operator_id
         WHERE t.id = ?'
    );
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ?: null;
}

// Makes numbers real numbers in the JSON output.
function format_ticket(array $t): array {
    foreach (['gross_weight', 'tare_weight', 'net_weight', 'fee'] as $k) {
        if (isset($t[$k])) $t[$k] = (float)$t[$k];
    }
    return $t;
}