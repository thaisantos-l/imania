<?php
/** Isolated contract tests: no WordPress bootstrap, mail or payment requests. */
$environment = $argv[1] ?? 'staging';
$filters     = array();
$options     = array();
$temporary   = sys_get_temp_dir() . '/imania-guard-' . bin2hex( random_bytes( 8 ) );
mkdir( $temporary, 0700 );
mkdir( $temporary . '/public', 0700 );
mkdir( $temporary . '/mail', 0700 );
define( 'ABSPATH', $temporary . '/public/' );
define( 'IMANIA_HML_MAIL_DIR', $temporary . '/mail' );
function wp_get_environment_type() { global $environment; return $environment; }
function add_filter( $name, $callback, ...$args ) { global $filters; $filters[ $name ] = $callback; }
function add_action( $name, $callback, ...$args ) { add_filter( $name, $callback, ...$args ); }
function get_option( $name, $default = false ) { global $options; return $options[ $name ] ?? $default; }
function wp_json_encode( $value, $flags ) { return json_encode( $value, $flags ); }
function __return_zero() { return 0; }
function __return_false() { return false; }
function __return_empty_string() { return ''; }
function check( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } }

try {
	require dirname( __DIR__ ) . '/bootstrap/imania-hml-guard.php';
	if ( 'production' === $environment ) {
		check( array() === $filters, 'Guard must not change production behavior' );
	} else {
		check( 'yes' === $filters['pre_option_checkbox_checkout_test_mode'](), 'Sandbox must be forced' );
		check( '' === $filters['pre_option__mp_access_token_prod'](), 'Production token must be hidden' );
		check( false === $filters['woocommerce_webhook_should_deliver'](), 'Webhooks must be blocked' );
		check( 0 === $filters['pre_option_blog_public'](), 'Indexing must be disabled' );
		$gateways = array( 'woo-mercado-pago-custom' => new stdClass(), 'pix-manual' => new stdClass() );
		check( array() === $filters['woocommerce_available_payment_gateways']( $gateways ), 'No payment without test credentials' );
		$options['_mp_access_token_test'] = 'TEST-fixture';
		$options['_mp_public_key_test']   = 'TEST-fixture';
		check( array( 'woo-mercado-pago-custom' ) === array_keys( $filters['woocommerce_available_payment_gateways']( $gateways ) ), 'Only sandbox gateway allowed' );
		$sent = $filters['pre_wp_mail']( null, array( 'to' => 'test@example.invalid', 'subject' => 'Test', 'message' => 'Captured only', 'headers' => array() ) );
		check( true === $sent, 'Mail should be captured successfully' );
		$files = glob( IMANIA_HML_MAIL_DIR . '/*' );
		check( 1 === count( $files ), 'One captured email expected' );
		$record = json_decode( file_get_contents( $files[0] ), true );
		check( 'Captured only' === $record['message'], 'Capture must preserve message' );
		check( 0600 === ( fileperms( $files[0] ) & 0777 ), 'Captured mail must be private' );
		rmdir( $temporary . '/public' );
		check( false === $filters['pre_wp_mail']( null, array() ), 'Missing safe storage must fail closed' );
	}
	echo "HML guard: {$environment} passed\n";
} finally {
	foreach ( glob( $temporary . '/mail/*' ) as $file ) { unlink( $file ); }
	if ( is_dir( $temporary . '/public' ) ) { rmdir( $temporary . '/public' ); }
	rmdir( $temporary . '/mail' );
	rmdir( $temporary );
}
