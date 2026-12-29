<?php
/**
 * Plugin Name: Olama Login
 * Description: Academy sign-in, authentication controls and diagnostics.
 * Version: 1.2.2
 * Requires PHP: 8.2
 * Text Domain: olama-login
 */
namespace Olama\Login;
defined('ABSPATH') || exit();
const FILE = __FILE__;
const VERSION = '1.2.2';
const DEFAULTS = [
    'academy' => 0,
    'bridge' => 0,
    'private_blog' => 0,
    'private_feed' => 0,
    'private_rest_api' => 0,
    'mode' => 'observe',
    'profile' => 1,
    'limit' => 1,
    'account' => 8,
    'network' => 150,
    'hold_minutes' => 0,
    'distinct' => 40,
    'hold_source' => 0,
    'school_ips' => '',
    'policies' => [],
    'destinations' => [],
    'privileged' => 5,
    'proxy' => '',
    'days' => 7,
    'mfa' => 0,
    'roles' => '',
    'routes' => '',
    'logout' => '',
    'lang' => 'ar',
    'exam' => 0,
    'single' => '',
    'art' => 1,
    'color' => '#00665f',
    'logo' => 0,
    'ar' => 'أهلاً بكم',
    'en' => 'Welcome',
    'whatsapp' => '', 'call' => '',
    'caption_ar' => 'منصة واحدة تجمع الطلبة وأولياء الأمور والمعلمين في رحلة تعليمية متكاملة',
    'caption_en' => 'One place for students, families and teachers to learn together.',
    'support_ar' => 'للمساعدة، تواصل مع إدارة الأكاديمية.',
    'support_en' => 'For help, contact the academy office.',
];
function config($key)
{
    if ($key === 'lang' && function_exists('olama_erp_language')) return olama_erp_language();
    return get_option('ol_login', [])[$key] ?? DEFAULTS[$key];
}
function live()
{
    return config('mode') === 'live';
}
function field($key, $source = null)
{
    $v = ($source ?? $_POST)[$key] ?? '';
    return is_string($v) ? trim(wp_unslash($v)) : '';
}
function table($name = 'events')
{
    global $wpdb;
    return $wpdb->prefix . 'ol_login_' . $name;
}
function install()
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $c = $wpdb->get_charset_collate();
    dbDelta(
        'CREATE TABLE ' .
            table() .
            " (
id bigint unsigned NOT NULL AUTO_INCREMENT,
stamp bigint unsigned NOT NULL,
kind varchar(32) NOT NULL,
uid bigint unsigned NOT NULL DEFAULT 0,
duration float DEFAULT NULL,
payload text NOT NULL,
PRIMARY KEY  (id),
KEY recorded (stamp),
KEY subject (uid,kind,stamp),
KEY event (kind,stamp)
) $c;",
    );
    dbDelta(
        'CREATE TABLE ' .
            table('limits') .
            " (
bucket char(64) NOT NULL,
until_ts bigint unsigned NOT NULL,
hits int unsigned NOT NULL,
PRIMARY KEY  (bucket),
KEY expiry (until_ts)
) $c;",
    );
    if (!wp_next_scheduled('ol_login_clean')) {
        wp_schedule_event(time() + 300, 'hourly', 'ol_login_clean');
    }
    update_option('ol_login_schema', 1);
}
register_activation_hook(FILE, __NAMESPACE__ . '\\install');
register_deactivation_hook(FILE, fn() => wp_clear_scheduled_hook('ol_login_clean'));
add_action('ol_login_clean', function () {
    global $wpdb;
    foreach (
        ['events' => ['stamp', time() - 86400 * config('days')], 'limits' => ['until_ts', time()]]
        as $t => [$col, $cut]
    ) {
        for ($i = 0; $i < 12; $i++) {
            if (
                $wpdb->query(
                    $wpdb->prepare(
                        'DELETE FROM ' . table($t) . " WHERE $col < %d ORDER BY $col LIMIT 500",
                        $cut,
                    ),
                ) !== 500
            ) {
                break;
            }
        }
    }
});
add_action(
    'plugins_loaded',
    function () {
        if ((int) get_option('ol_login_schema') !== 1) {
            install();
        }
        require_once __DIR__ . '/includes/Telemetry.php';
        require_once __DIR__ . '/includes/Networks.php';
        require_once __DIR__ . '/includes/Access.php';
        require_once __DIR__ . '/includes/Academy.php';
        if (is_admin() || config('bridge')) {
            require_once __DIR__ . '/includes/Membership.php';
            if (config('bridge') && !function_exists('members_plugin')) {
                Membership::boot();
            }
        }
        Telemetry::boot();
        if (live()) {
            Access::boot();
            require_once __DIR__ . '/includes/Portal.php';
            Portal::boot();
        }
        if (is_admin()) {
            require_once __DIR__ . '/includes/Admin.php';
        }
        if (live() || config('mode') === 'preview') {
            require_once __DIR__ . '/includes/Experience.php';
        }
    },
    90,
);
