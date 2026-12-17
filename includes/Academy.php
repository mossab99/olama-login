<?php
namespace Olama\Login;
defined('ABSPATH') || exit;

/** Explicit academy defaults. No grants or user mutations. */
final class Academy {
    public static function destinations() {
        return [
            'teacher' => admin_url('admin.php?page=olama-dashboard'),
            'employee' => admin_url('admin.php?page=olama-dashboard'),
            'family'  => home_url('/family/'),
        ];
    }

    public static function roleMap() {
        $map = ['teacher' => [], 'employee' => [], 'family' => []];
        foreach (wp_roles()->roles as $slug => $role) {
            foreach (array_keys($map) as $type) {
                if (in_array($slug, [$type, 'olama_' . $type], true)
                    || strtolower(trim($role['name'])) === $type) {
                    $map[$type][] = $slug;
                    break;
                }
            }
        }
        return $map;
    }

    public static function matches($user, $type) {
        return $user instanceof \WP_User && (bool) array_intersect(
            $user->roles, self::roleMap()[$type] ?? []
        );
    }

    public static function staff($user) {
        if (!config('academy') || !($user instanceof \WP_User)
            || user_can($user, 'manage_options') || !user_can($user, 'olama_hub_access')) return false;
        // Preserve Teacher priority for accounts with both Teacher and Family roles.
        if (self::matches($user, 'teacher')) return true;
        if (self::matches($user, 'family')) return false;
        $identity = function_exists('olama_users_get_identity') ? olama_users_get_identity($user->ID) : null;
        $type = $identity['identity_type'] ?? get_user_meta($user->ID, 'olama_identity_type', true);
        if ($type) return $type === 'employee';
        return self::matches($user, 'employee');
    }

    public static function login($user) {
        if (!config('academy')) return '';
        $type = self::staff($user) ? 'employee' : (self::matches($user, 'family') ? 'family' : '');
        $url = self::destinations()[$type] ?? '';
        return Access::safe($url) ? $url : '';
    }

    public static function logout($url, $requested, $user) {
        if (Access::safe(config('logout'))) return config('logout');
        if (config('academy') && (self::matches($user, 'teacher') || self::matches($user, 'family'))) {
            return home_url('/');
        }
        return Access::safe($url) ? $url : home_url('/');
    }

}
