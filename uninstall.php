<?php
defined('WP_UNINSTALL_PLUGIN') || exit();
wp_clear_scheduled_hook('ol_login_clean');
// Keep evidence and settings unless deletion was explicitly requested in wp-config.
if (defined('OLAMA_LOGIN_PURGE') && OLAMA_LOGIN_PURGE === true) {
    global $wpdb;
    foreach (['events', 'limits'] as $name) {
        $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $wpdb->prefix . 'ol_login_' . $name));
    }
    delete_option('ol_login_role_backup');
    delete_option('ol_login_schema');
    delete_option('ol_login_exam_page');
    delete_option('ol_login');
}
