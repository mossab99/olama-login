<?php
namespace Olama\Login;
defined('ABSPATH') || exit();
final class Reports
{
    private static function scan($page)
    {
        // Direct grants and monitor policies can confer privileges outside named roles.
        $roles = Access::list('roles');
        $users = [];
        $n = $sessions = $matched = $total = 0;
        $offset = (max(1, $page) - 1) * 100;
        for ($batch = 1; ; $batch++) {
            $rows = get_users(['number' => 100, 'paged' => $batch, 'orderby' => 'ID',
                'order' => 'ASC', 'fields' => 'all_with_meta']);
            $total += count($rows);
            foreach ($rows as $u) {
                if (!array_intersect($u->roles, $roles) && !Access::privileged($u)) continue;
                if ($matched >= $offset && count($users) < 100) $users[] = $u;
                $matched++;
                $n += (int) Access::enrolled($u);
                $sessions += count(\WP_Session_Tokens::get_instance($u->ID)->get_all());
            }
            if (count($rows) < 100) break;
        }
        return [$users, [
            'protected_candidates' => $matched,
            'enrolled' => $n,
            'sessions' => $sessions,
            'user_page' => $page,
            'total_users' => $total,
            'partial' => false,
        ]];
    }
    static function users($page = 1)
    {
        [$users, $coverage] = self::scan($page);
        return [$users, $coverage['protected_candidates']];
    }
    static function coverage($page = 1)
    {
        // Reporting only. Never use this aggregate for policy or enrollment decisions.
        $key='coverage:'.md5(serialize([get_current_blog_id(),$page,config('roles'),Access::provider(),
            wp_roles()->roles,wp_cache_get_last_changed('users'),get_option('olama_users_role_capability_grants',[])]));
        $cached=wp_cache_get($key,'olama_login');
        if (is_array($cached)) return $cached;
        $coverage=self::scan($page)[1];
        wp_cache_set($key,$coverage,'olama_login',45);
        return $coverage;
    }
    static function percentile($values, $p)
    {
        if (!$values) {
            return null;
        }
        sort($values);
        return round($values[(int) ceil(count($values) * $p) - 1], 2);
    }
    static function summarize($values)
    {
        return [
            'samples' => count($values),
            'mean' => $values ? round(array_sum($values) / count($values), 2) : null,
            'p50' => self::percentile($values, 0.5),
            'p95' => self::percentile($values, 0.95),
            'p99' => self::percentile($values, 0.99),
            'max' => $values ? max($values) : null,
        ];
    }
    static function range()
    {
        $period = field('period', $_GET);
        if ($period === 'custom') {
            $start = field('from', $_GET);
            $end = field('to', $_GET);
            foreach ([$start, $end] as $value) {
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || !strtotime($value)) {
                    wp_die('Invalid dates');
                }
            }
            $a = (new \DateTimeImmutable($start, wp_timezone()))->getTimestamp();
            $b = (new \DateTimeImmutable($end, wp_timezone()))->modify('+1 day')->getTimestamp() - 1;
            if ($a > $b) {
                wp_die('Invalid range');
            }
            return [$a, $b];
        }
        return [time() - (['1h' => 3600, '7d' => 604800, '30d' => 2592000][$period] ?? 86400), time()];
    }
    static function build($restricted = false, $includeAccounts = true)
    {
        global $wpdb;
        [$from, $to] = self::range();
        $page = max(1, min(10000, absint(field('batch', $_GET))));
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM ' .
                    table() .
                    ' WHERE stamp BETWEEN %d AND %d ORDER BY stamp DESC,id DESC LIMIT 1001 OFFSET %d',
                $from,
                $to,
                ($page - 1) * 1000,
            ),
            ARRAY_A,
        );
        $truncated = count($rows) > 1000;
        if ($truncated) {
            array_pop($rows);
        }
        $counts = $fail = $redirect = $incidents = $pressure = $times = $stages = $series = $throttled = $records = $exam = $resources = [];
        foreach ($rows as $row) {
            $d = json_decode($row['payload'], true) ?: [];
            $kind = $row['kind'];
            $counts[$kind] = 1 + ($counts[$kind] ?? 0);
            foreach (
                ['reason' => &$fail, 'event' => &$incidents, 'redirect' => &$redirect]
                as $key => &$map
            ) {
                if (isset($d[$key])) {
                    $map[$d[$key]] = 1 + ($map[$d[$key]] ?? 0);
                }
            }
            unset($map);
            if (!empty($d['throttled']) && $row['uid']) {
                $throttled[$row['uid']] = true;
            }
            if (
                in_array(
                    $kind,
                    ['success', 'failure', 'credential_ok', 'mfa_challenge', 'mfa_failure'],
                    true,
                ) &&
                isset($d['duration'])
            ) {
                $times[] = $d['duration'];
                if ($d['exam']) {
                    $exam[] = $d['duration'];
                }
                $hour = wp_date('Y-m-d H:00', $row['stamp']);
                $series[$hour][] = $d['duration'];
                foreach ($d['stages'] as $key => $value) {
                    if (is_numeric($value)) {
                        $stages[$key][] = $value;
                    }
                }
                foreach (['cpu_ms', 'queries', 'sql_ms', 'peak_bytes', 'http_count'] as $key) {
                    if (isset($d[$key])) {
                        $resources[$key][] = $d[$key];
                    }
                }
                if (isset($d['start_ms'])) {
                    $start = $d['start_ms'];
                    $end = $start + max(1, (int) ceil($d['duration']));
                    $pressure[$start] = ($pressure[$start] ?? 0) + 1;
                    $pressure[$end] = ($pressure[$end] ?? 0) - 1;
                }
            }
            if ($restricted) {
                $records[] = ['observed' => $row['stamp']] + $d;
            }
        }
        ksort($pressure);
        $current = $peak = 0;
        foreach ($pressure as $delta) {
            $current += $delta;
            $peak = max($peak, $current);
        }
        $ok = $counts['success'] ?? 0;
        $bad = ($counts['failure'] ?? 0) + ($counts['mfa_failure'] ?? 0);
        $duration = self::summarize($times);
        $coverage = $includeAccounts ? self::coverage(max(1, absint(field('users_page', $_GET)))) : [];
        $warnings = [];
        if (!Access::provider()) {
            $warnings[] = 'Install and validate Two-Factor before enforcement.';
        }
        if (!config('mfa') || !live()) {
            $warnings[] = 'MFA enforcement is inactive.';
        }
        if (!$times) {
            $warnings[] = 'No timed sign-in outcomes in this sample.';
        }
        if (!$ok) {
            $warnings[] = 'Verify a disposable sign-in before rollout.';
        }
        if ($duration['p95'] > 1200) {
            $warnings[] = 'Inspect slow stages and server pressure.';
        }
        if ($incidents || $throttled) {
            $warnings[] = 'Review security events and account activity.';
        }
        if ($truncated || $page > 1) {
            $warnings[] = 'Statistics describe this page only.';
        }
        if (!is_ssl()) {
            $warnings[] = 'Verify HTTPS and origin scheme before rollout.';
        }
        $summary = [
            'version' => VERSION,
            'environment' => [
                'php' => PHP_VERSION,
                'wp' => get_bloginfo('version'),
                'persistent_cache' => wp_using_ext_object_cache(),
                'mode' => config('mode'),
            ],
            'coverage' => [
                'from' => $from,
                'to' => $to,
                'page' => $page,
                'rows' => count($rows),
                'more' => $truncated,
                'last' => $rows[0]['stamp'] ?? null,
                'oldest' => $rows ? end($rows)['stamp'] : null,
                'retention_days' => config('days'),
                'profile' => config('profile'),
            ],
            'health' => [
                'success' => $ok,
                'failed' => $bad,
                'success_percent' => $ok + $bad ? round((100 * $ok) / ($ok + $bad), 1) : null,
                'peak_overlap' => $pressure ? $peak : null,
                'throttled_accounts' => count($throttled),
            ],
            'counts' => $counts,
            'failures' => $fail,
            'duration_ms' => $duration,
            'exam_ms' => self::summarize($exam),
            'hourly_ms' => array_map([self::class, 'summarize'], $series),
            'stages_ms' => array_map([self::class, 'summarize'], $stages),
            'resources' => array_map([self::class, 'summarize'], $resources),
            'security' => $incidents,
            'mfa' => $coverage,
            'redirects' => $redirect,
            'integrations' => [
                'academy_routes' => live() && (bool) config('academy'),
                'members_active' => function_exists('members_plugin'),
                'olama_content_permissions' => config('bridge') && !function_exists('members_plugin'),
                'users' => function_exists('olama_users_get_identity'),
                'candidate' => method_exists('Olama_Users_Plugin', 'family_candidate'),
                'provider' => Access::provider(),
                'exam' => shortcode_exists('olama_exam'),
                'performance' => function_exists('olama_performance_monitor_boot'),
                'metrics_listener' => (bool) has_action('olama_login_performance_metrics'),
                'security' => class_exists('Olama_Security_Events'),
                'history' => (bool) has_action('simple_history_log'),
            ],
            'recommendations' => $warnings,
        ];
        if ($restricted) {
            $summary['records'] = $records;
        }
        return $summary;
    }
}
