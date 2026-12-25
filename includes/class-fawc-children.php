<?php
/**
 * The child record: post type, stored fields and ownership rules.
 *
 * @package Family_Accounts
 */

defined( 'ABSPATH' ) || exit;

/**
 * Every read or write of a child goes through this class.
 *
 * `_parent_user_id` is the only thing that decides who owns a child.
 */
class FAWC_Children {

	const POST_TYPE = 'wc_child'; // Unchanged, so existing children carry over.
	const PARENT    = '_parent_user_id';
	const CAP       = 'manage_options'; // Administrators only. Parents manage their own children on the front end.

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 20 );
	}

	/**
	 * Register the post type as private data: no public pages, archive, search, sitemap or REST route.
	 * The meta fields are deliberately not registered, so nothing exposes them.
	 */
	public static function register() {
		$cap = self::CAP;

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'Children', 'family-accounts-for-woocommerce' ),
					'singular_name'      => __( 'Child', 'family-accounts-for-woocommerce' ),
					'menu_name'          => __( 'Children', 'family-accounts-for-woocommerce' ),
					'all_items'          => __( 'All Children', 'family-accounts-for-woocommerce' ),
					'add_new'            => __( 'Add New', 'family-accounts-for-woocommerce' ),
					'add_new_item'       => __( 'Add New Child', 'family-accounts-for-woocommerce' ),
					'edit_item'          => __( 'Edit Child', 'family-accounts-for-woocommerce' ),
					'search_items'       => __( 'Search Children', 'family-accounts-for-woocommerce' ),
					'not_found'          => __( 'No children found.', 'family-accounts-for-woocommerce' ),
					'not_found_in_trash' => __( 'No children found in Trash.', 'family-accounts-for-woocommerce' ),
				),
				'supports'            => array( 'title', 'thumbnail' ),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'show_in_rest'        => false,
				'show_in_nav_menus'   => false,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_admin_bar'   => true,
				'menu_icon'           => 'dashicons-groups',
				'map_meta_cap'        => true,
				'capability_type'     => self::POST_TYPE,
				// Only administrators can see or change children in wp-admin.
				'capabilities'        => array(
					'create_posts'           => $cap,
					'edit_posts'             => $cap,
					'edit_others_posts'      => $cap,
					'edit_private_posts'     => $cap,
					'edit_published_posts'   => $cap,
					'publish_posts'          => $cap,
					'read_private_posts'     => $cap,
					'delete_posts'           => $cap,
					'delete_others_posts'    => $cap,
					'delete_private_posts'   => $cap,
					'delete_published_posts' => $cap,
				),
			)
		);
	}

	/**
	 * Children that belong to a user.
	 *
	 * @param int $user_id User ID.
	 * @return WP_Post[]
	 */
	public static function for_parent( $user_id ) {
		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return array();
		}

		return get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'meta_key'       => self::PARENT, // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $user_id, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
	}

	/**
	 * Get a child only if it belongs to the user.
	 *
	 * @param int $child_id Child ID.
	 * @param int $user_id  User ID.
	 * @return WP_Post|null
	 */
	public static function get_owned( $child_id, $user_id ) {
		$child   = $child_id ? get_post( absint( $child_id ) ) : null;
		$user_id = absint( $user_id );

		if ( ! $child || ! $user_id || self::POST_TYPE !== $child->post_type || 'publish' !== $child->post_status ) {
			return null;
		}

		return absint( get_post_meta( $child->ID, self::PARENT, true ) ) === $user_id ? $child : null;
	}

	/**
	 * Stored details of a child.
	 *
	 * @param int $child_id Child ID.
	 * @return array
	 */
	public static function details( $child_id ) {
		$dob = (string) get_post_meta( $child_id, '_dob', true );
		$age = self::age_from_dob( $dob );

		if ( null === $age ) {
			$age = absint( get_post_meta( $child_id, '_age', true ) );
		}

		return array(
			'dob'          => $dob,
			'gender'       => (string) get_post_meta( $child_id, '_gender', true ),
			'age'          => $age ? $age : '',
			'club'         => (string) get_post_meta( $child_id, '_club', true ),
			'relationship' => (string) get_post_meta( $child_id, '_relationship', true ),
		);
	}

	/**
	 * Create a child that belongs to a customer.
	 *
	 * @param int   $user_id Parent.
	 * @param array $input   Unslashed name, dob, gender, age, club and relationship.
	 * @return int Child ID, or 0.
	 */
	public static function create( $user_id, array $input ) {
		$child_id = wp_insert_post(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => wp_slash( $input['name'] ),
				'post_author' => $user_id,
				'meta_input'  => array( self::PARENT => $user_id ),
			)
		);
		if ( ! $child_id ) {
			return 0;
		}
		self::save_details( $child_id, $input );
		return $child_id;
	}

	/**
	 * Save details. Never touches the parent, so an edit cannot unlink a child.
	 *
	 * @param int   $child_id Child ID.
	 * @param array $raw      Unslashed input with dob, gender, age, club and relationship.
	 */
	public static function save_details( $child_id, array $raw ) {
		$dob    = self::clean_dob( isset( $raw['dob'] ) ? $raw['dob'] : '' );
		$gender = sanitize_text_field( isset( $raw['gender'] ) ? $raw['gender'] : '' );
		$age    = self::age_from_dob( $dob );

		if ( null === $age ) {
			$age = min( 120, absint( isset( $raw['age'] ) ? $raw['age'] : 0 ) );
		}

		$known = array_merge( array_keys( self::genders() ), array( (string) get_post_meta( $child_id, '_gender', true ) ) );

		update_post_meta( $child_id, '_dob', $dob );
		update_post_meta( $child_id, '_gender', in_array( $gender, $known, true ) ? wp_slash( $gender ) : '' );
		update_post_meta( $child_id, '_age', $age );
		$relationship = sanitize_key( isset( $raw['relationship'] ) ? $raw['relationship'] : '' );
		update_post_meta( $child_id, '_relationship', isset( self::relationships()[ $relationship ] ) ? $relationship : '' );
		update_post_meta( $child_id, '_club', wp_slash( sanitize_text_field( isset( $raw['club'] ) ? $raw['club'] : '' ) ) );
	}

	/**
	 * Gender options.
	 *
	 * @return array
	 */
	public static function genders() {
		return array(
			'male'   => __( 'Male', 'family-accounts-for-woocommerce' ),
			'female' => __( 'Female', 'family-accounts-for-woocommerce' ),
		);
	}

	/**
	 * What the account holder can be to the child.
	 *
	 * @return array
	 */
	public static function relationships() {
		return apply_filters(
			'fawc_relationships',
			array(
				'mother'      => __( 'Mother', 'family-accounts-for-woocommerce' ),
				'father'      => __( 'Father', 'family-accounts-for-woocommerce' ),
				'grandparent' => __( 'Grandparent', 'family-accounts-for-woocommerce' ),
				'aunt'        => __( 'Aunt', 'family-accounts-for-woocommerce' ),
				'uncle'       => __( 'Uncle', 'family-accounts-for-woocommerce' ),
				'sibling'     => __( 'Brother or sister', 'family-accounts-for-woocommerce' ),
				'guardian'    => __( 'Legal guardian', 'family-accounts-for-woocommerce' ),
				'other'       => __( 'Other', 'family-accounts-for-woocommerce' ),
			)
		);
	}

	/**
	 * Translated relationship.
	 *
	 * @param string $value Stored value.
	 * @return string
	 */
	public static function relationship_label( $value ) {
		$all = self::relationships();
		return isset( $all[ $value ] ) ? $all[ $value ] : '';
	}

	/**
	 * Translated gender, or the stored text for older values.
	 *
	 * @param string $value Stored value.
	 * @return string
	 */
	public static function gender_label( $value ) {
		$genders = self::genders();
		return isset( $genders[ $value ] ) ? $genders[ $value ] : $value;
	}

	/**
	 * Date of birth in the site's date format, or the stored text if it isn't a date.
	 *
	 * @param string $dob Stored date.
	 * @return string
	 */
	public static function dob_label( $dob ) {
		$clean = self::clean_dob( $dob );
		return $clean ? date_i18n( get_option( 'date_format' ), strtotime( $clean ) ) : $dob;
	}

	/**
	 * Return a valid, past Y-m-d date, or an empty string.
	 *
	 * @param string $value Input.
	 * @return string
	 */
	public static function clean_dob( $value ) {
		$value = sanitize_text_field( $value );
		$date  = DateTimeImmutable::createFromFormat( '!Y-m-d', $value );

		if ( ! $date || $date->format( 'Y-m-d' ) !== $value || $value > current_time( 'Y-m-d' ) || $value < '1900-01-01' ) {
			return '';
		}

		return $value;
	}

	/**
	 * Current age from a date of birth, so it stays right as time passes.
	 *
	 * @param string $dob Date of birth.
	 * @return int|null
	 */
	private static function age_from_dob( $dob ) {
		$dob = self::clean_dob( $dob );
		if ( ! $dob ) {
			return null;
		}

		$today = new DateTimeImmutable( current_time( 'Y-m-d' ) );
		return $today->diff( new DateTimeImmutable( $dob ) )->y;
	}
}
