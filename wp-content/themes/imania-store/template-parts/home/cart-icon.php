<?php
/**
 * Quick add control shared by the home product cards.
 *
 * @package Imania_Store
 */

defined( 'ABSPATH' ) || exit;
$product = $args['product'] ?? null;
if ( ! $product instanceof WC_Product ) {
	return;
}
$quantity_args = apply_filters(
	'woocommerce_quantity_input_args',
	array(
		'min_value'   => $product->get_min_purchase_quantity(),
		'input_value' => 1,
	),
	$product
);
$quantity      = max( 1, (int) $quantity_args['min_value'] );
$available     = $product->is_in_stock() && $product->is_purchasable();
/* translators: 1: quantity, 2: product name. */
$label     = sprintf( __( 'Adicionar %1$d unidade(s) de %2$s ao carrinho', 'imania-store' ), $quantity, $product->get_name() );
$quick_add = is_user_logged_in() && $product->is_type( 'simple' ) && $available;
$url       = is_user_logged_in() ? get_permalink( $product->get_id() ) : imania_store_get_login_to_price_url();
if ( ! is_user_logged_in() ) {
	$label = __( 'Faça login para comprar', 'imania-store' );
} elseif ( ! $product->is_type( 'simple' ) ) {
	$label = __( 'Escolher opções do produto', 'imania-store' );
} elseif ( ! $available ) {
	$label = __( 'Ver produto indisponível', 'imania-store' );
}
?>
<a class="imania-product-card__cart-icon" href="<?php echo esc_url( $url ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>"
	<?php
	if ( $quick_add ) :
		?>
		data-imania-quick-add data-product-id="<?php echo esc_attr( $product->get_id() ); ?>" data-quantity="<?php echo esc_attr( $quantity ); ?>"<?php endif; ?>>
	<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 3h3l3 13h11l3-9H6M12 3v8M8 7h8"/><circle cx="9" cy="21" r="1"/><circle cx="19" cy="21" r="1"/></svg>
	<?php
	if ( $quick_add && $quantity > 1 ) :
		?>
		<span class="imania-product-card__cart-quantity">+<?php echo esc_html( $quantity ); ?></span><?php endif; ?>
</a>
<span class="imania-product-card__cart-notice" data-imania-quick-notice role="status" aria-live="polite"></span>
