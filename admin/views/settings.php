<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'fictbase' ) );

$settings = wp_parse_args( get_option( 'fictbase_settings', [] ), [
	'font_size'         => 'medium',
	'reading_width'     => 'medium',
	'theme'             => 'light',
	// Off by default. Comments are somebody else's words on a writer's page;
	// they get switched on deliberately, not by upgrading a plugin.
	'comments'          => 'closed',
	// Likewise off: this one removes markup the theme would print.
	'hide_widget_areas' => false,
	// On, matching what every site already shows under a chapter.
	'show_author_bio'   => true,
	// On, matching what every Pro site already shows on a story page.
	'email_subscribe'   => true,
] );

$saved = isset( $_GET['fb_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<div class="wrap">
	<h1><?php echo esc_html__( 'FICTBASE Settings', 'fictbase' ); ?></h1>
	<hr class="wp-header-end">

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Settings saved.', 'fictbase' ); ?></p></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="fictbase_save_settings">
		<?php wp_nonce_field( 'fictbase_settings_nonce' ); ?>

		<h2 class="title"><?php echo esc_html__( 'Reading Experience', 'fictbase' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php echo esc_html__( 'Font Size', 'fictbase' ); ?></th>
				<td>
					<?php foreach ( [ 'small' => __( 'Small', 'fictbase' ), 'medium' => __( 'Medium', 'fictbase' ), 'large' => __( 'Large', 'fictbase' ) ] as $val => $label ) : ?>
					<label style="margin-right:16px">
						<input type="radio" name="font_size" value="<?php echo esc_attr( $val ); ?>" <?php checked( $settings['font_size'], $val ); ?>>
						<?php echo esc_html( $label ); ?>
					</label>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php echo esc_html__( 'Reading Width', 'fictbase' ); ?></th>
				<td>
					<?php foreach ( [ 'narrow' => __( 'Narrow (600px)', 'fictbase' ), 'medium' => __( 'Medium (740px)', 'fictbase' ), 'wide' => __( 'Wide (900px)', 'fictbase' ) ] as $val => $label ) : ?>
					<label style="margin-right:16px">
						<input type="radio" name="reading_width" value="<?php echo esc_attr( $val ); ?>" <?php checked( $settings['reading_width'], $val ); ?>>
						<?php echo esc_html( $label ); ?>
					</label>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php echo esc_html__( 'Theme', 'fictbase' ); ?></th>
				<td>
					<?php foreach ( [ 'light' => __( 'Light', 'fictbase' ), 'dark' => __( 'Dark', 'fictbase' ), 'auto' => __( 'Auto (system)', 'fictbase' ) ] as $val => $label ) : ?>
					<label style="margin-right:16px">
						<input type="radio" name="theme" value="<?php echo esc_attr( $val ); ?>" <?php checked( $settings['theme'], $val ); ?>>
						<?php echo esc_html( $label ); ?>
					</label>
					<?php endforeach; ?>
				</td>
			</tr>
		</table>

		<h2 class="title"><?php echo esc_html__( 'Comments', 'fictbase' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php echo esc_html__( 'Chapter Comments', 'fictbase' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="comments" value="1" <?php checked( $settings['comments'], 'open' ); ?>>
						<?php echo esc_html__( 'Let readers comment on chapters', 'fictbase' ); ?>
					</label>
					<p class="description">
						<?php echo esc_html__( 'Uses WordPress comments, so moderation, spam filtering and email notifications work exactly as they do on posts. Any single story can override this on its edit screen.', 'fictbase' ); ?>
					</p>
					<p class="description">
						<?php
						printf(
							/* translators: %s: link to the WordPress Discussion settings screen */
							esc_html__( 'Moderation rules, threading and avatars come from %s.', 'fictbase' ),
							'<a href="' . esc_url( admin_url( 'options-discussion.php' ) ) . '">' . esc_html__( 'Settings → Discussion', 'fictbase' ) . '</a>'
						);
						?>
					</p>
				</td>
			</tr>
		</table>

		<h2 class="title"><?php echo esc_html__( 'Page Layout', 'fictbase' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php echo esc_html__( 'Widget Areas', 'fictbase' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="hide_widget_areas" value="1" <?php checked( ! empty( $settings['hide_widget_areas'] ) ); ?>>
						<?php echo esc_html__( 'Hide sidebars and footer widgets on FICTBASE pages', 'fictbase' ); ?>
					</label>
					<p class="description">
						<?php echo esc_html__( 'Applies to your story list, story pages, chapter reader, tag, search and bookmarks pages. The rest of your site keeps its widgets exactly as they are, and nothing is deleted: untick this and they come straight back.', 'fictbase' ); ?>
					</p>
					<p class="description">
						<?php echo esc_html__( 'Your theme stops printing those blocks entirely rather than hiding them, so no empty containers or leftover spacing are left behind.', 'fictbase' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php echo esc_html__( 'Author Box', 'fictbase' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="show_author_bio" value="1" <?php checked( ! empty( $settings['show_author_bio'] ) ); ?>>
						<?php echo esc_html__( 'Show the author box at the end of each chapter', 'fictbase' ); ?>
					</label>
					<p class="description">
						<?php echo esc_html__( 'The avatar, name and bio of the story\'s author, printed below the chapter navigation. Untick this if every story is published under the same house account, where the box only repeats itself.', 'fictbase' ); ?>
					</p>
				</td>
			</tr>
		</table>

			<?php
		// Only while Pro is active, because that is the only time the form is
		// rendered at all -- a switch for something invisible is noise. The
		// marker field tells the save handler this row was on screen; see
		// Fictbase_Admin::save_settings().
		if ( Fictbase_License::is_pro_active() ) :
		?>
		<h2 class="title"><?php echo esc_html__( 'Email Notifications', 'fictbase' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php echo esc_html__( 'Follow by Email', 'fictbase' ); ?></th>
				<td>
					<input type="hidden" name="email_subscribe_shown" value="1">
					<label>
						<input type="checkbox" name="email_subscribe" value="1" <?php checked( ! empty( $settings['email_subscribe'] ) ); ?>>
						<?php echo esc_html__( 'Let readers subscribe to a story by email', 'fictbase' ); ?>
					</label>
					<p class="description">
						<?php echo esc_html__( 'Shows the sign-up box on every story page and emails your subscribers when you publish a chapter. Untick it to collect no reader email addresses at all; readers can still follow any story with the RSS link.', 'fictbase' ); ?>
					</p>
					<p class="description">
						<?php echo esc_html__( 'Readers confirm by clicking a link we email them, so nobody can be signed up by someone else. Existing subscribers are kept, not deleted, and no further emails are sent while this is off.', 'fictbase' ); ?>
					</p>
				</td>
			</tr>
		</table>
		<?php endif; ?>

	<p class="submit">
			<input type="submit" class="button button-primary" value="<?php echo esc_attr__( 'Save Settings', 'fictbase' ); ?>">
		</p>
	</form>
</div>
