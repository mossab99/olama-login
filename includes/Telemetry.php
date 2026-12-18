<?php
namespace Olama\Login;
defined('ABSPATH') || exit();
final class Telemetry
{
    static array $data = [],
        $starts = [];
    static int $uid = 0;
    static string $kind = '';
    static ?int $cpu = null;
    static function cpu()
    {
        if (!function_exists('getrusage')) {
            return null;
        }
        $r = getrusage();
        return ($r['ru_utime.tv_sec'] + $r['ru_stime.tv_sec']) * 1000000 +
            $r['ru_utime.tv_usec'] +
            $r['ru_stime.tv_usec'];
    }
    static function begin($key)
    {
        if (config('profile')) {
            self::$starts[$key] = hrtime(true);
        }
    }
    static function end($key)
    {
        if (isset(self::$starts[$key])) {
            self::$data['stages'][$key] = round((hrtime(true) - self::$starts[$key]) / 1e6, 3);
            unset(self::$starts[$key]);
        }
    }
    static function mark($kind, $uid = 0)
    {
        if (!self::$data) {
            self::$data = [
                'request' => wp_generate_uuid4(),
                'exam' => Access::exam(),
                'mfa_required' => null,
                'mfa_completed' => false,
                'throttled' => false,
                'http_count' => 0,
                'stages' => array_fill_keys(
                    [
                        'initialization',
                        'identity',
                        'credential',
                        'account',
                        'mfa',
                        'roles',
                        'session',
                        'authenticate',
                        'redirect',
                        'audit',
                        'http',
                        'monitor',
                    ],
                    null,
                ),
            ];
            self::$cpu = self::cpu();
            add_action('shutdown', [self::class, 'finish'], 999);
            if (config('profile')) {
                add_filter(
                    'pre_http_request',
                    function ($r) {
                        self::begin('http');
                        return $r;
                    },
                    PHP_INT_MAX,
                );
                add_action(
                    'http_api_debug',
                    function () {
                        self::$data['http_count']++;
                        self::end('http');
                    },
                    1,
                    0,
                );
            }
        }
        self::$kind = $kind;
        if ($uid) {
            self::$uid = (int) $uid;
        }
    }
    static function boot()
    {
        if (($GLOBALS['pagenow'] ?? '') === 'wp-login.php') {
            self::mark(
                match (isset($_GET['checkemail']) ? 'checkemail' : field('action', $_REQUEST)) {
                    'lostpassword', 'retrievepassword', 'rp', 'resetpass', 'checkemail' => 'recovery',
                    'logout' => 'logout_page',
                    'validate_2fa', 'revalidate_2fa' => 'mfa_attempt',
                    default => ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? 'submission' : 'page',
                },
            );
            if (self::$kind === 'mfa_attempt') {
                self::begin('mfa');
            }
            add_action('login_init', function () {
                if (config('profile')) {
                    self::$data['stages']['initialization'] = self::elapsed();
                }
            });
        }
        add_filter(
            'authenticate',
            function ($r, $name) {
                if (!$name && self::$kind === 'page') {
                    return $r;
                }
                self::mark('submission');
                self::begin('authenticate');
                do_action('olama_login_attempt_started', [
                    'request' => self::$data['request'],
                    'exam' => self::$data['exam'],
                ]);
                return $r;
            },
            -999,
            2,
        );
        add_filter(
            'authenticate',
            function ($r) {
                self::end('authenticate');
                if ($r instanceof \WP_User) {
                    self::mark('credential_ok', $r->ID);
                    self::$data['mfa_required'] = Access::enrolled($r) || (live() && Access::required($r));
                    self::begin('session');
                }
                return $r;
            },
            PHP_INT_MAX,
            1,
        );
        add_action(
            'wp_login_failed',
            function ($name, $error) {
                if (self::$kind === 'mfa_failure' || self::$kind === 'mfa_attempt') {
                    self::mark('mfa_failure');
                    self::end('mfa');
                    return;
                }
                $code = $error->get_error_code();
                self::mark('failure');
                self::$data['reason'] = in_array(
                    $code,
                    [
                        'incorrect_password',
                        'invalid_username',
                        'invalid_email',
                        'ol_status',
                        'ol_mfa',
                        'ol_rate',
                        'ol_origin',
                        'ol_dependency',
                        'ol_storage',
                    ],
                    true,
                )
                    ? $code
                    : 'other';
                if (live()) {
                    Access::failed($name, $code);
                }
            },
            1,
            2,
        );
        add_action(
            'wp_login',
            function ($name, $user) {
                self::end('session');
                if (!empty(self::$data['mfa_completed'])) {
                    return;
                }
                $challenge = Access::enrolled($user);
                self::mark($challenge ? 'mfa_challenge' : 'success', $user->ID);
                if ($challenge) {
                    do_action('olama_login_mfa_challenge', [
                        'request' => self::$data['request'],
                        'uid' => $user->ID,
                    ]);
                } elseif (live()) {
                    Access::success($user);
                }
            },
            1,
            2,
        );
        add_action('two_factor_user_authenticated', function ($u) {
            self::mark('success', $u->ID);
            self::end('mfa');
            self::$data['mfa_completed'] = self::$data['mfa_required'] = true;
            if (live()) {
                Access::success($u);
            }
        });
        foreach (['added_user_meta', 'updated_user_meta'] as $hook) {
            add_action(
                $hook,
                function ($mid, $id, $key) {
                    if ($key === '_two_factor_failed_login_attempts') {
                        self::mark('mfa_failure', $id);
                        self::end('mfa');
                        self::security('mfa_failure', $id);
                    }
                },
                10,
                3,
            );
        }
        add_action(
            'two_factor_user_settings_action',
            fn($id) => self::security('provider_change', (int) $id),
        );
        add_action('wp_logout', fn($id) => self::mark('logout', $id));
        add_action('switch_to_user', function ($id, $previous) {
            if (Access::privileged(get_userdata($id)) || Access::privileged(get_userdata($previous))) {
                self::security('privileged_switch', $id, $previous);
            }
        }, 10, 2);
        add_filter(
            'login_redirect',
            function ($url) {
                self::begin('redirect');
                return $url;
            },
            -999,
        );
        if (config('mode') === 'preview') {
            add_filter(
                'login_redirect',
                function ($url, $requested, $user) {
                    if (self::$data && $user instanceof \WP_User) {
                        self::$data['preview_route'] =
                            Access::route($url, $requested, $user) === $url ? 'unchanged' : 'different';
                    }
                    return $url;
                },
                9999,
                3,
            );
        }
        add_filter(
            'wp_redirect',
            function ($url) {
                if (self::$data) {
                    self::end('redirect');
                    self::$data['redirect'] = Access::safe($url) ? 'local' : 'other';
                    do_action('olama_login_redirect_completed', [
                        'request' => self::$data['request'],
                        'scope' => self::$data['redirect'],
                    ]);
                }
                return $url;
            },
            PHP_INT_MAX,
        );
    }
    static function elapsed()
    {
        return round((microtime(true) - $_SERVER['REQUEST_TIME_FLOAT']) * 1000, 2);
    }
    static function save($kind, $uid, $data)
    {
        global $wpdb;
        if (
            false ===
            $wpdb->insert(table(), [
                'stamp' => time(),
                'kind' => $kind,
                'uid' => $uid,
                'duration' => $data['duration'] ?? null,
                'payload' => wp_json_encode($data),
            ])
        ) {
            error_log('Olama Login event storage unavailable');
        }
    }
    static function security($kind, $id = 0, $actor = null)
    {
        $severity=match ($kind) {
            'configuration','content_access_changed','session_revoked','hold_released','throttle'=>'INFO',
            'cross_account_guessing','shared_network_guessing','success_after_failures'=>'HIGH',
            default=>'WARNING',
        };
        $title=match($kind) {
            'configuration'=>'Sign-in settings saved','session_revoked'=>'Session ended',
            'throttle'=>'Temporary sign-in hold','hold_released'=>'Account hold released',
            'cross_account_guessing'=>'Failed sign-ins across many accounts',
            'shared_network_guessing'=>'Many failed accounts on a shared network',
            'success_after_failures'=>'Sign-in succeeded after repeated failures',
            'mfa_policy'=>'Two-factor policy changed',default=>ucfirst(str_replace('_',' ',$kind)),
        };
        $data = [
            'severity'=>$severity,
            'request' => self::$data['request'] ?? wp_generate_uuid4(),
            'event' => $kind,
            'uid' => (int) $id,
            'actor' => (int) ($actor ?? get_current_user_id()),
        ];
        self::save('security', $id, $data);
        do_action('olama_login_security_event', $data);
        if (class_exists('Olama_Security_Events') && is_callable(['Olama_Security_Events', 'record'])) {
            \Olama_Security_Events::record([
                'category' => 'intelligence',
                'event_type' => 'ol_login_' . $kind,
                'object_type' => 'user',
                'object_key' => (string) $id,
                'actor_user_id' => $data['actor'],
                'title' => $title,
                'severity' => $severity,
                'evidence' => ['request' => $data['request']],
            ]);
        }
        if (has_action('simple_history_log')) {
            do_action('simple_history_log', 'Olama Login ' . str_replace('_', ' ', $kind), [
                'subject' => (int) $id,
                'request' => $data['request'],
            ]);
        }
    }
    static function finish()
    {
        global $wpdb;
        self::begin('monitor');
        $d = &self::$data;
        $d['kind'] = self::$kind;
        $d['uid'] = self::$uid;
        $d['duration'] = $d['queries'] = $d['sql_ms'] = $d['cpu_ms'] = $d['peak_bytes'] = null;
        if (config('profile')) {
            $d['network_class'] = config('school_ips') && Access::ip()!=='unknown'
                ? (Networks::contains(Access::ip(),config('school_ips'))?'school':'external') : 'unknown';
            $d['duration'] = self::elapsed();
            $d['start_ms'] = (int) ($_SERVER['REQUEST_TIME_FLOAT'] * 1000);
            $d['queries'] = get_num_queries();
            if (defined('SAVEQUERIES') && SAVEQUERIES && is_array($wpdb->queries)) {
                $d['sql_ms'] = round(array_sum(array_column($wpdb->queries, 1)) * 1000, 2);
            }
            if (self::$cpu !== null) {
                $d['cpu_ms'] = round((self::cpu() - self::$cpu) / 1000, 2);
            }
            $d['peak_bytes'] = memory_get_peak_usage(true);
        }
        self::end('monitor');
        self::save(self::$kind, self::$uid, $d);
        if (
            in_array(
                self::$kind,
                ['failure', 'success', 'mfa_challenge', 'mfa_failure', 'credential_ok'],
                true,
            )
        ) {
            do_action('olama_login_authentication_result', $d);
        }
        if (config('profile')) {
            do_action('olama_login_performance_metrics', $d);
        }
    }
}
