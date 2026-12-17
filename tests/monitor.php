<?php
use Olama\Login\Telemetry;
if (PHP_SAPI!=='cli') exit(2);
$_SERVER['REMOTE_ADDR']='192.0.2.210';
require $argv[1].'/wp-load.php';
if (!defined('OLAMA_DISPOSABLE') || OLAMA_DISPOSABLE!==true || DB_NAME!=='olama_fixture') exit(2);
$base=dirname(__DIR__,2).'/olama-performance-monitor/includes/';
require_once $base.'class-olama-performance-monitor-classifier.php';
require_once $base.'class-olama-performance-monitor-logger.php';
require_once $base.'login-summary.php';
$original=get_option('ol_login');
try {
    update_option('ol_login',array_replace($original,['profile'=>1,'school_ips'=>'192.0.2.0/24']));
    $logger=new Olama_Performance_Monitor_Logger(new Olama_Performance_Monitor_Classifier());
    add_action('olama_login_performance_metrics',[$logger,'login_metrics']);
    Telemetry::mark('failure');
    Telemetry::finish();
    remove_action('shutdown',[Telemetry::class,'finish'],999);
    $payload=(new ReflectionProperty($logger,'login_metrics'))->getValue($logger);
    if (array_key_exists('uid',$payload) || str_contains(wp_json_encode($payload),$_SERVER['REMOTE_ADDR'])) throw new RuntimeException('Identifiers leaked');
    [$summary]=Olama_Login_Summary::aggregate([['observed_at'=>time(),'profile'=>wp_json_encode(['login'=>$payload])]],time());
    if (($summary['school'][3]??0)!==1) throw new RuntimeException('Missing failure');
    echo "PASS login to monitor timing hook, cohort and redaction\n";
} finally { update_option('ol_login',$original); }
