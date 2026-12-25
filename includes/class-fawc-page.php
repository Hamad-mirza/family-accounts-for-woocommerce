<?php
/**
 * The customer-facing "Manage Children" page.
 *
 * @package Family_Accounts
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode [wc_my_children], its form handling, and the single page address.
 */
class FAWC_Page {

	const OPTION    = 'fawc_page_id';
	const SHORTCODE = 'wc_my_children';

	/**
	 * Validation error for the current request.
	 *
	 * @var string
	 */
	private static $error = '';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'render' ) );
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_action( 'template_redirect', array( __CLASS__, 'redirect_old_addresses' ), 5 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_form' ) );
	}

	/**
	 * Registered here, but only loaded when something renders them.
	 */
	public static function register_assets() {
		wp_register_style( 'fawc', FAWC_URL . 'assets/frontend.css', array(), FAWC_VERSION );
		wp_register_script( 'fawc', FAWC_URL . 'assets/frontend.js', array(), FAWC_VERSION, true );
	}

	/**
	 * Button classes, including the theme's own button style in block themes.
	 *
	 * @return string
	 */
	public static function button_class() {
		$theme = function_exists( 'wc_wp_theme_get_element_class_name' ) ? wc_wp_theme_get_element_class_name( 'button' ) : '';
		return trim( 'button ' . $theme );
	}

	/**
	 * Address of the page.
	 *
	 * @return string
	 */
	public static function url() {
		$page_id = absint( get_option( self::OPTION ) );
		return $page_id && 'publish' === get_post_status( $page_id ) ? (string) get_permalink( $page_id ) : '';
	}

	/**
	 * Published pages holding the shortcode, in the editor content or in Elementor data.
	 *
	 * @return int[]
	 */
	public static function find_pages() {
		global $wpdb;

		$like = '%' . $wpdb->esc_like( '[' . self::SHORTCODE ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_elementor_data'
				WHERE p.post_type = 'page' AND p.post_status = 'publish'
				AND ( p.post_content LIKE %s OR m.meta_value LIKE %s )
				ORDER BY p.ID",
				$like,
				$like
			)
		);

		return array_map( 'absint', $ids );
	}

	/**
	 * Pick the one page to use: the current setting, then /children/, then any page with the shortcode, then a new one.
	 */
	public static function ensure_page() {
		if ( self::url() ) {
			return;
		}

		$pages  = self::find_pages();
		$chosen = 0;

		foreach ( $pages as $id ) {
			if ( 'children' === get_post_field( 'post_name', $id ) ) {
				$chosen = $id;
			}
		}

		if ( ! $chosen && $pages ) {
			$chosen = $pages[0];
		}

		if ( ! $chosen ) {
			$chosen = wp_insert_post(
				array(
					'post_title'     => __( 'Manage Children', 'family-accounts-for-woocommerce' ),
					'post_name'      => 'children',
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'post_content'   => '[' . self::SHORTCODE . ']',
					'comment_status' => 'closed',
					'ping_status'    => 'closed',
				)
			);
		}

		if ( $chosen && ! is_wp_error( $chosen ) ) {
			update_option( self::OPTION, absint( $chosen ) );
		}
	}

	/**
	 * Send /children/ and /manage-children/ to the chosen page, whichever of them isn't it.
	 */
	public static function redirect_old_addresses() {
		global $wp;

		if ( ! is_404() && ! is_page() ) {
			return;
		}
		if ( is_preview() || isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( ! in_array( trim( $wp->request, '/' ), array( 'children', 'manage-children' ), true ) ) {
			return;
		}

		$url = self::url();
		if ( ! $url || is_page( absint( get_option( self::OPTION ) ) ) ) {
			return;
		}

		// Leave an unrelated page that happens to use one of these addresses alone.
		if ( is_page() && ! in_array( get_queried_object_id(), self::find_pages(), true ) ) {
			return;
		}

		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Add, update or delete a child, then redirect so a refresh cannot repeat it.
	 */
	public static function handle_form() {
		if ( is_page( absint( get_option( self::OPTION ) ) ) && absint( get_option( self::OPTION ) ) ) {
			// Personal page: keep it out of page caches.
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
			}
			nocache_headers();
		}

		if ( empty( $_POST['fawc_action'] ) || ! is_user_logged_in() ) {
			return;
		}

		$action   = sanitize_key( wp_unslash( $_POST['fawc_action'] ) );
		$child_id = isset( $_POST['fawc_child_id'] ) ? absint( $_POST['fawc_child_id'] ) : 0;
		$nonce    = isset( $_POST['fawc_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['fawc_nonce'] ) ) : '';
		$user_id  = get_current_user_id();

		if ( ! in_array( $action, array( 'save', 'delete' ), true ) ) {
			return;
		}

		if ( ! wp_verify_nonce( $nonce, "fawc_{$action}_{$child_id}" ) ) {
			self::$error = __( 'Your session has expired. Please try again.', 'family-accounts-for-woocommerce' );
			return;
		}

		// Changing an existing child always needs ownership.
		if ( ( $child_id || 'delete' === $action ) && ! FAWC_Children::get_owned( $child_id, $user_id ) ) {
			self::$error = __( 'That child could not be found in your account.', 'family-accounts-for-woocommerce' );
			return;
		}

		if ( 'delete' === $action ) {
			wp_trash_post( $child_id );
			self::finish( 'deleted' );
		}

		$input = self::posted();

		self::$error = self::check( $input );
		if ( self::$error ) {
			return;
		}

		$is_new = ! $child_id;

		if ( $is_new ) {
			$child_id = FAWC_Children::create( $user_id, $input );
		} else {
			$child_id = wp_update_post(
				array(
					'ID'         => $child_id,
					'post_title' => wp_slash( $input['name'] ),
				)
			);
		}

		if ( ! $child_id || is_wp_error( $child_id ) ) {
			self::$error = __( 'The child could not be saved. Please try again.', 'family-accounts-for-woocommerce' );
			return;
		}

		FAWC_Children::save_details( $child_id, $input );
		self::finish( $is_new ? 'added' : 'updated' );
	}

	/**
	 * Redirect back with a message.
	 *
	 * @param string $message Message key.
	 */
	private static function finish( $message ) {
		wp_safe_redirect( add_query_arg( 'fawc_done', $message, remove_query_arg( array( 'fawc_edit', 'fawc_done' ) ) ) );
		exit;
	}

	/**
	 * Problem with the submitted details, if any.
	 *
	 * @param array $input Values from posted().
	 * @return string Message, or an empty string.
	 */
	public static function check( $input ) {
		if ( '' === $input['name'] ) {
			return __( 'Please enter the child’s name.', 'family-accounts-for-woocommerce' );
		}
		if ( '' !== $input['dob'] && '' === FAWC_Children::clean_dob( $input['dob'] ) ) {
			return __( 'Please enter a valid date of birth that is not in the future.', 'family-accounts-for-woocommerce' );
		}
		return '';
	}

	/**
	 * Submitted form values.
	 *
	 * @return array
	 */
	public static function posted() {
		$out = array();
		foreach ( array( 'name', 'relationship', 'dob', 'gender', 'age', 'club' ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification
			$out[ $key ] = isset( $_POST[ "fawc_$key" ] ) && is_string( $_POST[ "fawc_$key" ] ) ? sanitize_text_field( wp_unslash( $_POST[ "fawc_$key" ] ) ) : '';
		}
		return $out;
	}

	/**
	 * Shortcode output.
	 *
	 * @return string
	 */
	public static function render() {
		wp_enqueue_style( 'fawc' );

		if ( ! is_user_logged_in() ) {
			return '<div class="fawc wc-child-subscription-manager"><p>' . sprintf(
				/* translators: %s: link to the login page. */
				esc_html__( 'Please %s to manage your children.', 'family-accounts-for-woocommerce' ),
				'<a href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">' . esc_html__( 'log in', 'family-accounts-for-woocommerce' ) . '</a>'
			) . '</p></div>';
		}

		wp_enqueue_script( 'fawc' );

		$user_id  = get_current_user_id();
		$children = FAWC_Children::for_parent( $user_id );
		$edit_id  = isset( $_GET['fawc_edit'] ) ? absint( $_GET['fawc_edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$editing  = FAWC_Children::get_owned( $edit_id, $user_id );
		$base     = remove_query_arg( array( 'fawc_edit', 'fawc_done' ) );

		ob_start();
		?>
		<div class="fawc wc-child-subscription-manager">
			<h2><?php esc_html_e( 'My Children', 'family-accounts-for-woocommerce' ); ?></h2>

			<?php self::render_messages(); ?>

			<?php if ( $children ) : ?>
				<table class="fawc-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Name', 'family-accounts-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'You are their', 'family-accounts-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Date of birth', 'family-accounts-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Gender', 'family-accounts-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Age', 'family-accounts-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Club', 'family-accounts-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Actions', 'family-accounts-for-woocommerce' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $children as $child ) :
							$details = FAWC_Children::details( $child->ID );
							?>
							<tr>
								<td data-label="<?php esc_attr_e( 'Name', 'family-accounts-for-woocommerce' ); ?>"><?php echo esc_html( $child->post_title ); ?></td>
								<td data-label="<?php esc_attr_e( 'You are their', 'family-accounts-for-woocommerce' ); ?>"><?php echo esc_html( FAWC_Children::relationship_label( $details['relationship'] ) ); ?></td>
								<td data-label="<?php esc_attr_e( 'Date of birth', 'family-accounts-for-woocommerce' ); ?>"><?php echo esc_html( FAWC_Children::dob_label( $details['dob'] ) ); ?></td>
								<td data-label="<?php esc_attr_e( 'Gender', 'family-accounts-for-woocommerce' ); ?>"><?php echo esc_html( FAWC_Children::gender_label( $details['gender'] ) ); ?></td>
								<td data-label="<?php esc_attr_e( 'Age', 'family-accounts-for-woocommerce' ); ?>"><?php echo esc_html( $details['age'] ); ?></td>
								<td data-label="<?php esc_attr_e( 'Club', 'family-accounts-for-woocommerce' ); ?>"><?php echo esc_html( $details['club'] ); ?></td>
								<td class="fawc-actions">
									<a class="<?php echo esc_attr( self::button_class() ); ?>" href="<?php echo esc_url( add_query_arg( 'fawc_edit', $child->ID, $base ) . '#fawc-form' ); ?>"><?php esc_html_e( 'Edit', 'family-accounts-for-woocommerce' ); ?></a>
									<form method="post" action="<?php echo esc_url( $base ); ?>" class="fawc-delete" data-confirm="<?php echo esc_attr( /* translators: %s: child's name. */ sprintf( __( 'Delete %s? Past orders will keep the name.', 'family-accounts-for-woocommerce' ), $child->post_title ) ); ?>">
										<input type="hidden" name="fawc_action" value="delete">
										<input type="hidden" name="fawc_child_id" value="<?php echo esc_attr( $child->ID ); ?>">
										<?php wp_nonce_field( "fawc_delete_{$child->ID}", 'fawc_nonce', false ); ?>
										<button type="submit" class="<?php echo esc_attr( self::button_class() ); ?>"><?php esc_html_e( 'Delete', 'family-accounts-for-woocommerce' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php else : ?>
				<p><?php esc_html_e( 'You have not added any children yet.', 'family-accounts-for-woocommerce' ); ?></p>
			<?php endif; ?>

			<?php self::render_form( $editing, $base ); ?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Success and error messages.
	 */
	private static function render_messages() {
		if ( self::$error ) {
			echo '<div class="fawc-message is-error" role="alert">' . esc_html( self::$error ) . '</div>';
			return;
		}

		$messages = array(
			'added'   => __( 'Child added.', 'family-accounts-for-woocommerce' ),
			'updated' => __( 'Child updated.', 'family-accounts-for-woocommerce' ),
			'deleted' => __( 'Child deleted.', 'family-accounts-for-woocommerce' ),
		);
		$done     = isset( $_GET['fawc_done'] ) ? sanitize_key( wp_unslash( $_GET['fawc_done'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

		if ( ! isset( $messages[ $done ] ) ) {
			return;
		}

		echo '<div class="fawc-message is-success" role="status">' . esc_html( $messages[ $done ] );
		if ( 'deleted' !== $done && WC()->cart && ! WC()->cart->is_empty() ) {
			echo ' <a href="' . esc_url( wc_get_checkout_url() ) . '">' . esc_html__( 'Return to checkout', 'family-accounts-for-woocommerce' ) . '</a>';
		}
		echo '</div>';
	}

	/**
	 * Add / edit form.
	 *
	 * @param WP_Post|null $child Child being edited.
	 * @param string       $base  Page address without our query arguments.
	 */
	private static function render_form( $child, $base ) {
		$child_id = $child ? $child->ID : 0;
		$values   = array_merge(
			array( 'name' => $child ? $child->post_title : '' ),
			$child ? FAWC_Children::details( $child_id ) : array_fill_keys( array( 'relationship', 'dob', 'gender', 'age', 'club' ), '' )
		);

		// After an error, show what the parent typed.
		if ( self::$error && isset( $_POST['fawc_name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$values = self::posted();
		}

		$genders = FAWC_Children::genders();
		if ( '' !== $values['gender'] && ! isset( $genders[ $values['gender'] ] ) ) {
			$genders[ $values['gender'] ] = $values['gender'];
		}
		?>
		<form method="post" id="fawc-form" class="fawc-form" action="<?php echo esc_url( $child_id ? add_query_arg( 'fawc_edit', $child_id, $base ) : $base ); ?>">
			<h3><?php $child_id ? esc_html_e( 'Edit Child', 'family-accounts-for-woocommerce' ) : esc_html_e( 'Add Child', 'family-accounts-for-woocommerce' ); ?></h3>
			<input type="hidden" name="fawc_action" value="save">
			<input type="hidden" name="fawc_child_id" value="<?php echo esc_attr( $child_id ); ?>">
			<?php wp_nonce_field( "fawc_save_{$child_id}", 'fawc_nonce', false ); ?>
			<p>
				<label for="fawc_name"><?php esc_html_e( 'Name', 'family-accounts-for-woocommerce' ); ?> *</label>
				<input type="text" id="fawc_name" name="fawc_name" value="<?php echo esc_attr( $values['name'] ); ?>" maxlength="200" required>
			</p>
			<p>
				<label for="fawc_relationship"><?php esc_html_e( 'Your relationship to the child', 'family-accounts-for-woocommerce' ); ?></label>
				<select id="fawc_relationship" name="fawc_relationship">
					<option value=""><?php esc_html_e( 'Select relationship', 'family-accounts-for-woocommerce' ); ?></option>
					<?php foreach ( FAWC_Children::relationships() as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $values['relationship'], $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p>
				<label for="fawc_dob"><?php esc_html_e( 'Date of birth', 'family-accounts-for-woocommerce' ); ?></label>
				<input type="date" id="fawc_dob" name="fawc_dob" value="<?php echo esc_attr( $values['dob'] ); ?>" max="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
			</p>
			<p>
				<label for="fawc_gender"><?php esc_html_e( 'Gender', 'family-accounts-for-woocommerce' ); ?></label>
				<select id="fawc_gender" name="fawc_gender">
					<option value=""><?php esc_html_e( 'Select gender', 'family-accounts-for-woocommerce' ); ?></option>
					<?php foreach ( $genders as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $values['gender'], $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p>
				<label for="fawc_age"><?php esc_html_e( 'Age (worked out for you if you enter a date of birth)', 'family-accounts-for-woocommerce' ); ?></label>
				<input type="number" id="fawc_age" name="fawc_age" min="0" max="120" value="<?php echo esc_attr( $values['age'] ); ?>">
			</p>
			<p>
				<label for="fawc_club"><?php esc_html_e( 'Club', 'family-accounts-for-woocommerce' ); ?></label>
				<input type="text" id="fawc_club" name="fawc_club" value="<?php echo esc_attr( $values['club'] ); ?>">
			</p>
			<p>
				<button type="submit" class="<?php echo esc_attr( self::button_class() ); ?>"><?php $child_id ? esc_html_e( 'Update Child', 'family-accounts-for-woocommerce' ) : esc_html_e( 'Add Child', 'family-accounts-for-woocommerce' ); ?></button>
				<?php if ( $child_id ) : ?>
					<a href="<?php echo esc_url( $base ); ?>"><?php esc_html_e( 'Cancel', 'family-accounts-for-woocommerce' ); ?></a>
				<?php endif; ?>
			</p>
		</form>
		<?php
	}
}
