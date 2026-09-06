<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'edit_posts' ) ) wp_die( esc_html__( 'Access denied.', 'fictbase' ) );

$stories = Fictbase_Story::get_all();
$new_url = admin_url( 'admin.php?page=fictbase&action=new' );

$notice = '';
if ( isset( $_GET['fb_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$notice = '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Story saved.', 'fictbase' ) . '</p></div>';
} elseif ( isset( $_GET['fb_deleted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$notice = '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Story deleted.', 'fictbase' ) . '</p></div>';
} elseif ( isset( $_GET['fb_sold'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$sold_count = absint( $_GET['fb_sold'] );
	$notice = '<div class="notice notice-error"><p>'
		. esc_html( sprintf(
			/* translators: %d: number of paid entitlements across this story */
			_n(
				'This story cannot be deleted: %d reader has paid for part of it.',
				'This story cannot be deleted: %d readers have paid for part of it.',
				$sold_count,
				'fictbase'
			),
			$sold_count
		) )
		. ' '
		. esc_html__( 'Set its status to Hiatus, or unpublish its chapters, so it leaves the site without taking anyone\'s purchase with it.', 'fictbase' )
		. '</p></div>';
} elseif ( isset( $_GET['fb_imported'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	// Read-only: the flag only picks which success notice to render, so there
	// is no state change to protect with a nonce.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$imported = Fictbase_Story::get_by_id( absint( $_GET['fb_imported'] ) );
	$title    = $imported ? esc_html( $imported->title ) : esc_html__( 'Story', 'fictbase' );
	$chapters_url = $imported ? admin_url( 'admin.php?page=fictbase&action=chapters&story_id=' . absint( $imported->id ) ) : '';
	/* translators: %s: story title */
	$imported_msg = sprintf( esc_html__( '"%s" imported successfully.', 'fictbase' ), $title );
	$notice = '<div class="notice notice-success is-dismissible"><p>'
		. $imported_msg
		. ( $chapters_url ? ' <a href="' . esc_url( $chapters_url ) . '">' . esc_html__( 'Manage chapters →', 'fictbase' ) . '</a>' : '' )
		. '</p></div>';
}
?>
<div class="wrap">
	<h1 class="wp-heading-inline"><?php echo esc_html__( 'Stories', 'fictbase' ); ?></h1>
	<a href="<?php echo esc_url( $new_url ); ?>" class="page-title-action"><?php echo esc_html__( 'Add New', 'fictbase' ); ?></a>
	<hr class="wp-header-end">

	<?php echo wp_kses_post( $notice ); ?>

	<?php if ( empty( $stories ) ) : ?>
		<div class="fb-empty-state">
			<span class="dashicons dashicons-book-alt"></span>
			<p><?php echo esc_html__( "You haven't created any stories yet.", 'fictbase' ); ?></p>
			<a href="<?php echo esc_url( $new_url ); ?>" class="button button-primary"><?php echo esc_html__( 'Create your first story', 'fictbase' ); ?></a>
		</div>
	<?php else : ?>
	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th><?php echo esc_html__( 'Title', 'fictbase' ); ?></th>
				<th><?php echo esc_html__( 'Genre', 'fictbase' ); ?></th>
				<th><?php echo esc_html__( 'Status', 'fictbase' ); ?></th>
				<th><?php echo esc_html__( 'Chapters', 'fictbase' ); ?></th>
				<th><?php echo esc_html__( 'Created', 'fictbase' ); ?></th>
				<th><?php echo esc_html__( 'Actions', 'fictbase' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $stories as $story ) :
			$edit_url     = admin_url( 'admin.php?page=fictbase&action=edit&id=' . $story->id );
			$chapters_url = admin_url( 'admin.php?page=fictbase&action=chapters&story_id=' . $story->id );
			$delete_url   = wp_nonce_url(
				admin_url( 'admin.php?page=fictbase&action=delete&id=' . $story->id ),
				'fictbase_delete_story'
			);
			$status_labels = [
				'draft'     => __( 'Draft',     'fictbase' ),
				'ongoing'   => __( 'Ongoing',   'fictbase' ),
				'completed' => __( 'Completed', 'fictbase' ),
				'hiatus'    => __( 'Hiatus',    'fictbase' ),
			];
			$status_label = $status_labels[ $story->story_status ] ?? $story->story_status;
		?>
			<tr>
				<td><strong><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $story->title ); ?></a></strong></td>
				<td><?php echo esc_html( $story->genre ?: '—' ); ?></td>
				<td><span class="fb-badge fb-badge--<?php echo esc_attr( $story->story_status ); ?>"><?php echo esc_html( $status_label ); ?></span></td>
				<td><a href="<?php echo esc_url( $chapters_url ); ?>" title="<?php echo absint( $story->chapter_count ); ?> total (including drafts)">
					<?php echo absint( $story->published_chapter_count ); ?>
					<?php if ( $story->chapter_count > $story->published_chapter_count ) : ?>
					<span style="color:#71717a;font-size:0.8em">/ <?php echo absint( $story->chapter_count ); ?></span>
					<?php endif; ?>
				</a></td>
				<td><?php echo esc_html( gmdate( 'M j, Y', strtotime( $story->created_at ) ) ); ?></td>
				<td class="fb-actions">
					<a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html__( 'Edit', 'fictbase' ); ?></a>
					&nbsp;|&nbsp;
					<a href="<?php echo esc_url( $chapters_url ); ?>"><?php echo esc_html__( 'Chapters', 'fictbase' ); ?></a>
					&nbsp;|&nbsp;
					<a href="<?php echo esc_url( $delete_url ); ?>" class="fb-delete" onclick="return confirm('<?php echo esc_js( __( 'Delete this story and all its chapters?', 'fictbase' ) ); ?>')"><?php echo esc_html__( 'Delete', 'fictbase' ); ?></a>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php endif; ?>
</div>
