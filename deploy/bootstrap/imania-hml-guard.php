<?php
/**
 * Plugin Name: Imania HML Guard
 * Description: Sandbox e captura privada de e-mails da homologação.
 * Install once in wp-content/mu-plugins on HML only. Not part of recurring deploys.
 */

defined( 'ABSPATH' ) || exit;

if ( 'staging' !== wp_get_environment_type() ) {
	return;
}

add_filter( 'pre_option_blog_public', '__return_zero' );
add_filter( 'wp_robots', 'wp_robots_no_robots' );
add_action(
	'send_headers',
	static function () {
		header( 'X-Robots-Tag: noindex, nofollow, noarchive', true );
	}
);

// Enforce the test settings used by the installed Mercado Pago integration.
add_filter( 'pre_option_checkbox_checkout_test_mode', static function () { return 'yes'; } );
add_filter( 'pre_option_checkbox_checkout_production_mode', static function () { return 'no'; } );
add_filter( 'pre_option__mp_access_token_prod', '__return_empty_string' );
add_filter( 'pre_option__mp_public_key_prod', '__return_empty_string' );
add_filter( 'pre_option_wpmelhorenvio_token_environment', static function () { return 'sandbox'; } );
add_filter( 'woocommerce_webhook_should_deliver', '__return_false', PHP_INT_MAX );
// Keep cloned background jobs from starting through frontend requests.
add_filter( 'action_scheduler_allow_async_request_runner', '__return_false', PHP_INT_MAX );

add_filter(
	'woocommerce_available_payment_gateways',
	static function ( $gateways ) {
		$ready = get_option( '_mp_access_token_test', '' ) && get_option( '_mp_public_key_test', '' );
		foreach ( $gateways as $id => $gateway ) {
			// Pix manual and any gateway not explicitly configured for sandbox stay disabled.
			if ( ! $ready || ! in_array( $id, array( 'woo-mercado-pago-custom', 'woo-mercado-pago-basic' ), true ) ) {
				unset( $gateways[ $id ] );
			}
		}
		return $gateways;
	},
	PHP_INT_MAX
);

add_filter(
	'pre_wp_mail',
	static function ( $result, $mail ) {
		// Fail closed if private capture storage is unavailable; never send real mail.
		if ( ! defined( 'IMANIA_HML_MAIL_DIR' ) ) {
			return false;
		}
		$directory = realpath( IMANIA_HML_MAIL_DIR );
		$root      = realpath( ABSPATH );
		if ( ! $directory || ! $root || ! is_writable( $directory ) || $directory === $root || 0 === strpos( $directory, $root . DIRECTORY_SEPARATOR ) ) {
			return false;
		}
		$record = array(
			'captured_at' => gmdate( 'c' ),
			'to'          => $mail['to'],
			'subject'     => $mail['subject'],
			'message'     => $mail['message'],
			'headers'     => $mail['headers'],
		);
		$file = tempnam( $directory, 'mail-' );
		if ( false === $file ) {
			return false;
		}
		chmod( $file, 0600 );
		return false !== file_put_contents( $file, wp_json_encode( $record, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ), LOCK_EX );
	},
	PHP_INT_MAX,
	2
);
