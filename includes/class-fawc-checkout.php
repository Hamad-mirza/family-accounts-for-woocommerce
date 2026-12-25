<?php
/**
 * Choosing a child at checkout: classic shortcode checkout and block checkout.
 *
 * @package Family_Accounts
 */

defined( 'ABSPATH' ) || exit;

/**
 * When the cart holds something bought for a child (see FAWC_Products), a customer with children must pick one.
 * Other carts are not asked. A customer without children, or a guest, is never blocked.
 */
class FAWC_Checkout {

	const BLOCK_FIELD = 'family-accounts/child';
	const NAMESPACE   = 'family-accounts';
	const RULES_WC    = '9.9'; // First version where a block field can depend on the cart.

	/**
	 * Hooks.
	 */
	public static function init() {
		// Classic checkout.
		add_action( 'woocommerce_before_order_notes', array( __CLASS__, 'classic_field' ) );
		add_action( 'woocommerce_checkout_process', array( __CLASS__, 'classic_validate' ) );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'classic_save' ), 20 );

		// Block checkout. After the post type is registered.
		add_action( 'init', array( __CLASS__, 'block_register' ), 30 );
		add_action( 'woocommerce_blocks_loaded', array( __CLASS__, 'block_cart_data' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'block_validate' ), 20 );
		add_action( 'woocommerce_set_additional_field_value', array( __CLASS__, 'block_save' ), 10, 4 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'block_cleanup' ), 1 );
		add_filter( 'render_block_woocommerce/checkout', array( __CLASS__, 'block_add_child' ) );
		add_filter( 'woocommerce_get_default_value_for_' . self::BLOCK_FIELD, array( __CLASS__, 'block_default' ) );
	}

	/**
	 * Whether a customer who has children must choose one.
	 *
	 * @return bool
	 */
	private static function is_required() {
		return (bool) apply_filters( 'fawc_child_required', true );
	}

	/**
	 * Short prompt for customers with no children. Checkout still works without it.
	 *
	 * @return string
	 */
	private static function no_children_notice() {
		return '<p class="fawc-no-children">' . esc_html__( 'Buying for your child? Add them here, or continue without.', 'family-accounts-for-woocommerce' ) . '</p>';
	}

	/* ---------- Classic checkout ---------- */

	/**
	 * Dropdown.
	 *
	 * @param WC_Checkout $checkout Checkout.
	 */
	public static function classic_field( $checkout ) {
		if ( ! is_user_logged_in() || ! FAWC_Products::cart_needs_child() ) {
			return;
		}

		$children = FAWC_Children::for_parent( get_current_user_id() );
		$options = array( '' => __( 'Select a child', 'family-accounts-for-woocommerce' ) );
		foreach ( $children as $child ) {
			$options[ $child->ID ] = $child->post_title;
		}

		if ( ! $children ) {
			echo self::no_children_notice(); // phpcs:ignore WordPress.Security.EscapeOutput
		}

		// Without children the dropdown stays hidden until one is added.
		echo '<div id="wc-child-selection"' . ( $children ? '' : ' hidden' ) . '><h3>' . esc_html__( 'Select Child', 'family-accounts-for-woocommerce' ) . '</h3>';
		woocommerce_form_field(
			'selected_child',
			array(
				'type'     => 'select',
				'class'    => array( 'form-row-wide' ),
				'label'    => __( 'Assign this order to a child', 'family-accounts-for-woocommerce' ),
				'required' => self::is_required(),
				'options'  => $options,
			),
			$checkout->get_value( 'selected_child' )
		);
		echo '</div>';
		echo FAWC_Quick_Add::button( 'classic' ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/**
	 * Child ID sent by the classic form. WooCommerce has already checked its nonce.
	 *
	 * @return int
	 */
	private static function classic_posted_id() {
		return isset( $_POST['selected_child'] ) ? absint( $_POST['selected_child'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
	}

	/**
	 * Validate.
	 */
	public static function classic_validate() {
		$user_id = get_current_user_id();
		if ( ! $user_id || ! FAWC_Products::cart_needs_child() || ! FAWC_Children::for_parent( $user_id ) ) {
			return;
		}

		$child_id = self::classic_posted_id();
		if ( ! $child_id && ! self::is_required() ) {
			return;
		}
		if ( ! FAWC_Children::get_owned( $child_id, $user_id ) ) {
			wc_add_notice( __( 'Please select a child for this order.', 'family-accounts-for-woocommerce' ), 'error', array( 'id' => 'selected_child' ) );
		}
	}

	/**
	 * Save.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function classic_save( $order ) {
		if ( ! FAWC_Products::cart_needs_child() ) {
			return;
		}
		$child = FAWC_Children::get_owned( self::classic_posted_id(), get_current_user_id() );
		if ( $child ) {
			FAWC_Orders::assign( $order, $child );
		}
	}

	/* ---------- Block checkout ---------- */

	/**
	 * Register the field with only the current customer's children as options.
	 * WooCommerce rejects any other value, so another family's child cannot be submitted.
	 */
	public static function block_register() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) || ! is_user_logged_in() ) {
			return;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		$options = array();
		foreach ( FAWC_Children::for_parent( get_current_user_id() ) as $child ) {
			$options[] = array(
				'value' => (string) $child->ID,
				'label' => $child->post_title,
			);
		}
		if ( ! $options ) {
			return;
		}

		// Older WooCommerce cannot hide the field by cart: there it is optional, and block_validate() enforces it.
		$rules    = version_compare( WC_VERSION, self::RULES_WC, '>=' );
		$required = $rules && self::is_required() ? self::cart_rule( true ) : false;

		woocommerce_register_additional_checkout_field(
			array(
				'id'                         => self::BLOCK_FIELD,
				'label'                      => __( 'Assign this order to a child', 'family-accounts-for-woocommerce' ),
				'optionalLabel'              => __( 'Assign this order to a child (optional)', 'family-accounts-for-woocommerce' ),
				'placeholder'                => __( 'Select a child', 'family-accounts-for-woocommerce' ),
				'location'                   => 'order',
				'type'                       => 'select',
				'required'                   => $required,
				'hidden'                     => $rules ? self::cart_rule( false ) : false,
				'options'                    => $options,
				'show_in_order_confirmation' => false, // Shown by FAWC_Orders instead.
			)
		);
	}

	/**
	 * Rule that is met when the cart does, or does not, need a child.
	 *
	 * @param bool $needs Value to match.
	 * @return array
	 */
	private static function cart_rule( $needs ) {
		return array(
			'cart' => array(
				'properties' => array(
					'extensions' => array(
						'required'   => array( self::NAMESPACE ),
						'properties' => array(
							self::NAMESPACE => array(
								'required'   => array( 'needs_child' ),
								'properties' => array( 'needs_child' => array( 'const' => $needs ) ),
							),
						),
					),
				),
			),
		);
	}

	/**
	 * Tell the block checkout whether the cart needs a child, so the field follows the cart.
	 */
	public static function block_cart_data() {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => 'cart',
				'namespace'       => self::NAMESPACE,
				'data_callback'   => function () {
					return array( 'needs_child' => FAWC_Products::cart_needs_child() );
				},
				'schema_callback' => function () {
					return array(
						'needs_child' => array(
							'description' => __( 'Whether the cart holds something bought for a child.', 'family-accounts-for-woocommerce' ),
							'type'        => 'boolean',
							'readonly'    => true,
						),
					);
				},
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * Final server-side check for the block checkout, in every WooCommerce version.
	 *
	 * @param WC_Order $order Order.
	 * @throws \Automattic\WooCommerce\StoreApi\Exceptions\RouteException When a child is missing.
	 */
	public static function block_validate( $order ) {
		if ( ! self::is_required() || ! FAWC_Products::cart_needs_child() || ! FAWC_Children::for_parent( get_current_user_id() ) ) {
			return;
		}
		list( $child_id ) = FAWC_Orders::child_of( $order );
		if ( ! FAWC_Children::get_owned( $child_id, get_current_user_id() ) ) {
			throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException( 'fawc_child_missing', esc_html__( 'Please select a child for this order.', 'family-accounts-for-woocommerce' ), 400 );
		}
	}

	/**
	 * Store the choice under the plugin's own order keys.
	 *
	 * @param string  $key    Field.
	 * @param mixed   $value  Value.
	 * @param string  $group  Group.
	 * @param WC_Data $object Order or customer.
	 */
	public static function block_save( $key, $value, $group, $object ) {
		if ( self::BLOCK_FIELD !== $key || ! $object instanceof WC_Order ) {
			return;
		}

		$child = FAWC_Products::cart_needs_child() ? FAWC_Children::get_owned( absint( $value ), get_current_user_id() ) : null;
		if ( $child ) {
			FAWC_Orders::assign( $object, $child );
		} else {
			$object->delete_meta_data( FAWC_Orders::ID_KEY );
			$object->delete_meta_data( FAWC_Orders::NAME_KEY );
		}
	}

	/**
	 * Remove WooCommerce's own copy of the field, so each order has one set of keys.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function block_cleanup( $order ) {
		$key = '_wc_other/' . self::BLOCK_FIELD;
		if ( $order->meta_exists( $key ) ) {
			$order->delete_meta_data( $key );
			$order->save_meta_data();
		}
	}

	/**
	 * "Add a child" above the block checkout.
	 *
	 * @param string $html Block HTML.
	 * @return string
	 */
	public static function block_add_child( $html ) {
		if ( ! is_user_logged_in() || is_order_received_page() || ! FAWC_Products::cart_needs_child() ) {
			return $html;
		}
		$notice = FAWC_Children::for_parent( get_current_user_id() ) ? '' : self::no_children_notice();
		return '<div class="fawc-block-add alignwide">' . $notice . FAWC_Quick_Add::button( 'block' ) . '</div>' . $html;
	}

	/**
	 * Preselect a child who was just added at checkout.
	 *
	 * @param mixed $value Default value.
	 * @return mixed
	 */
	public static function block_default( $value ) {
		$added = WC()->session ? absint( WC()->session->get( FAWC_Quick_Add::SESSION ) ) : 0;
		return $added && FAWC_Children::get_owned( $added, get_current_user_id() ) ? (string) $added : $value;
	}
}
