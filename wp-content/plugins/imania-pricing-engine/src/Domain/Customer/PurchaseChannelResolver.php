<?php
/**
 * Resolve the purchase channel independently from fiscal identity.
 *
 * @package Imania_Pricing_Engine
 */

// phpcs:disable WordPress.Files.FileName -- Class paths follow the existing namespace autoloader.

namespace Imania\PricingEngine\Domain\Customer;

use Imania\PricingEngine\Support\MetaKeys;

defined( 'ABSPATH' ) || exit;

/** Purchase channel is independent of the customer's fiscal identity. */
final class PurchaseChannelResolver {
	const VAREJO  = 'varejo';
	const ATACADO = 'atacado';

	/**
	 * Validate a purchase channel.
	 *
	 * @param mixed $channel Candidate channel.
	 * @return bool
	 */
	public function is_valid( $channel ) {
		return in_array( $channel, array( self::VAREJO, self::ATACADO ), true );
	}

	/**
	 * Resolve and freeze the historic channel for an existing customer.
	 *
	 * @param int|null $user_id Customer ID, or the current customer.
	 * @return string|null
	 */
	public function resolve( $user_id = null ) {
		$user_id = null === $user_id ? get_current_user_id() : (int) $user_id;
		if ( ! $user_id ) {
			return null;
		}
		$channel = get_user_meta( $user_id, MetaKeys::PURCHASE_CHANNEL, true );
		if ( $this->is_valid( $channel ) ) {
			return $channel;
		}
		$type = ( new CustomerTypeResolver() )->resolve( $user_id );
		if ( ! in_array( $type, array( 'pf', 'pj' ), true ) ) {
			return null;
		}
		// Preserve the historic V2 association once, even if the document changes later.
		$channel = 'pf' === $type ? self::ATACADO : self::VAREJO;
		update_user_meta( $user_id, MetaKeys::PURCHASE_CHANNEL, $channel );
		return $channel;
	}
}
