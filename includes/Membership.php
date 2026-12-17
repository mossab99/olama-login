<?php
namespace Olama\Login;
defined('ABSPATH') || exit;

/** Adapter for native roles and existing Members content without a second permissions database. */
final class Membership {
    const META = '_members_access_role';

    private static function settings() {
        $options = wp_parse_args(get_option('members_settings', []), [
            'explicit_denied_caps' => true, 'content_permissions' => true,
            'private_blog' => false, 'private_feed' => false, 'private_rest_api' => false,
        ]);
        foreach (['private_blog', 'private_feed', 'private_rest_api'] as $key) {
            $options[$key] = $options[$key] || config($key);
        }
        return $options;
    }

    public static function boot() {
        $options = self::settings();
        if ($options['explicit_denied_caps']) {
            add_filter('user_has_cap', [self::class, 'denyConflicts'], 10, 4);
        }
        if ($options['private_rest_api']) {
            add_filter('rest_authentication_errors', static function ($result) {
                if (is_wp_error($result) || is_user_logged_in()) return $result;
                return new \WP_Error('ol_private', 'Authentication required.', ['status' => 401]);
            }, PHP_INT_MAX);
        }
        add_action('template_redirect', static function () use ($options) {
            if ($options['private_feed'] && is_feed()) {
                nocache_headers();
                wp_die('Private feed.', '', ['response' => 403]);
            }
            if ($options['private_blog'] && !is_user_logged_in()) auth_redirect();
            if ($options['private_blog'] || is_user_logged_in()) nocache_headers();
            if (!is_singular()) return;
            $post = get_queried_object();
            if (!$post instanceof \WP_Post) return;
            if (self::restricted($post) || self::conditional($post)) nocache_headers();
            if (!self::canRead($post) && !self::portal($post)) {
                if (!is_user_logged_in()) auth_redirect();
                wp_die(esc_html(self::message()), '', ['response' => 403]);
            }
        }, 1);
        add_action('init', [self::class, 'shortcodes'], 99);
        // Core preset-style callbacks can replace an earlier result with null.
        add_filter('pre_render_block', [self::class, 'block'], PHP_INT_MAX, 2);
        add_filter('render_block', [self::class, 'block'], PHP_INT_MAX, 2);
        add_filter('the_content', [self::class, 'content'], -1000);
        add_filter('get_the_excerpt', static function ($excerpt, $post) {
            if (!$post instanceof \WP_Post) return $excerpt;
            return self::canRead($post) && !self::conditional($post) ? $excerpt : '';
        }, PHP_INT_MAX, 2);
        add_filter('comments_array', static function ($comments, $id) {
            return self::canRead(get_post($id)) ? $comments : [];
        }, 99, 2);
        add_filter('comments_open', static function ($open, $id) {
            return $open && self::canRead(get_post($id));
        }, 99, 2);
        add_filter('comment_text', static function ($text, $comment) {
            return !$comment || self::canRead(get_post($comment->comment_post_ID)) ? $text : '';
        }, 99, 2);
        add_action('rest_api_init', static function () {
            foreach (get_post_types(['show_in_rest' => true]) as $type) {
                add_filter('rest_prepare_' . $type, [self::class, 'restPost'], PHP_INT_MAX, 2);
            }
            add_filter('rest_prepare_comment', static function ($response, $comment) {
                if (!self::canRead(get_post($comment->comment_post_ID))) $response->set_data([]);
                return $response;
            }, PHP_INT_MAX, 2);
        });
        if ($options['content_permissions']) {
            add_action('add_meta_boxes', [self::class, 'editor']);
            add_action('save_post', [self::class, 'save'], 10, 2);
        }
    }

    public static function denyConflicts($all, $needed, $args, $user) {
        if (count($user->roles) < 2) return $all;
        foreach ($user->roles as $role) {
            $object = get_role($role);
            if (!$object) continue;
            foreach ($needed as $cap) {
                if (isset($object->capabilities[$cap]) && !$object->capabilities[$cap]) $all[$cap] = false;
            }
        }
        return $all;
    }

    private static function policy($post) {
        if (!self::settings()['content_permissions']) return [null, []];
        $seen = [];
        while ($post instanceof \WP_Post) {
            if (isset($seen[$post->ID])) return [$post, ['__invalid_tree__']];
            $seen[$post->ID] = true;
            $roles = get_post_meta($post->ID, self::META, false);
            if (!$roles) $roles = get_post_meta($post->ID, '_role', false);
            if ($roles) return [$post, $roles];
            $post = $post->post_parent ? get_post($post->post_parent) : null;
        }
        return [null, []];
    }

    private static function restricted($post) {
        return (bool) self::policy($post)[1];
    }

    public static function canRead($post) {
        [$source, $roles] = self::policy($post);
        if (!$roles) return true;
        if (!is_user_logged_in() || is_feed()) return false;
        $user = wp_get_current_user();
        return (int) $source->post_author === $user->ID || user_can($user, 'restrict_content')
            || user_can($user, 'edit_post', $source->ID)
            || (bool) array_intersect($user->roles, array_filter($roles, 'is_string'));
    }

    private static function conditional($post) {
        return preg_match('/blockPermissionsCondition|\[(?:members_access|access|members_logged_in|members_not_logged_in|is_user_logged_in|olama_access)\b/', $post->post_content);
    }

    private static function portal($post) {
        return !is_feed() && shortcode_exists('olama_student_gateway') &&
            (has_shortcode($post->post_content, 'olama_student_gateway') ||
             has_shortcode($post->post_content, 'olama_family_gateway'));
    }

    private static function message() {
        return config('lang') === 'ar' ? 'ليس لديك صلاحية لعرض هذا المحتوى.' : 'You do not have access to this content.';
    }

    public static function content($html) {
        $post = get_post();
        if (!$post || self::canRead($post)) return $html;
        if (self::portal($post) && is_singular() && get_queried_object_id() === $post->ID) {
            // Allow only the gateway component, never arbitrary surrounding page content.
            return '[olama_student_gateway]';
        }
        return esc_html(self::message());
    }

    public static function restPost($response, $post) {
        if (is_wp_error($response)) return $response;
        if (!self::canRead($post)) {
            $response->set_data(['id' => $post->ID]);
        } elseif (self::conditional($post) && !current_user_can('edit_post', $post->ID)) {
            $data = $response->get_data();
            unset($data['content'], $data['excerpt']);
            $response->set_data($data);
        }
        return $response;
    }

    public static function block($before, $block) {
        $a = $block['attrs'] ?? [];
        $condition = $a['blockPermissionsCondition'] ?? '';
        if (!$condition) return $before;
        if (is_feed() || !in_array($condition, ['=', '!='], true)) return '';
        $value = match ($a['blockPermissionsType'] ?? '') {
            'user-status' => match ($a['blockPermissionsUserStatus'] ?? '') {
                'logged-in' => is_user_logged_in(), 'logged-out' => !is_user_logged_in(), default => null,
            },
            'role' => !empty($a['blockPermissionsRoles']) && is_array($a['blockPermissionsRoles'])
                ? (bool) array_intersect(wp_get_current_user()->roles, $a['blockPermissionsRoles']) : null,
            'cap' => !empty($a['blockPermissionsCap']) && is_string($a['blockPermissionsCap'])
                ? current_user_can($a['blockPermissionsCap']) : null,
            default => null,
        };
        return $value !== null && $value === ($condition === '=') ? $before : '';
    }

    public static function shortcodes() {
        foreach (['members_access', 'access', 'olama_access', 'members_logged_in', 'is_user_logged_in',
            'members_not_logged_in', 'members_feed', 'feed', 'members_login_form', 'login-form'] as $tag) {
            if (!shortcode_exists($tag)) add_shortcode($tag, [self::class, 'shortcode']);
        }
    }

    public static function shortcode($args, $content, $tag) {
        if (in_array($tag, ['members_login_form', 'login-form'], true)) {
            if (is_feed()) return '';
            if (is_user_logged_in()) return '<a href="' . esc_url(wp_logout_url()) . '">' .
                esc_html__('Log out') . '</a>';
            $url = $args['redirect'] ?? '';
            return wp_login_form(['echo' => false, 'redirect' => Access::safe($url) ? $url : get_permalink()]);
        }
        if (in_array($tag, ['feed', 'members_feed'], true)) return is_feed() ? do_shortcode((string) $content) : '';
        if (is_feed() || $content === null) return '';
        if ($tag === 'members_not_logged_in') return !is_user_logged_in() ? do_shortcode($content) : '';
        if (in_array($tag, ['members_logged_in', 'is_user_logged_in'], true)) {
            return is_user_logged_in() ? do_shortcode($content) : '';
        }
        $user = wp_get_current_user();
        foreach (['capability', 'role', 'user_id', 'user_name', 'user_email'] as $key) {
            if (empty($args[$key])) continue;
            $values = array_filter(array_map('trim', explode(',', $args[$key])), 'strlen');
            if (!$values) return '';
            $allowed = match ($key) {
                'capability' => (bool) array_filter($values, 'current_user_can'),
                'role' => (bool) array_intersect($user->roles, $values),
                'user_id' => in_array((string) $user->ID, $values, true),
                'user_name' => in_array($user->user_login, $values, true),
                'user_email' => in_array($user->user_email, $values, true),
            };
            return $allowed !== (($args['operator'] ?? '') === '!') ? do_shortcode($content) : '';
        }
        return '';
    }

    public static function editor() {
        if (!current_user_can('manage_options')) return;
        add_meta_box('ol_login_roles', 'Olama · Content access', [self::class, 'box'], ['post','page'], 'side');
    }

    public static function box($post) {
        wp_nonce_field('ol_content_' . $post->ID, 'ol_content_nonce');
        $roles = get_post_meta($post->ID, self::META, false);
        if (!$roles) $roles = get_post_meta($post->ID, '_role', false);
        echo '<p>Choose allowed roles. Empty inherits parent access or permits everyone on a public root page.</p>';
        foreach (wp_roles()->roles as $key => $role) {
            echo '<label style="display:block"><input type="checkbox" name="ol_content_roles[]" value="' .
                esc_attr($key) . '" ' . checked(in_array($key, $roles, true), true, false) . '> ' .
                esc_html($role['name'] . ' (' . $key . ')') . '</label>';
        }
        if ($roles) echo '<p><label><input type="checkbox" name="ol_clear" value="1"> Confirm removing all direct restrictions</label></p>';
    }

    public static function save($id, $post) {
        if (!in_array($post->post_type, ['post','page'], true) || wp_is_post_autosave($id)
            || !current_user_can('manage_options') || !current_user_can('edit_post', $id)
            || !wp_verify_nonce(field('ol_content_nonce'), 'ol_content_' . $id)) return;
        $raw = $_POST['ol_content_roles'] ?? [];
        if (!is_array($raw) || count(array_filter($raw, 'is_string')) !== count($raw)) return;
        $next = array_unique(array_map('sanitize_key', wp_unslash($raw)));
        if (array_diff($next, array_keys(wp_roles()->roles))) return;
        $old = get_post_meta($id, self::META, false);
        if (!$next && (field('ol_clear') !== '1' || get_post_meta($id, '_role', false))) return;
        foreach (array_diff($next, $old) as $key) {
            if (!add_post_meta($id, self::META, $key)) return;
        }
        foreach (array_diff($old, $next) as $key) delete_post_meta($id, self::META, $key);
        if (array_diff($next, $old) || array_diff($old, $next)) Telemetry::security('content_access_changed');
    }

    public static function panel() {
        global $wpdb;
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN (%s,%s)", self::META, '_role'
        ));
        $options = self::settings();
        $state = function_exists('members_plugin') ? 'Members active · Olama defers to Members'
            : (config('bridge') ? 'Olama permissions active' : 'Olama permissions off');
        echo '<div class="ol-policy"><h3>Content and roles</h3><strong>' . esc_html($state) . '</strong>';
        echo '<p>' . (int) $count . ' items with role metadata. ' . esc_html(
            $options['content_permissions'] ? 'Content permissions enabled.' : 'Legacy content permissions disabled.'
        ) . '</p>';
        echo '<p>Site login required · ' . ($options['private_blog'] ? 'Yes' : 'No') .
            ' &nbsp; Private feed · ' . ($options['private_feed'] ? 'Yes' : 'No') .
            ' &nbsp; Private REST · ' . ($options['private_rest_api'] ? 'Yes' : 'No') . '</p>';
        if (current_user_can('olama_users_roles_manage')) {
            echo '<a class="button" href="' . esc_url(admin_url('admin.php?page=olama-users-roles')) . '">Manage roles</a> ';
        }
        if (current_user_can('olama_users_matrix_manage')) {
            echo '<a class="button" href="' . esc_url(admin_url('admin.php?page=olama-users-matrix')) . '">Capability matrix</a>';
        }
        echo '<p>Review private pages, block rules and add-ons before removing Members. Keep Restrict User Access active.</p></div>';
        if (!$count || !current_user_can('edit_pages')) return;
        $page = max(1, absint(field('permission_page', $_GET)));
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN (%s,%s)
            ORDER BY post_id DESC LIMIT 20 OFFSET %d", self::META, '_role', ($page - 1) * 20
        ));
        echo '<details class="ol-policy"><summary>Review restricted content · ' . (int) $count . '</summary>';
        echo '<table class="widefat striped"><thead><tr><th>Post or page</th><th>Direct role rules</th></tr></thead><tbody>';
        foreach ($ids as $id) {
            if (!get_post($id) || !current_user_can('edit_post', $id)) continue;
            $roles = get_post_meta($id, self::META, false) ?: get_post_meta($id, '_role', false);
            echo '<tr><td><a href="' . esc_url(get_edit_post_link($id)) . '">' .
                esc_html(get_the_title($id) ?: '#' . $id) . '</a></td><td>' .
                esc_html(implode(', ', array_filter($roles, 'is_string'))) . '</td></tr>';
        }
        echo '</tbody></table>';
        if ($page > 1) echo '<a href="' . esc_url(add_query_arg('permission_page', $page - 1)) . '">Previous</a> ';
        if ($page * 20 < $count) echo '<a href="' . esc_url(add_query_arg('permission_page', $page + 1)) . '">Next</a>';
        echo '</details>';
    }
}
