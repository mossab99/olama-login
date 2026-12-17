<?php
use Olama\Login\{Access, Academy, Membership};
if (PHP_SAPI !== 'cli') exit;
ob_start();
$_SERVER['REMOTE_ADDR'] = '192.0.2.20';
$_SERVER['HTTP_HOST'] = 'localhost';
require $argv[1] . '/wp-load.php';
if (!defined('OLAMA_DISPOSABLE') || OLAMA_DISPOSABLE !== true || DB_NAME !== 'olama_fixture'
    || !Olama\Login\config('bridge') || !Olama\Login\live() || function_exists('members_plugin')) exit(2);

function expectAcademy($value, $title) {
    if (!$value) throw new RuntimeException($title);
    echo "PASS $title\n";
}

$admin = get_user_by('login', 'labadmin');
$people = [];
foreach (['teacher', 'olama_family', 'subscriber'] as $role) {
    $name = 'fixture_' . $role;
    $id = username_exists($name) ?: wp_create_user($name, wp_generate_password(30));
    $u = new WP_User($id);
    $u->set_role($role);
    $people[] = $u;
}
[$teacher, $family, $other] = $people;
$savedConfig = get_option('ol_login');
update_option('ol_login',array_replace($savedConfig,['destinations'=>['subscriber'=>'/staff/']]));
expectAcademy(Access::route(admin_url(), home_url('/'), $other)=== '/staff/', 'role destination');
update_option('ol_login',$savedConfig);
$grants = Olama_Users_Roles::grants();
$grants['teacher'] = array_values(array_diff($grants['teacher'] ?? [], ['olama_hub_access']));
update_option(Olama_Users_Roles::GRANTS_OPTION, $grants);
expectAcademy(!Academy::login($teacher), 'no dashboard without hub capability');
$grants['teacher'][] = 'olama_hub_access';
update_option(Olama_Users_Roles::GRANTS_OPTION, $grants);
expectAcademy(apply_filters('login_redirect', admin_url(), '', $teacher) === admin_url('admin.php?page=olama-dashboard'), 'teacher reaches dashboard');
expectAcademy(apply_filters('login_redirect', admin_url(), '', $family) === home_url('/family/'), 'family portal');
expectAcademy(apply_filters('login_redirect', admin_url(), '', $other) === admin_url(), 'unmatched role retains default');
expectAcademy(apply_filters('login_redirect', admin_url(), '', $admin) === admin_url(), 'administrator retains default');
$employee = get_user_by('login', 'emp99'); // Created by bench.php with an Olama Users identity.
foreach (['', '/', home_url('/'), home_url()] as $target) {
    expectAcademy(apply_filters('login_redirect', home_url('/'), $target, $family) === home_url('/family/'), 'standard family login reaches portal');
    expectAcademy(apply_filters('login_redirect', home_url('/'), $target, $employee) === admin_url('admin.php?page=olama-dashboard'), 'non-teacher staff reaches hub');
}
expectAcademy(Access::route('/', '/reports/', $employee) === '/reports/', 'staff deep link');
foreach ([$family, $teacher] as $u) {
    expectAcademy(apply_filters('logout_redirect', admin_url(), '', $u) === home_url('/'), 'academy logout');
}
expectAcademy(apply_filters('login_redirect', admin_url(), '/family/?exam_view=take', $family) === '/family/?exam_view=take', 'exam deep link');
expectAcademy(apply_filters('login_redirect', admin_url(), 'https://example.invalid/', $family) === home_url('/family/'), 'external redirect rejected');

$id = wp_insert_post(['post_title'=>'Role test','post_content'=>'secret-fixture','post_type'=>'page','post_status'=>'publish','post_author'=>$admin->ID]);
$child = wp_insert_post(['post_title'=>'Child','post_type'=>'page','post_status'=>'publish','post_parent'=>$id,'post_author'=>$admin->ID]);
add_post_meta($id, '_members_access_role', 'olama_family');
$GLOBALS['post'] = get_post($id);
wp_set_current_user(0);
expectAcademy(!Membership::canRead(get_post($id)), 'guest cannot read restricted page');
expectAcademy(!str_contains(apply_filters('the_content','secret-fixture'), 'secret-fixture'), 'body redaction');
expectAcademy(!Membership::canRead(get_post($child)), 'inherit protected parent');
expectAcademy(Membership::restPost(new WP_REST_Response(['content'=>'secret-fixture']),get_post($id))->get_data() === ['id'=>$id], 'REST redaction');
expectAcademy(do_shortcode('[members_logged_in]private[/members_logged_in]') === '', 'guest cannot see logged-in content');
expectAcademy(str_contains(do_shortcode('[members_login_form]'), 'wp-login.php'), 'login form posts to WordPress');
$originalQuery = $GLOBALS['wp_query'];
$originalPost = $GLOBALS['post'];
add_shortcode('olama_student_gateway', static fn() => 'gateway-only');
wp_update_post(['ID' => $id, 'post_content' => 'hidden [olama_student_gateway] hidden']);
$GLOBALS['wp_query'] = new WP_Query(['page_id' => $id]);
$GLOBALS['post'] = get_post($id);
$rendered = apply_filters('the_content', $GLOBALS['post']->post_content);
expectAcademy(str_contains($rendered, 'gateway-only') && !str_contains($rendered, 'hidden'), 'gateway denial renders only gateway component');
remove_shortcode('olama_student_gateway');
$GLOBALS['wp_query'] = $originalQuery;
$GLOBALS['post'] = $originalPost;
$markup = '[members_access role="olama_family"]visible[/members_access]';
$block = ['blockName'=>'core/paragraph','innerBlocks'=>[], 'innerHTML'=>'<p>private</p>',
    'innerContent'=>['<p>private</p>'], 'attrs'=>['blockPermissionsCondition'=>'=', 'blockPermissionsType'=>'role', 'blockPermissionsRoles'=>['olama_family']]];
wp_set_current_user($teacher->ID);
expectAcademy(!Membership::canRead(get_post($id)), 'teacher denied family page');
expectAcademy(do_shortcode($markup) === '', 'wrong role shortcode');
expectAcademy(apply_filters('pre_render_block', null, $block) === '', 'wrong role block');
expectAcademy(!str_contains(render_block($block), 'private'), 'rendered block denied');
wp_set_current_user($family->ID);
expectAcademy(Membership::canRead(get_post($child)), 'family inherits access');
expectAcademy(do_shortcode($markup) === 'visible', 'authorized shortcode');
expectAcademy(apply_filters('pre_render_block', null, $block) === null, 'authorized block');
expectAcademy(str_contains(render_block($block), 'private'), 'rendered block permitted');
expectAcademy(do_shortcode('[access role="olama_family" operator="!"]deny[/access]') === '', 'negative condition');
wp_set_current_user($admin->ID);
$_POST = ['ol_content_roles'=>['teacher']];
Membership::save($id, get_post($id));
expectAcademy(get_post_meta($id, '_members_access_role', false) === ['olama_family'], 'reject missing nonce');
$_POST['ol_content_nonce'] = wp_create_nonce('ol_content_' . $id);
Membership::save($id, get_post($id));
expectAcademy(get_post_meta($id, '_members_access_role', false) === ['teacher'], 'save allowed role');
$_POST['ol_content_roles'] = [];
Membership::save($id, get_post($id));
expectAcademy(get_post_meta($id, '_members_access_role', false) === ['teacher'], 'accidental permission removal prevented');
$_POST = [];
$teacher->add_role('olama_family');
expectAcademy(Academy::login($teacher) === admin_url('admin.php?page=olama-dashboard'), 'teacher priority for multiple roles');
get_role('teacher')->add_cap('fixture_permission', false);
get_role('olama_family')->add_cap('fixture_permission', true);
expectAcademy(!user_can(new WP_User($teacher->ID), 'fixture_permission'), 'explicit denial across roles');
get_role('teacher')->remove_cap('fixture_permission');
get_role('olama_family')->remove_cap('fixture_permission');
$teacher->remove_role('olama_family');
$cfg=get_option('ol_login');
foreach (wp_roles()->get_names() as $slug=>$label) {
    $simulated=clone $other;
    $simulated->roles=[$slug];
    update_option('ol_login',array_replace($cfg,['routes'=>'','destinations'=>[$slug=>'/fixture/']]));
    expectAcademy(Access::route(admin_url(),'https://example.invalid/',$simulated)==='/fixture/', 'role route '.$slug);
}
update_option('ol_login',$cfg);
wp_delete_post($child, true);
wp_delete_post($id, true);
