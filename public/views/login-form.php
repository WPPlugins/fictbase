<?php if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * @var string $redirect_url
 */
$redirect_url = isset( $redirect_url ) ? $redirect_url : home_url();
?>

<div class="fictbase-login-widget">
	<?php if ( is_user_logged_in() ) : ?>
		<?php $current_user = wp_get_current_user(); ?>
		<div class="fb-login-logged-in">
			<p class="fb-login-greeting">
				<?php printf(
					/* translators: %s: WordPress display name of the currently logged-in user */
					esc_html__( 'Signed in as %s', 'fictbase' ),
					'<strong>' . esc_html( $current_user->display_name ) . '</strong>'
				); ?>
			</p>
			<a href="<?php echo esc_url( wp_logout_url( get_permalink() ) ); ?>" class="fb-btn fb-btn--sm">
				<?php echo esc_html__( 'Sign out', 'fictbase' ); ?>
			</a>
		</div>
	<?php else : ?>
		<div class="fb-login-form-wrap">
			<?php
			wp_login_form( [
				'redirect'       => esc_url( $redirect_url ),
				'label_username' => esc_html__( 'Email or Username', 'fictbase' ),
				'label_password' => esc_html__( 'Password', 'fictbase' ),
				'label_remember' => esc_html__( 'Stay signed in', 'fictbase' ),
				'label_log_in'   => esc_html__( 'Sign in', 'fictbase' ),
				'id_form'        => 'fb-login-form',
				'id_username'    => 'fb-login-username',
				'id_password'    => 'fb-login-password',
				'id_remember'    => 'fb-login-remember',
				'id_submit'      => 'fb-login-submit',
				'remember'       => true,
				'value_username' => '',
				'value_remember' => false,
			] );
			?>

			<?php if ( get_option( 'users_can_register' ) ) : ?>
			<p class="fb-login-register-link">
				<?php esc_html_e( "Don't have an account?", 'fictbase' ); ?>
				<a href="<?php echo esc_url( wp_registration_url() ); ?>">
					<?php esc_html_e( 'Register', 'fictbase' ); ?>
				</a>
			</p>
			<?php endif; ?>

			<p class="fb-login-lost-link">
				<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>">
					<?php esc_html_e( 'Forgot your password?', 'fictbase' ); ?>
				</a>
			</p>
		</div>
	<?php endif; ?>
</div>
