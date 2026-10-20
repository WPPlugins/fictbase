<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * The one place this plugin contacts fictbase.com, and only when asked to.
 *
 * WordPress.org Guideline 7 permits collecting an email address the site owner
 * chooses to submit, and forbids anything automatic. So:
 *
 *   - the field renders empty. It is never pre-filled with the admin email,
 *     because a single click on a pre-filled box is still us collecting an
 *     address the owner never typed, which the guideline names outright.
 *   - no request leaves the site on activation, on upgrade, on page load or on
 *     any schedule. send_optin() runs from a form submission and nowhere else.
 *   - the notice is dismissible and the dismissal is permanent.
 *
 * Guideline 8 is the one that closed this plugin before, over an updater that
 * fetched plugin code from our own server. Nothing here reads the response body
 * at all -- only the HTTP status -- so this cannot grow into that by accident.
 */
class Fictbase_Optin {

	/** Where the owner is in the ask: unset, 'subscribed' or 'dismissed'. */
	const OPTION_STATUS = 'fictbase_optin_status';
	const OPTION_EMAIL  = 'fictbase_optin_email';

	const STATUS_SUBSCRIBED = 'subscribed';
	const STATUS_DISMISSED  = 'dismissed';

	const ENDPOINT = 'https://api.fictbase.com/api/plugin/optin';

	public function init(): void {
		add_action( 'admin_notices', [ $this, 'render_notice' ] );
		add_action( 'admin_notices', [ $this, 'render_result_notice' ] );
		add_action( 'admin_post_fictbase_optin',         [ $this, 'handle_submit' ] );
		add_action( 'admin_post_fictbase_optin_dismiss', [ $this, 'handle_dismiss' ] );
	}

	/**
	 * Whether there is still anything to ask.
	 *
	 * Static and free of WordPress globals beyond the option so it can be
	 * reasoned about -- and tested -- on its own.
	 */
	public static function is_answered(): bool {
		$status = get_option( self::OPTION_STATUS, '' );

		return in_array( $status, [ self::STATUS_SUBSCRIBED, self::STATUS_DISMISSED ], true );
	}

	/** Only on our own screens, and only for someone who could act on it. */
	private function should_show(): bool {
		if ( ! current_user_can( 'manage_options' ) || self::is_answered() ) {
			return false;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		return $screen && str_contains( (string) $screen->id, 'fictbase' );
	}

	public function render_notice(): void {
		if ( ! $this->should_show() ) {
			return;
		}

		$action = esc_url( admin_url( 'admin-post.php' ) );
		?>
		<div class="notice notice-info">
			<p><strong><?php esc_html_e( 'Keep in touch?', 'fictbase' ); ?></strong>
			<?php esc_html_e( 'FICTBASE is built by one person. Leave your email and you will get setup tips and a note when a release changes something that matters. No more than that, and you can stop any time.', 'fictbase' ); ?></p>

			<p><em><?php esc_html_e( 'If you submit the form, your email address, this site\'s address and the plugin version are sent to fictbase.com. Nothing is sent unless you choose to submit it.', 'fictbase' ); ?></em>
			<a href="https://fictbase.com/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'fictbase' ); ?></a></p>

			<form method="post" action="<?php echo $action; ?>" style="margin-bottom:1em;">
				<?php wp_nonce_field( 'fictbase_optin' ); ?>
				<input type="hidden" name="action" value="fictbase_optin">
				<label class="screen-reader-text" for="fictbase-optin-email"><?php esc_html_e( 'Email address', 'fictbase' ); ?></label>
				<?php /* Deliberately empty: never pre-filled with the admin email. */ ?>
				<input type="email" id="fictbase-optin-email" name="fictbase_email" value="" required
					placeholder="<?php esc_attr_e( 'you@example.com', 'fictbase' ); ?>" class="regular-text">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Send it', 'fictbase' ); ?></button>
			</form>

			<form method="post" action="<?php echo $action; ?>">
				<?php wp_nonce_field( 'fictbase_optin_dismiss' ); ?>
				<input type="hidden" name="action" value="fictbase_optin_dismiss">
				<button type="submit" class="button-link"><?php esc_html_e( 'No thanks, do not ask again', 'fictbase' ); ?></button>
			</form>
		</div>
		<?php
	}

	/** Tells the owner what happened after they submitted or dismissed. */
	public function render_result_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Read-only reporting of our own redirect, so there is no state change
		// to protect and no nonce to verify.
		$result = isset( $_GET['fb_optin'] )
			? sanitize_key( wp_unslash( $_GET['fb_optin'] ) )
			: '';

		$messages = [
			'subscribed' => [ 'success', __( 'Thank you. You are on the list.', 'fictbase' ) ],
			'dismissed'  => [ 'info',    __( 'Understood, we will not ask again.', 'fictbase' ) ],
			'invalid'    => [ 'error',   __( 'That did not look like an email address. Try again?', 'fictbase' ) ],
			'failed'     => [ 'error',   __( 'We could not reach fictbase.com just now. Nothing was sent, and you can try again any time.', 'fictbase' ) ],
		];

		if ( ! isset( $messages[ $result ] ) ) {
			return;
		}

		[ $type, $text ] = $messages[ $result ];

		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
			esc_attr( $type ),
			esc_html( $text )
		);
	}

	public function handle_submit(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'fictbase' ) );
		}
		check_admin_referer( 'fictbase_optin' );

		$email = sanitize_email( wp_unslash( $_POST['fictbase_email'] ?? '' ) );

		if ( ! is_email( $email ) ) {
			$this->redirect_back( 'invalid' );
		}

		$sent = $this->send_optin( $email );

		if ( ! $sent ) {
			// Deliberately not recorded as answered: a network blip should not
			// cost the owner the chance to say yes.
			$this->redirect_back( 'failed' );
		}

		update_option( self::OPTION_STATUS, self::STATUS_SUBSCRIBED );
		update_option( self::OPTION_EMAIL, $email );

		$this->redirect_back( 'subscribed' );
	}

	public function handle_dismiss(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'fictbase' ) );
		}
		check_admin_referer( 'fictbase_optin_dismiss' );

		update_option( self::OPTION_STATUS, self::STATUS_DISMISSED );

		$this->redirect_back( 'dismissed' );
	}

	/**
	 * Everything that leaves the site, and nothing else.
	 *
	 * Kept separate and public so a test can assert on the exact key set. The
	 * guideline this feature lives under is about what we collect, so "we send
	 * these three things" has to be checkable, not just stated in a comment.
	 */
	public static function build_payload( string $email ): array {
		return [
			'email'          => $email,
			'site_url'       => home_url(),
			'plugin_version' => FICTBASE_VERSION,
		];
	}

	/**
	 * The only outbound request in the free plugin.
	 *
	 * Returns true when the address was accepted. The response body is never
	 * read or acted on, by design -- see the note on Guideline 8 above.
	 */
	protected function send_optin( string $email ): bool {
		$response = wp_remote_post( self::ENDPOINT, [
			'timeout' => 10,
			'body'    => self::build_payload( $email ),
		] );

		if ( is_wp_error( $response ) ) {
			return false;
		}

		return 200 === (int) wp_remote_retrieve_response_code( $response );
	}

	private function redirect_back( string $result ): void {
		$target = wp_get_referer() ?: admin_url( 'admin.php?page=fictbase' );

		wp_safe_redirect( add_query_arg( 'fb_optin', $result, $target ) );
		exit;
	}
}
