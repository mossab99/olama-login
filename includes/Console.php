<?php
namespace Olama\Login;
defined('ABSPATH') || exit;
require_once __DIR__.'/Inspector.php';
final class Console {
    const NAV = [
        'overview'=>['اليوم','Today','dashboard'],
        'people'=>['الأشخاص والأجهزة','People & devices','groups'],
        'roles'=>['الأدوار والوصول','Roles & access','id'],
        'networks'=>['الوصول عبر الشبكة','Network access','networking'],
        'pages'=>['صلاحيات الصفحات','Page permissions','admin-page'],
        'experience'=>['تصميم الدخول','Login design','art'],
        'access'=>['الحماية','Protection','shield'],
        'settings'=>['متقدم','Advanced','admin-settings'],
    ];
    static function ar() {
        if (function_exists('olama_erp_rtl')) return olama_erp_rtl();
        return (field('ui',$_GET) ?: config('lang')) !== 'en';
    }
    static function t($ar,$en,$icon=null) {
        return translate(self::ar() ? $ar : $en,'olama-login');
    }
    static function url($section,$args=[]) {
        return esc_url(add_query_arg($args+['page'=>'olama-login','section'=>$section,'ui'=>self::ar()?'ar':'en'],menu_page_url('olama-login',false) ?: admin_url('admin.php')));
    }
    static function render() {
        // Delegation covers viewing only. Account and policy changes still require Admin::guard(true).
        if (!class_exists('Olama_Users_Navigation') || !current_user_can('olama_page_login')) Admin::guard();
        $nav = self::NAV;
        if (class_exists('Olama_Users_Navigation')) {
            $nav = array_intersect_key($nav, \Olama_Users_Navigation::allowed_tabs('olama-login'));
            if (!$nav) wp_die('Forbidden', '', ['response'=>403]);
        }
        $s=field('section',$_GET);
        if ($s==='performance') $s='settings';
        if (!isset($nav[$s])) $s=array_key_first($nav);
        $t=[self::class,'t'];
        $dir=self::ar()?'rtl':'ltr';
        $lang=self::ar()?'ar':'en';
        ?>
        <div class="wrap ola" dir="<?=$dir?>" lang="<?=$lang?>">
        <nav aria-label="<?=esc_attr($t('الدخول والوصول','Login & Access'))?>">
        <strong><span class="dashicons dashicons-lock"></span> <?=$t('الدخول والوصول','Login & Access')?></strong>
        <?php foreach($nav as $k=>$v): ?>
        <a href="<?=self::url($k)?>" <?=$k===$s?'aria-current="page"':''?>><span aria-hidden="true" class="dashicons dashicons-<?=$v[2]?>"></span><?=esc_html($t(...$v))?></a>
        <?php endforeach; ?>
        <small>OLAMA &nbsp; · &nbsp; <?=esc_html(VERSION)?></small></nav>
        <main><header><div><span class="ola-kicker">OLAMA &nbsp; / &nbsp; <?=$t('الدخول والوصول','Login & Access')?></span>
        <h1><?=esc_html($t(...self::NAV[$s]))?></h1></div>
        <?php if (!function_exists('olama_erp_language')): ?><a class="ola-link" href="<?=self::url($s,['ui'=>self::ar()?'en':'ar'])?>"><?=$t('English','العربية')?></a><?php endif; ?></header>
        <?php
        if (isset($_GET['saved'])) echo '<p role="status" class="ola-ok">'.$t('تم حفظ الإعدادات','Settings saved').'</p>';
        if ($s==='overview') self::today();
        if ($s==='people') self::people();
        if ($s==='pages') Inspector::audit();
        if ($s==='settings') self::advanced();
        if (isset(Admin::GROUPS[$s]) && current_user_can('edit_users')) self::form($s);
        echo '</main></div>';
    }
    static function today() {
        global $wpdb;
        $t=[self::class,'t'];
        $r=Reports::build(false,false);
        $h=$r['health'];
        $stages=['observe'=>$t('مراقبة','Observe'),'preview'=>$t('معاينة','Preview'),'live'=>$t('مباشر','Live')];
        echo '<div class="ola-banner"><span class="dashicons dashicons-shield-alt"></span><div><b>'.$t('وضع تسجيل الدخول','Sign-in mode').' · '.$stages[config('mode')].'</b><br>'.
            $t('آخر ٢٤ ساعة · أحدث ١٠٠٠ سجل','Last 24 hours · latest 1,000 observations').'</div></div><div class="ola-stats">';
        foreach ([[$t('دخول ناجح','Successful'),$h['success']],[$t('محاولات فاشلة','Failed attempts'),$h['failed']],[$t('حسابات موقوفة مؤقتًا','Accounts held'),$h['throttled_accounts']],[$t('الوقت المعتاد','Typical time'),isset($r['duration_ms']['p50'])?round($r['duration_ms']['p50']).' ms':'—']] as [$label,$value])
            echo '<div>'.esc_html($label).'<b dir="ltr">'.esc_html($value).'</b></div>';
        echo '</div><section><h2>'.$t('يحتاج إلى انتباهك','Needs your attention').'</h2>';
        $items=[];
        if (!config('school_ips')) $items['networks']=$t('لم تُحدّد شبكة المدرسة بعد','School network addresses are not configured');
        if ($h['failed']) $items['people']=$t('راجع محاولات الدخول الفاشلة','Review failed sign-ins');
        if (!$r['integrations']['olama_content_permissions']) $items['pages']=$t('تحقق من الجهة التي تدير صلاحيات الصفحات','Check who manages page permissions');
        if (!config('limit')) $items['access']=$t('الحماية من تكرار المحاولات معطلة','Failed attempt limits are off');
        if (!$items) echo '<p>'.$t('لا توجد تنبيهات حالياً','No outstanding alerts').'</p>';
        foreach ($items as $dest=>$title) echo '<div class="ola-line">'.esc_html($title).'<a class="ola-link" href="'.self::url($dest).'">'.$t('مراجعة','Review').'</a></div>';
        echo '</section><section><h2>'.$t('آخر المحاولات','Latest attempts').'</h2>';
        $rows=$wpdb->get_results("SELECT stamp,kind,uid,payload FROM ".table()." WHERE kind IN ('success','failure','mfa_failure') ORDER BY id DESC LIMIT 6");
        if (!$rows) echo $t('لا توجد محاولات بعد','No attempts recorded');
        foreach($rows as $row) {
            $user=$row->uid && current_user_can('list_users') ? get_userdata($row->uid) : false;
            $d=json_decode($row->payload,true);
            $ok=$row->kind==='success';
            echo '<div class="ola-line"><bdi>'.esc_html($user?$user->display_name:'—').'</bdi><time dir="ltr">'.esc_html(wp_date('d M · H:i',$row->stamp)).'</time><span class="'.($ok?'ola-ok':'ola-warn').'">'.($ok?$t('نجاح','Success'):(!empty($d['throttled'])?$t('انتظار','Paused'):$t('فشل','Failed'))).'</span></div>';
        }
        echo '</section>';
        if (!current_user_can('edit_users')) return;
        self::start('rollout');
        echo '<h2>'.$t('مرحلة التشغيل','Rollout stage').'</h2><div class="ola-stages">';
        foreach ($stages as $k=>$label) echo '<label><input type="radio" name="mode" value="'.$k.'" '.checked(config('mode'),$k,false).disabled(!Admin::stageAllowed(config('mode'),$k),true,false).'>'.$label.'</label>';
        echo '</div><p>'.$t('عاين صفحة الدخول قبل التفعيل. يمكنك الرجوع في أي وقت.','Preview before going live. You can move back at any time.').'</p>';
        self::finish();
        if (config('mode')!=='observe' && (!live() || !config('academy') || !config('bridge'))) {
            self::start('academy');
            echo '<label><input required type="checkbox" name="accept" value="1">'.$t('تفعيل الدخول المباشر ومسارات الأكاديمية وحماية المحتوى البديلة','Enable live sign-in, academy routes and Members fallback').'</label>';
            self::finish();
        }
    }
    static function start($section) {
        echo '<form class="ola-card" action="'.esc_url(admin_url('admin-post.php')).'" method="post"><input type="hidden" name="action" value="ol_save"><input type="hidden" name="section" value="'.esc_attr($section).'">';
        wp_nonce_field('ol_save');
    }
    static function finish() {
        echo '<input type="hidden" name="complete" value="1"><footer><button class="ola-save">'.self::t('حفظ التغييرات','Save changes').'</button></footer></form>';
    }
    static function options($items,$value) {
        foreach ($items as $k=>$title) echo '<option value="'.esc_attr($k).'" '.selected($k,$value,false).'>'.esc_html($title).'</option>';
    }
    static function people() {
        if (!current_user_can('list_users')) return;
        $t=[self::class,'t'];
        $page=max(1,absint(field('pg',$_GET)));
        $search=sanitize_text_field(field('q',$_GET));
        $role=sanitize_key(field('role',$_GET));
        echo '<section><form class="ola-line"><input type="hidden" name="page" value="olama-login"><input type="hidden" name="section" value="people"><input type="hidden" name="ui" value="'.(self::ar()?'ar':'en').'"><input name="q" type="search" aria-label="'.$t('بحث','Search').'" placeholder="'.$t('الاسم أو البريد','Name or email').'" value="'.esc_attr($search).'"><select name="role" aria-label="'.$t('الدور','Role').'">';
        self::options([''=>$t('كل الأدوار','All roles')]+wp_roles()->get_names(),$role);
        echo '</select><button class="ola-save">'.$t('بحث','Search').'</button></form>';
        $q=new \WP_User_Query(['role'=>$role,'search'=>$search?'*'.$search.'*':'','number'=>15,'paged'=>$page,'orderby'=>'ID','order'=>'ASC']);
        echo '<p>'.(int)$q->get_total().' '.$t('حساب','accounts').'</p>';
        foreach($q->get_results() as $u) {
            $id=$u->ID;
            echo '<details><summary><bdi>'.esc_html($u->display_name.' · '.$u->user_login).'</bdi> <small>'.esc_html(implode(', ',$u->roles)).'</small></summary>';
            echo '<p>'.(Access::enrolled($u)?$t('التحقق بخطوتين مفعّل','MFA enrolled'):$t('لا يوجد تحقق مؤكد','No verified MFA')).'</p>';
            if (class_exists(Inspector::class)) Inspector::user($u);
            if (current_user_can('edit_users') && current_user_can('edit_user',$id)) {
                Admin::sessionForm($id,'release',$t('رفع إيقاف الحساب','Release account hold'));
                foreach (Sessions::items($id) as $handle=>$device) {
                    echo '<p dir="ltr">'.esc_html($device['device'].' · '.wp_date('Y-m-d H:i',$device['created'])).'</p>';
                    Admin::sessionForm($id,$handle,$t('إنهاء الجلسة','End session'));
                }
                Admin::sessionForm($id,$id===get_current_user_id()?'others':'all',$id===get_current_user_id()?$t('إنهاء الجلسات الأخرى','End other sessions'):$t('إنهاء كل الجلسات','End all sessions'));
            }
            echo '</details>';
        }
        self::pager($page,$q->get_total(),15);
        echo '</section>';
    }
    static function pager($p,$total,$n) {
        foreach ([-1,1] as $i) if ($p+$i>0 && ($p+$i-1)*$n<$total)
            echo '<a class="ola-link" href="'.esc_url(add_query_arg('pg',$p+$i)).'">'.($i<0?self::t('السابق','Previous'):self::t('التالي','Next')).'</a> ';
    }
    static function form($s) {
        $t=[self::class,'t'];
        $labels=[
            'academy'=>['تفعيل مسارات المعلمين والموظفين والعائلات','Use academy routes for teachers, employees and families'],
            'logo'=>['شعار الأكاديمية','Academy logo'],'color'=>['لون الروابط والأزرار','Link and button color'],
            'art'=>['عرض التلسكوب خارج وضع الاختبارات','Show the telescope outside exam mode'],
            'lang'=>['اللغة الافتراضية','Default language'],'ar'=>['الترحيب بالعربية','Arabic welcome'],'en'=>['الترحيب بالإنجليزية','English welcome'],
            'caption_ar'=>['نص لوحة التلسكوب بالعربية','Arabic telescope caption'],
            'caption_en'=>['نص لوحة التلسكوب بالإنجليزية','English telescope caption'],
            'support_ar'=>['المساعدة بالعربية','Arabic help'],'support_en'=>['المساعدة بالإنجليزية','English help'],
            'call'=>['هاتف مع رمز الدولة','Phone with country code'],'whatsapp'=>['واتساب مع رمز الدولة','WhatsApp with country code'],
            'logout'=>['المسار المحلي بعد الخروج','Local logout path'],'routes'=>['قواعد مرتبة · role=/path أو cap:capability=/path','Ordered rules · role=/path or cap:capability=/path'],
            'limit'=>['تقييد المحاولات الفاشلة أثناء التشغيل المباشر','Limit failed attempts in live mode'],
            'account'=>['المحاولات لكل حساب من العنوان نفسه','Attempts per account from one address'],
            'privileged'=>['حد الحسابات ذات الصلاحيات الحساسة','Limit for sensitive accounts'],
            'network'=>['عدد الإخفاقات قبل تشديد الفحص من العنوان نفسه','Failures before tightening repeated attempts from one IP'],
            'distinct'=>['عدد الحسابات المختلفة لإطلاق تنبيه خلال خمس دقائق','Different failed accounts in five minutes before alerting'],
            'hold_minutes'=>['مدة الإيقاف بالدقائق · ٠ لنهاية النافذة أو ٥–٦٠ من بدء الإيقاف','Hold minutes · 0 until the window ends, or 5–60 from the trigger'],
            'hold_source'=>['إيقاف عنوان الشبكة عند التنبيه باستثناء المدرسة','Pause the source IP on alert, except school addresses'],
            'proxy'=>['الوكلاء الموثوقون فقط لقراءة CF-Connecting-IP','Trusted proxies for CF-Connecting-IP only'],
            'school_ips'=>['عناوين المدرسة العامة أو نطاقات CIDR','Public school addresses or CIDR networks'],
            'mfa'=>['طلب التحقق بخطوتين للحسابات الحساسة والأدوار المحددة','Require MFA for sensitive and selected accounts'],
            'roles'=>['أدوار التحقق الإضافية مفصولة بفواصل','Additional MFA role keys, comma separated'],
            'private_blog'=>['طلب تسجيل الدخول للموقع','Require sign-in for the site'],'private_feed'=>['حجب الخلاصات العامة','Disable public feeds'],
            'private_rest_api'=>['طلب تسجيل الدخول لواجهة REST','Require authentication for REST'],
            'days'=>['مدة الاحتفاظ بالسجلات بالأيام (١–٣٠)','Log retention in days (1–30)'],
            'profile'=>['قياس زمن تسجيل الدخول','Measure sign-in performance'],'exam'=>['وضع الاختبارات · تطبيق سياسات الاختبار وإيقاف قيد الجهاز الواحد','Exam mode · apply exam policies and pause one-device restrictions'],
            'bridge'=>['حماية المحتوى عند تعطيل Members','Protect content when Members is inactive']
        ];
        self::start($s);
        if ($s==='roles') {
            echo '<h2>'.$t('وجهة الدخول والجلسات','Sign-in destinations and sessions').'</h2><p>'.$t('الأولوية للروابط المباشرة ثم القواعد المتقدمة ثم أول دور مطابق.','Specific deep links take priority, followed by advanced rules and the first matching role below.').'</p>';
            foreach (['roles'=>'olama_users_roles_manage','matrix'=>'olama_users_matrix_manage'] as $path=>$cap)
                if (current_user_can($cap)) echo '<a class="ola-link" href="'.esc_url(admin_url('admin.php?page=olama-users-'.$path)).'">'.($path==='roles'?$t('إدارة الأدوار','Manage roles'):$t('مصفوفة الصلاحيات','Capability matrix')).'</a> ';
        }
        if ($s==='roles') echo '<p class="ola-ok">'.$t('في وضع دخول الأكاديمية المباشر، لا يمكن للمعلمين والعائلات تعديل الحساب أو كلمة المرور. يدير المسؤول هذه التغييرات.','With academy login live, teachers and families use their portals. Administrators manage their profiles and passwords.').'</p>';
        if ($s==='networks') {
            $ip = Access::ip();
            $inside = Networks::contains($ip,config('school_ips'));
            echo '<div class="ola-line">'.$t('عنوانك حسب الإعدادات المحفوظة','Your address under saved rules').'<bdi>'.esc_html($ip).'</bdi><b>'.($inside?$t('داخل المدرسة','School network'):$t('خارج النطاقات المحفوظة','Outside saved networks')).'</b></div>';
        }
        if ($s==='networks') echo '<p>'.$t('أدخل العناوين مفصولة بفواصل. يجب تحقق جميع قواعد المستخدم. المديرون مستثنون. تطبق القواعد على الجلسات الحالية في الوضع المباشر.','Separate addresses with commas. All assigned rules must allow access. Administrators are exempt. Live rules also apply to existing sessions.').'</p>';
        if ($s==='experience') {
            echo '<div class="ola-editor"><div>';
        }
        if ($s==='pages') echo '<h2>'.$t('خصوصية الموقع عند تولي أولاما إدارة المحتوى','Site privacy when Olama manages content').'</h2>';
        foreach (Admin::GROUPS[$s] as $k) {
            if ($k==='mode'||$k==='single') continue;
            if (in_array($k,['mfa','roles'],true) && !Access::provider()) {
                echo '<input type="hidden" name="'.$k.'" value="'.esc_attr(config($k)).'">';
                if ($k==='mfa') echo '<p>'.$t('موفر التحقق بخطوتين غير متاح. تبقى السياسة الحالية محفوظة.','Two-Factor unavailable. Existing policy retained.').'</p>';
                continue;
            }
            if ($k==='destinations'||$k==='policies') {
                $net=$k==='policies';
                foreach(wp_roles()->get_names() as $key=>$title) {
                    if ($net && $key==='administrator') continue;
                    $name=$k.'['.esc_attr($key).']';
                    $rule=config($k)[$key]??null;
                    $choices=$net ? ['any'=>$t('من أي مكان','Anywhere'),'school'=>$t('المدرسة فقط','School only'),'exam'=>$t('المدرسة أثناء الاختبارات','School during exams'),'custom'=>$t('نطاقات مخصصة','Custom networks'),'disabled'=>$t('منع الدخول','Login disabled')] :
                        [''=>$t('تلقائي','Automatic'),'/'=>$t('الرئيسية','Home'),'/family/'=>$t('بوابة العائلة','Family portal'),admin_url('admin.php?page=olama-dashboard')=>$t('لوحة أولاما','Employee hub'),admin_url()=>'WordPress'];
                    if (!$net && $rule) $choices+=[$rule=>$rule];
                    echo '<div class="ola-rule"><label><bdi>'.esc_html(translate_user_role($title)).'</bdi><small dir="ltr">'.esc_html($key).'</small><select name="'.$name.($net?'[mode]':'').'">';
                    self::options($choices,$net?($rule['mode']??'any'):$rule);
                    echo '</select></label>';
                    if ($net) echo '<input dir="ltr" aria-label="'.esc_attr($title.' CIDR').'" name="'.$name.'[ranges]" placeholder="IP / CIDR" value="'.esc_attr($rule['ranges']??'').'">';
                    else echo '<label><input type="checkbox" name="single[]" value="'.esc_attr($key).'" '.checked(in_array($key,Access::list('single')),true,false).'>'.$t('جهاز واحد','One device').'</label>';
                    echo '</div>';
                }
                if ($net) echo '<label class="ola-field"><input name="confirm_network" type="checkbox" value="1">'.$t('راجعت قيود الشبكة والجلسات','I reviewed the network and session restrictions').'</label>';
                continue;
            }
            if ($k==='routes') echo '<details><summary>'.$t('قواعد متقدمة','Advanced rules').'</summary>';
            $v=config($k);
            echo '<label class="ola-field"><span>'.esc_html($t(...$labels[$k])).'</span>';
            if (in_array($k,Admin::CHECKS,true)) echo '<input type="checkbox" name="'.$k.'" value="1" '.checked($v,1,false).'>';
            elseif ($k==='lang' && function_exists('olama_erp_language')) {
                echo '<input type="hidden" name="lang" value="'.esc_attr(olama_erp_language()).'">'.esc_html(self::t('تُحدّد اللغة من إعدادات المدرسة','Language is managed in School settings'));
            }
            elseif ($k==='lang') {echo '<select name="lang">';self::options(['ar'=>'العربية','en'=>'English'],$v);echo '</select>';}
            elseif ($k==='routes') echo '<textarea dir="ltr" name="routes" rows="5">'.esc_textarea($v).'</textarea>';
            elseif ($k==='logo') echo '<input name="logo" type="hidden" value="'.(int)$v.'"><button class="ola-link" type="button" id="ola-media">'.$t('اختيار الشعار','Choose logo').'</button>';
            else echo '<input type="'.($k==='color'?'color':(is_int(DEFAULTS[$k])?'number':'text')).'" name="'.$k.'" dir="auto" value="'.esc_attr($v).'">';
            echo '</label>';
            if ($k==='color') echo '<output id="ola-ratio"></output>';
        }
        if ($s==='roles') {
            echo '</details>';
            if (config('academy')) {
                echo '<h2>'.$t('المسارات التلقائية','Automatic destinations').'</h2>';
                foreach (Academy::destinations() as $type=>$url) {
                    $names=['employee'=>'الموظف','teacher'=>'المعلم','family'=>'العائلة'];
                    echo '<div class="ola-line">'.$t($names[$type],ucfirst($type)).'<bdi>'.esc_html($url).'</bdi></div>';
                }
                echo '<p>'.$t('تتطلب لوحة الموظف صلاحية','Employee dashboard requires').' <code>olama_hub_access</code></p>';
            }
        }
        if ($s==='experience') {
            $logo=wp_get_attachment_image_url(config('logo'),'medium')?:plugins_url('assets/academy.png',FILE);
            echo '</div><aside class="ola-preview"><img alt="" src="'.esc_url($logo).'"><h2></h2><p>'.$t('اسم المستخدم أو رقم العائلة','Username or family number').'</p><div></div><p>'.$t('كلمة المرور','Password').'</p><div></div><b>'.$t('تسجيل الدخول','Sign in').'</b><small></small></aside></div>';
            if (config('mode')!=='observe') echo '<a class="ola-link" href="'.esc_url(admin_url('admin-post.php?action=ol_preview')).'" target="_blank" rel="noopener">'.$t('معاينة كاملة للمحفوظ','Full saved preview').'</a>';
        }
        if ($s==='settings') echo '<label class="ola-field"> '.$t('استيراد الإعدادات الكاملة','Import full configuration').' JSON<textarea name="configuration" dir="ltr"></textarea></label><label><input name="confirm_network" type="checkbox" value="1">'.$t('تأكيد السياسات المستوردة','Confirm imported network policies').'</label>';
        if (Access::provider() && in_array($s,['settings','access'])) echo '<label class="ola-field"><input type="checkbox" name="confirm" value="1">'.$t('تحققت من التسجيل والاسترداد قبل فرض التحقق بخطوتين','I verified enrollment, challenge and offline recovery before enforcing MFA').'</label>';
        self::finish();
    }
    static function advanced() {
        $t=[self::class,'t'];
        $r=Reports::build(false,false);
        $coverage=Reports::coverage();
        echo '<section><h2>'.$t('حسابات محمية','Protected accounts').'</h2><div class="ola-line">'.$t('التحقق بخطوتين','MFA enrollment').'<b dir="ltr">'.(int)$coverage['enrolled'].' / '.(int)$coverage['protected_candidates'].'</b></div></section>';
        echo '<section><h2>'.$t('الأداء والتكامل','Performance and integrations').'</h2>';
        foreach (['p50'=>$t('الزمن المعتاد','Typical time'),'p95'=>$t('أبطأ ٥٪ تبدأ من','Slowest 5% start at')] as $k=>$label)
            echo '<div class="ola-line">'.$label.'<b>'.esc_html($r['duration_ms'][$k]??'—').' ms</b></div>';
        foreach(['users'=>'Olama Users','metrics_listener'=>'Performance Monitor','members_active'=>'Members','provider'=>'Two-Factor','exam'=>'Exam Engine'] as $k=>$title)
            echo '<div class="ola-line">'.$title.'<span>'.($r['integrations'][$k]?$t('متصل','Connected'):$t('غير متصل','Inactive')).'</span></div>';
        echo '<form method="get" class="ola-line" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ol_export">';
        wp_nonce_field('ol_export');
        echo '<select name="type" aria-label="JSON">';
        self::options(['redacted'=>$t('تقرير منقح','Redacted report'),'configuration'=>$t('الإعدادات','Configuration'),'investigation'=>$t('التحقيق','Investigation')],'redacted');
        echo '</select><select name="period" aria-label="'.$t('المدة','Period').'"><option>24h</option><option>1h</option><option>7d</option><option>30d</option><option value="custom">'.$t('مخصص','Custom').'</option></select><label>'.$t('من','From').'<input type="date" name="from"></label><label>'.$t('إلى','To').'<input type="date" name="to"></label><label>'.$t('صفحة الأحداث','Event page').'<input type="number" name="batch" value="1" min="1"></label><button class="ola-link">'.$t('تنزيل','Download').' JSON</button></form></section>';
    }
}
