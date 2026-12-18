<?php
namespace Olama\Login;
defined('ABSPATH') || exit();
final class Access
{
    static array $keys = [],
        $hits = [];
    static $subject = false;
    private static ?array $identity = null;
    private static bool $denied = false;
    private static ?\WP_Error $rejection = null;
    private static int $expiry = 0;
    private static bool $showHold = false;
    private static bool $school = false;

    static function digits(string $value): string
    {
        if (!preg_match('/\A[0-9٠-٩۰-۹]+\z/u', $value)) return $value;
        return strtr($value, array_combine(preg_split('//u', '٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY), str_split('01234567890123456789')));
    }
    static function exam()
    {
        $active = (bool) config('exam');
        // A redirect hint must never let a caller change session policy.
        return (bool) apply_filters('olama_login_exam_active', $active);
    }
    static function list($key)
    {
        return array_filter(array_map('trim', explode(',', config($key))));
    }
    static function privileged($user)
    {
        if (!$user) {
            return false;
        }
        if (
            is_callable(['Olama_Security_User_Monitor', 'is_privileged']) &&
            \Olama_Security_User_Monitor::is_privileged($user)
        ) {
            return true;
        }
        foreach (
            [
                'manage_options',
                'install_plugins',
                'create_users',
                'delete_users',
                'edit_users',
                'promote_users',
                'update_core',
                'activate_plugins',
                'update_plugins',
                'update_themes',
                'edit_theme_options',
                'unfiltered_html',
            ]
            as $cap
        ) {
            if (user_can($user, $cap)) {
                return true;
            }
        }
        return in_array('administrator', $user->roles, true);
    }
    static function required($user)
    {
        return config('mfa') &&
            (self::privileged($user) || array_intersect($user->roles, self::list('roles')));
    }
    static function provider()
    {
        return is_callable(['Two_Factor_Core', 'is_user_using_two_factor']) &&
            has_filter('authenticate', ['Two_Factor_Core', 'filter_authenticate']) !== false &&
            has_action('wp_login', ['Two_Factor_Core', 'wp_login']) !== false;
    }
    static function enrolled($user)
    {
        return self::provider() && \Two_Factor_Core::is_user_using_two_factor($user);
    }
    static function status($u)
    {
        if (!$u || !Networks::allowed($u)) {
            return false;
        }
        $type = get_user_meta($u->ID, 'olama_identity_type', true);
        if (get_user_meta($u->ID, 'olama_account_status', true) === 'suspended') {
            return false;
        }
        $row =
            (int) (self::$identity['wp_user_id'] ?? 0) === $u->ID
                ? self::$identity
                : (function_exists('olama_users_get_identity')
                    ? olama_users_get_identity($u->ID)
                    : null);
        if (($type && !$row) || ($row && $row['account_status'] !== 'active')) {
            return false;
        }
        if ($type === 'temp_family' || ($row['identity_type'] ?? '') === 'temp_family') {
            return function_exists('olama_users_temp_family_is_expired') &&
                !olama_users_temp_family_is_expired($u->ID);
        }
        return true;
    }
    static function error($code)
    {
        return new \WP_Error($code, __('Sign-in failed.', 'olama-login'));
    }
    static function ip()
    {
        $remote = $_SERVER['REMOTE_ADDR'] ?? '';
        $forward = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';
        if (Networks::contains($remote, config('proxy')) && filter_var($forward, FILTER_VALIDATE_IP)) {
            return $forward;
        }
        return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : 'unknown';
    }
    static function subject($name)
    {
        $u = get_user_by('login', $name);
        if (!$u && is_email($name)) {
            $u = get_user_by('email', $name);
        }
        if (!$u && ctype_digit($name)) {
            $u = get_user_by('login', 'tf_' . $name);
        }
        return $u;
    }
    private static array $holds = [];
    private static int $remaining = -1;
    public static function release($id) {
        return update_user_meta($id, '_ol_limit_epoch', wp_generate_uuid4());
    }
    private static function startHold($i) {
        global $wpdb;
        if (empty(self::$holds[$i])) return;
        $now = time();
        $until = $now + 60 * config('hold_minutes');
        $sql = 'INSERT INTO '.table('limits').' (bucket,until_ts,hits) VALUES (%s,%d,1)
                ON DUPLICATE KEY UPDATE until_ts=IF(until_ts <= %d,%d,until_ts)';
        if (false === $wpdb->query($wpdb->prepare($sql,self::$holds[$i],$until,$now,$until))) Telemetry::security('counter_error');
    }
    static function limit($name, $purpose = 'login')
    {
        global $wpdb;
        self::$showHold = false;
        self::$remaining = -1;
        self::$holds = [];
        self::$keys = self::$hits = [];
        $name = self::digits($name);
        self::$subject = self::subject($name);
        Telemetry::$uid = self::$subject ? (int) self::$subject->ID : 0;
        if (!config('limit')) {
            return null;
        }
        $account = self::$subject ? 'id' . self::$subject->ID : 'name' . strtolower($name);
        if (self::$subject && ($epoch = get_user_meta(self::$subject->ID,'_ol_limit_epoch',true))) $account .= ':' . $epoch;
        $ip = self::ip();
        if ($ip !== 'unknown') $ip = inet_ntop(inet_pton($ip));
        self::$school = $ip === 'unknown' || Networks::contains($ip, config('school_ips'));
        $window = intdiv(time(), 300);
        self::$expiry = ($window + 1) * 300;
        self::$keys = array_map(fn($s) => hash_hmac('sha256', "$purpose|$window|$s", wp_salt()), [
            $account,
            'ip' . $ip,
            $account . '|' . $ip,
            'distinct|' . $ip,
            'public|' . strtolower($name) . '|' . $ip,
        ]);
        if (config('hold_minutes') && $purpose === 'login') {
            self::$holds = array_map(fn($v)=>hash_hmac('sha256',"hold|$v",wp_salt()), [
                $account, "$account|$ip", "source|$ip", "public|".strtolower($name)."|$ip"
            ]);
        }
        $all = array_merge(self::$keys,self::$holds);
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT bucket,hits,until_ts FROM ' . table('limits') . ' WHERE bucket IN (' . implode(',',array_fill(0,count($all),'%s')) . ')',
                ...$all,
            ),
            OBJECT_K,
        );
        if ($wpdb->last_error) {
            return self::error('ol_storage');
        }
        self::$hits = array_map(fn($k) => (int) ($rows[$k]->hits ?? 0), self::$keys);
        [$a, $n, $pair, $distinct, $public] = self::$hits;
        $source = $purpose === 'login' && !self::$school && config('hold_source') && $distinct >= config('distinct');
        $until = 0;
        foreach (self::$holds as $index=>$key) {
            if ($index === 3 || ($index === 2 && (self::$school || !config('hold_source')))) continue;
            $end = (int)($rows[$key]->until_ts ?? 0);
            if ($end <= time()) continue;
            if ($index === 2) $source = true;
            $until = max($until,$end);
        }
        $base = self::privileged(self::$subject) ? config('privileged') : config('account');
        if (
            $until || $source || $a >= 3 * $base ||
            $pair >= $base ||
            (!self::$school && $n >= config('network') && $pair >= 2) ||
            ($a >= $base && $pair >= max(2, $base - intdiv($a, 2)))
        ) {
            // Do not disclose privileged thresholds, account aliases or failures from another IP.
            if ($until) self::$expiry = $until;
            self::$showHold = $source || $public >= config('account') || (self::$holds && ($rows[self::$holds[3]]->until_ts ?? 0) > time());
            Telemetry::$data['throttled'] = true;
            do_action('olama_login_rate_limit_triggered', [
                'uid' => Telemetry::$uid,
                'request' => Telemetry::$data['request'],
            ]);
            return self::error('ol_rate');
        }
        return null;
    }
    static function count()
    {
        global $wpdb;
        if (!config('limit') || !self::$keys) {
            return;
        }
        $expiry = self::$expiry;
        $sql =
            'INSERT INTO ' .
            table('limits') .
            ' (bucket,until_ts,hits) VALUES (%s,%d,1),(%s,%d,1),(%s,%d,1) ON DUPLICATE KEY UPDATE hits=hits+1';
        $keys = array_slice(self::$keys, 0, 3);
        sort($keys);
        if (
            false ===
            $wpdb->query($wpdb->prepare($sql, $keys[0], $expiry, $keys[1], $expiry, $keys[2], $expiry))
        ) {
            Telemetry::security('counter_error');
        }
    }
    private static function trackFailure($code)
    {
        global $wpdb;
        if (count(self::$keys) !== 5 || self::$expiry <= time()) return;
        $table = table('limits');
        $upsert = "INSERT INTO $table (bucket,until_ts,hits) VALUES (%s,%d,1) ON DUPLICATE KEY UPDATE hits=hits+1";
        if (!self::$showHold) {
            $wpdb->query($wpdb->prepare($upsert, self::$keys[4], self::$expiry));
        }
        if (!in_array($code, ['incorrect_password', 'invalid_username', 'invalid_email'], true)) return;
        // The unique bucket key elects a single writer for each account/IP/window.
        $once = "INSERT IGNORE INTO $table (bucket,until_ts,hits) VALUES (%s,%d,1)";
        $marker = hash('sha256', 'seen|' . self::$keys[2]);
        if (1 !== $wpdb->query($wpdb->prepare($once, $marker, self::$expiry))) return;
        $key = self::$keys[3];
        $wpdb->query($wpdb->prepare($upsert, $key, self::$expiry));
        $count = $wpdb->get_var($wpdb->prepare("SELECT hits FROM $table WHERE bucket=%s", $key));
        if ((int) $count >= config('distinct') &&
            1 === $wpdb->query($wpdb->prepare($once, hash('sha256', 'alert|' . $key), self::$expiry))) {
            if (!self::$school && config('hold_source')) self::startHold(2);
            Telemetry::security(self::$school ? 'shared_network_guessing' : 'cross_account_guessing');
        }
    }
    static function failed($name, $code)
    {
        if ($code !== 'ol_origin') self::trackFailure($code);
        if ($code === 'ol_rate' && !self::$showHold && self::$keys) {
            self::$remaining=config('account') - (self::$hits[4]+1);
        }
        if ($code === 'ol_rate' || $code === 'ol_origin') {
            return;
        }
        self::count();
        if (self::$keys) {
            global $wpdb;
            $base = self::privileged(self::$subject) ? config('privileged') : config('account');
            self::$remaining = config('account') - (self::$hits[4] + 1);
            if (self::$holds) {
                $actual = $wpdb->get_results($wpdb->prepare('SELECT bucket,hits FROM '.table('limits').' WHERE bucket IN (%s,%s,%s)',self::$keys[0],self::$keys[2],self::$keys[4]),OBJECT_K);
                $a = (int)($actual[self::$keys[0]]->hits ?? 0);
                $pair = (int)($actual[self::$keys[2]]->hits ?? 0);
                if ($a >= 3*$base) self::startHold(0);
                if ($pair >= $base || ($a >= $base && $pair >= max(2,$base-intdiv($a,2)))) self::startHold(1);
                if (($actual[self::$keys[4]]->hits ?? 0) >= config('account')) self::startHold(3);
            }
        }
        if (
            (self::$hits[2] ?? -1) + 1 ===
            (self::privileged(self::$subject) ? config('privileged') : config('account'))
        ) {
            Telemetry::security('throttle', Telemetry::$uid);
        }
        if ($code === 'ol_status' || $code === 'ol_mfa') {
            Telemetry::security($code, Telemetry::$uid);
        }
    }
    static function success($user)
    {
        if ((self::$hits[0] ?? 0) >= 3) {
            Telemetry::security('success_after_failures', $user->ID);
        }
        if (!self::exam() && array_intersect(self::list('single'), $user->roles) && !empty(self::$token)) {
            \WP_Session_Tokens::get_instance($user->ID)->destroy_others(self::$token);
        }
        self::$token = null;
    }
    private static ?string $token = null;
    static function authenticate($prior, $name, #[\SensitiveParameter] $password)
    {
        if ($prior !== null) {
            return $prior;
        }
        if ($name === '' || $password === '') {
            return wp_authenticate_username_password(null, $name, $password);
        }
        $original = $password;
        $name = self::digits($name);
        Telemetry::begin('identity');
        $login = $name;
        $family = null;
        if (ctype_digit($name) && class_exists('Olama_Users_DB')) {
            $family = \Olama_Users_DB::get_identity('family', $name);
            if ($family) {
                self::$identity = $family;
                $u = get_userdata($family['wp_user_id']);
                if (!$u || $family['account_status'] !== 'active') {
                    return self::error('ol_status');
                }
                $login = $u->user_login;
                $password = \Olama_Users_Plugin::instance()->family_candidate($u, $password);
                if ($password === null) {
                    return self::error('incorrect_password');
                }
            } elseif (!get_user_by('login', $name)) {
                $temp = get_user_by('login', 'tf_' . $name);
                if ($temp) {
                    $row = olama_users_get_identity($temp->ID);
                    if (($row['identity_type'] ?? '') === 'temp_family') {
                        self::$identity = $row;
                        $login = $temp->user_login;
                    }
                }
            }
        }
        Telemetry::end('identity');
        Telemetry::begin('credential');
        $r = wp_authenticate_username_password(null, $login, $password);
        if (
            is_wp_error($r) &&
            $r->get_error_code() === 'invalid_username' &&
            is_email($login) &&
            !get_user_by('login', $login)
        ) {
            $r = wp_authenticate_email_password(null, $login, $password);
        }
        Telemetry::end('credential');
        if ($family || ($login !== $name && isset($temp) && $temp)) {
            Telemetry::begin('audit');
            \Olama_Users_DB::audit(
                is_wp_error($r) ? 'login_failed' : 'login_succeeded',
                $family ? $u->ID : $temp->ID,
                $family ? 'family' : 'temp_family',
                $family ? $name : olama_users_get_identity($temp->ID)['oracle_identifier'],
                is_wp_error($r) ? 'failed' : 'success',
            );
            Telemetry::end('audit');
        }
        if (
            !self::$denied &&
            is_wp_error($r) &&
            in_array($r->get_error_code(), ['invalid_username', 'invalid_email', 'incorrect_password'], true)
        ) {
            return wp_authenticate_application_password($r, $name, $original);
        }
        return $r;
    }
    static function safe($url)
    {
        if (!is_string($url) || !$url || wp_validate_redirect($url, '') !== $url) {
            return false;
        }
        $parts = wp_parse_url($url);
        if (!$parts || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $path = rawurldecode($parts['path'] ?? '/');
        if (
            str_contains($path, '\\') ||
            str_starts_with($path, '//') ||
            stripos($path, 'wp-login.php') !== false
        ) {
            return false;
        }
        if (!isset($parts['host'])) {
            return str_starts_with($url, '/');
        }
        foreach ([home_url(), site_url()] as $root) {
            $b = wp_parse_url($root);
            if (
                strtolower($parts['host']) === strtolower($b['host']) &&
                ($parts['scheme'] ?? '') === $b['scheme'] &&
                ($parts['port'] ?? null) === ($b['port'] ?? null)
            ) {
                return true;
            }
        }
        return false;
    }
    static function route($default, $requested, $u)
    {
        if (!($u instanceof \WP_User)) {
            return $default;
        }
        $requested = self::safe($requested) && $requested !== admin_url() ? $requested : '';
        $preferred = null;
        $reserved = false;
        $allowed = false;
        foreach (explode("\n", config('routes')) as $line) {
            [$key, $url] = array_pad(array_map('trim', explode('=', trim($line), 2)), 2, '');
            if ($url === '@exam') {
                if (!self::exam() || !shortcode_exists('olama_exam')) {
                    continue;
                }
                $url = get_option('ol_login_exam_page', '');
            }
            if (!self::safe($url)) {
                continue;
            }
            $matches =
                in_array($key, $u->roles, true) ||
                (str_starts_with($key, 'cap:') && user_can($u, substr($key, 4)));
            if ($matches && $preferred === null) {
                $preferred = $url;
            }
            if ($requested && self::destination($requested) === self::destination($url)) {
                $reserved = true;
                $allowed = $allowed || $matches;
            }
        }
        if (!$preferred) {
            foreach (config('destinations') as $role=>$path) {
                if (in_array($role,$u->roles,true) && self::safe($path)) { $preferred=$path; break; }
            }
        }
        // Some login forms pass the site root as a default redirect.
        if (!$reserved && in_array($requested, ['/', home_url(), home_url('/')], true) && ($preferred || ($academy = Academy::login($u)))) {
            $requested = '';
        }
        if ($requested && (!$reserved || $allowed)) {
            return $requested;
        }
        if ($preferred) {
            return $preferred;
        }
        if ($reserved) {
            return home_url('/');
        }
        $academy ??= Academy::login($u);
        if ($academy) {
            return $academy;
        }
        return self::safe($default) ? $default : home_url('/');
    }
    static function destination($url)
    {
        $p = wp_parse_url($url);
        parse_str($p['query'] ?? '', $query);
        return untrailingslashit(rawurldecode($p['path'] ?? '/')) . '|' . field('page', $query);
    }
    static function holdSeconds(): int
    {
        return self::$showHold ? max(0, self::$expiry - time()) : 0;
    }
    static function loginMessage(): string
    {
        $ar = (function_exists(__NAMESPACE__ . '\\language') ? language() : config('lang')) === 'ar';
        $seconds = self::holdSeconds();
        if (!$seconds && self::$remaining > 0 && self::$remaining <= 2) {
            return ($ar ? 'تعذر تسجيل الدخول. المحاولات المتبقية قبل الحد العام: ' : 'Sign-in failed. Attempts before the standard limit: ') . self::$remaining;
        }
        if (!$seconds) return $ar ? 'تعذر تسجيل الدخول. تحقق من بياناتك وحاول مجدداً.' : 'Sign-in failed. Check your details and try again.';
        return ($ar ? 'تم إيقاف المحاولات مؤقتًا. أعد المحاولة بعد ' : 'Sign-in paused. Try again in ') .
            '<span id="ol-hold" dir="ltr" data-seconds="' . $seconds . '" data-ready="' .
            esc_attr($ar ? 'يمكنك المحاولة الآن.' : 'You can try again now.') . '">' .
            gmdate('i:s', $seconds) . '</span>';
    }
    static function boot()
    {
        $owner = class_exists('Olama_Users_Plugin') ? \Olama_Users_Plugin::instance() : null;
        if ($owner) {
            remove_filter('authenticate', [$owner, 'authenticate_temp_family'], 24);
            remove_filter('authenticate', [$owner, 'authenticate_family'], 25);
        }
        add_filter(
            'authenticate',
            function ($r, $name) use ($owner) {
                self::$keys = self::$hits = [];
                self::$identity = null;
                self::$denied = false;
                self::$rejection = null;
                if (is_wp_error($r)) {
                    return $r;
                }
                if ($owner && !method_exists($owner, 'family_candidate')) {
                    return self::error('ol_dependency');
                }
                if (!$name) {
                    return $r;
                }
                return self::limit($name) ?? $r;
            },
            19,
            2,
        );
        // Once a policy has refused access, a later fallback must not grant it.
        foreach ([20, 24, 30, 32, 100] as $priority) {
            add_filter(
                'authenticate',
                function ($r) {
                    if (
                        is_wp_error($r) &&
                        (self::$denied ||
                            !in_array(
                                $r->get_error_code(),
                                [
                                    'invalid_username',
                                    'invalid_email',
                                    'incorrect_password',
                                    'empty_username',
                                    'empty_password',
                                ],
                                true,
                            ))
                    ) {
                        self::$rejection ??= $r;
                    }
                    return self::$rejection ?? $r;
                },
                $priority,
            );
        }
        foreach (
            [
                'wp_authenticate_username_password',
                'wp_authenticate_email_password',
                'wp_authenticate_application_password',
            ]
            as $callback
        ) {
            remove_filter('authenticate', $callback, 20);
        }
        add_filter('authenticate', [self::class, 'authenticate'], 20, 3);
        add_filter(
            'wp_authenticate_user',
            function ($user) {
                if (is_wp_error($user)) {
                    self::$denied = true;
                }
                return $user;
            },
            PHP_INT_MAX,
        );
        add_filter(
            'authenticate',
            function ($r) {
                if (self::$rejection) {
                    return self::$rejection;
                }
                if (!($r instanceof \WP_User)) {
                    return $r;
                }
                Telemetry::begin('account');
                $ok = self::status($r);
                self::$identity = null;
                Telemetry::end('account');
                if (!$ok) {
                    return self::error('ol_status');
                }
                Telemetry::begin('roles');
                $blocked = self::required($r) && !self::enrolled($r);
                Telemetry::end('roles');
                return $blocked ? self::error('ol_mfa') : $r;
            },
            PHP_INT_MAX - 1,
        );
        add_filter(
            'wp_authenticate_application_password_errors',
            function ($error, $u) {
                if (!self::status($u) || (self::required($u) && !self::enrolled($u))) {
                    $error->add('ol_status', 'Access denied');
                }
            },
            99,
            2,
        );
        add_filter(
            'determine_current_user',
            function ($id) {
                if (!$id) {
                    return $id;
                }
                $u = get_userdata($id);
                if (!$u || !Networks::allowed($u)) {
                    return false;
                }
                if (get_user_meta($id, 'olama_account_status', true) === 'suspended') {
                    return false;
                }
                if (get_user_meta($id, 'olama_identity_type', true) === 'temp_family' && !self::status($u)) {
                    return false;
                }
                return $id;
            },
            99,
        );
        add_filter(
            'send_auth_cookies',
            function ($send, $expire, $expiration, $id, $scheme, $token) {
                if (!$id || !$send) {
                    return $send;
                }
                self::$identity = null;
                $u = get_userdata($id);
                if (!self::status($u)) {
                    return false;
                }
                if (self::required($u) || self::enrolled($u)) {
                    $manager = \WP_Session_Tokens::get_instance($id);
                    $session = $manager->get($token);
                    if (!self::enrolled($u) || empty($session['two-factor-login'])) {
                        if (Telemetry::$kind === 'credential_ok') {
                            $manager->destroy($token);
                        }
                        return false;
                    }
                }
                if (config('single')) {
                    self::$token = $token;
                }
                return $send;
            },
            PHP_INT_MAX,
            6,
        );
        add_action('login_init', function () {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
                return;
            }
            $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
            if (
                ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site' ||
                ($origin && !self::safe($origin . '/'))
            ) {
                wp_die('Access denied', '', ['response' => 403]);
            }
            if (in_array(field('action', $_REQUEST), ['lostpassword', 'retrievepassword'], true)) {
                $_POST['user_login'] = wp_slash(self::digits(field('user_login')));
                $err = self::limit(field('user_login'), 'reset');
                if (!$err) {
                    self::count();
                    return;
                }
                self::recovered();
            }
        });
        add_action(
            'lostpassword_post',
            function ($errors, $user) {
                if (did_action('login_init') && (!$user || $errors->has_errors() || Portal::restricted($user))) {
                    self::recovered();
                }
            },
            PHP_INT_MAX,
            2,
        );
        add_filter(
            'wp_login_errors',
            function ($errors) {
                if (isset($_POST['log']) && $errors->has_errors()) {
                    if (self::holdSeconds()) wp_enqueue_script('ol-hold', plugins_url('assets/hold.js', FILE), [], VERSION, true);
                    // Core repopulates and escapes the submitted username for this error code.
                    return self::error('incorrect_password');
                }
                return $errors;
            },
            PHP_INT_MAX,
        );
        add_filter(
            'lostpassword_redirect',
            fn() => site_url('wp-login.php?checkemail=confirm', 'login'),
            PHP_INT_MAX,
        );
        add_filter(
            'login_errors',
            [self::class, 'loginMessage'],
            PHP_INT_MAX,
        );
        add_action('wp_loaded', function () {
            add_filter('login_redirect', [self::class, 'route'], 9999, 3);
            add_filter('login_redirect', fn($url) => self::safe($url) ? $url : home_url('/'), PHP_INT_MAX);
            add_filter('logout_redirect', [Academy::class, 'logout'], PHP_INT_MAX, 3);
        });
    }
    static function recovered()
    {
        wp_safe_redirect(site_url('wp-login.php?checkemail=confirm', 'login'));
        exit();
    }
}
