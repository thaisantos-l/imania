<?php
/**
 * Versioned migration for purchase channels and wholesale minimum.
 *
 * @package Imania_Pricing_Engine
 */

// phpcs:disable WordPress.Files.FileName -- Class paths follow the existing namespace autoloader.

namespace Imania\PricingEngine\Core;

use Imania\PricingEngine\Domain\Customer\PurchaseChannelResolver;
use Imania\PricingEngine\Support\MetaKeys;

defined( 'ABSPATH' ) || exit;

/** Resumable migration; never rewrites a previously selected channel. */
final class CommerceMigration {
	/**
	 * Migrate settings once and process a bounded batch of existing customers.
	 */
	public static function run() {
		if ( ! get_option( 'imania_commerce_v3_minimum_migrated' ) ) {
			add_option( 'imania_commerce_v3_previous_minimum', get_option( MetaKeys::OPTION_ATACADO_MINIMUM, '350.00' ), '', false );
			update_option( MetaKeys::OPTION_ATACADO_MINIMUM, '500.00' );
			update_option( 'imania_commerce_v3_minimum_migrated', 1, false );
		}
		if ( get_option( 'imania_commerce_schema_version' ) === '3' ) {
			return;
		}
		global $wpdb;
		$cursor = (int) get_option( 'imania_commerce_v3_user_cursor', 0 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Uncached, resumable migration cursor.
		$ids      = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->users} WHERE ID > %d ORDER BY ID ASC LIMIT 200", $cursor ) );
		$resolver = new PurchaseChannelResolver();
		foreach ( $ids as $id ) {
			$resolver->resolve( (int) $id );
		}
		if ( $ids ) {
			update_option( 'imania_commerce_v3_user_cursor', (int) end( $ids ), false );
		}
		if ( count( $ids ) < 200 ) {
			update_option( 'imania_commerce_schema_version', '3', false );
		}
	}
}
