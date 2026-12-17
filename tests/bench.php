<?php
if (PHP_SAPI !== 'cli') {
    exit();
}
require $argv[1] . '/wp-load.php';
if (!defined('OLAMA_DISPOSABLE') || OLAMA_DISPOSABLE !== true || DB_NAME !== 'olama_fixture') {
    exit(2);
}
$pass = '079' . random_int(1000000, 9999999);
$checks = 0;
add_filter('check_password', function ($ok) use (&$checks) {
    $checks++;
    return $ok;
});
foreach (
    ['12345' => 'family', 'emp99' => 'employee', 'tf_789' => 'temp_family', 'boss' => 'administrator']
    as $login => $type
) {
    $login = (string) $login;
    $id = username_exists($login) ?: wp_create_user($login, $pass);
    wp_set_password($pass, $id);
    delete_user_meta($id, '_olama_personal_password');
    if ($type === 'administrator') {
        (new WP_User($id))->set_role($type);
    } else {
        Olama_Users_DB::save_identity($id, $type, $login);
        update_user_meta($id, 'olama_identity_type', $type);
        update_user_meta($id, 'olama_account_status', 'active');
    }
}
foreach (['12345', 'emp99', 'tf_789', '789', 'boss', 'bad', 'normalized'] as $case) {
    $times = [];
    $queries = [];
    $counts = [];
    for ($i = 0; $i < (int) ($argv[2] ?? 5); $i++) {
        wp_cache_flush();
        $checks = 0;
        $q = get_num_queries();
        $t = hrtime(true);
        $r = wp_authenticate(
            in_array($case, ['bad', 'normalized']) ? '12345' : $case,
            $case === 'bad' ? '0123456789' : ($case === 'normalized' ? '+962' . substr($pass, 1) : $pass),
        );
        $times[] = (hrtime(true) - $t) / 1e6;
        $counts[] = $checks;
        $queries[] = get_num_queries() - $q;
        if (is_wp_error($r) !== ($case === 'bad')) {
            throw new Exception(
                $case . ' unexpected result ' . (is_wp_error($r) ? $r->get_error_code() : 'success'),
            );
        }
    }
    sort($times);
    echo json_encode([
        $case,
        array_sum($times) / count($times),
        ...array_map(fn($p) => $times[ceil(count($times) * $p) - 1], [0.5, 0.95, 0.99, 1]),
        array_sum($queries) / count($times),
        max($counts),
        memory_get_peak_usage(true),
    ]) . "\n";
}
add_filter('authenticate', fn() => new WP_Error('policy_denial'), 23);
echo 'prior denial preserved ' . (int) is_wp_error(wp_authenticate('12345', $pass)) . "\n";
