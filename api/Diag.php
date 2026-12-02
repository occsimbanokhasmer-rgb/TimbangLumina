<?php
// TEMPORARY: shows the STRUCTURE of the server's config.php (names and types only,
// never values) so the database connection can be set up. DELETE THIS FILE AFTER USE.
header('Content-Type: application/json');
$file = dirname(__DIR__) . '/config.php';
$out = ['config_php_exists' => is_file($file), 'readable' => is_readable($file)];
if (is_readable($file)) {
    $before = get_defined_constants(true)['user'] ?? [];
    ob_start();
    $res = (static function () use ($file) {
        $r = include $file;
        $v = get_defined_vars();
        unset($v['file'], $v['r']);
        return [$r, $v];
    })();
    ob_end_clean();
    [$ret, $vars] = $res;
    $describe = function ($arr) use (&$describe) {
        $o = [];
        foreach ($arr as $k => $v) {
            $o[$k] = is_array($v) ? $describe($v) : (is_object($v) ? get_class($v) : (gettype($v) . (is_string($v) ? ' (length ' . strlen($v) . ')' : '')));
        }
        return $o;
    };
    $out['style_return_value']     = is_array($ret) ? $describe($ret) : (is_object($ret) ? get_class($ret) : gettype($ret));
    $out['style_variables']        = $describe($vars);
    $out['style_constants']        = $describe(array_diff_key(get_defined_constants(true)['user'] ?? [], $before));
}
$out['files_in_api'] = array_values(array_diff(scandir(__DIR__), ['.', '..']));
echo json_encode($out, JSON_PRETTY_PRINT);