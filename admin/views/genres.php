<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'fictbase' ) );

$genres  = Fictbase_Genre::get_all();
$saved   = isset( $_GET['fb_saved'] );   // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$deleted = isset( $_GET['fb_deleted'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<div class="wrap">
	<h1><?php echo esc_html__( 'Genres', 'fictbase' ); ?></h1>
	<hr class="wp-header-end">

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Genre saved.', 'fictbase' ); ?></p></div>
	<?php elseif ( $deleted ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Genre deleted.', 'fictbase' ); ?></p></div>
	<?php endif; ?>

	<div style="display:flex; gap:2rem; margin-top:1.5rem; align-items:flex-start;">

		<div style="flex:1; min-width:0;">
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th style="width:44px;"><?php echo esc_html__( 'Icon', 'fictbase' ); ?></th>
						<th><?php echo esc_html__( 'Name', 'fictbase' ); ?></th>
						<th style="width:64px;"><?php echo esc_html__( 'Order', 'fictbase' ); ?></th>
						<th style="width:120px;"></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $genres as $g ) : ?>
					<tr>
						<td style="font-size:1.25rem; text-align:center; line-height:1;"><?php echo esc_html( $g->icon ); ?></td>
						<td><strong><?php echo esc_html( $g->name ); ?></strong></td>
						<td><?php echo absint( $g->sort_order ); ?></td>
						<td>
							<button type="button" class="button button-small"
								onclick="fbEditGenre(<?php echo absint( $g->id ); ?>, <?php echo esc_attr( wp_json_encode( $g->name ) ); ?>, <?php echo esc_attr( wp_json_encode( $g->icon ) ); ?>, <?php echo absint( $g->sort_order ); ?>)">
								<?php echo esc_html__( 'Edit', 'fictbase' ); ?>
							</button>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;"
								onsubmit="return confirm('<?php echo esc_js( __( 'Delete this genre?', 'fictbase' ) ); ?>')">
								<input type="hidden" name="action"   value="fictbase_delete_genre">
								<input type="hidden" name="genre_id" value="<?php echo absint( $g->id ); ?>">
								<?php wp_nonce_field( 'fictbase_delete_genre' ); ?>
								<button type="submit" class="button button-small button-link-delete">
									<?php echo esc_html__( 'Delete', 'fictbase' ); ?>
								</button>
							</form>
						</td>
					</tr>
					<?php endforeach; ?>
					<?php if ( empty( $genres ) ) : ?>
					<tr><td colspan="4" style="text-align:center; color:#999; padding:2rem;">
						<?php echo esc_html__( 'No genres yet. Add one using the form on the right.', 'fictbase' ); ?>
					</td></tr>
					<?php endif; ?>
				</tbody>
			</table>
		</div>

		<div style="width:300px; flex-shrink:0;">
			<div class="postbox" style="padding:1.25rem; margin:0;">
				<h2 id="fb-genre-form-title" style="font-size:1rem; margin:0 0 1rem; padding-bottom:.75rem; border-bottom:1px solid #ddd;">
					<?php echo esc_html__( 'Add Genre', 'fictbase' ); ?>
				</h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action"   value="fictbase_save_genre">
					<input type="hidden" name="genre_id" id="fb-genre-id" value="0">
					<?php wp_nonce_field( 'fictbase_genre_nonce' ); ?>

					<p style="margin-bottom:.75rem;">
						<label for="fb-genre-name" style="display:block; font-weight:600; margin-bottom:.35rem;">
							<?php echo esc_html__( 'Name', 'fictbase' ); ?>
						</label>
						<input type="text" name="name" id="fb-genre-name" class="widefat" required
							placeholder="<?php echo esc_attr__( 'e.g. Dark Fantasy', 'fictbase' ); ?>">
					</p>
					<p style="margin-bottom:.75rem;">
						<label for="fb-genre-icon" style="display:block; font-weight:600; margin-bottom:.35rem;">
							<?php echo esc_html__( 'Icon (emoji)', 'fictbase' ); ?>
						</label>
						<input type="text" name="icon" id="fb-genre-icon" class="widefat"
							placeholder="🐺" maxlength="10">
					</p>
					<p style="margin-bottom:1rem;">
						<label for="fb-genre-order" style="display:block; font-weight:600; margin-bottom:.35rem;">
							<?php echo esc_html__( 'Sort Order', 'fictbase' ); ?>
						</label>
						<input type="number" name="sort_order" id="fb-genre-order" class="widefat" value="0" min="0">
					</p>

					<div style="display:flex; gap:.5rem; flex-wrap:wrap;">
						<button type="submit" class="button button-primary">
							<?php echo esc_html__( 'Save Genre', 'fictbase' ); ?>
						</button>
						<button type="button" class="button" id="fb-genre-cancel" style="display:none;"
							onclick="fbResetGenreForm()">
							<?php echo esc_html__( 'Cancel', 'fictbase' ); ?>
						</button>
					</div>
				</form>
			</div>
		</div>

	</div>
</div>

<script>
function fbEditGenre( id, name, icon, order ) {
	document.getElementById('fb-genre-id').value    = id;
	document.getElementById('fb-genre-name').value  = name;
	document.getElementById('fb-genre-icon').value  = icon;
	document.getElementById('fb-genre-order').value = order;
	document.getElementById('fb-genre-form-title').textContent = '<?php echo esc_js( __( 'Edit Genre', 'fictbase' ) ); ?>';
	document.getElementById('fb-genre-cancel').style.display = '';
	document.getElementById('fb-genre-name').focus();
}
function fbResetGenreForm() {
	document.getElementById('fb-genre-id').value    = 0;
	document.getElementById('fb-genre-name').value  = '';
	document.getElementById('fb-genre-icon').value  = '';
	document.getElementById('fb-genre-order').value = 0;
	document.getElementById('fb-genre-form-title').textContent = '<?php echo esc_js( __( 'Add Genre', 'fictbase' ) ); ?>';
	document.getElementById('fb-genre-cancel').style.display = 'none';
}
</script>
