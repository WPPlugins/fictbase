<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'edit_posts' ) ) wp_die( esc_html__( 'Access denied.', 'fictbase' ) );

// $story is set by the router
$chapters   = Fictbase_Chapter::get_by_story( $story->id );
$new_url    = admin_url( 'admin.php?page=fictbase&action=chapter-new&story_id=' . $story->id );
$story_url  = admin_url( 'admin.php?page=fictbase&action=edit&id=' . $story->id );
$back_url   = admin_url( 'admin.php?page=fictbase' );

$notice = '';
if ( isset( $_GET['fb_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$notice = '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Chapter saved.', 'fictbase' ) . '</p></div>';
} elseif ( isset( $_GET['fb_deleted'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$notice = '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Chapter deleted.', 'fictbase' ) . '</p></div>';
} elseif ( isset( $_GET['fb_unpublished'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$notice = '<div class="notice notice-success is-dismissible"><p>'
		. esc_html__( 'Chapter unpublished. Readers who bought it keep it; nobody else can see or buy it.', 'fictbase' )
		. '</p></div>';
} elseif ( isset( $_GET['fb_sold'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	// Read-only: the flag only picks which notice to render.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$sold_count = absint( $_GET['fb_sold'] );
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$sold_id    = absint( $_GET['fb_sold_id'] ?? 0 );
	$unpub_url  = wp_nonce_url(
		admin_url( 'admin-post.php?action=fictbase_unpublish_chapter&id=' . $sold_id ),
		'fictbase_unpublish_chapter'
	);
	$notice = '<div class="notice notice-error"><p>'
		. esc_html( sprintf(
			/* translators: %d: number of readers who bought this chapter */
			_n(
				'This chapter cannot be deleted: %d reader has paid for it.',
				'This chapter cannot be deleted: %d readers have paid for it.',
				$sold_count,
				'fictbase'
			),
			$sold_count
		) )
		. ' '
		. esc_html__( 'Unpublish it instead and it disappears from the site while the people who bought it keep their copy.', 'fictbase' )
		. ' <a class="button button-secondary" href="' . esc_url( $unpub_url ) . '">'
		. esc_html__( 'Unpublish chapter', 'fictbase' )
		. '</a></p></div>';
}
?>
<div class="wrap">
	<h1 class="wp-heading-inline">
		<?php echo esc_html__( 'Chapters:', 'fictbase' ); ?>
		<a href="<?php echo esc_url( $story_url ); ?>"><?php echo esc_html( $story->title ); ?></a>
	</h1>
	<a href="<?php echo esc_url( $new_url ); ?>" class="page-title-action"><?php echo esc_html__( 'Add Chapter', 'fictbase' ); ?></a>
	<a href="<?php echo esc_url( $back_url ); ?>" class="page-title-action"><?php echo esc_html__( '← All Stories', 'fictbase' ); ?></a>
	<hr class="wp-header-end">

	<?php echo wp_kses_post( $notice ); ?>

	<?php if ( empty( $chapters ) ) : ?>
		<div class="fb-empty-state">
			<span class="dashicons dashicons-media-document"></span>
			<p><?php echo esc_html__( 'No chapters yet.', 'fictbase' ); ?></p>
			<a href="<?php echo esc_url( $new_url ); ?>" class="button button-primary"><?php echo esc_html__( 'Add First Chapter', 'fictbase' ); ?></a>
		</div>
	<?php else : ?>
	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th style="width:50px">#</th>
				<th><?php echo esc_html__( 'Title', 'fictbase' ); ?></th>
				<th><?php echo esc_html__( 'Status', 'fictbase' ); ?></th>
				<th><?php echo esc_html__( 'Words', 'fictbase' ); ?></th>
				<th><?php echo esc_html__( 'Published', 'fictbase' ); ?></th>
				<th><?php echo esc_html__( 'Actions', 'fictbase' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $chapters as $ch ) :
			$edit_url   = admin_url( 'admin.php?page=fictbase&action=chapter-edit&id=' . $ch->id . '&story_id=' . $story->id );
			$delete_url = wp_nonce_url(
				admin_url( 'admin.php?page=fictbase&action=chapter-delete&id=' . $ch->id . '&story_id=' . $story->id ),
				'fictbase_delete_chapter'
			);
			$status_labels = [
				'draft'     => __( 'Draft',     'fictbase' ),
				'published' => __( 'Published', 'fictbase' ),
				'scheduled' => __( 'Scheduled', 'fictbase' ),
			];
			$status_label = $status_labels[ $ch->chapter_status ] ?? $ch->chapter_status;
		?>
			<tr>
				<td><?php echo absint( $ch->chapter_number ); ?></td>
				<td><strong><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $ch->title ); ?></a></strong></td>
				<td><span class="fb-badge fb-badge--<?php echo esc_attr( $ch->chapter_status ); ?>"><?php echo esc_html( $status_label ); ?></span></td>
				<td><?php echo number_format( absint( $ch->word_count ) ); ?></td>
				<td><?php echo $ch->published_at ? esc_html( gmdate( 'M j, Y', strtotime( $ch->published_at ) ) ) : '—'; ?></td>
				<td class="fb-actions">
					<a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html__( 'Edit', 'fictbase' ); ?></a>
					&nbsp;|&nbsp;
					<a href="<?php echo esc_url( $delete_url ); ?>" class="fb-delete" onclick="return confirm('<?php echo esc_js( __( 'Delete this chapter?', 'fictbase' ) ); ?>')"><?php echo esc_html__( 'Delete', 'fictbase' ); ?></a>
				</td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php endif; ?>
</div>
