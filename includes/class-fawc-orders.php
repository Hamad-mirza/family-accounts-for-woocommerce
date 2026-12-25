<?php
/**
 * The child stored on an order, and everywhere it is shown.
 *
 * @package Family_Accounts
 */

defined( 'ABSPATH' ) || exit;

/**
 * One pair of meta keys for orders and subscriptions, always through the order object (HPOS-safe).
 */
class FAWC_Orders {

	const ID_KEY   = '_selected_child_id'; // The keys already on past orders.
	const NAME_KEY = '_selected_child_name';

	/**
	 * Hooks.
	 */
	public static function init() {
		// WooCommerce Subscriptions, if it is active: carry the child over to the new subscription.
		add_action( 'woocommerce_checkout_subscription_created', array( __CLASS__, 'copy_to_subscription' ), 10, 2 );

		add_action( 'woocommerce_admin_order_data_after_billing_address', array( __CLASS__, 'show_in_admin' ) );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'show_to_customer' ) );
		add_action( 'woocommerce_email_order_meta', array( __CLASS__, 'show_in_email' ), 20, 3 );

		// List columns, for both order storage types and for subscriptions.
		foreach ( array( 'shop_order', 'shop_subscription' ) as $type ) {
			add_filter( "manage_edit-{$type}_columns", array( __CLASS__, 'add_column' ), 20 );
			add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'render_column' ), 20, 2 );
			add_filter( "woocommerce_{$type}_list_table_columns", array( __CLASS__, 'add_column' ), 20 );
			add_action( "woocommerce_{$type}_list_table_custom_column", array( __CLASS__, 'render_column' ), 20, 2 );
		}
	}

	/**
	 * Put a child on an order. The caller saves the order.
	 *
	 * @param WC_Order $order Order.
	 * @param WP_Post  $child Child.
	 */
	public static function assign( $order, $child ) {
		$order->update_meta_data( self::ID_KEY, $child->ID );
		$order->update_meta_data( self::NAME_KEY, $child->post_title );
	}

	/**
	 * Child on an order. A subscription without one uses its original order.
	 *
	 * @param WC_Order $order Order.
	 * @return array ID and name.
	 */
	public static function child_of( $order ) {
		if ( ! $order instanceof WC_Abstract_Order ) {
			return array( 0, '' );
		}

		$name = (string) $order->get_meta( self::NAME_KEY );
		if ( '' === $name && 'shop_subscription' === $order->get_type() && $order->get_parent_id() ) {
			$parent = wc_get_order( $order->get_parent_id() );
			$order  = $parent ? $parent : $order;
			$name   = (string) $order->get_meta( self::NAME_KEY );
		}

		return array( absint( $order->get_meta( self::ID_KEY ) ), $name );
	}

	/**
	 * Copy the child from the order to its subscription. Renewals then inherit it.
	 *
	 * @param WC_Order $subscription Subscription.
	 * @param WC_Order $order        Order.
	 */
	public static function copy_to_subscription( $subscription, $order ) {
		list( $id, $name ) = self::child_of( $order );
		if ( '' === $name ) {
			return;
		}
		$subscription->update_meta_data( self::ID_KEY, $id );
		$subscription->update_meta_data( self::NAME_KEY, $name );
		$subscription->save();
	}

	/**
	 * Admin order screen.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function show_in_admin( $order ) {
		$html = self::admin_link( $order );
		if ( $html ) {
			echo '<p><strong>' . esc_html__( 'Assigned child:', 'family-accounts-for-woocommerce' ) . '</strong> ' . $html . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	/**
	 * Child name, linked to the record while it still exists.
	 *
	 * @param WC_Order $order Order.
	 * @return string Escaped HTML.
	 */
	private static function admin_link( $order ) {
		list( $id, $name ) = self::child_of( $order );
		if ( '' === $name ) {
			return '';
		}
		$link = $id && FAWC_Children::POST_TYPE === get_post_type( $id ) && 'trash' !== get_post_status( $id ) ? get_edit_post_link( $id ) : '';
		return $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name );
	}

	/**
	 * Thank-you page and My Account.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function show_to_customer( $order ) {
		list( , $name ) = self::child_of( $order );
		if ( '' !== $name ) {
			echo '<p class="fawc-order-child"><strong>' . esc_html__( 'Child:', 'family-accounts-for-woocommerce' ) . '</strong> ' . esc_html( $name ) . '</p>';
		}
	}

	/**
	 * Order emails.
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Sent to admin.
	 * @param bool     $plain_text    Plain text email.
	 */
	public static function show_in_email( $order, $sent_to_admin = false, $plain_text = false ) {
		if ( ! $plain_text ) {
			self::show_to_customer( $order );
			return;
		}
		list( , $name ) = self::child_of( $order );
		if ( '' !== $name ) {
			echo "\n" . esc_html__( 'Child:', 'family-accounts-for-woocommerce' ) . ' ' . wp_strip_all_tags( $name ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput
		}
	}

	/**
	 * Add the list column after the order or customer column.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function add_column( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( in_array( $key, array( 'order_number', 'order_title' ), true ) ) {
				$out['fawc_child'] = __( 'Child', 'family-accounts-for-woocommerce' );
			}
		}
		if ( ! isset( $out['fawc_child'] ) ) {
			$out['fawc_child'] = __( 'Child', 'family-accounts-for-woocommerce' );
		}
		return $out;
	}

	/**
	 * List column content.
	 *
	 * @param string       $column Column.
	 * @param int|WC_Order $order  Order or its ID.
	 */
	public static function render_column( $column, $order ) {
		if ( 'fawc_child' !== $column ) {
			return;
		}
		$html = self::admin_link( is_object( $order ) ? $order : wc_get_order( $order ) );
		echo $html ? $html : '&ndash;'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
