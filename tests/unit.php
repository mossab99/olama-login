<?php
// Run without WordPress. These stubs never connect to a database.
if ( PHP_SAPI !== 'cli' || defined( 'ABSPATH' ) ) {
    exit( 2 );
}
define( 'ABSPATH', __DIR__ );
function register_activation_hook() {}
function register_deactivation_hook() {}
function add_action() {}
function get_option( $key, $default = false ) {
    return $GLOBALS['options'][ $key ] ?? $default;
}
require dirname( __DIR__ ) . '/olama-login.php';
require dirname( __DIR__ ) . '/includes/Reports.php';
require dirname( __DIR__ ) . '/includes/Networks.php';
require dirname( __DIR__ ) . '/includes/Access.php';
use Olama\Login\{Access, Reports};

function check( $condition, $name ) {
    if ( ! $condition ) {
        throw new RuntimeException( $name );
    }
    echo "PASS $name\n";
}
check( ! Olama\Login\live(), 'Passive first activation' );
check( ! Olama\Login\config( 'mfa' ), 'No enrollment mandate by default' );
check( ! Olama\Login\config( 'hold_source' ), 'Source holds require explicit configuration' );
check( '0123456789' === Access::digits('٠١٢٣٤٥٦٧٨٩'), 'Arabic digits' );
check( '0123456789' === Access::digits('۰۱۲۳۴۵۶۷۸۹'), 'Persian digits' );
check( 'emp٢' === Access::digits('emp٢'), 'Preserve mixed identifiers' );
check( null === Reports::percentile( [], .95 ), 'Missing data is unknown' );
check( 19.0 === Reports::percentile( range( 20, 1 ), .95 ), 'Nearest rank p95' );
check( 2.0 === Reports::summarize( [1, 3] )['mean'], 'Mean duration' );
$_SERVER['REMOTE_ADDR'] = '192.0.2.1';
$_SERVER['HTTP_CF_CONNECTING_IP'] = '192.0.2.2';
check( '192.0.2.1' === Access::ip(), 'Default proxy distrust' );
$options['ol_login']['proxy'] = '192.0.2.1';
check( '192.0.2.2' === Access::ip(), 'Trusted peer' );
$_SERVER['HTTP_CF_CONNECTING_IP'] = 'invalid';
check( '192.0.2.1' === Access::ip(), 'Malformed visitor address ignored' );

check(Olama\Login\Networks::contains('2001:db8:1::1','2001:db8::/32'), 'IPv6 prefix');
check(!Olama\Login\Networks::contains('192.0.2.128','192.0.2.0/25'), 'IPv4 adjacent subnet');
check(!Olama\Login\Networks::contains('192.0.2.1','192.0.2.1/24'), 'reject noncanonical network');
$options['ol_login']['proxy']='192.0.2.0/24';
$_SERVER['HTTP_CF_CONNECTING_IP']='198.51.100.4';
check(Access::ip()==='198.51.100.4','trusted subnet');
