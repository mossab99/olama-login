<?php
if (PHP_SAPI !== 'cli') {
    exit();
}
require $argv[1] . '/wp-load.php';
if (!defined('OLAMA_DISPOSABLE') || OLAMA_DISPOSABLE !== true || DB_NAME !== 'olama_fixture') {
    exit(2);
}
if ($argv[2] === 'prepare') {
    $pass = wp_generate_password(28, false);
    foreach (range(1, 6) as $i) {
        $name = 'labworker' . $i;
        $id = username_exists($name) ?: wp_create_user($name, $pass);
        wp_set_password($pass, $id);
    }
    $cfg = get_option('ol_login', []);
    $cfg['exam'] = (int) $argv[3];
    $cfg['profile'] = (int) $argv[4];
    update_option('ol_login', $cfg);
    echo $pass;
    exit();
}
$start = hrtime(true);
$q = get_num_queries();
$r = wp_signon(
    [
        'user_login' => 'labworker' . absint($argv[2]),
        'user_password' => trim(stream_get_contents(STDIN)),
        'remember' => false,
    ],
    false,
);
if (!($r instanceof WP_User)) {
    exit(3);
}
echo wp_json_encode([
    'auth' => (hrtime(true) - $start) / 1e6,
    'queries' => get_num_queries() - $q,
    'request' => (microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000,
    'peak' => memory_get_peak_usage(true),
]);
