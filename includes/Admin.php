<?php
namespace Olama\Login;
defined('ABSPATH') || exit();
require_once __DIR__ . '/Reports.php';
final class Sessions extends \WP_User_Meta_Session_Tokens
{
    static function handle($id, $verifier)
    {
        return hash_hmac('sha256', $id . '|' . $verifier, wp_salt('nonce'));
    }
    static function items($id)
    {
        if (get_class(\WP_Session_Tokens::get_instance($id)) !== \WP_User_Meta_Session_Tokens::class) {
            return [];
        }
        $out = [];
        foreach ((new self($id))->get_sessions() as $verifier => $item) {
            $out[self::handle($id, $verifier)] = [
                'created' => $item['login'] ?? 0,
                'expires' => $item['expiration'],
                'device' => preg_match('/Mobile|Android|iPhone/i', $item['ua'] ?? '')
                    ? 'Mobile'
                    : 'Desktop / unknown',
                'network' => substr(hash_hmac('sha256', $item['ip'] ?? '', wp_salt('nonce')), 0, 10),
                'method' => isset($item['two-factor-login']) ? 'MFA' : 'WordPress',
            ];
        }
        return $out;
    }
    static function revoke($id, $handle)
    {
        if (!isset(self::items($id)[$handle])) {
            return false;
        }
        $m = new self($id);
        foreach ($m->get_sessions() as $v => $s) {
            if (hash_equals(self::handle($id, $v), $handle)) {
                $m->update_session($v);
                return true;
            }
        }
        return false;
    }
}
final class Admin
{
    const GROUPS = [
        'networks' => ['proxy','school_ips','policies'],
        'academy' => ['mode', 'academy', 'bridge'],
        'experience' => [
            'academy',
            'logo',
            'color',
            'art',
            'lang',
            'ar',
            'en',
            'caption_ar','caption_en','call','whatsapp','support_ar',
            'support_en',

        ],
        'access' => ['limit','hold_minutes','account','privileged','network','distinct','hold_source','roles','mfa'],
        'pages' => ['private_blog','private_feed','private_rest_api'],
        'roles' => ['destinations','single','routes','logout'],
        'rollout' => ['mode'],
        'settings' => ['days', 'profile', 'exam', 'bridge'],
    ];
    const CHECKS = ['hold_source', 'mfa', 'profile', 'exam', 'limit', 'art', 'academy', 'bridge',
        'private_blog', 'private_feed', 'private_rest_api'];
    static function guard($write = false)
    {
        if (!current_user_can('manage_options') || ($write && !current_user_can('edit_users'))) {
            wp_die('Forbidden', '', ['response' => 403]);
        }
    }
    static function menu()
    {
        global $menu;
        $parent =
            in_array('olama-tools', array_column($menu, 2), true) && current_user_can('olama_access_tools')
                ? 'olama-tools'
                : 'options-general.php';
        add_submenu_page($parent, Console::t('الدخول والوصول','Login & Access'), Console::t('الدخول والوصول','Login & Access'), class_exists('Olama_Users_Navigation') ? 'olama_page_login' : 'manage_options', 'olama-login', [
            self::class,
            'render',
        ]);
    }
    private static function schoolAddresses($value)
    {
        try { return implode(',', Networks::parse($value)); }
        catch (\InvalidArgumentException $e) { wp_die(esc_html($e->getMessage())); }
    }
    static function clean($input, $keys)
    {
        $out = array_replace(DEFAULTS, array_intersect_key(get_option('ol_login', []), DEFAULTS));
        foreach ($keys as $k) {
            $v = $input[$k] ?? '';
            if ($k==='destinations') {
                if (!is_array($v)) wp_die('Invalid destinations');
                $out[$k]=[];
                foreach ($v as $role=>$url) {
                    if (!is_string($url) || !is_string($role) || sanitize_key($role)!==$role) wp_die('Invalid role');
                    if ($url==='') continue;
                    if (!Access::safe($url)) wp_die('Use a local destination');
                    $out[$k][$role]=$url;
                }
                continue;
            }
            if ($k==='single' && is_array($v)) $v=implode(',',array_map('sanitize_key',$v));
            if ($k==='policies') {
                $out[$k] = Networks::clean($v,$out['school_ips']);
                continue;
            }
            if (!is_scalar($v)) {
                wp_die('Invalid value');
            }
            $v = trim((string) $v);
            $out[$k] = match ($k) {
                'mode' => in_array($v, ['observe', 'preview', 'live'], true) ? $v : 'observe',
                'call','whatsapp' => !$v || preg_match('/^\+[1-9][0-9]{6,14}$/D',$v) ? $v : wp_die('Use an international number starting with +.'),
                'lang' => $v === 'en' ? 'en' : 'ar',
                'color' => sanitize_hex_color($v) ?: DEFAULTS['color'],
                'logo' => absint($v),
                'hold_minutes' => (int)$v > 0 ? min(60,max(5,(int)$v)) : 0,
                'days' => min(30, max(1, (int) $v)),
                'privileged', 'network', 'account', 'distinct' => min(10000, max(2, (int) $v)),
                'school_ips' => self::schoolAddresses($v),
                'proxy' => self::schoolAddresses($v),
                'roles', 'single' => implode(',', array_filter(array_map('sanitize_key', explode(',', $v)))),
                'routes' => sanitize_textarea_field($v),
                'logout' => Access::safe($v) ? $v : '',
                default => in_array($k, self::CHECKS, true) ? (int) (bool) $v : sanitize_text_field($v),
            };
        }
        return $out;
    }
    static function stageAllowed($from,$to) {
        return $from!=='observe' || $to!=='live';
    }
    static function save()
    {
        self::guard(true);
        check_admin_referer('ol_save');
        $section = field('section');
        if (!isset(self::GROUPS[$section])) {
            wp_die('Invalid section');
        }
        if (field('complete')!=='1') wp_die('Incomplete form. Reload the page and try again.');
        $raw = field('configuration');
        if ($section === 'academy' && (field('accept') !== '1' || $raw)) {
            wp_die('Invalid academy login request.');
        }
        $input = $raw ? json_decode($raw, true) : wp_unslash($_POST);
        if ($section === 'academy') {
            $input = ['mode' => 'live', 'academy' => '1', 'bridge' => '1'];
        }
        if ($raw && is_array($input)) {
            foreach (['caption_ar','caption_en','destinations','call','whatsapp','policies', 'hold_minutes', 'school_ips', 'distinct', 'hold_source', 'academy', 'bridge', 'private_blog', 'private_feed', 'private_rest_api'] as $key) {
                $input[$key] ??= config($key);
            }
        }
        if (!is_array($input) || ($raw && array_diff_key(DEFAULTS, $input))) {
            wp_die('Invalid configuration');
        }
        $out = self::clean($input, $raw ? array_keys(DEFAULTS) : self::GROUPS[$section]);
        if (!self::stageAllowed(config('mode'),$out['mode'])) wp_die('Preview the sign-in page before going live.');
        if ($section==='networks' && !$raw) {
            $out['policies']+=array_diff_key(config('policies'),wp_roles()->roles);
        }
        if ($section==='roles' && !$raw) {
            $out['destinations']+=array_diff_key(config('destinations'),wp_roles()->roles);
            $out['single']=implode(',',array_unique(array_filter(array_merge(explode(',',$out['single']),array_diff(Access::list('single'),array_keys(wp_roles()->roles))))));
        }
        if ($out['policies'] !== config('policies') && !field('confirm_network')) wp_die('Confirm the network changes first.');
        if ($out['policies']) {
            Networks::clean($out['policies'],$out['school_ips']);

        }
        if (config('bridge') && !$out['bridge'] && !function_exists('members_plugin')) {
            wp_die('Reactivate Members before removing protection for restricted content.');
        }
        if (
            $out['mode'] === 'live' &&
            class_exists('Olama_Users_Plugin') &&
            !method_exists('Olama_Users_Plugin', 'family_candidate')
        ) {
            wp_die('Update Olama Users first.');
        }
        if (
            $out['mfa'] &&
            (!config('mfa') || (!live() && $out['mode'] === 'live') || config('roles') !== $out['roles'])
        ) {
            if (!field('confirm') || !Access::provider() || !Access::enrolled(wp_get_current_user())) {
                wp_die('Verify provider, administrator enrollment and recovery first.');
            }
            $page = 1;
            do {
                $q = new \WP_User_Query([
                    'number' => 100,
                    'paged' => $page,
                    'orderby' => 'ID',
                    'order' => 'ASC',
                    'fields' => 'all_with_meta',
                ]);
                foreach ($q->get_results() as $u) {
                    if (
                        (Access::privileged($u) || array_intersect($u->roles, explode(',', $out['roles']))) &&
                        !Access::enrolled($u)
                    ) {
                        wp_die('Enroll every protected user first.');
                    }
                }
            } while ($page++ * 100 < $q->get_total());
        }
        $policy_changed = config('mfa') !== $out['mfa'] || config('roles') !== $out['roles'];
        if (str_contains($out['routes'], '@exam') && in_array($section, ['roles', 'settings'], true)) {
            $exam_url = function_exists('olama_exam_get_shortcode_page_url')
                ? olama_exam_get_shortcode_page_url()
                : '';
            if (!Access::safe($exam_url)) {
                wp_die('Publish the Exam Engine shortcode page before saving @exam.');
            }
            update_option('ol_login_exam_page', $exam_url, false);
        }
        update_option('ol_login', $out);
        if ($policy_changed) {
            Telemetry::security('mfa_policy');
        }
        Telemetry::security('configuration');
        $target = wp_get_referer() ?: admin_url('admin.php?page=olama-login');
        wp_safe_redirect(add_query_arg(['saved' => '1', 'section' => in_array($section,['academy','rollout'],true) ? 'overview' : $section], $target));
        exit();
    }
    static function revoke()
    {
        self::guard(true);
        $id = absint(field('uid'));
        check_admin_referer('ol_revoke_' . $id);
        if (!field('confirm') || !current_user_can('edit_user', $id)) {
            wp_die('Forbidden');
        }
        if (field('handle')==='release') {
            Access::release($id);
            Telemetry::security('hold_released',$id);
            wp_safe_redirect(wp_get_referer() ?: admin_url());
            exit;
        }
        if (field('handle')==='all') {
            \WP_Session_Tokens::get_instance($id)->destroy_all();
        } elseif (field('handle') === 'others' && $id === get_current_user_id()) {
            wp_destroy_other_sessions();
        } elseif (!Sessions::revoke($id, field('handle'))) {
            wp_die('Session unavailable');
        }
        Telemetry::security('session_revoked', $id);
        do_action('olama_login_session_revoked', ['uid' => $id, 'actor' => get_current_user_id()]);
        wp_safe_redirect(wp_get_referer() ?: admin_url());
        exit();
    }
    static function download()
    {
        $type = field('type', $_GET);
        self::guard($type !== 'redacted');
        check_admin_referer('ol_export');
        if ($type === 'investigation' && !current_user_can('list_users')) {
            wp_die('Forbidden');
        }
        nocache_headers();
        header('Content-Disposition: attachment; filename="olama-login.json"');
        wp_send_json(
            $type === 'configuration' ? self::clean([], []) : Reports::build($type === 'investigation'),
            200,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE,
        );
    }
    static function sessionForm($id, $handle, $title)
    {
        echo '<form method="post" action="' .
            esc_url(admin_url('admin-post.php')) .
            '"><input type="hidden" name="action" value="ol_revoke"><input type="hidden" name="uid" value="' .
            (int) $id .
            '"><input type="hidden" name="handle" value="' .
            esc_attr($handle) .
            '">';
        wp_nonce_field('ol_revoke_' . $id);
        echo '<label><input type="checkbox" name="confirm" required value="1">'.esc_html(Console::t('تأكيد','Confirm')).'</label> <button class="button">' .
            esc_html($title) .
            '</button></form>';
    }
    static function render() { Console::render(); }
}
require_once __DIR__.'/Console.php';
add_action('admin_menu', [Admin::class, 'menu'], 999);
add_action('admin_post_ol_save', [Admin::class, 'save']);
add_action('admin_post_ol_export', [Admin::class, 'download']);
add_action('admin_post_ol_revoke', [Admin::class, 'revoke']);
add_action('admin_enqueue_scripts', function () {
    if (field('page', $_GET) === 'olama-login') {
        if (field('section',$_GET)==='experience') wp_enqueue_media();
        wp_enqueue_script('ol-console',plugins_url('assets/admin.js',FILE),[],VERSION,true);
        wp_enqueue_style('ol-admin', plugins_url('assets/admin.css', FILE), [], VERSION . '-2');
    }
});
