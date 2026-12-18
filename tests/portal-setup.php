<?php
if (PHP_SAPI !== 'cli') exit(2);
require $argv[1].'/wp-load.php';
if (!defined('OLAMA_DISPOSABLE') || OLAMA_DISPOSABLE !== true || DB_NAME !== 'olama_fixture'
    || !Olama\Login\live() || !Olama\Login\config('academy')) exit(2);
$password = wp_generate_password(32,false);
$modern = username_exists('fixture_olama_teacher') ?: wp_create_user('fixture_olama_teacher',wp_generate_password(32,false));
(new WP_User($modern))->set_role('olama_teacher');
$grants = Olama_Users_Roles::grants();
$grants['olama_teacher'] = array_unique(array_merge($grants['olama_teacher'] ?? [],['olama_hub_access']));
update_option(Olama_Users_Roles::GRANTS_OPTION,$grants);
foreach (['fixture_teacher','fixture_olama_teacher','fixture_olama_family'] as $name) {
    $id = username_exists($name);
    if (!$id) exit(2);
    wp_set_password($password,$id);
}
echo $password;
