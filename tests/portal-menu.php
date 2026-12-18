<?php
// Optional mu-plugin for the isolated browser fixture only.
if (!defined('OLAMA_DISPOSABLE') || OLAMA_DISPOSABLE !== true || DB_NAME !== 'olama_fixture') return;
add_action('admin_menu',static function () {
    $render = static function () { echo '<p id="fixture-work">Fixture work</p>'; };
    add_menu_page('Work','Work','olama_hub_access','olama-fixture',$render);
    add_submenu_page('olama-fixture','Lesson','Lesson','olama_hub_access','olama-fixture-lesson',$render);
    add_submenu_page('olama-fixture','Finance','Finance','manage_options','olama-fixture-finance',$render);
}, 1100);
