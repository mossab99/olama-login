<?php
if(PHP_SAPI!=='cli') exit(2);
require rtrim($argv[1],'/\\').'/wp-load.php';
if(!defined('OLAMA_DISPOSABLE')||OLAMA_DISPOSABLE!==true||DB_NAME!=='olama_fixture'||!username_exists('labadmin')) exit(2);
update_option('admin_email_lifespan',time()+86400);
$password=wp_generate_password(32,false);
wp_set_password($password,username_exists('labadmin'));
echo $password;
