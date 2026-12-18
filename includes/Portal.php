<?php
namespace Olama\Login;
defined('ABSPATH') || exit;

final class Portal {
    public static function restricted($user): bool {
        if (!config('academy') || !$user instanceof \WP_User || !$user->ID ||
            in_array('administrator', $user->roles, true) ||
            (is_multisite() && is_super_admin($user->ID))) return false;
        return Academy::matches($user, 'teacher') || Academy::family($user);
    }

    public static function boot() {
        add_filter('show_admin_bar', fn($show) => $show && !self::restricted(wp_get_current_user()), PHP_INT_MAX);
        add_filter('olama_dashboard_allow_profile', fn($show) => $show && !self::restricted(wp_get_current_user()));
        add_filter('map_meta_cap', static function ($caps, $cap, $actor) {
            if (in_array($cap, ['edit_user','edit_users','promote_user','promote_users','create_users',
                'delete_users','create_app_password','edit_app_password','delete_app_password','delete_app_passwords'], true)
                && self::restricted(get_userdata($actor))) return ['do_not_allow'];
            return $caps;
        }, PHP_INT_MAX, 3);
        add_filter('wp_pre_insert_user_data', static function ($data, $update, $id) {
            if ($update && (int)$id === get_current_user_id() && self::restricted(wp_get_current_user())) return [];
            return $data;
        }, PHP_INT_MAX, 3);
        add_filter('allow_password_reset', fn($allow, $id) =>
            self::restricted(get_userdata($id)) ? false : $allow, PHP_INT_MAX, 2);
        add_filter('send_retrieve_password_email', fn($send, $login, $user) =>
            $send && !self::restricted($user), PHP_INT_MAX, 3);
        add_action('validate_password_reset', static function ($errors, $user) {
            if (self::restricted($user)) $errors->add('managed_account', config('support_'.config('lang')));
        }, PHP_INT_MAX, 2);
        add_action('init', [self::class,'gate'], 99);
        add_action('admin_init', [self::class,'gate'], PHP_INT_MIN);
    }

    public static function gate() {
        global $pagenow, $plugin_page;
        if (!is_admin() || !self::restricted($user = wp_get_current_user())) return;
        if (in_array($pagenow, ['admin-ajax.php','admin-post.php'], true)) return;
        $teacher = Academy::matches($user,'teacher');
        $hub = $teacher && current_user_can('olama_hub_access') && class_exists('Olama_Dashboard_Admin');
        if ($hub && $pagenow === 'async-upload.php' && current_user_can('upload_files')) return;
        if ($hub && $pagenow === 'admin.php' && !is_network_admin() && !is_user_admin()) {
            // WordPress populates plugin_page and registers the menus after init.
            if (current_filter() === 'init') return;
            if ($plugin_page === 'olama-dashboard' ||
                (is_string($plugin_page) && apply_filters('olama_dashboard_permits_page', false, $plugin_page))) {
                self::navigation();
                return;
            }
        }
        if (in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET','HEAD'], true)) {
            $target = $hub ? Academy::destinations()['teacher'] :
                ($teacher ? home_url('/') : Academy::destinations()['family']);
            wp_safe_redirect($target, 302, 'Olama Login');
            exit;
        }
        wp_die(esc_html__('Access denied.'), '', ['response'=>403]);
    }

    private static function navigation() {
        add_action('admin_head', static function () {
            global $menu, $submenu;
            $menu = $submenu = [];
            echo '<style>html.wp-toolbar{padding-top:0!important}#adminmenumain,#wpadminbar,#wpfooter,#screen-meta-links{display:none!important}#wpcontent,#wpfooter{margin:0!important}#wpcontent{padding:0 14px}#wpbody{padding-top:0!important}.ol-portal{display:flex;justify-content:space-between;background:#102b43;padding:14px 20px;border-radius:0 0 14px 14px}.ol-portal a{color:white;font-weight:600;text-decoration:none}.ol-portal a:focus{outline:2px solid #ffc765}</style>';
        }, PHP_INT_MAX);
        add_action('wp_before_admin_bar_render', static function () {
            global $wp_admin_bar;
            foreach ((array)$wp_admin_bar->get_nodes() as $node) $wp_admin_bar->remove_node($node->id);
        }, PHP_INT_MAX);
        add_action('in_admin_header', static function () {
            $ar = config('lang') === 'ar';
            echo '<nav class="ol-portal"><a href="'.esc_url(Academy::destinations()['teacher']).'">'.($ar?'لوحة المعلم':'Teacher dashboard').'</a><a href="'.esc_url(wp_logout_url(home_url('/'))).'">'.($ar?'تسجيل الخروج':'Sign out').'</a></nav>';
        });
    }
}
