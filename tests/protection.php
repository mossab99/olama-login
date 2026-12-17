<?php
use Olama\Login\{Access, Reports, Admin, Telemetry};
if (PHP_SAPI !== 'cli') exit(2);
ob_start();
define('WP_ADMIN', true);
define('OLAMA_LOGIN_NATIVE', true);
$_SERVER['REMOTE_ADDR'] = '192.0.2.40';
require $argv[1] . '/wp-load.php';
if (!defined('OLAMA_DISPOSABLE') || OLAMA_DISPOSABLE !== true ||
    DB_NAME !== 'olama_fixture' || !Olama\Login\live()) exit(2);
function ensureProtection($ok, $label) {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}
global $wpdb;
$original = get_option('ol_login');
$limits = Olama\Login\table('limits');
$events = [];
add_action('olama_login_security_event', function ($event) use (&$events) {
    $events[] = $event['event'];
});
try {
    ensureProtection(Admin::clean(['days'=>7],Admin::GROUPS['settings'])['mode']==='live','advanced saves preserve live');
    ensureProtection(!Admin::stageAllowed('observe','live') && Admin::stageAllowed('preview','live') && Admin::stageAllowed('live','observe'),'rollout transitions');
    $wpdb->query("DELETE FROM $limits");
    $legacy=['mode'=>'live','academy'=>1,'bridge'=>1,'routes'=>"teacher=/saved/",'account'=>6,'lang'=>'en'];
    update_option('ol_login',$legacy);
    $merged=Admin::clean([],[]);
    ensureProtection(!array_diff_assoc($legacy,array_intersect_key($merged,$legacy)) && $merged['policies']===[] && $merged['destinations']===[],'legacy keys and optional defaults');
    ensureProtection(get_option('ol_login')===$legacy,'no upgrade mutation');
    update_option('ol_login',$original);
    ensureProtection(get_option('ol_login')===$original,'restore option snapshot');
    $settings = ['mode'=>'live', 'account'=>3, 'network'=>4, 'distinct'=>4, 'hold_source'=>1,
        'school_ips'=>'192.0.2.41', 'exam'=>1];
    update_option('ol_login', $settings);
    ensureProtection(shortcode_exists('olama_login') && has_filter('authenticate', [Access::class,'authenticate']), 'native appearance keeps shortcode and authentication');
    ensureProtection(Admin::clean(['school_ips'=>'2001:0db8::1, 192.0.2.41'], ['school_ips'])['school_ips'] === '2001:db8::1,192.0.2.41', 'school IPv6 format');
    $family = get_user_by('login', '12345');
    $password = wp_generate_password(25) . '٣۴';
    wp_set_password($password, $family->ID);
    update_user_meta($family->ID, '_olama_personal_password', true);
    foreach (['١٢٣٤٥', '۱۲۳۴۵', '1۲٣45'] as $number) {
        ensureProtection(wp_authenticate($number, $password) instanceof WP_User, 'localized login with unchanged password');
    }
    ensureProtection(Access::digits('emp٣') === 'emp٣' && Access::digits('۰١') === '01', 'only numeric strings, preserve zeros');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_REQUEST['action'] = 'lostpassword';
    $_POST['user_login'] = '۱۲۳۴۵';
    do_action('login_init');
    ensureProtection(!in_array('ol-academy', apply_filters('login_body_class', [], 'login'), true), 'emergency native layout');
    ensureProtection($_POST['user_login'] === '12345' && Access::$subject->ID === $family->ID, 'recovery lookup and counter');
    unset($_REQUEST['action'], $_POST['user_login']);
    foreach (['١٢٣٤٥','۱۲۳۴۵','12345'] as $number) wp_authenticate($number, 'wrong');
    ensureProtection(wp_authenticate('12345', $password)->get_error_code() === 'ol_rate' && Access::holdSeconds() > 0, 'one counter across scripts');
    ensureProtection(Access::holdSeconds() <= 300 && abs(Access::holdSeconds() - (300 - time()%300)) <= 1, 'fixed window countdown');
    $expiry = new ReflectionProperty(Access::class, 'expiry');
    $expiry->setValue(null, time()-1);
    ensureProtection(Access::holdSeconds() === 0, 'expired countdown');
    foreach (['192.0.2.40','192.0.2.41'] as $ip) {
        $_SERVER['REMOTE_ADDR'] = $ip;
        $wpdb->query("DELETE FROM $limits");
        for ($i=0; $i<4; $i++) {
            for ($j=0; $j<2; $j++) {
                $error = Access::limit('fixture_missing_' . $i);
                if (!$error) Access::failed('fixture_missing_' . $i, 'invalid_username');
                if ($i === 2 && $error) throw new RuntimeException('duplicate failure counted twice');
            }
        }
        $result = wp_authenticate('12345', $password);
        if ($ip === '192.0.2.40') {
            ensureProtection(is_wp_error($result) && $result->get_error_code() === 'ol_rate', 'network hold enforced on server');
            ensureProtection(in_array('cross_account_guessing', $events, true), 'network alert');
        } else {
            ensureProtection($result instanceof WP_User, 'school sign-in remains available');
            ensureProtection(in_array('shared_network_guessing', $events, true), 'school alert');
            for ($j=0; $j<3; $j++) wp_authenticate('missing', 'wrong');
            ensureProtection(wp_authenticate('missing','wrong')->get_error_code() === 'ol_rate' && Access::holdSeconds() > 0, 'unknown account countdown on school network');
        }
    }
    foreach (['192.0.2.42', '192.0.2.41'] as $ip) {
        $_SERVER['REMOTE_ADDR'] = $ip;
        $wpdb->query("DELETE FROM $limits");
        $events = [];
        update_option('ol_login', array_replace($settings, ['distinct'=>40, 'network'=>150]));
        $held = 0;
        for ($i=0; $i<110; $i++) {
            $name = 'fixture_missing_' . $i;
            for ($j=0; $j<2; $j++) {
                if (Access::limit($name)) $held++;
                else Access::failed($name, 'invalid_username');
            }
        }
        ensureProtection($held === ($ip === '192.0.2.41' ? 0 : 141), '110 accounts, two failures per identifier, correct network policy');
        ensureProtection(count(array_intersect($events, ['shared_network_guessing','cross_account_guessing'])) === 1, 'one alert per network window');
    }
    update_option('ol_login', array_replace($settings,['hold_minutes'=>10]));
    $_SERVER['REMOTE_ADDR']='192.0.2.77';
    for ($i=0;$i<3;$i++) { Access::limit('emp99'); Access::failed('emp99','incorrect_password'); }
    ensureProtection(Access::limit('emp99') && Access::holdSeconds() > 590,'hold starts at threshold');
    Access::release(get_user_by('login','emp99')->ID);
    ensureProtection(!Access::limit('emp99'),'release individual hold');
    $employee = get_user_by('login','emp99');
    $roles = $employee->roles;
    $rules = [$roles[0]=>['mode'=>'exam','ranges'=>'']];
    update_option('ol_login', $settings + ['policies'=>$rules]);
    ensureProtection(!Olama\Login\Networks::allowed($employee,null,true) && Olama\Login\Networks::allowed($employee,null,false),'exam restriction');
    ensureProtection(Olama\Login\Networks::allowed($employee,'192.0.2.41',true),'school permitted');
    ensureProtection(!apply_filters('determine_current_user',$employee->ID),'existing session denied outside school');
    ensureProtection(Olama\Login\Networks::allowed(get_user_by('login','boss')),'admin recovery');
    ensureProtection(!apply_filters('send_auth_cookies',true,0,0,$employee->ID,'auth','test'),'restricted cookie blocked');
    $rules[$roles[0]]=['mode'=>'custom','ranges'=>'192.0.2.64/26'];
    update_option('ol_login', $settings + ['policies'=>$rules]);
    ensureProtection(Olama\Login\Networks::allowed($employee),'custom CIDR');
    $rules[$roles[0]]=['mode'=>'disabled'];
    update_option('ol_login', $settings + ['policies'=>$rules]);
    ensureProtection(!Olama\Login\Networks::allowed($employee),'role disabled');
    update_option('ol_login',$settings);
    ensureProtection(is_array(Olama\Login\Inspector::conflicts($employee)), 'role audit');
    wp_set_current_user(username_exists('labadmin'));
    ob_start(); Olama\Login\Inspector::audit(); $audit=ob_get_clean();
    ensureProtection(str_contains($audit,'Members') && !$wpdb->last_error,'Members audit renders');
    $severities=[];
    add_action('olama_login_security_event',function($d) use (&$severities){$severities[]=$d['severity'];});
    foreach (['configuration','throttle','shared_network_guessing','mfa_policy'] as $kind) Telemetry::security($kind);
    ensureProtection($severities===['INFO','INFO','HIGH','WARNING'],'monitor severity mapping');
    // Pad the disposable site's user list without generating hundreds of password hashes.
    for ($i=0; $i<101; $i++) {
        $login = 'padding_' . $i;
        if (!username_exists($login)) {
            $wpdb->insert($wpdb->users, ['user_login'=>$login,'user_pass'=>'*','user_registered'=>current_time('mysql')]);
            (new WP_User($wpdb->insert_id))->set_role('subscriber');
        }
    }
    $id = username_exists('late_admin') ?: wp_create_user('late_admin', wp_generate_password(30));
    (new WP_User($id))->set_role('administrator');
    [$users,$total] = Reports::users();
    ensureProtection(in_array($id, wp_list_pluck($users,'ID')) && Reports::coverage()['protected_candidates'] === $total, 'late admin included before pagination');
    update_option('ol_login', $settings + ['roles'=>'subscriber']);
    [$second,$total] = Reports::users(2);
    ensureProtection($total > 100 && count($second) === min(100, $total-100), 'paginate eligible accounts');
} finally {
    update_option('ol_login', $original);
    $wpdb->query("DELETE FROM $limits");
}
