<?php
/**
 * Moving from the two old plugins.
 *
 * @package Family_Accounts
 */

defined( 'ABSPATH' ) || exit;

/**
 * Only ever adds missing data. Nothing old is deleted or overwritten, so it is safe to run again,
 * and going back to the old plugins stays possible.
 */
class FAWC_Migration {

	const VERSION_OPTION = 'fawc_db_version';
	const REPORT_OPTION  = 'fawc_migration_report';
	const CURSOR_OPTION  = 'fawc_order_cursor';
	const HOOK           = 'fawc_migrate_orders';
	const BATCH          = 100;
	const OLD_FILES      = array( 'wc-child-subscription-manager.php', 'wc-child-order-assignment.php' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_run' ) );
		add_action( self::HOOK, array( __CLASS__, 'background_batch' ) );
	}

	/**
	 * Old plugins that are active, whatever their folder is called.
	 *
	 * @return string[]
	 */
	public static function active_old_plugins() {
		return array_values(
			array_filter(
				(array) get_option( 'active_plugins', array() ),
				function ( $file ) {
					return in_array( basename( $file ), self::OLD_FILES, true );
				}
			)
		);
	}

	/**
	 * Activation: switch the old plugins off (not deleted), then migrate.
	 */
	public static function activate() {
		$old = self::active_old_plugins();
		if ( $old ) {
			deactivate_plugins( $old );
		}

		if ( class_exists( 'WooCommerce' ) && did_action( 'init' ) ) {
			FAWC_Children::register();
			self::run();
		}
		delete_option( FAWC_Account::FLUSHED ); // Refreshed on the next page load.
		flush_rewrite_rules();
	}

	/**
	 * Deactivation.
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK );
		}
		delete_option( FAWC_Account::FLUSHED ); // Refreshed on the next page load.
		flush_rewrite_rules();
	}

	/**
	 * Run once per data version.
	 */
	public static function maybe_run() {
		if ( get_option( self::VERSION_OPTION ) !== FAWC_VERSION && current_user_can( FAWC_Children::CAP ) && ! wp_doing_ajax() ) {
			self::run();
			flush_rewrite_rules();
		}
	}

	/**
	 * Run the whole migration.
	 */
	public static function run() {
		update_option( self::VERSION_OPTION, FAWC_VERSION );
		update_option(
			self::REPORT_OPTION,
			array_merge(
				self::children(),
				array(
					'orders'      => 0,
					'skipped'     => 0,
					'orders_done' => false,
					'time'        => time(),
				)
			),
			false
		);
		update_option( self::CURSOR_OPTION, 0, false );

		FAWC_Page::ensure_page();

		// Most shops finish here. A long order history continues in the background.
		$stop = time() + 10;
		do {
			$done = self::orders_batch();
		} while ( ! $done && time() < $stop );

		if ( ! $done ) {
			self::queue();
		}
	}

	/**
	 * Background batch: carry on until there is nothing left.
	 */
	public static function background_batch() {
		if ( ! self::orders_batch() ) {
			self::queue();
		}
	}

	/**
	 * Queue the next background batch.
	 */
	private static function queue() {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, array(), 'fawc' );
		}
	}

	/**
	 * Give children without a parent their parent back.
	 *
	 * The parent who added a child on the front end is also the post author, so a missing link can be restored.
	 * If the author is staff there is no telling whose child it is, so it is left for an admin to assign.
	 * (The old form dropped `_parent_user_id` only when the person editing could also edit posts.)
	 *
	 * @return array Counts.
	 */
	private static function children() {
		$ids = get_posts(
			array(
				'post_type'      => FAWC_Children::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		$restored   = array();
		$unassigned = 0;

		foreach ( $ids as $id ) {
			if ( absint( get_post_meta( $id, FAWC_Children::PARENT, true ) ) ) {
				continue;
			}
			if ( metadata_exists( 'post', $id, FAWC_Children::PARENT ) ) {
				$unassigned += 'trash' === get_post_status( $id ) ? 0 : 1; // An admin removed the parent on purpose.
				continue;
			}

			$email  = (string) get_post_meta( $id, '_parent_email', true ); // Used briefly by an early version.
			$parent = $email ? get_user_by( 'email', $email ) : false;

			if ( ! $parent ) {
				$author = get_user_by( 'id', get_post_field( 'post_author', $id ) );
				$parent = $author && ! user_can( $author, 'edit_posts' ) && ! user_can( $author, FAWC_Children::CAP ) ? $author : false;
			}

			if ( $parent ) {
				update_post_meta( $id, FAWC_Children::PARENT, $parent->ID );
				$restored[ $id ] = $parent->ID;
			} elseif ( 'trash' !== get_post_status( $id ) ) {
				++$unassigned;
			}
		}

		return array(
			'children'   => count( $ids ),
			'restored'   => $restored,
			'unassigned' => $unassigned,
		);
	}

	/**
	 * Copy `_child_id` / `_child_name`, written by early versions, to the current keys.
	 *
	 * Works through order IDs in batches.
	 *
	 * @return bool True when there is nothing left to do.
	 */
	public static function orders_batch() {
		$cursor = absint( get_option( self::CURSOR_OPTION, 0 ) );
		$report = (array) get_option( self::REPORT_OPTION, array() );
		$rows   = self::old_order_rows( $cursor );

		foreach ( $rows as $row ) {
			$cursor = max( $cursor, absint( $row->order_id ) );
			$result = self::copy_order( absint( $row->order_id ), absint( $row->child_id ), (string) $row->child_name );
			if ( null !== $result ) {
				$key            = $result ? 'orders' : 'skipped';
				$report[ $key ] = ( isset( $report[ $key ] ) ? $report[ $key ] : 0 ) + 1;
			}
		}

		$report['orders_done'] = count( $rows ) < self::BATCH;
		update_option( self::CURSOR_OPTION, $cursor, false );
		update_option( self::REPORT_OPTION, $report, false );

		return $report['orders_done'];
	}

	/**
	 * Next orders and subscriptions with the old key, from both possible order stores.
	 *
	 * @param int $cursor Last ID handled.
	 * @return object[]
	 */
	private static function old_order_rows( $cursor ) {
		global $wpdb;

		// phpcs:disable WordPress.DB
		$sql = $wpdb->prepare(
			"SELECT p.ID AS order_id, m.meta_value AS child_id, n.meta_value AS child_name
			FROM {$wpdb->postmeta} m
			INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type IN ( 'shop_order', 'shop_subscription', 'shop_order_placehold' )
			LEFT JOIN {$wpdb->postmeta} n ON n.post_id = p.ID AND n.meta_key = '_child_name'
			WHERE m.meta_key = '_child_id' AND p.ID > %d",
			$cursor
		);

		$table = $wpdb->prefix . 'wc_orders_meta';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table ) {
			$sql .= $wpdb->prepare(
				" UNION ALL SELECT m.order_id, m.meta_value AS child_id, n.meta_value AS child_name
				FROM {$table} m
				LEFT JOIN {$table} n ON n.order_id = m.order_id AND n.meta_key = '_child_name'
				WHERE m.meta_key = '_child_id' AND m.order_id > %d",
				$cursor
			);
		}

		return (array) $wpdb->get_results( "SELECT order_id, MAX( child_id ) AS child_id, MAX( child_name ) AS child_name FROM ( {$sql} ) old GROUP BY order_id ORDER BY order_id LIMIT " . self::BATCH );
		// phpcs:enable
	}

	/**
	 * Copy one order.
	 *
	 * @param int    $order_id Order ID.
	 * @param int    $child_id Child ID.
	 * @param string $name     Stored name.
	 * @return bool|null True if copied, false if it could not be, null if it already had a child.
	 */
	private static function copy_order( $order_id, $child_id, $name ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return false;
		}
		if ( '' !== (string) $order->get_meta( FAWC_Orders::ID_KEY ) ) {
			return null;
		}

		$child = $child_id ? get_post( $child_id ) : null;
		if ( $child && FAWC_Children::POST_TYPE !== $child->post_type ) {
			return false; // `_child_id` from some other plugin.
		}
		if ( '' === $name && $child ) {
			$name = $child->post_title;
		}
		if ( ! $child_id || '' === $name ) {
			return false;
		}

		$order->update_meta_data( FAWC_Orders::ID_KEY, $child_id );
		$order->update_meta_data( FAWC_Orders::NAME_KEY, $name );
		$order->save_meta_data();
		return true;
	}
}
