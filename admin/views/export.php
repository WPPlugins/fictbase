<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'fictbase' ) );

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- reading a
// message this plugin put in the URL after its own nonce-checked redirect.
$notice_type = isset( $_GET['fb_import'] ) ? sanitize_key( wp_unslash( $_GET['fb_import'] ) ) : '';
$notice_msg  = isset( $_GET['fb_import_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['fb_import_msg'] ) ) : '';
// phpcs:enable WordPress.Security.NonceVerification.Recommended

$stories = count( Fictbase_Story::get_all( [ 'limit' => 9999 ] ) );
?>
<div class="wrap">
	<h1><?php echo esc_html__( 'Export / Import', 'fictbase' ); ?></h1>
	<hr class="wp-header-end">

	<?php if ( $notice_msg && in_array( $notice_type, [ 'success', 'error' ], true ) ) : ?>
		<div class="notice notice-<?php echo $notice_type === 'success' ? 'success' : 'error'; ?> is-dismissible">
			<p><?php echo esc_html( $notice_msg ); ?></p>
		</div>
	<?php endif; ?>

	<h2 class="title"><?php echo esc_html__( 'Export', 'fictbase' ); ?></h2>

	<p>
		<?php echo esc_html__( 'Download every story and chapter on this site as a single file. Your genres and tags come with it.', 'fictbase' ); ?>
		<?php echo esc_html__( 'WordPress\'s own Tools → Export does not include your stories, because FICTBASE keeps them in its own tables. Use this instead.', 'fictbase' ); ?>
	</p>

	<p>
		<?php
		printf(
			/* translators: %d: number of stories on this site. */
			esc_html( _n( 'This site has %d story.', 'This site has %d stories.', $stories, 'fictbase' ) ),
			(int) $stories
		);
		?>
	</p>

	<p><?php echo esc_html__( 'Drafts and scheduled chapters are included, so this works as a backup of your writing and not only of what is published.', 'fictbase' ); ?></p>

	<p>
		<strong><?php echo esc_html__( 'Not included:', 'fictbase' ); ?></strong>
		<?php echo esc_html__( 'your subscribers, bookmarks, view counts, orders and purchases. Those are your readers\' own records, including their email addresses, so FICTBASE does not put them in a file you can download. To hand a reader their own data, use Tools → Export Personal Data.', 'fictbase' ); ?>
	</p>

	<p>
		<?php echo esc_html__( 'Cover images are not included either. The file keeps the web address of each cover, so a cover will keep working as long as this site stays online, and will need uploading again if it does not.', 'fictbase' ); ?>
	</p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="fictbase_export">
		<?php wp_nonce_field( 'fictbase_export' ); ?>
		<?php submit_button( __( 'Download Export File', 'fictbase' ), 'primary', 'submit', false ); ?>
	</form>

	<hr style="margin:32px 0">

	<h2 class="title"><?php echo esc_html__( 'Import', 'fictbase' ); ?></h2>

	<p><?php echo esc_html__( 'Upload a file you downloaded from another FICTBASE site to copy its stories onto this one.', 'fictbase' ); ?></p>

	<p>
		<?php echo esc_html__( 'Importing always adds. Nothing on this site is overwritten or deleted, so importing the same file twice gives you two copies of every story in it.', 'fictbase' ); ?>
		<?php echo esc_html__( 'Your subscribers are not emailed about imported chapters.', 'fictbase' ); ?>
	</p>

	<p>
		<?php echo esc_html__( 'A story is credited to the matching username on this site. If that username does not exist here, the story is credited to you.', 'fictbase' ); ?>
	</p>

	<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="fictbase_import">
		<?php wp_nonce_field( 'fictbase_import' ); ?>
		<p>
			<input type="file" name="fictbase_import_file" accept=".json,application/json" required>
		</p>
		<?php submit_button( __( 'Import Stories', 'fictbase' ), 'secondary', 'submit', false ); ?>
	</form>
</div>
