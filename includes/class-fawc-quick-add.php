<?php
/**
 * Adding a child during checkout.
 *
 * @package Family_Accounts
 */

defined( 'ABSPATH' ) || exit;

/**
 * A button that opens a short form over the checkout. Without JavaScript it links to the Manage Children page.
 */
class FAWC_Quick_Add {

	const ACTION  = 'fawc_add_child';
	const SESSION = 'fawc_added_child';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'save' ) );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'forget' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'forget' ) );
	}

	/**
	 * Don't preselect the added child on the next order.
	 */
	public static function forget() {
		if ( WC()->session ) {
			WC()->session->set( self::SESSION, null );
		}
	}

	/**
	 * Button. Also loads the form into the footer, because a form cannot sit inside the checkout form.
	 *
	 * @param string $checkout classic or block.
	 * @return string
	 */
	public static function button( $checkout ) {
		wp_enqueue_style( 'fawc' );
		wp_enqueue_script( 'fawc' );
		if ( ! has_action( 'wp_footer', array( __CLASS__, 'dialog' ) ) ) {
			add_action( 'wp_footer', array( __CLASS__, 'dialog' ) );
		}

		$url = FAWC_Page::url();
		return '<p class="fawc-add"><a class="' . esc_attr( FAWC_Page::button_class() ) . ' fawc-add-child" role="button" data-checkout="' . esc_attr( $checkout ) . '" href="' . esc_url( $url ? $url : wc_get_account_endpoint_url( FAWC_Account::ENDPOINT ) ) . '">'
			. esc_html__( '+ Add a child', 'family-accounts-for-woocommerce' ) . '</a></p>';
	}

	/**
	 * Form.
	 */
	public static function dialog() {
		?>
		<dialog id="fawc-dialog" class="fawc-dialog" aria-labelledby="fawc-dialog-title">
			<form method="post" class="fawc-form" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-error="<?php esc_attr_e( 'The child could not be saved. Please try again.', 'family-accounts-for-woocommerce' ); ?>">
				<h3 id="fawc-dialog-title"><?php esc_html_e( 'Add a child', 'family-accounts-for-woocommerce' ); ?></h3>
				<div class="fawc-message is-error" role="alert" hidden></div>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION, 'fawc_nonce', false ); ?>
				<p>
					<label for="fawc_q_name"><?php esc_html_e( 'Name', 'family-accounts-for-woocommerce' ); ?> *</label>
					<input type="text" id="fawc_q_name" name="fawc_name" maxlength="200" required>
				</p>
				<p>
					<label for="fawc_q_relationship"><?php esc_html_e( 'Your relationship to the child', 'family-accounts-for-woocommerce' ); ?></label>
					<select id="fawc_q_relationship" name="fawc_relationship">
					<option value=""><?php esc_html_e( 'Select relationship', 'family-accounts-for-woocommerce' ); ?></option>
					<?php foreach ( FAWC_Children::relationships() as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label for="fawc_q_dob"><?php esc_html_e( 'Date of birth', 'family-accounts-for-woocommerce' ); ?></label>
					<input type="date" id="fawc_q_dob" name="fawc_dob" max="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>">
				</p>
				<p>
					<label for="fawc_q_gender"><?php esc_html_e( 'Gender', 'family-accounts-for-woocommerce' ); ?></label>
					<select id="fawc_q_gender" name="fawc_gender">
						<option value=""><?php esc_html_e( 'Select gender', 'family-accounts-for-woocommerce' ); ?></option>
						<?php foreach ( FAWC_Children::genders() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label for="fawc_q_club"><?php esc_html_e( 'Club', 'family-accounts-for-woocommerce' ); ?></label>
					<input type="text" id="fawc_q_club" name="fawc_club">
				</p>
				<p class="fawc-dialog-actions">
					<button type="submit" class="<?php echo esc_attr( FAWC_Page::button_class() ); ?>"><?php esc_html_e( 'Save child', 'family-accounts-for-woocommerce' ); ?></button>
					<button type="button" class="<?php echo esc_attr( FAWC_Page::button_class() ); ?> fawc-dialog-close"><?php esc_html_e( 'Cancel', 'family-accounts-for-woocommerce' ); ?></button>
				</p>
			</form>
		</dialog>
		<?php
	}

	/**
	 * Save. Logged-in customers only, and always to their own account.
	 */
	public static function save() {
		if ( ! check_ajax_referer( self::ACTION, 'fawc_nonce', false ) ) {
			wp_send_json_error( __( 'Your session has expired. Please refresh the page and try again.', 'family-accounts-for-woocommerce' ), 403 );
		}

		$input = FAWC_Page::posted();
		$error = FAWC_Page::check( $input );
		if ( $error ) {
			wp_send_json_error( $error, 400 );
		}

		$child_id = FAWC_Children::create( get_current_user_id(), $input );
		if ( ! $child_id ) {
			wp_send_json_error( __( 'The child could not be saved. Please try again.', 'family-accounts-for-woocommerce' ), 500 );
		}

		if ( WC()->session ) {
			WC()->session->set( self::SESSION, $child_id );
		}

		wp_send_json_success(
			array(
				'id'   => $child_id,
				'name' => $input['name'],
			)
		);
	}
}
