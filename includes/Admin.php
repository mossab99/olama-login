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
    const SECTIONS = [
        'overview' => 'Overview',
        'experience' => 'Experience',
        'access' => 'Access & Security',
        'performance' => 'Performance',
        'settings' => 'Settings',
    ];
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
            'call','whatsapp','support_ar',
            'support_en',
            'routes',
            'logout',
        ],
        'access' => ['limit', 'hold_minutes', 'account', 'privileged', 'network', 'proxy', 'school_ips', 'distinct', 'hold_source', 'single', 'roles', 'mfa',
            'private_blog', 'private_feed', 'private_rest_api'],
        'settings' => ['mode', 'days', 'profile', 'exam', 'bridge'],
    ];
    const CHECKS = ['hold_source', 'mfa', 'profile', 'exam', 'limit', 'art', 'academy', 'bridge',
        'private_blog', 'private_feed', 'private_rest_api'];
    const LABELS = [
        'academy' => 'Use Teacher and Family academy routes in live mode',
        'bridge' => 'Protect Members content when Members is inactive (independent of login mode)',
        'private_blog' => 'Require login across the front end',
        'private_feed' => 'Disable public feeds',
        'private_rest_api' => 'Require authentication for the REST API',
        'logo' => 'Logo attachment ID (0 uses the academy logo)',
        'color' => 'Button and link color',
        'art' => 'Show telescope illustration',
        'lang' => 'Default language',
        'ar' => 'Arabic welcome',
        'en' => 'English welcome',
        'support_ar' => 'Arabic help',
        'support_en' => 'English help',
        'routes' => 'Ordered rules, one per line. Use role=/path or cap:capability=/path',
        'logout' => 'Local logout destination',
        'limit' => 'Throttle failures',
        'account' => 'Failures per account and source',
        'privileged' => 'Sensitive account threshold',
        'hold_minutes' => 'Hold minutes (0 for fixed window, 5–60 from trigger)',
        'network' => 'Failures before stricter checks on repeated attempts from the same IP',
        'school_ips' => 'School public IP addresses (comma separated, exact addresses only)',
        'distinct' => 'Different failed accounts per IP in five minutes before an alert',
        'hold_source' => 'Also pause sign-ins from that IP until the window ends (except school IPs)',
        'proxy' => 'Trusted proxy addresses, comma separated',
        'single' => 'Single-session roles, comma separated. Paused in exam mode',
        'roles' => 'Additional roles requiring MFA, comma separated',
        'mfa' => 'Require Two-Factor for privileged accounts and selected roles',
        'mode' => 'Migration stage',
        'days' => 'Retention in days (1–30)',
        'profile' => 'Measure authentication performance',
        'exam' => 'Exam mode',
    ];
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
        add_submenu_page($parent, 'Olama Login', 'Olama Login', 'manage_options', 'olama-login', [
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
    static function save()
    {
        self::guard(true);
        check_admin_referer('ol_save');
        $section = field('section');
        if (!isset(self::GROUPS[$section])) {
            wp_die('Invalid section');
        }
        $raw = field('configuration');
        if ($section === 'academy' && (field('accept') !== '1' || $raw)) {
            wp_die('Invalid academy login request.');
        }
        $input = $raw ? json_decode($raw, true) : wp_unslash($_POST);
        if ($section === 'academy') {
            $input = ['mode' => 'live', 'academy' => '1', 'bridge' => '1'];
        }
        if ($raw && is_array($input)) {
            foreach (['call','whatsapp','policies', 'hold_minutes', 'school_ips', 'distinct', 'hold_source', 'academy', 'bridge', 'private_blog', 'private_feed', 'private_rest_api'] as $key) {
                $input[$key] ??= config($key);
            }
        }
        if (!is_array($input) || ($raw && array_diff_key(DEFAULTS, $input))) {
            wp_die('Invalid configuration');
        }
        $out = self::clean($input, $raw ? array_keys(DEFAULTS) : self::GROUPS[$section]);
        if ($out['policies']) {
            Networks::clean($out['policies'],$out['school_ips']);
            if ($out['policies'] !== config('policies') && !field('confirm_network')) wp_die('Confirm the network changes first.');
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
        if (str_contains($out['routes'], '@exam') && in_array($section, ['experience', 'settings'], true)) {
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
        wp_safe_redirect(add_query_arg(['saved' => '1', 'section' => $section === 'academy' ? 'overview' : $section], $target));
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
        if (field('handle') === 'others' && $id === get_current_user_id()) {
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
    static function form($section)
    {
        echo '<form method="post" action="' .
            esc_url(admin_url('admin-post.php')) .
            '"><input type="hidden" name="action" value="ol_save"><input type="hidden" name="section" value="' .
            esc_attr($section) .
            '">';
        wp_nonce_field('ol_save');
        foreach (self::GROUPS[$section] as $k) {
            if ($k === 'private_blog') {
                echo '<h3>Additional privacy rules</h3><p>Applies while Olama handles content permissions. Existing Members restrictions remain in force. Site-wide restrictions can affect public pages and integrations.</p>';
            }
            $v = config($k);
            if ($k === 'school_ips') {
                echo '<h3>School network</h3><p>School IPs keep account limits and alerts. Enter the public exit IPs before enabling network holds. Proxy addresses belong in the separate proxy field.</p>';
            }
            if ($k === 'single') echo '<h3>Sessions and two-factor authentication</h3>';
            echo '<label>' . esc_html(self::LABELS[$k]);
            if (in_array($k, self::CHECKS, true)) {
                echo '<input name="' .
                    esc_attr($k) .
                    '" type="checkbox" value="1" ' .
                    checked($v, 1, false) .
                    '>';
            } elseif ($k === 'mode' || $k === 'lang') {
                echo '<select name="' . esc_attr($k) . '">';
                foreach ($k === 'mode' ? ['observe', 'preview', 'live'] : ['ar', 'en'] as $choice) {
                    echo '<option ' . selected($choice, $v, false) . '>' . esc_html($choice) . '</option>';
                }
                echo '</select>';
            } elseif ($k === 'routes') {
                echo '<textarea name="routes" rows="5">' . esc_textarea($v) . '</textarea>';
            } else {
                echo '<input type="' .
                    ($k === 'color' ? 'color' : 'text') .
                    '" name="' .
                    esc_attr($k) .
                    '" value="' .
                    esc_attr($v) .
                    '">';
            }
            echo '</label>';
        }
        if ($section === 'settings') {
            echo '<label>Import full configuration JSON<textarea name="configuration" rows="4"></textarea></label>';
        }
        if ($section !== 'experience') {
            echo '<label>I verified enrollment, a challenge and offline recovery<input type="checkbox" name="confirm" value="1"></label>';
        }
        submit_button('Save');
        echo '</form>';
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
        echo '<label><input type="checkbox" name="confirm" required value="1">Confirm</label> <button class="button">' .
            esc_html($title) .
            '</button></form>';
    }
    static function sessions()
    {
        global $wpdb;
        if (!current_user_can('list_users')) {
            return;
        }
        echo '<h2>Privileged and selected accounts</h2>';
        $page = max(1, absint(field('users_page', $_GET)));
        [$users, $total] = Reports::users($page);
        foreach ($users as $u) {
            echo '<details><summary>' .
                esc_html($u->user_login . ' · ' . (Access::enrolled($u) ? 'Enrolled' : 'No verified MFA')) .
                '</summary>';
            foreach (['success', 'failure'] as $kind) {
                $last = $wpdb->get_var(
                    $wpdb->prepare(
                        'SELECT stamp FROM ' .
                            table() .
                            ' WHERE uid=%d AND kind=%s ORDER BY stamp DESC LIMIT 1',
                        $u->ID,
                        $kind,
                    ),
                );
                echo '<p>' .
                    esc_html('Last ' . $kind . ' · ' . ($last ? wp_date('Y-m-d H:i', $last) : 'Unknown')) .
                    '</p>';
            }
            foreach (Sessions::items($u->ID) as $h => $s) {
                echo '<p>' .
                    esc_html(
                        implode(' · ', [
                            $s['method'],
                            $s['device'],
                            $s['network'],
                            wp_date('Y-m-d H:i', $s['created']),
                            wp_date('Y-m-d H:i', $s['expires']),
                        ]),
                    ) .
                    '</p>';
                self::sessionForm($u->ID, $h, 'Revoke session');
            }
            if ($u->ID === get_current_user_id()) {
                self::sessionForm($u->ID, 'others', 'Revoke all other sessions');
            }
            echo '</details>';
        }
        if ($page > 1) {
            echo '<a href="' . esc_url(add_query_arg('users_page', $page - 1)) . '">Previous page</a> ';
        }
        if ($page * 100 < $total) {
            echo '<a href="' . esc_url(add_query_arg('users_page', $page + 1)) . '">Next 100 users</a>';
        }
    }
    static function block($name, $value)
    {
        echo '<h3>' . esc_html(ucfirst(str_replace('_', ' ', $name))) . '</h3>';
        if (!$value) {
            echo '<p>No observations</p>';
            return;
        }
        $matrix = is_array(reset($value));
        $headers = $matrix ? array_keys(reset($value)) : ['Value'];
        echo '<div style="overflow:auto"><table class="widefat striped"><thead><tr><th>Metric</th>';
        foreach ($headers as $title) {
            echo '<th>' . esc_html(ucfirst($title)) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($value as $key => $row) {
            echo '<tr><th scope="row">' . esc_html(ucfirst(str_replace('_', ' ', $key))) . '</th>';
            foreach ($matrix ? $row : [$row] as $cell) {
                echo '<td>' .
                    esc_html(is_bool($cell) ? ($cell ? 'Yes' : 'No') : $cell ?? 'Unknown') .
                    '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }
    static function render()
    {
        self::guard();
        $s = field('section', $_GET);
        if (!isset(self::SECTIONS[$s])) {
            $s = 'overview';
        }
        $r = Reports::build(false, $s === 'overview');
        echo '<div class="wrap ol-admin"><h1>Olama Login · ' . esc_html(config('mode')) . '</h1><nav>';
        foreach (self::SECTIONS as $k => $label) {
            echo '<a class="' .
                ($s === $k ? 'selected' : '') .
                '" href="' .
                esc_url(add_query_arg('section', $k, menu_page_url('olama-login', false))) .
                '">' .
                esc_html($label) .
                '</a>';
        }
        echo '</nav><section><h2>' . esc_html(self::SECTIONS[$s]) . '</h2>';
        if (isset($_GET['saved'])) {
            echo '<p role="status">Settings saved.</p>';
        }
        if ($s === 'overview') {
            Academy::panel();
            echo '<p>Last 24 hours · newest 1,000 observations · ' .
                esc_html($r['coverage']['last'] ? wp_date('Y-m-d H:i', $r['coverage']['last']) : 'No data') .
                '</p><div class="ol-grid">';
            foreach (
                $r['health'] + [
                    'mean_ms' => $r['duration_ms']['mean'],
                    'p95_ms' => $r['duration_ms']['p95'],
                    'MFA_enrolled' => $r['mfa']['enrolled'] . ' / ' . $r['mfa']['protected_candidates'],
                ]
                as $k => $v
            ) {
                echo '<article>' .
                    esc_html(ucfirst(str_replace('_', ' ', $k))) .
                    '<strong>' .
                    esc_html($v ?? 'Unknown') .
                    '</strong></article>';
            }
            echo '</div><h3>Next steps</h3>';
            foreach ($r['recommendations'] as $warning) {
                echo '<p>' . esc_html($warning) . '</p>';
            }
            self::block('Security events', $r['security']);
            self::block('Failed attempts', $r['failures']);
        }
        if ($s === 'experience') {
            echo '<p>Preview is available in preview and live mode. The shortcode opens the native sign-in flow.</p>';
            echo '<p>Use @exam as a role destination during exam mode. Saving resolves the published Exam Engine page. Explicit local links have priority.</p>';
            if (config('mode') !== 'observe' && !(defined('OLAMA_LOGIN_NATIVE') && OLAMA_LOGIN_NATIVE)) {
                echo '<a href="' .
                    esc_url(admin_url('admin-post.php?action=ol_preview')) .
                    '">Preview design</a>';
            }
        }
        if ($s === 'access') {
            Membership::panel();
            echo '<p>' .
                (Access::provider() ? 'Two-Factor detected' : 'Two-Factor unavailable') .
                ' · Enroll in your WordPress profile and store recovery codes offline. Temporary expiry is managed in Olama Users.</p>';
            self::block('Recent security events', $r['security']);
            self::sessions();
        }
        if ($s === 'performance') {
            foreach (
                [
                    'coverage',
                    'duration_ms',
                    'exam_ms',
                    'hourly_ms',
                    'stages_ms',
                    'resources',
                    'counts',
                    'redirects',
                ]
                as $key
            ) {
                self::block($key, $r[$key]);
            };
        }
        if ($s === 'settings') {
            self::block('Integrations', $r['integrations']);
            echo '<form method="get" action="' .
                esc_url(admin_url('admin-post.php')) .
                '"><input type="hidden" name="action" value="ol_export">';
            wp_nonce_field('ol_export');
            echo '<select name="type"><option>redacted</option><option>investigation</option><option>configuration</option></select> <select name="period"><option>1h</option><option selected>24h</option><option>7d</option><option>30d</option><option>custom</option></select><input type="date" name="from"><input type="date" name="to"><label>Event page<input type="number" name="batch" min="1" value="1"></label><label>User page<input type="number" name="users_page" min="1" value="1"></label><button class="button">Download JSON</button></form>';
        }
        if (isset(self::GROUPS[$s]) && current_user_can('edit_users')) {
            self::form($s);
        }
        echo '</section></div>';
    }
}
add_action('admin_menu', [Admin::class, 'menu'], 999);
add_action('admin_post_ol_save', [Admin::class, 'save']);
add_action('admin_post_ol_export', [Admin::class, 'download']);
add_action('admin_post_ol_revoke', [Admin::class, 'revoke']);
add_action('admin_enqueue_scripts', function () {
    if (field('page', $_GET) === 'olama-login') {
        wp_enqueue_style('ol-admin', plugins_url('assets/admin.css', FILE), [], VERSION);
    }
});
