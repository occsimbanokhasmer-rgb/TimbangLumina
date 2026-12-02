<?php
// TEMPORARY: lists the NAMES (never the values) of server settings that look like
// database settings, so we can see how staging provides them. DELETE THIS FILE AFTER USE.
header('Content-Type: application/json');
$found = [];
foreach (array_merge(array_keys(getenv() ?: []), array_keys($_SERVER), array_keys($_ENV)) as $name) {
    if (preg_match('/db|mysql|database|sql|host|user|pass|maria/i', $name)) $found[$name] = true;
}
$files = [];
foreach (['.env', 'config.php', 'db.php', 'database.php', 'config.local.php'] as $f) {
    foreach ([__DIR__, dirname(__DIR__), dirname(__DIR__, 2)] as $dir) {
        if (file_exists("$dir/$f")) $files[] = basename($dir) . "/$f";
    }
}
echo json_encode([
    'host'          => $_SERVER['HTTP_HOST'] ?? null,
    'php'           => PHP_VERSION,
    'pdo_mysql'     => extension_loaded('pdo_mysql'),
    'setting_names' => array_keys($found),
    'config_files'  => $files,
    'api_folder'    => array_values(array_diff(scandir(__DIR__), ['.', '..'])),
], JSON_PRETTY_PRINT);