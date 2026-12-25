<?php
/**
 * Children section in My Account.
 *
 * @package Family_Accounts
 */

defined( 'ABSPATH' ) || exit;

/**
 * My Account > Children, showing the same list and form as the shortcode.
 */
class FAWC_Account {

	const ENDPOINT = 'my-children'; // Not "children", which is the address of the page.
	const FLUSHED  = 'fawc_rewrite_version';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'query_var' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'menu' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( __CLASS__, 'title' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'content' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
	}

	/**
	 * Register the address with WooCommerce.
	 *
	 * @param array $vars Endpoints.
	 * @return array
	 */
	public static function query_var( $vars ) {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	/**
	 * Refresh the site's addresses once after an install or update, so the new section doesn't give a 404.
	 */
	public static function maybe_flush() {
		if ( get_option( self::FLUSHED ) !== FAWC_VERSION ) {
			update_option( self::FLUSHED, FAWC_VERSION );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Menu item, after Orders and Subscriptions.
	 *
	 * @param array $items Items.
	 * @return array
	 */
	public static function menu( $items ) {
		$after = isset( $items['subscriptions'] ) ? 'subscriptions' : 'orders';
		$out   = array();
		foreach ( $items as $key => $label ) {
			if ( 'customer-logout' === $key && ! isset( $out[ self::ENDPOINT ] ) ) {
				$out[ self::ENDPOINT ] = self::title();
			}
			$out[ $key ] = $label;
			if ( $after === $key ) {
				$out[ self::ENDPOINT ] = self::title();
			}
		}
		$out[ self::ENDPOINT ] = self::title();
		return $out;
	}

	/**
	 * Title.
	 *
	 * @return string
	 */
	public static function title() {
		return __( 'Children', 'family-accounts-for-woocommerce' );
	}

	/**
	 * Content.
	 */
	public static function content() {
		echo FAWC_Page::render(); // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
