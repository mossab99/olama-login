<?php
// Run with PHP CLI on the disposable fixture only.
use Olama\Login\Access;
if (PHP_SAPI !== 'cli') exit(2);
$_SERVER['REMOTE_ADDR']='192.0.2.216';
require $argv[1].'/wp-load.php';
if (!defined('OLAMA_DISPOSABLE') || OLAMA_DISPOSABLE!==true || DB_NAME!=='olama_fixture' || !Olama\Login\live()) exit(2);
if (isset($argv[2])) {
    $target='parallel_'.(intval($argv[2])%4);
    if (Access::limit($target)) exit(3);
    Access::failed($target,'invalid_username');
    exit;
}
if (time()%300>275) sleep(301-time()%300);
global $wpdb;
$table=Olama\Login\table('limits');
$wpdb->query("DELETE FROM $table");
$workers=[];
foreach(range(0,7) as $i) $workers[]=proc_open([PHP_BINARY,__FILE__,$argv[1],(string)$i],[],$pipes);
foreach($workers as $worker) if (proc_close($worker)!==0) throw new RuntimeException('Parallel worker failed');
Access::limit('parallel_0');
if (Access::$hits!==[2,8,2,4,2]) throw new RuntimeException('Parallel count mismatch');
echo "PASS parallel failures with duplicate identifiers\n";
$wpdb->query("DELETE FROM $table");
