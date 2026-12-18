<?php
namespace Olama\Login;
defined('ABSPATH') || exit;

final class RoleMigration {
    const BACKUP = 'ol_login_role_backup';

    public static function propose(array $before, array $registered): array {
        $after = [];
        foreach ($before as $slug) {
            if (!in_array($slug, $registered, true)) {
                if (in_array($slug, ['teacher','assistant','family'], true)
                    && in_array('olama_'.$slug, $registered, true)) $slug = 'olama_'.$slug;
                elseif (preg_match('/^(editor|student|supervisor|kg[12]|g[1-9]|g10)$/D', $slug)) continue;
            }
            $after[] = $slug;
        }
        return array_values(array_unique($after)) ?: ['administrator'];
    }

    public static function plan(): array {
        global $wpdb;
        $roles = array_keys(wp_roles()->roles);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT m.post_id,m.meta_key,m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id
             WHERE m.meta_key IN (%s,'_role') AND p.post_type IN ('post','page')
             AND p.post_status NOT IN ('trash','auto-draft') ORDER BY m.post_id,m.meta_id", Membership::META));
        $groups = $plan = [];
        foreach ($rows as $row) $groups[$row->post_id][$row->meta_key][] = $row->meta_value;
        foreach ($groups as $id => $keys) {
            if (!current_user_can('edit_post',$id)) continue;
            foreach ($keys as $key => $before) {
                if (array_filter($before, fn($v) => !is_string($v) || !preg_match('/^[a-z0-9_-]+$/D',$v))) continue;
                $after = self::propose($before,$roles);
                if ($after !== $before) $plan[$id][$key] = [$before,$after];
            }
        }
        return $plan;
    }

    public static function panel() {
        if (!current_user_can('edit_users')) return;
        $t = [Console::class,'t'];
        $undo = get_option(self::BACKUP, []);
        $plan = $undo ?: self::plan();
        if (!$plan) return;
        $action = $undo ? 'undo' : 'apply';
        $title = $undo ? $t('استعادة القيود السابقة','Restore previous rules') : $t('تحديث قيود الأدوار القديمة','Update obsolete role rules');
        echo '<section><h2>'.$title.' · '.count($plan).'</h2>';
        echo '<p>'.$t('تتغير قيود المحتوى فقط. إذا لم يبق دور فسيقتصر الإذن على المدير. راجع كل تغيير قبل الحفظ.','Only content rules change. Rules with no remaining roles will list administrators only. Review the changes before saving.').'</p>';
        echo '<details><summary>'.$t('معاينة التغييرات','Preview changes').'</summary>';
        foreach ($plan as $id=>$keys) foreach ($keys as $key=>$pair) {
            if (!current_user_can('edit_post',$id)) continue;
            [$from,$to] = $undo ? array_reverse($pair) : $pair;
            echo '<div class="ola-line"><b>'.esc_html(get_the_title($id)).' #'.(int)$id.'</b><small dir="ltr">'.esc_html(implode(', ',$from).' → '.implode(', ',$to)).'</small></div>';
        }
        echo '</details><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
        wp_nonce_field('ol_roles_'.$action.hash('sha256',serialize($plan)));
        echo '<input type="hidden" name="action" value="ol_migrate_roles"><input type="hidden" name="operation" value="'.$action.'">';
        echo '<label><input type="checkbox" required name="review" value="1"> '.$t('راجعت التغييرات','I reviewed the changes').'</label> <button class="ola-link">'.$title.'</button></form></section>';
    }

    public static function save() {
        Admin::guard(true);
        $undo = field('operation') === 'undo';
        $plan = $undo ? get_option(self::BACKUP,[]) : self::plan();
        check_admin_referer('ol_roles_'.($undo?'undo':'apply').hash('sha256',serialize($plan)));
        if (!$plan || field('review') !== '1' || !self::write($plan,$undo)) {
            wp_die(esc_html(Console::t('تعذر تحديث القيود. راجع أحدث القواعد.','No changes saved. Check for changed rules or unsupported tables.')), '', ['response'=>409]);
        }
        Telemetry::security('content_access_changed');
        wp_safe_redirect(wp_get_referer() ?: admin_url());
        exit;
    }

    // Lock each rule set and its backup together. Never overwrite edits made since preview.
    public static function write(array $plan, bool $undo): bool {
        global $wpdb;
        if (!$plan || !current_user_can('manage_options') || !current_user_can('edit_users')) return false;
        foreach (array_keys($plan) as $id) if (!current_user_can('edit_post',$id)) return false;
        $engines = $wpdb->get_col($wpdb->prepare(
            'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (%s,%s)',
            $wpdb->postmeta,$wpdb->options));
        if (count($engines)!==2 || array_diff($engines,['InnoDB'])) return false;
        if ($wpdb->query('START TRANSACTION') === false) return false;
        $ok = false;
        try {
            if ($undo) {
                $backup = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name=%s FOR UPDATE",self::BACKUP));
                if ($backup !== serialize($plan) || !$wpdb->delete($wpdb->options,['option_name'=>self::BACKUP])) return false;
            } elseif (!$wpdb->insert($wpdb->options,['option_name'=>self::BACKUP,'option_value'=>serialize($plan),'autoload'=>'no'])) return false;
            foreach ($plan as $id=>$keys) foreach ($keys as $key=>$pair) {
                [$from,$to] = $undo ? array_reverse($pair) : $pair;
                if (!$from || !$to || !in_array($key,[Membership::META,'_role'],true)) return false;
                $current = $wpdb->get_col($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s ORDER BY meta_id FOR UPDATE",$id,$key));
                if ($current !== $from) return false;
                $where = ['post_id'=>$id,'meta_key'=>$key];
                if ($wpdb->delete($wpdb->postmeta,$where) !== count($from)) return false;
                foreach ($to as $slug) if (!$wpdb->insert($wpdb->postmeta,$where+['meta_value'=>$slug])) return false;
            }
            $ok = $wpdb->query('COMMIT') !== false;
        } finally {
            if (!$ok) $wpdb->query('ROLLBACK');
        }
        wp_cache_delete(self::BACKUP,'options');
        wp_cache_delete('notoptions','options');
        foreach (array_keys($plan) as $id) clean_post_cache($id);
        return $ok;
    }
}
add_action('admin_post_ol_migrate_roles',[RoleMigration::class,'save']);
