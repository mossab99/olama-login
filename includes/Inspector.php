<?php
namespace Olama\Login;
defined('ABSPATH') || exit;
require_once __DIR__.'/RoleMigration.php';
final class Inspector {
    public static function conflicts($user) {
        $values=[];
        foreach($user->roles as $role) {
            foreach(get_role($role)->capabilities ?? [] as $key=>$flag) $values[$key][(int)(bool)$flag]=true;
        }
        return array_keys(array_filter($values,fn($set)=>count($set)>1));
    }
    public static function user($u) {
        $t=[Console::class,'t'];
        $caps=[];
        foreach(array_keys($u->allcaps) as $key) {
            if (!in_array($key,$u->roles,true) && user_can($u,$key)) $caps[]=$key;
        }
        $conflicts=self::conflicts($u);
        $fallback=user_can($u,'edit_posts') || user_can($u,'manage_options') ? admin_url() : home_url('/');
        $dest=Access::route($fallback,'', $u);
        echo '<div class="ola-line">'.$t('محاكاة الدخول دون رابط مباشر','Simulated sign-in without a deep link').'<bdi>'.esc_html($dest).'</bdi></div>';
        echo '<p>'.$t('سياسة الشبكة لعنوانك الحالي','Network policy from your address').' · '.
            (Networks::allowed($u)?$t('مسموح','Allowed'):$t('محظور','Blocked')).'</p>';
        if ($conflicts) echo '<p class="ola-warn">'.$t('تعارض بين الأدوار','Conflicting role grants').' · '.esc_html(implode(', ',$conflicts)).'</p>';
        echo '<details><summary>'.$t('الصلاحيات الفعالة','Effective capabilities').' · '.count($caps).'</summary><p dir="ltr">'.esc_html(implode(', ',$caps)).'</p></details>';
        if (!current_user_can('edit_pages')) return;
        echo '<details><summary>'.$t('معاينة قيود الصفحات','Page rule preview').'</summary>';
        foreach(self::restrictedIds(1) as $id) {
            if (!current_user_can('edit_post',$id)) continue;
            $allowed=Membership::canReadAs(get_post($id),$u);
            echo '<p>'.esc_html(get_the_title($id)).' · '.($allowed?$t('مسموح','Allowed'):$t('مقيّد','Restricted')).'</p>';
        }
        echo '<small>'.$t('أحدث ٢٠ قاعدة مباشرة فقط. قد تطبق إضافات أخرى قيوداً إضافية.','Latest 20 direct rules only. Other plugins can impose additional restrictions.').'</small></details>';
    }
    static function restrictedIds($page) {
        global $wpdb;
        return $wpdb->get_col($wpdb->prepare("SELECT DISTINCT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON p.ID=m.post_id
            WHERE m.meta_key IN (%s,%s) AND p.post_status NOT IN ('trash','auto-draft') ORDER BY p.ID DESC LIMIT 20 OFFSET %d",
            Membership::META,'_role',($page-1)*20));
    }
    static function audit() {
        global $wpdb;
        $t=[Console::class,'t'];
        $active=function_exists('members_plugin');
        $settings=get_option('members_settings',[]);
        $roles=wp_roles()->get_names();
        $rows=$wpdb->get_results($wpdb->prepare("SELECT DISTINCT m.post_id,m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID=m.post_id WHERE m.meta_key IN (%s,%s) AND p.post_status NOT IN ('trash','auto-draft')",Membership::META,'_role'));
        $missing=array_diff(array_unique(wp_list_pluck($rows,'meta_value')),array_keys($roles));
        $total=count(array_unique(wp_list_pluck($rows,'post_id')));
        $pattern="post_status NOT IN ('trash','auto-draft','inherit') AND (post_content LIKE '%blockPermissionsCondition%' OR post_content LIKE '%[members_%' OR post_content LIKE '%[access%' OR post_content LIKE '%[is_user_logged_in%' OR post_content LIKE '%[login-form%' OR post_content LIKE '%[olama_access%' OR post_content LIKE '%[feed%')";
        $conditional=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE $pattern");
        $addons=array_filter(get_option('active_plugins',[]),fn($path)=>str_starts_with($path,'members-'));
        echo '<section><h2>'.$t('تقييم الانتقال من Members','Members migration review').'</h2>';
        echo '<p>'.($active?$t('يتولى Members إدارة المحتوى حالياً','Members currently manages content'):(config('bridge')?$t('حماية أولاما مفعلة','Olama fallback active'):$t('حماية أولاما معطلة','Olama fallback off'))).'</p>';
        foreach ([[$t('قواعد محتوى مباشرة','Items with direct rules'),$total],[$t('كتل ورموز قصيرة تحتاج مراجعة','Conditional blocks or shortcodes to review'),$conditional],[$t('أدوار مفقودة','Unknown roles'),count($missing)],[$t('إضافات Members محتملة','Possible Members extensions'),count($addons)]] as [$name,$count])
            echo '<div class="ola-line">'.$name.'<b>'.$count.'</b></div>';
        if ($missing) echo '<p dir="ltr">'.esc_html(implode(', ',$missing)).'</p>';
        if ($addons) echo '<p dir="ltr">'.esc_html(implode(', ',$addons)).'</p>';
        foreach(['content_permissions'=>'Content rules','explicit_denied_caps'=>'Explicit denials','private_blog'=>'Private site','private_feed'=>'Private feed','private_rest_api'=>'Private REST'] as $k=>$name){
            $ar=['content_permissions'=>'قيود المحتوى','explicit_denied_caps'=>'المنع الصريح','private_blog'=>'موقع خاص','private_feed'=>'خلاصات خاصة','private_rest_api'=>'واجهة خاصة'];
            $enabled=$settings[$k]??in_array($k,['content_permissions','explicit_denied_caps'],true);
            echo '<small>'.$t($ar[$k],$name).' · '.($enabled?$t('نعم','Yes'):$t('لا','No')).' &nbsp; </small>';
        }
        echo '<p class="ola-warn">'.($missing||$conditional||$addons||!config('bridge')?
            $t('المراجعة مطلوبة قبل تعطيل Members.','Review required before disabling Members.'):
            $t('لم تظهر عوائق مباشرة. اختبر الحسابات والزوار على نسخة تجريبية.','No direct blockers detected. Verify guest and role access on staging.')).'</p>';
        echo '<small>'.$t('الفحص لا يشمل كل الإضافات والملفات المباشرة. أبقِ Restrict User Access مفعلاً.','The scan cannot cover every extension or direct file. Keep Restrict User Access active.').'</small></section>';
        if (!current_user_can('edit_pages')) return;
        RoleMigration::panel();
        $page=max(1,absint(field('pg',$_GET)));
        echo '<section><h2>'.$t('الصفحات والمقالات','Pages and posts').'</h2>';
        foreach(self::restrictedIds($page) as $id) {
            if (!current_user_can('edit_post',$id)) continue;
            $direct=get_post_meta($id,Membership::META,false) ?: get_post_meta($id,'_role',false);
            echo '<div class="ola-line"><a href="'.esc_url(get_edit_post_link($id)).'">'.esc_html(get_the_title($id)?:'#'.$id).'</a><small>'.esc_html(implode(', ',array_filter($direct,'is_string'))).'</small></div>';
        }
        Console::pager($page,$total,20);
        echo '<a class="ola-link" href="'.esc_url(admin_url('edit.php?post_type=page')).'">'.$t('تعديل قيود الصفحات','Edit page restrictions').'</a></section>';
        if ($conditional) {
            echo '<section><h2>'.$t('محتوى مشروط','Conditional content').'</h2>';
            $ids=$wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ".str_replace('%','%%',$pattern)." ORDER BY ID DESC LIMIT 20 OFFSET %d",($page-1)*20));
            foreach($ids as $id) if (current_user_can('edit_post',$id))
                echo '<a class="ola-line" href="'.esc_url(get_edit_post_link($id)).'">'.esc_html(get_the_title($id)?:'#'.$id).'</a>';
            Console::pager($page,$conditional,20);
            echo '</section>';
        }
    }
}
