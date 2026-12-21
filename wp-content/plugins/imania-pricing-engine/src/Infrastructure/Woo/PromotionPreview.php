<?php
/**
 * Show the existing 10+2 promotion before cart eligibility is confirmed.
 *
 * @package Imania_Pricing_Engine
 */

// phpcs:disable WordPress.Files.FileName -- Class paths follow the existing namespace autoloader.

namespace Imania\PricingEngine\Infrastructure\Woo;

use Imania\PricingEngine\Domain\Customer\PurchaseChannelResolver;
use Imania\PricingEngine\Support\MetaKeys;

defined( 'ABSPATH' ) || exit;

/** Informational preview only: the existing cart fee remains the sole discount. */
final class PromotionPreview {
	/**
	 * Count free units in complete groups of twelve.
	 *
	 * @param int $quantity Requested quantity.
	 * @return int
	 */
	public static function bonus_units( $quantity ) {
		return (int) floor( max( 0, (int) $quantity ) / 12 ) * 2;
	}

	/**
	 * Register display, preview and asset hooks.
	 */
	public function register() {
		add_filter( 'woocommerce_get_price_html', array( $this, 'append_preview' ), 100, 2 );
		add_action( 'wp_ajax_imania_promotion_preview', array( $this, 'ajax_preview' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Check whether the current customer should see the wholesale preview.
	 *
	 * @return bool
	 */
	public function enabled() {
		return 1 === (int) get_option( MetaKeys::OPTION_PROMO_TEN_PLUS_TWO_ENABLED, 1 )
			&& PurchaseChannelResolver::ATACADO === ( new PurchaseChannelResolver() )->resolve();
	}

	/**
	 * Append an informational preview without changing the product price.
	 *
	 * @param string      $html Original price markup.
	 * @param \WC_Product $product Product being displayed.
	 * @return string
	 */
	public function append_preview( $html, $product ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $html;
		}
		return $this->enabled() ? $html . $this->render( $product ) : $html;
	}

	/**
	 * Render the bundle total and its eligibility conditions.
	 *
	 * @param \WC_Product $product Product or selected variation.
	 * @param int         $quantity Requested quantity.
	 * @return string
	 */
	public function render( $product, $quantity = 12 ) {
		if ( ! $product instanceof \WC_Product || '' === $product->get_price() ) {
			return '';
		}
		$minimum = wc_price( get_option( MetaKeys::OPTION_ATACADO_MINIMUM, 500 ) );
		$text    = esc_html__( 'Leve 12, pague 10', 'imania-pricing-engine' );
		if ( $product->is_type( 'variable' ) ) {
			$detail = esc_html__( 'Selecione uma variação para ver o total promocional.', 'imania-pricing-engine' );
		} else {
			$bundle = wc_get_price_to_display( $product, array( 'qty' => 10 ) );
			/* translators: %s: formatted total for twelve units. */
			$detail = sprintf( __( '12 unidades por %s.', 'imania-pricing-engine' ), wc_price( $bundle ) );
			if ( 12 !== (int) $quantity ) {
				$paid = $quantity - self::bonus_units( $quantity );
				/* translators: 1: requested quantity, 2: formatted promotional total. */
				$detail .= ' ' . sprintf( __( 'Previsão para %1$d unidades: %2$s.', 'imania-pricing-engine' ), $quantity, wc_price( wc_get_price_to_display( $product, array( 'qty' => $paid ) ) ) );
			}
		}
		/* translators: %s: wholesale order minimum. */
		$conditions = sprintf( __( 'Mesmo produto. Pedido mínimo de %s após descontos, sem frete. Prévia sem cupons.', 'imania-pricing-engine' ), $minimum );
		return '<span class="imania-promotion" data-imania-promotion><strong>' . esc_html( $text ) . '</strong><span>' . wp_kses_post( $detail ) . '</span><small>' . wp_kses_post( $conditions ) . '</small></span>';
	}

	/**
	 * Return a fresh preview for the authenticated customer.
	 */
	public function ajax_preview() {
		check_ajax_referer( 'imania_promotion_preview', 'nonce' );
		if ( ! $this->enabled() ) {
			wp_send_json_success( array( 'html' => '' ) );
		}
		$id       = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$quantity = isset( $_POST['quantity'] ) ? absint( $_POST['quantity'] ) : 12;
		$product  = wc_get_product( $id );
		if ( ! $product || 'publish' !== $product->get_status() || ! $product->is_purchasable() ) {
			wp_send_json_error( array( 'message' => __( 'Produto indisponível.', 'imania-pricing-engine' ) ), 422 );
		}
		wp_send_json_success( array( 'html' => $this->render( $product, max( 1, $quantity ) ) ) );
	}

	/**
	 * Load the channel notice and quantity preview behavior.
	 */
	public function enqueue() {
		wp_enqueue_script( 'imania-commerce', IMANIA_PRICING_ENGINE_URL . 'assets/commerce.js', array( 'jquery' ), (string) filemtime( IMANIA_PRICING_ENGINE_PATH . 'assets/commerce.js' ), true );
		wp_localize_script(
			'imania-commerce',
			'imaniaCommerce',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'imania_promotion_preview' ),
				'previewError' => __( 'Não foi possível atualizar a previsão. Confira o total no carrinho.', 'imania-pricing-engine' ),
			)
		);
	}
}
