<?php
use Olama\Login\{Access, Admin, Sessions, Reports, Telemetry};
if (PHP_SAPI !== 'cli') {
    exit();
}
ob_start();
$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
define('WP_ADMIN', true);
require $argv[1] . '/wp-load.php';
if (
    !defined('OLAMA_DISPOSABLE') ||
    OLAMA_DISPOSABLE !== true ||
    DB_NAME !== 'olama_fixture' ||
    !Olama\Login\live()
) {
    exit(2);
}
function verify($ok, $title)
{
    if (!$ok) {
        throw new RuntimeException($title);
    }
    echo "PASS $title\n";
}
global $wpdb;
$base = get_option('ol_login');
$wpdb->query('DELETE FROM ' . Olama\Login\table('limits'));
update_option('ol_login', [
    'mode' => 'live',
    'limit' => 0,
    'routes' => "administrator=/first\ncap:read=/second",
]);
$admin = get_user_by('login', 'boss');
$family = get_user_by('login', '12345');
$temp = get_user_by('login', 'tf_789');
$employee = get_user_by('login', 'emp99');
$secret = wp_generate_password(32, false);
wp_set_password($secret, $admin->ID);
wp_set_password($secret, $temp->ID);
wp_set_password($secret, $employee->ID);
verify(wp_authenticate('boss', $secret) instanceof WP_User, 'administrator');
verify(is_wp_error(wp_authenticate('boss', 'invalid')), 'wrong password');
verify(is_wp_error(wp_authenticate('missing', $secret)), 'unknown user');
verify(wp_authenticate('emp99', $secret)->ID === $employee->ID, 'employee');
wp_update_user(['ID' => $employee->ID, 'user_email' => 'fixture-employee@example.test']);
verify(wp_authenticate('fixture-employee@example.test', $secret)->ID === $employee->ID, 'email');
add_filter('wp_is_application_passwords_available', '__return_true');
add_filter('application_password_is_api_request', '__return_true');
WP_Application_Passwords::delete_all_application_passwords($employee->ID);
[$app, $item] = WP_Application_Passwords::create_new_application_password($employee->ID, [
    'name' => 'fixture',
]);
$_SERVER['PHP_AUTH_USER'] = 'emp99';
$_SERVER['PHP_AUTH_PW'] = $app;
verify(wp_validate_application_password(null) === $employee->ID, 'API application password');
update_user_meta($employee->ID, 'olama_account_status', 'suspended');
verify(!wp_validate_application_password(null), 'API suspension check');
update_user_meta($employee->ID, 'olama_account_status', 'active');
unset($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW']);
remove_filter('application_password_is_api_request', '__return_true');
WP_Application_Passwords::delete_all_application_passwords($employee->ID);
verify(wp_authenticate('789', $secret)->ID === $temp->ID, 'temporary alias');
update_user_meta($temp->ID, 'olama_temp_family_expires_on', '2000-01-01');
foreach (['789', 'tf_789'] as $login) {
    verify(is_wp_error(wp_authenticate($login, $secret)), 'expired ' . $login);
}
delete_user_meta($temp->ID, 'olama_temp_family_expires_on');
update_user_meta($employee->ID, 'olama_account_status', 'suspended');
$override = fn() => $employee;
add_filter('authenticate', $override, 70);
verify(is_wp_error(wp_authenticate('emp99', $secret)), 'suspended alternate handler');
remove_filter('authenticate', $override, 70);
update_user_meta($employee->ID, 'olama_account_status', 'active');
$reject = fn() => new WP_Error('security_control');
foreach ([10, 23, 29, 100] as $priority) {
    add_filter('authenticate', $reject, $priority);
    verify(
        wp_authenticate('12345', $secret)->get_error_code() === 'security_control',
        'preserve denial ' . $priority,
    );
    remove_filter('authenticate', $reject, $priority);
}
$key = get_password_reset_key($family);
verify(check_password_reset_key($key, $family->user_login) instanceof WP_User, 'valid recovery key');
reset_password($family, $secret);
verify(is_wp_error(check_password_reset_key($key, $family->user_login)), 'reset key consumed');
verify((bool) get_user_meta($family->ID, '_olama_personal_password', true), 'personal credential marker');
$provision = new ReflectionMethod('Olama_Users_Sync', 'provision');
$provision->invoke(
    new Olama_Users_Sync(),
    'family',
    '12345',
    '12345',
    'Lab family',
    'olama_family',
    wp_generate_password(),
    [],
    true,
);
verify(wp_authenticate('12345', $secret) instanceof WP_User, 'sync preserves personal password');
$roles = $admin->roles;
$admin->roles[] = 'olama_family';
verify(Access::route(home_url(), '', $admin) === '/first', 'ordered role redirect');
verify(Access::route(home_url(), '/exam/?id=2', $admin) === '/exam/?id=2', 'deep link retained');
verify(Access::route(home_url(), '/first', $employee) !== '/first', 'role-reserved deep link denied');
$admin->roles = $roles;
foreach (
    [
        'https://example.invalid/',
        '//example.invalid',
        '/wp-login.php',
        '/\\example.invalid',
        '/%2fexample.invalid',
    ]
    as $url
) {
    verify(!Access::safe($url), 'unsafe destination');
}
$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
$_SERVER['HTTP_CF_CONNECTING_IP'] = '192.0.2.5';
verify(Access::ip() === '192.0.2.1', 'ignore untrusted forwarding');
update_option('ol_login', ['mode' => 'live', 'proxy' => '192.0.2.1', 'account' => 2, 'mfa' => 1]);
verify(Access::ip() === '192.0.2.5', 'explicit proxy');
if (!Access::provider()) {
    verify(wp_authenticate('boss', $secret)->get_error_code() === 'ol_mfa', 'provider outage fails closed');
}
for ($i = 0; $i < 2; $i++) {
    wp_authenticate('emp99', 'invalid');
}
verify(wp_authenticate('emp99', $secret)->get_error_code() === 'ol_rate', 'rate threshold');
verify(wp_authenticate('tf_789', $secret) instanceof WP_User, 'shared source unaffected');
$manager = WP_Session_Tokens::get_instance($admin->ID);
$manager->destroy_all();
$token = $manager->create(time() + 600);
verify($manager->verify($token), 'session created');
$items = Sessions::items($admin->ID);
verify(!str_contains(wp_json_encode($items), $token), 'session token hidden');
verify(
    Sessions::revoke($admin->ID, array_key_first($items)) && !$manager->verify($token),
    'individual revocation',
);
verify(!$manager->verify($manager->create(time() - 1)), 'expired session');
wp_set_current_user($admin->ID);
wp_logout();
verify(!is_user_logged_in(), 'logout');
foreach ([false, true] as $restricted) {
    $json = wp_json_encode(Reports::build($restricted));
    foreach ([$secret, $key, $token] as $s) {
        verify(!str_contains($json, $s), 'redacted export');
    }
}
verify(Admin::clean(['days' => 999], ['days'])['days'] === 30, 'retention cap');
update_option('ol_login', $base);
