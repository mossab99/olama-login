<?php
use Olama\Login\{Portal, Membership, RoleMigration};
if (PHP_SAPI !== 'cli') exit(2);
require $argv[1].'/wp-load.php';
if (!defined('OLAMA_DISPOSABLE') || OLAMA_DISPOSABLE !== true || DB_NAME !== 'olama_fixture'
    || !Olama\Login\live() || !Olama\Login\config('academy')) exit(2);
require_once WP_PLUGIN_DIR.'/olama-login/includes/RoleMigration.php';
function checkPortal($ok,$label) {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}
foreach (['fixture_teacher','fixture_olama_family'] as $name) {
    $user = wp_set_current_user(username_exists($name));
    checkPortal(Portal::restricted($user),"$name restricted");
    checkPortal(!current_user_can('edit_user',$user->ID),"$name REST profile denied");
    checkPortal(is_wp_error(wp_update_user(['ID'=>$user->ID,'display_name'=>'Forbidden'])),"$name self update denied");
    checkPortal(!current_user_can('create_app_password',$user->ID),"$name application credentials denied");
    wp_set_current_user(0);
    checkPortal(is_wp_error(get_password_reset_key($user)),"$name anonymous password reset denied");
    $errors = new WP_Error();
    do_action('validate_password_reset',$errors,$user);
    checkPortal($errors->has_errors(),"$name existing reset link denied");
}
$admin = wp_set_current_user(username_exists('labadmin'));
checkPortal(!Portal::restricted($admin) && current_user_can('edit_user',$user->ID),'administrator can manage family');
checkPortal(RoleMigration::propose(['family','teacher','assistant','editor','g1'],['olama_family','olama_teacher','olama_assistant','editor']) === ['olama_family','olama_teacher','olama_assistant','editor'],'registered role preserved and aliases mapped');
checkPortal(RoleMigration::propose(['g10','kg2'],[]) === ['administrator'],'no public fallback');
foreach (['12345','tf_789'] as $login) {
    $account = get_user_by('login',$login);
    checkPortal(Portal::restricted($account) && Olama\Login\Academy::login($account) === home_url('/family/'),"Managed family $login");
}
checkPortal(!get_option(RoleMigration::BACKUP),'clean lab backup');
$id = wp_insert_post(['post_type'=>'page','post_title'=>'Fixture restricted page','post_status'=>'publish']);
try {
    add_post_meta($id,Membership::META,'g8');
    add_post_meta($id,Membership::META,'family');
    $plan = [$id=>RoleMigration::plan()[$id]];
    checkPortal(RoleMigration::write($plan,false),'migration');
    checkPortal(get_post_meta($id,Membership::META,false)===['olama_family'],'mapped access');
    add_post_meta($id,Membership::META,'administrator');
    checkPortal(!RoleMigration::write($plan,true) && get_option(RoleMigration::BACKUP)===$plan,'changed rules block rollback');
    delete_post_meta($id,Membership::META,'administrator');
    checkPortal(RoleMigration::write($plan,true),'rollback');
    checkPortal(get_post_meta($id,Membership::META,false)===['g8','family'],'original rules restored');
} finally {
    wp_delete_post($id,true);
    delete_option(RoleMigration::BACKUP);
}
