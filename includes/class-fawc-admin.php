<?php
/**
 * Children in wp-admin.
 *
 * @package Family_Accounts
 */

defined( 'ABSPATH' ) || exit;

/**
 * Edit box with parent assignment, list columns, settings and notices.
 */
class FAWC_Admin {

	/**
	 * Hooks.
	 */
	public static function init() {
		$type = FAWC_Children::POST_TYPE;

		add_action( "add_meta_boxes_{$type}", array( __CLASS__, 'add_box' ) );
		add_action( "save_post_{$type}", array( __CLASS__, 'save' ) );
		add_filter( "manage_{$type}_posts_columns", array( __CLASS__, 'columns' ) );
		add_action( "manage_{$type}_posts_custom_column", array( __CLASS__, 'column' ), 10, 2 );
		add_filter( "views_edit-{$type}", array( __CLASS__, 'views' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_unassigned' ) );
		add_filter( 'enter_title_here', array( __CLASS__, 'title_placeholder' ), 10, 2 );
		add_filter( 'woocommerce_screen_ids', array( __CLASS__, 'screen_ids' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_filter( 'option_page_capability_fawc', array( __CLASS__, 'settings_cap' ) );
		add_action( 'admin_post_fawc_rerun', array( __CLASS__, 'rerun' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
	}

	/**
	 * Load WooCommerce's customer search on the child edit screen.
	 *
	 * @param array $ids Screen IDs.
	 * @return array
	 */
	public static function screen_ids( $ids ) {
		$ids[] = FAWC_Children::POST_TYPE;
		return $ids;
	}

	/**
	 * Title placeholder.
	 *
	 * @param string  $text Text.
	 * @param WP_Post $post Post.
	 * @return string
	 */
	public static function title_placeholder( $text, $post ) {
		return FAWC_Children::POST_TYPE === $post->post_type ? __( 'Child’s name', 'family-accounts-for-woocommerce' ) : $text;
	}

	/**
	 * Add the edit box.
	 */
	public static function add_box() {
		add_meta_box( 'fawc_details', __( 'Parent and details', 'family-accounts-for-woocommerce' ), array( __CLASS__, 'render_box' ), FAWC_Children::POST_TYPE, 'normal', 'high' );
	}

	/**
	 * Edit box.
	 *
	 * @param WP_Post $post Child.
	 */
	public static function render_box( $post ) {
		$details   = FAWC_Children::details( $post->ID );
		$parent_id = absint( get_post_meta( $post->ID, FAWC_Children::PARENT, true ) );
		$genders   = FAWC_Children::genders();
		if ( '' !== $details['gender'] && ! isset( $genders[ $details['gender'] ] ) ) {
			$genders[ $details['gender'] ] = $details['gender'];
		}

		wp_nonce_field( 'fawc_admin_save', 'fawc_admin_nonce' );
		?>
		<table class="form-table">
			<tr>
				<th><label for="fawc_parent"><?php esc_html_e( 'Parent account', 'family-accounts-for-woocommerce' ); ?></label></th>
				<td>
					<select id="fawc_parent" name="fawc_parent" class="wc-customer-search" style="width:100%;max-width:420px" data-allow_clear="true" data-placeholder="<?php esc_attr_e( 'Search by name or email…', 'family-accounts-for-woocommerce' ); ?>">
						<?php if ( $parent_id ) : ?>
							<option value="<?php echo esc_attr( $parent_id ); ?>" selected><?php echo esc_html( self::parent_label( $parent_id ) ); ?></option>
						<?php endif; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Only this customer can see the child and choose them at checkout.', 'family-accounts-for-woocommerce' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="fawc_relationship"><?php esc_html_e( 'Relationship to the child', 'family-accounts-for-woocommerce' ); ?></label></th>
				<td>
					<select id="fawc_relationship" name="fawc_relationship">
					<option value=""><?php esc_html_e( 'Not set', 'family-accounts-for-woocommerce' ); ?></option>
					<?php foreach ( FAWC_Children::relationships() as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $details['relationship'], $key ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="fawc_dob"><?php esc_html_e( 'Date of birth', 'family-accounts-for-woocommerce' ); ?></label></th>
				<td><input type="date" id="fawc_dob" name="fawc_dob" value="<?php echo esc_attr( $details['dob'] ); ?>" max="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>"></td>
			</tr>
			<tr>
				<th><label for="fawc_gender"><?php esc_html_e( 'Gender', 'family-accounts-for-woocommerce' ); ?></label></th>
				<td>
					<select id="fawc_gender" name="fawc_gender">
						<option value=""><?php esc_html_e( 'Not set', 'family-accounts-for-woocommerce' ); ?></option>
						<?php foreach ( $genders as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $details['gender'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th><label for="fawc_age"><?php esc_html_e( 'Age', 'family-accounts-for-woocommerce' ); ?></label></th>
				<td>
					<input type="number" id="fawc_age" name="fawc_age" min="0" max="120" value="<?php echo esc_attr( $details['age'] ); ?>">
					<p class="description"><?php esc_html_e( 'Worked out automatically when there is a date of birth.', 'family-accounts-for-woocommerce' ); ?></p>
				</td>
			</tr>
			<tr>
				<th><label for="fawc_club"><?php esc_html_e( 'Club', 'family-accounts-for-woocommerce' ); ?></label></th>
				<td><input type="text" id="fawc_club" name="fawc_club" class="regular-text" value="<?php echo esc_attr( $details['club'] ); ?>"></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save the edit box. Does nothing for front-end saves, quick edit or imports, which don't send our nonce.
	 *
	 * @param int $post_id Child.
	 */
	public static function save( $post_id ) {
		$nonce = isset( $_POST['fawc_admin_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['fawc_admin_nonce'] ) ) : '';

		if ( ! wp_verify_nonce( $nonce, 'fawc_admin_save' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['post_ID'] ) || absint( $_POST['post_ID'] ) !== $post_id ) {
			return;
		}

		$raw = array();
		foreach ( array( 'relationship', 'dob', 'gender', 'age', 'club' ) as $key ) {
			$raw[ $key ] = isset( $_POST[ "fawc_$key" ] ) ? sanitize_text_field( wp_unslash( $_POST[ "fawc_$key" ] ) ) : '';
		}
		FAWC_Children::save_details( $post_id, $raw );

		// A cleared search box sends nothing, which means "no parent".
		$parent_id = isset( $_POST['fawc_parent'] ) ? absint( $_POST['fawc_parent'] ) : 0;
		if ( ! $parent_id ) {
			update_post_meta( $post_id, FAWC_Children::PARENT, 0 ); // Kept as 0 so the migration won't link it again.
		} elseif ( get_user_by( 'id', $parent_id ) ) {
			update_post_meta( $post_id, FAWC_Children::PARENT, $parent_id );
		}
	}

	/**
	 * Parent as text.
	 *
	 * @param int $user_id User.
	 * @return string
	 */
	private static function parent_label( $user_id ) {
		$user = get_user_by( 'id', $user_id );
		return $user
			? sprintf( '%1$s (#%2$d – %3$s)', $user->display_name, $user->ID, $user->user_email )
			/* translators: %d: user ID. */
			: sprintf( __( 'Deleted user #%d', 'family-accounts-for-woocommerce' ), $user_id );
	}

	/**
	 * List columns.
	 *
	 * @return array
	 */
	public static function columns() {
		return array(
			'cb'          => '<input type="checkbox" />',
			'title'       => __( 'Name', 'family-accounts-for-woocommerce' ),
			'fawc_parent' => __( 'Parent', 'family-accounts-for-woocommerce' ),
			'fawc_relationship' => __( 'Relationship', 'family-accounts-for-woocommerce' ),
			'fawc_dob'    => __( 'Date of birth', 'family-accounts-for-woocommerce' ),
			'fawc_age'    => __( 'Age', 'family-accounts-for-woocommerce' ),
			'fawc_gender' => __( 'Gender', 'family-accounts-for-woocommerce' ),
			'fawc_club'   => __( 'Club', 'family-accounts-for-woocommerce' ),
			'date'        => __( 'Date', 'family-accounts-for-woocommerce' ),
		);
	}

	/**
	 * List column content.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Child.
	 */
	public static function column( $column, $post_id ) {
		$details = FAWC_Children::details( $post_id );

		switch ( $column ) {
			case 'fawc_parent':
				$parent_id = absint( get_post_meta( $post_id, FAWC_Children::PARENT, true ) );
				if ( ! $parent_id ) {
					echo '<strong>' . esc_html__( 'Not assigned', 'family-accounts-for-woocommerce' ) . '</strong>';
				} elseif ( current_user_can( 'edit_user', $parent_id ) && get_edit_user_link( $parent_id ) ) {
					echo '<a href="' . esc_url( get_edit_user_link( $parent_id ) ) . '">' . esc_html( self::parent_label( $parent_id ) ) . '</a>';
				} else {
					echo esc_html( self::parent_label( $parent_id ) );
				}
				break;
			case 'fawc_relationship':
				echo esc_html( FAWC_Children::relationship_label( $details['relationship'] ) );
				break;
			case 'fawc_dob':
				echo esc_html( FAWC_Children::dob_label( $details['dob'] ) );
				break;
			case 'fawc_age':
				echo esc_html( $details['age'] );
				break;
			case 'fawc_gender':
				echo esc_html( FAWC_Children::gender_label( $details['gender'] ) );
				break;
			case 'fawc_club':
				echo esc_html( $details['club'] );
				break;
		}
	}

	/**
	 * Link to the children with no parent.
	 *
	 * @return string
	 */
	private static function unassigned_url() {
		return admin_url( 'edit.php?post_type=' . FAWC_Children::POST_TYPE . '&fawc_unassigned=1' );
	}

	/**
	 * Add a "No parent" view.
	 *
	 * @param array $views Views.
	 * @return array
	 */
	public static function views( $views ) {
		$current                  = isset( $_GET['fawc_unassigned'] ) ? ' class="current"' : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$views['fawc_unassigned'] = '<a href="' . esc_url( self::unassigned_url() ) . '"' . $current . '>' . esc_html__( 'No parent assigned', 'family-accounts-for-woocommerce' ) . '</a>';
		return $views;
	}

	/**
	 * Apply the "No parent" view.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function filter_unassigned( $query ) {
		if ( ! $query->is_main_query() || FAWC_Children::POST_TYPE !== $query->get( 'post_type' ) || ! isset( $_GET['fawc_unassigned'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$query->set( 'meta_query', self::unassigned_query() );
	}

	/**
	 * Children with no parent.
	 *
	 * @return array
	 */
	private static function unassigned_query() {
		return array(
			'relation' => 'OR',
			array(
				'key'     => FAWC_Children::PARENT,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => FAWC_Children::PARENT,
				'value'   => array( '', '0' ),
				'compare' => 'IN',
			),
		);
	}

	/* ---------- Settings ---------- */

	/**
	 * Settings page.
	 */
	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . FAWC_Children::POST_TYPE, __( 'Family Accounts settings', 'family-accounts-for-woocommerce' ), __( 'Settings', 'family-accounts-for-woocommerce' ), FAWC_Children::CAP, 'fawc-settings', array( __CLASS__, 'render_settings' ) );
	}

	/**
	 * Setting.
	 */
	public static function register_settings() {
		register_setting(
			'fawc',
			FAWC_Page::OPTION,
			array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'show_in_rest'      => false,
			)
		);
		register_setting(
			'fawc',
			FAWC_Products::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => function ( $ids ) {
					return array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
				},
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Who can save the settings.
	 *
	 * @return string
	 */
	public static function settings_cap() {
		return FAWC_Children::CAP;
	}

	/**
	 * Settings screen.
	 */
	public static function render_settings() {
		$report  = (array) get_option( FAWC_Migration::REPORT_OPTION, array() );
		$page_id = absint( get_option( FAWC_Page::OPTION ) );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Family Accounts settings', 'family-accounts-for-woocommerce' ); ?></h1>
			<?php settings_errors(); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'fawc' ); ?>
				<table class="form-table">
					<tr>
						<th><label for="fawc_page_id"><?php esc_html_e( 'Manage Children page', 'family-accounts-for-woocommerce' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => esc_attr( FAWC_Page::OPTION ),
									'id'                => 'fawc_page_id',
									'selected'          => absint( $page_id ),
									'show_option_none'  => esc_html__( 'Select a page', 'family-accounts-for-woocommerce' ),
									'option_none_value' => 0,
								)
							);
							?>
							<p class="description"><?php esc_html_e( 'The page must contain the [wc_my_children] shortcode. The addresses /children/ and /manage-children/ both lead to it.', 'family-accounts-for-woocommerce' ); ?></p>
							<?php if ( $page_id && ! in_array( $page_id, FAWC_Page::find_pages(), true ) ) : ?>
								<p><strong><?php esc_html_e( 'The shortcode was not found on this page.', 'family-accounts-for-woocommerce' ); ?></strong></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Training categories', 'family-accounts-for-woocommerce' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Training categories', 'family-accounts-for-woocommerce' ); ?></legend>
								<input type="hidden" name="<?php echo esc_attr( FAWC_Products::OPTION ); ?>[]" value="0">
								<ul style="margin:0">
									<?php self::category_list( 0 ); ?>
								</ul>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Parents choose a child when the cart has a subscription or a product from a ticked category. Subcategories are included. Other orders are not asked. If nothing is ticked, every order is asked.', 'family-accounts-for-woocommerce' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Migration from the old plugins', 'family-accounts-for-woocommerce' ); ?></h2>
			<?php if ( isset( $report['children'] ) ) : ?>
				<ul class="ul-disc">
					<?php foreach ( self::report_lines( $report ) as $line ) : ?>
						<li><?php echo esc_html( $line ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="fawc_rerun">
				<?php wp_nonce_field( 'fawc_rerun' ); ?>
				<?php submit_button( __( 'Run migration again', 'family-accounts-for-woocommerce' ), 'secondary', 'submit', false ); ?>
				<p class="description"><?php esc_html_e( 'Safe to repeat. It only fills in what is missing.', 'family-accounts-for-woocommerce' ); ?></p>
			</form>
		</div>
		<?php
	}

	/**
	 * Product categories as nested tick boxes.
	 *
	 * @param int $parent Parent category.
	 */
	private static function category_list( $parent ) {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'parent'     => $parent,
			)
		);

		foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
			/* translators: 1: category name, 2: number of products. */
			$label = sprintf( __( '%1$s (%2$d)', 'family-accounts-for-woocommerce' ), $term->name, $term->count );
			echo '<li><label><input type="checkbox" name="' . esc_attr( FAWC_Products::OPTION ) . '[]" value="' . esc_attr( $term->term_id ) . '" ' . checked( in_array( $term->term_id, FAWC_Products::categories(), true ), true, false ) . '> ' . esc_html( $label ) . '</label><ul style="margin:6px 0 0 24px">';
			self::category_list( $term->term_id );
			echo '</ul></li>';
		}
	}

	/**
	 * Migration result as text.
	 *
	 * @param array $report Report.
	 * @return string[]
	 */
	private static function report_lines( $report ) {
		$lines = array(
			/* translators: %d: number of children. */
			sprintf( __( 'Children found and kept: %d', 'family-accounts-for-woocommerce' ), $report['children'] ),
			/* translators: %d: number of children. */
			sprintf( __( 'Children linked back to their parent: %d', 'family-accounts-for-woocommerce' ), count( $report['restored'] ) ),
			/* translators: %d: number of children. */
			sprintf( __( 'Children that need a parent assigned: %d', 'family-accounts-for-woocommerce' ), $report['unassigned'] ),
			/* translators: %d: number of orders. */
			sprintf( __( 'Older orders and subscriptions updated: %d', 'family-accounts-for-woocommerce' ), $report['orders'] ),
		);
		if ( $report['skipped'] ) {
			/* translators: %d: number of orders. */
			$lines[] = sprintf( __( 'Older orders that could not be matched to a child: %d', 'family-accounts-for-woocommerce' ), $report['skipped'] );
		}
		if ( ! $report['orders_done'] ) {
			$lines[] = __( 'Older orders are still being updated in the background.', 'family-accounts-for-woocommerce' );
		}
		return $lines;
	}

	/**
	 * Run the migration again.
	 */
	public static function rerun() {
		check_admin_referer( 'fawc_rerun' );
		if ( ! current_user_can( FAWC_Children::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'family-accounts-for-woocommerce' ) );
		}
		FAWC_Migration::run();
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . FAWC_Children::POST_TYPE . '&page=fawc-settings' ) );
		exit;
	}

	/**
	 * Notices: old plugins active, WooCommerce too old, children without a parent.
	 */
	public static function notices() {
		if ( ! current_user_can( FAWC_Children::CAP ) ) {
			return;
		}

		if ( FAWC_Migration::active_old_plugins() ) {
			self::notice( 'error', esc_html__( 'Family Accounts replaces WC Child Subscription Manager and WC Child Order Assignment. Please deactivate them: running them together shows the child field twice and makes children’s data public again.', 'family-accounts-for-woocommerce' ) );
		}

		if ( version_compare( WC_VERSION, FAWC_MIN_WC, '<' ) ) {
			/* translators: %s: version number. */
			self::notice( 'warning', esc_html( sprintf( __( 'Family Accounts needs WooCommerce %s or newer to show the child field in the block checkout.', 'family-accounts-for-woocommerce' ), FAWC_MIN_WC ) ) );
		}

		if ( ! FAWC_Products::categories() ) {
			self::notice( 'warning', esc_html__( 'Family Accounts asks for a child on every order until you choose which product categories are training.', 'family-accounts-for-woocommerce' ) . ' <a href="' . esc_url( admin_url( 'edit.php?post_type=' . FAWC_Children::POST_TYPE . '&page=fawc-settings' ) ) . '">' . esc_html__( 'Choose categories', 'family-accounts-for-woocommerce' ) . '</a>' );
		}

		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'plugins', 'edit-' . FAWC_Children::POST_TYPE ), true ) || isset( $_GET['fawc_unassigned'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		$missing = get_posts(
			array(
				'post_type'      => FAWC_Children::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => self::unassigned_query(), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		if ( $missing ) {
			self::notice( 'warning', esc_html__( 'Some children have no parent account, so no customer can see or choose them.', 'family-accounts-for-woocommerce' ) . ' <a href="' . esc_url( self::unassigned_url() ) . '">' . esc_html__( 'Assign parents', 'family-accounts-for-woocommerce' ) . '</a>' );
		}
	}

	/**
	 * Print a notice.
	 *
	 * @param string $type Type.
	 * @param string $html Escaped HTML.
	 */
	private static function notice( $type, $html ) {
		echo '<div class="notice notice-' . esc_attr( $type ) . '"><p>' . $html . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
