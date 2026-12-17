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

    public static function panel() {
        echo '<div class="ol-policy"><h3>Academy login</h3><p>Academy routes · ' .
            (live() && config('academy') ? 'Enabled' : 'Off') . ' &nbsp; Content permissions · ' .
            (function_exists('members_plugin') ? 'Members' : (config('bridge') ? 'Olama Login' : 'Off')) . '</p>';
        echo '<p>Custom routes and authorized deep links take priority. Other roles retain WordPress routing.</p>';
        echo '<div style="overflow:auto"><table class="widefat striped"><thead><tr><th>Role</th><th>Detected slugs</th><th>After login</th><th>After logout</th></tr></thead><tbody>';
        $map = self::roleMap();
        foreach (self::destinations() as $type => $url) {
            echo '<tr><th>' . esc_html(ucfirst($type)) . '</th><td>' .
                esc_html(implode(', ', $map[$type]) ?: ($type === 'employee' ? 'Olama Users identity' : 'No matching role')) . '</td><td>' .
                esc_html($url) . '</td><td>' . esc_html(home_url('/')) . '</td></tr>';
        }
        echo '</tbody></table></div>';
        echo '<p>Teachers and other non-administrator staff with <code>olama_hub_access</code> go to the Olama Dashboard. Family accounts keep their portal. No permissions are granted automatically.</p>';
        if (!url_to_postid(home_url('/family/'))) {
            echo '<p><strong>Check the Family URL.</strong> WordPress could not resolve /family/ to a post or page.</p>';
        }
        if ((!live() || !config('academy') || !config('bridge')) && current_user_can('edit_users')) {
            echo '<form action="' . esc_url(admin_url('admin-post.php')) . '" method="post">';
            wp_nonce_field('ol_save');
            echo '<input type="hidden" name="action" value="ol_save"><input type="hidden" name="section" value="academy">';
            echo '<label><input type="checkbox" required name="accept" value="1">Enable branded sign-in, academy routes and Members fallback on this site.</label>';
            submit_button('Enable academy login', 'primary', 'submit', false);
            echo '</form>';
        }
        echo '<p>Manage custom destinations under Experience. This does not deactivate other plugins.</p></div>';
    }
}
