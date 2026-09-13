<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'fictbase' ) );

$tags    = Fictbase_Tag::get_all();
$saved   = isset( $_GET['fb_saved'] );   // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$deleted = isset( $_GET['fb_deleted'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$error   = isset( $_GET['fb_error'] ) ? sanitize_key( $_GET['fb_error'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<div class="wrap">
	<h1><?php echo esc_html__( 'Tags', 'fictbase' ); ?></h1>
	<hr class="wp-header-end">

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Tag saved.', 'fictbase' ); ?></p></div>
	<?php elseif ( $deleted ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Tag deleted.', 'fictbase' ); ?></p></div>
	<?php elseif ( 'name_required' === $error ) : ?>
		<div class="notice notice-error is-dismissible"><p><?php echo esc_html__( 'A tag needs a name.', 'fictbase' ); ?></p></div>
	<?php endif; ?>

	<p class="description" style="margin-top:1rem; max-width:42rem;">
		<?php echo esc_html__( 'Tags are added from the story editor — you do not have to create them here first. This screen is for renaming a tag everywhere it is used, or removing one you no longer want.', 'fictbase' ); ?>
	</p>

	<div style="display:flex; gap:2rem; margin-top:1.5rem; align-items:flex-start;">

		<div style="flex:1; min-width:0;">
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php echo esc_html__( 'Name', 'fictbase' ); ?></th>
						<th style="width:30%;"><?php echo esc_html__( 'Archive', 'fictbase' ); ?></th>
						<th style="width:90px;"><?php echo esc_html__( 'Stories', 'fictbase' ); ?></th>
						<th style="width:130px;"></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $tags as $t ) : ?>
					<tr>
						<td><strong><?php echo esc_html( $t->name ); ?></strong></td>
						<td>
							<a href="<?php echo esc_url( Fictbase_Tag::url( $t->slug ) ); ?>" target="_blank" rel="noopener">
								<code>/stories/tag/<?php echo esc_html( $t->slug ); ?>/</code>
							</a>
						</td>
						<td><?php echo absint( $t->story_count ); ?></td>
						<td>
							<button type="button" class="button button-small"
								onclick="fbEditTag(<?php echo absint( $t->id ); ?>, <?php echo esc_attr( wp_json_encode( $t->name ) ); ?>)">
								<?php echo esc_html__( 'Rename', 'fictbase' ); ?>
							</button>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;"
								onsubmit="return confirm('<?php echo esc_js( __( 'Delete this tag? It will be removed from every story using it.', 'fictbase' ) ); ?>')">
								<input type="hidden" name="action" value="fictbase_delete_tag">
								<input type="hidden" name="tag_id" value="<?php echo absint( $t->id ); ?>">
								<?php wp_nonce_field( 'fictbase_delete_tag' ); ?>
								<button type="submit" class="button button-small button-link-delete">
									<?php echo esc_html__( 'Delete', 'fictbase' ); ?>
								</button>
							</form>
						</td>
					</tr>
					<?php endforeach; ?>
					<?php if ( empty( $tags ) ) : ?>
					<tr><td colspan="4" style="text-align:center; color:#999; padding:2rem;">
						<?php echo esc_html__( 'No tags yet. Add some to a story and they will appear here.', 'fictbase' ); ?>
					</td></tr>
					<?php endif; ?>
				</tbody>
			</table>
		</div>

		<div style="width:300px; flex-shrink:0;">
			<div class="postbox" style="padding:1.25rem; margin:0;">
				<h2 id="fb-tag-form-title" style="font-size:1rem; margin:0 0 1rem; padding-bottom:.75rem; border-bottom:1px solid #ddd;">
					<?php echo esc_html__( 'Add Tag', 'fictbase' ); ?>
				</h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="fictbase_save_tag">
					<input type="hidden" name="tag_id" id="fb-tag-id" value="0">
					<?php wp_nonce_field( 'fictbase_tag_nonce' ); ?>

					<p style="margin-bottom:1rem;">
						<label for="fb-tag-name" style="display:block; font-weight:600; margin-bottom:.35rem;">
							<?php echo esc_html__( 'Name', 'fictbase' ); ?>
						</label>
						<input type="text" name="name" id="fb-tag-name" class="widefat" required
							maxlength="<?php echo absint( Fictbase_Tag::MAX_NAME_LEN ); ?>"
							placeholder="<?php echo esc_attr__( 'e.g. Slow Burn', 'fictbase' ); ?>">
					</p>

					<p class="description" style="margin:0 0 1rem;">
						<?php echo esc_html__( 'Renaming changes the label everywhere. The web address of the tag page does not change, so nothing that already links to it breaks.', 'fictbase' ); ?>
					</p>

					<div style="display:flex; gap:.5rem; flex-wrap:wrap;">
						<button type="submit" class="button button-primary">
							<?php echo esc_html__( 'Save Tag', 'fictbase' ); ?>
						</button>
						<button type="button" class="button" id="fb-tag-cancel" style="display:none;" onclick="fbResetTagForm()">
							<?php echo esc_html__( 'Cancel', 'fictbase' ); ?>
						</button>
					</div>
				</form>
			</div>
		</div>

	</div>
</div>

<script>
function fbEditTag( id, name ) {
	document.getElementById('fb-tag-id').value   = id;
	document.getElementById('fb-tag-name').value = name;
	document.getElementById('fb-tag-form-title').textContent = '<?php echo esc_js( __( 'Rename Tag', 'fictbase' ) ); ?>';
	document.getElementById('fb-tag-cancel').style.display = '';
	document.getElementById('fb-tag-name').focus();
}
function fbResetTagForm() {
	document.getElementById('fb-tag-id').value   = 0;
	document.getElementById('fb-tag-name').value = '';
	document.getElementById('fb-tag-form-title').textContent = '<?php echo esc_js( __( 'Add Tag', 'fictbase' ) ); ?>';
	document.getElementById('fb-tag-cancel').style.display = 'none';
}
</script>
