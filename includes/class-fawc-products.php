<?php
/**
 * Which products are bought for a child.
 *
 * @package Family_Accounts
 */

defined( 'ABSPATH' ) || exit;

/**
 * Subscriptions always are. Other products are if they sit in one of the training categories chosen in the settings.
 */
class FAWC_Products {

	const OPTION = 'fawc_training_categories';

	/**
	 * Chosen categories that still exist.
	 *
	 * @return int[]
	 */
	public static function categories() {
		$ids = array_filter( array_map( 'absint', (array) get_option( self::OPTION, array() ) ) );

		return array_values(
			array_filter(
				$ids,
				function ( $id ) {
					return (bool) term_exists( $id, 'product_cat' );
				}
			)
		);
	}

	/**
	 * Whether a product is bought for a child.
	 *
	 * @param WC_Product $product Product or variation.
	 * @return bool
	 */
	public static function needs_child( $product ) {
		if ( ! $product instanceof WC_Product ) {
			return false;
		}

		$categories = self::categories();

		if ( ! $categories ) {
			$needs = true; // Not set up yet: ask on every order rather than miss a training order.
		} elseif ( self::is_subscription( $product ) ) {
			$needs = true;
		} else {
			$id    = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
			$needs = false;
			foreach ( wc_get_product_term_ids( $id, 'product_cat' ) as $term_id ) {
				// A product in a subcategory counts as being in the category above it.
				if ( array_intersect( array_merge( array( $term_id ), get_ancestors( $term_id, 'product_cat', 'taxonomy' ) ), $categories ) ) {
					$needs = true;
					break;
				}
			}
		}

		return (bool) apply_filters( 'fawc_product_needs_child', $needs, $product );
	}

	/**
	 * Whether anything in the cart is bought for a child.
	 *
	 * @return bool
	 */
	public static function cart_needs_child() {
		if ( ! WC()->cart ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( isset( $item['data'] ) && self::needs_child( $item['data'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Subscription product from WooCommerce Subscriptions.
	 *
	 * @param WC_Product $product Product.
	 * @return bool
	 */
	private static function is_subscription( $product ) {
		if ( class_exists( 'WC_Subscriptions_Product' ) && WC_Subscriptions_Product::is_subscription( $product ) ) {
			return true;
		}
		return $product->is_type( array( 'subscription', 'variable-subscription', 'subscription_variation' ) );
	}
}
