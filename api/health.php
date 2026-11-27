<?php
// ENDPOINT: health.php
//   GET -> is the API alive and is the database connected?
define('API', true);
require __DIR__ . '/_db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') fail(405, 'Method not allowed');

$pdo->query('SELECT 1');   // throws if the database is down
respond(200, ['status' => 'ok', 'database' => 'connected', 'time' => date('c')]);