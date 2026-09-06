<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'edit_posts' ) ) wp_die( esc_html__( 'Access denied.', 'fictbase' ) );

/**
 * Variables provided by Fictbase_Admin::page_stories() before include.
 *
 * @var object      $story
 * @var object|null $chapter  null when creating a new chapter
 */
$is_new     = empty( $chapter );
$page_title = $is_new ? __( 'Add Chapter', 'fictbase' ) : __( 'Edit Chapter', 'fictbase' );
$back_url   = admin_url( 'admin.php?page=fictbase&action=chapters&story_id=' . $story->id );
$next_num   = Fictbase_Chapter::next_number( $story->id );
$is_pro     = Fictbase_License::is_pro_active();

$saved = isset( $_GET['fb_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$error = isset( $_GET['fb_error'] ) ? sanitize_key( $_GET['fb_error'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

$current_status   = $is_new ? 'draft' : $chapter->chapter_status;
$current_sched    = ( ! $is_new && $chapter->scheduled_at ) ? $chapter->scheduled_at : '';
$current_access   = $is_new
	? Fictbase_Access::LEVEL_INHERIT
	: Fictbase_Access::sanitize_level( $chapter->access_level ?? '', true );
$story_access     = Fictbase_Access::story_level( $story );
$current_recap    = $is_new ? '' : $chapter->recap;
?>
<div class="wrap">
	<h1>
		<?php echo esc_html( $page_title ); ?> —
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=fictbase&action=edit&id=' . $story->id ) ); ?>"><?php echo esc_html( $story->title ); ?></a>
		<a href="<?php echo esc_url( $back_url ); ?>" class="page-title-action"><?php echo esc_html__( '← All Chapters', 'fictbase' ); ?></a>
	</h1>
	<hr class="wp-header-end">

	<?php if ( $saved ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Chapter saved.', 'fictbase' ); ?></p></div>
	<?php endif; ?>
	<?php if ( $error === 'title_required' ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html__( 'Please enter a chapter title.', 'fictbase' ); ?></p></div>
	<?php endif; ?>
	<?php if ( $error === 'access_locked' ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html__( 'Selling chapters is not enabled on this site, so the reading access was left as it was. Everything else you changed was saved.', 'fictbase' ); ?></p></div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action"     value="fictbase_save_chapter">
		<input type="hidden" name="story_id"   value="<?php echo absint( $story->id ); ?>">
		<input type="hidden" name="chapter_id" value="<?php echo $is_new ? '' : absint( $chapter->id ); ?>">
		<?php wp_nonce_field( 'fictbase_chapter_nonce' ); ?>

		<div id="poststuff">
			<div id="post-body" class="metabox-holder columns-2">
				<div id="post-body-content">

					<!-- Title -->
					<div class="postbox">
						<div class="postbox-header"><h2><?php echo esc_html__( 'Chapter Content', 'fictbase' ); ?></h2></div>
						<div class="inside">
							<input type="text" name="title" id="fb-chapter-title" class="widefat"
								style="font-size:1.3em;padding:8px;margin-bottom:8px"
								placeholder="<?php echo esc_attr__( 'Chapter Title', 'fictbase' ); ?>"
								value="<?php echo $is_new ? '' : esc_attr( $chapter->title ); ?>"
								required>
							<input type="text" name="chapter_label" id="fb-chapter-label" class="widefat"
								style="padding:6px 8px;margin-bottom:12px;font-size:0.9em;color:#555"
								placeholder="<?php echo esc_attr__( 'Label override (optional) — e.g. Author\'s Note, Prologue, Chapter 3 Part 2', 'fictbase' ); ?>"
								value="<?php echo $is_new ? '' : esc_attr( $chapter->chapter_label ?? '' ); ?>">
							<?php
							wp_editor(
								$is_new ? '' : wp_kses_post( $chapter->content ),
								'fictbase_chapter_content',
								[
									'textarea_name' => 'chapter_content',
									'textarea_rows' => 30,
									'media_buttons' => false,
								]
							);
							?>
						</div>
					</div>

					<!-- Previously On recap (Pro) -->
					<div class="postbox">
						<div class="postbox-header">
							<h2>
								<?php echo esc_html__( '"Previously On" Recap', 'fictbase' ); ?>
							<span class="fb-pro-badge">PRO</span>
							</h2>
						</div>
						<div class="inside">
							<?php if ( $is_pro ) : ?>
							<p style="color:#71717a;font-size:0.85rem;margin-top:0"><?php echo esc_html__( 'Optional short recap shown in a collapsible block at the top of the chapter.', 'fictbase' ); ?></p>
							<textarea name="recap" class="widefat" rows="4"
								placeholder="<?php echo esc_attr__( 'Last time in [Story Title]…', 'fictbase' ); ?>"><?php echo esc_textarea( $current_recap ); ?></textarea>
							<?php else : ?>
							<p style="color:#71717a;font-size:0.85rem;margin:0">
								<?php echo esc_html__( 'Upgrade to Pro to add recap summaries.', 'fictbase' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=fictbase-license' ) ); ?>"><?php echo esc_html__( 'Get Pro →', 'fictbase' ); ?></a>
							</p>
							<?php endif; ?>
						</div>
					</div>

				</div><!-- #post-body-content -->

				<div id="postbox-container-1" class="postbox-container">

					<!-- Publish sidebar -->
					<div class="postbox">
						<div class="postbox-header"><h2><?php echo esc_html__( 'Publish', 'fictbase' ); ?></h2></div>
						<div class="inside">
							<p>
								<label for="fb-ch-status"><strong><?php echo esc_html__( 'Status', 'fictbase' ); ?></strong></label><br>
								<select id="fb-ch-status" name="chapter_status" style="width:100%"
									onchange="document.getElementById('fb-sched-row').style.display = this.value === 'scheduled' ? 'block' : 'none'">
									<?php
									$statuses = [
										'draft'     => __( 'Draft',     'fictbase' ),
										'published' => __( 'Published', 'fictbase' ),
									];
									if ( $is_pro ) {
										$statuses['scheduled'] = __( 'Scheduled', 'fictbase' );
									}
									foreach ( $statuses as $val => $label ) :
									?>
										<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $current_status, $val ); ?>>
											<?php echo esc_html( $label ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</p>

							<!-- Scheduled date (Pro) -->
							<p id="fb-sched-row" style="<?php echo $current_status === 'scheduled' ? '' : 'display:none'; ?>">
								<label for="fb-sched-at"><strong><?php echo esc_html__( 'Publish on', 'fictbase' ); ?></strong> <span class="fb-pro-badge">PRO</span></label><br>
								<input type="datetime-local" id="fb-sched-at" name="scheduled_at" style="width:100%"
									value="<?php echo $current_sched ? esc_attr( gmdate( 'Y-m-d\TH:i', strtotime( $current_sched ) ) ) : ''; ?>">
								<em style="font-size:0.8rem;color:#71717a"><?php echo esc_html__( 'Server time. Runs on next hourly cron.', 'fictbase' ); ?></em>
							</p>

							<!-- Who can read this chapter (Pro) -->
							<?php if ( $is_pro ) : ?>
							<p>
								<label for="fb-access-level"><strong><?php echo esc_html__( 'Who can read this', 'fictbase' ); ?></strong> <span class="fb-pro-badge">PRO</span></label><br>
								<select id="fb-access-level" name="access_level" style="width:100%">
									<?php foreach ( Fictbase_Access::options( true, $current_access ) as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current_access, $value ); ?>>
										<?php echo esc_html( $label ); ?>
									</option>
									<?php endforeach; ?>
									<?php
									// Levels an add-on wants shown but not picked. Disabled here
									// and refused again on save, so forcing one open in devtools
									// buys nothing.
									foreach ( Fictbase_Access::locked_options( true, $current_access ) as $locked_value => $locked_label ) :
									?>
									<option value="<?php echo esc_attr( $locked_value ); ?>" disabled><?php echo esc_html( $locked_label ); ?></option>
									<?php endforeach; ?>
								</select>
								<?php do_action( 'fictbase_after_access_field', 'chapter' ); ?>
								<em style="font-size:0.8rem;color:#71717a">
									<?php
									printf(
										/* translators: %s: the story's own access level, already translated */
										esc_html__( 'The story is set to: %s', 'fictbase' ),
										esc_html( Fictbase_Access::label( $story_access ) )
									);
									?>
									<br>
									<?php echo esc_html__( 'Leave this on "Same as the story" unless this one chapter is different — that is how a free sample inside a locked story works.', 'fictbase' ); ?>
								</em>
							</p>

							<?php
							// Only where the site can actually sell.
							if ( Fictbase_Access::selling_enabled() ) :
								// And only while this chapter is actually paid, either on its
								// own or by inheriting a paid story. A price on a free chapter
								// would apply silently the moment the level changed.
								$fb_story_paid  = ( Fictbase_Access::LEVEL_PAID === $story_access );
								$fb_show_prices = Fictbase_Access::LEVEL_PAID === $current_access
									|| ( Fictbase_Access::LEVEL_INHERIT === $current_access && $fb_story_paid );

								$fb_inherited = (int) ( $story->chapter_price_cents ?? 0 );
								$fb_price     = [
									'id'          => 'fb-chapter-price',
									'name'        => 'price_cents',
									'label'       => __( 'Price for this chapter', 'fictbase' ),
									'hint'        => $fb_inherited > 0
										/* translators: %s: the story's default chapter price */
										? sprintf( __( 'Leave empty to use the story default of %s.', 'fictbase' ), Fictbase_Pricing::format( $fb_inherited ) )
										: __( 'The story has no default chapter price, so a paid chapter needs one here or it cannot be bought.', 'fictbase' ),
									'cents'       => (int) ( $chapter->price_cents ?? 0 ),
									'placeholder' => $fb_inherited > 0 ? Fictbase_Pricing::format( $fb_inherited ) : __( 'none', 'fictbase' ),
								];
							?>
							<div data-fb-price-block data-fb-access="fb-access-level" data-fb-story-paid="<?php echo $fb_story_paid ? '1' : '0'; ?>"<?php echo $fb_show_prices ? '' : ' style="display:none"'; ?>>
								<?php include FICTBASE_PLUGIN_DIR . 'admin/views/partials/price-field.php'; ?>
							</div>
							<?php endif; ?>
							<?php endif; ?>

							<?php if ( ! $is_new ) : ?>
							<p>
								<strong><?php echo esc_html__( 'Chapter #', 'fictbase' ); ?></strong><br>
								<?php echo absint( $chapter->chapter_number ); ?>
							</p>
							<p>
								<strong><?php echo esc_html__( 'Word Count', 'fictbase' ); ?></strong><br>
								<?php echo number_format( absint( $chapter->word_count ) ); ?>
							</p>
							<?php if ( $chapter->published_at ) : ?>
							<p>
								<strong><?php echo esc_html__( 'Published', 'fictbase' ); ?></strong><br>
								<?php echo esc_html( gmdate( 'M j, Y', strtotime( $chapter->published_at ) ) ); ?>
							</p>
							<?php endif; ?>
							<?php else : ?>
							<p><em><?php
							/* translators: %d: chapter number that will be assigned */
							printf( esc_html__( 'Will be assigned chapter #%d', 'fictbase' ), absint( $next_num ) ); ?></em></p>
							<?php endif; ?>

							<div style="margin-top:12px">
								<input type="submit" class="button button-primary button-large" style="width:100%"
									value="<?php echo esc_attr( $is_new ? __( 'Add Chapter', 'fictbase' ) : __( 'Update Chapter', 'fictbase' ) ); ?>">
							</div>
						</div>
					</div>

				</div><!-- #postbox-container-1 -->
			</div><!-- #post-body -->
		</div><!-- #poststuff -->
	</form>
</div>
