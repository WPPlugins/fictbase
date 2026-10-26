<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'edit_posts' ) ) wp_die( esc_html__( 'Access denied.', 'fictbase' ) );

$is_new       = empty( $story );
$page_title   = $is_new ? __( 'Add New Story', 'fictbase' ) : __( 'Edit Story', 'fictbase' );
$back_url     = admin_url( 'admin.php?page=fictbase' );
$chapters_url = $is_new ? '' : admin_url( 'admin.php?page=fictbase&action=chapters&story_id=' . $story->id );

$genre_rows  = Fictbase_Genre::get_all();
$genres      = array_column( $genre_rows, 'name' );
$genre_icons = array_column( $genre_rows, 'icon', 'name' );

$saved = isset( $_GET['fb_saved'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$error = isset( $_GET['fb_error'] ) ? sanitize_key( $_GET['fb_error'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

$cur_title  = $is_new ? '' : esc_attr( $story->title );
$cur_cover  = $is_new ? '' : esc_url( $story->cover_image_url );
$cur_genre  = $is_new ? '' : $story->genre;
$cur_status = $is_new ? 'draft' : $story->story_status;
$cur_access = $is_new
	? Fictbase_Access::LEVEL_PUBLIC
	: Fictbase_Access::sanitize_level( $story->access_level ?? '' );
$is_pro     = Fictbase_License::is_pro_active();

$cur_tags = $is_new ? '' : Fictbase_Tag::to_input( (int) $story->id );
// Only tags something already uses, most-used first. The point of the list is
// to get a writer to reuse "enemies to lovers" rather than type a fifth
// spelling of it, and a tag nobody uses does not help with that.
$all_tags = Fictbase_Tag::get_all( [ 'in_use_only' => true ] );

$cur_comments = $is_new
	? Fictbase_Comments::SETTING_INHERIT
	: Fictbase_Comments::sanitize_setting( $story->comments_enabled ?? '' );

// Only an administrator may reattribute a story. Fictbase_Admin's own
// ownership check is "an administrator, or the author of this row", so letting
// anyone else hand a story over would be letting them lock themselves out of
// it. Shown as a byline credit, which is what it governs.
$can_set_author = current_user_can( 'manage_options' );
$author_choices = $can_set_author ? Fictbase_Story::author_choices() : [];
$cur_author     = $is_new ? get_current_user_id() : (int) $story->wp_author_id;

// The story's current author may not be in that list: an account that has
// since been demoted or deleted, or one past the 200 the list stops at. The
// select has to carry it anyway, or saving the story from this screen would
// silently reattribute it to whichever name happens to sort first.
if ( $can_set_author && ! in_array( $cur_author, array_map( 'intval', wp_list_pluck( $author_choices, 'ID' ) ), true ) ) {
	$fb_current = get_userdata( $cur_author );
	array_unshift( $author_choices, $fb_current ?: (object) [
		'ID'           => $cur_author,
		'display_name' => __( '(deleted user)', 'fictbase' ),
		'user_login'   => '#' . $cur_author,
	] );
}

$cur_rating = $is_new
	? Fictbase_Ratings::default_rating()
	: Fictbase_Ratings::story_rating( $story );
$cur_warnings = $is_new ? [] : Fictbase_Ratings::story_warnings( $story );

// A warning the writer typed themselves is not in the suggested list, so it
// gets no checkbox. Those go back into the free-text box rather than being
// silently dropped the next time the story is saved. Compared case-insensitively
// so a re-typed "self-harm" does not come back as a duplicate of the checkbox.
$fb_suggested   = Fictbase_Ratings::suggested();
$fb_suggested_k = array_map( 'strtolower', $fb_suggested );
$cur_custom     = [];
foreach ( $cur_warnings as $fb_w ) {
	if ( ! in_array( strtolower( $fb_w ), $fb_suggested_k, true ) ) {
		$cur_custom[] = $fb_w;
	}
}

$statuses = [
	'draft'     => [ 'label' => __( 'Draft',     'fictbase' ), 'icon' => '✏️',  'desc' => __( 'Only you can see it',         'fictbase' ), 'color' => '#6b7280', 'bg' => '#f3f4f6' ],
	'ongoing'   => [ 'label' => __( 'Ongoing',   'fictbase' ), 'icon' => '🟢', 'desc' => __( 'Actively publishing chapters', 'fictbase' ), 'color' => '#16a34a', 'bg' => '#f0fdf4' ],
	'completed' => [ 'label' => __( 'Completed', 'fictbase' ), 'icon' => '🏁', 'desc' => __( 'Story is fully written',       'fictbase' ), 'color' => '#2563eb', 'bg' => '#eff6ff' ],
	'hiatus'    => [ 'label' => __( 'Hiatus',    'fictbase' ), 'icon' => '⏸️',  'desc' => __( 'Temporarily paused',          'fictbase' ), 'color' => '#d97706', 'bg' => '#fffbeb' ],
];
?>
<div class="wrap">
<h1 style="display:flex;align-items:center;gap:12px">
	<?php echo esc_html( $page_title ); ?>
	<?php if ( ! $is_new ) : ?>
		<a href="<?php echo esc_url( $chapters_url ); ?>" class="page-title-action" style="font-size:13px"><?php echo esc_html__( 'Manage Chapters →', 'fictbase' ); ?></a>
		<a href="<?php echo esc_url( home_url( '/story/' . $story->slug . '/' ) ); ?>" target="_blank" rel="noopener" class="page-title-action" style="font-size:13px">👁 <?php echo esc_html__( 'Preview Story ↗', 'fictbase' ); ?></a>
	<?php endif; ?>
</h1>
<?php if ( $saved ) : ?>
<div class="fb-notice fb-notice-success">
	<span>✅</span> <?php echo esc_html__( 'Story saved successfully!', 'fictbase' ); ?>
</div>
<?php endif; ?>
<?php if ( $error === 'title_required' ) : ?>
<div class="fb-notice fb-notice-error">
	<span>⚠️</span> <?php echo esc_html__( 'Please enter a story title before saving.', 'fictbase' ); ?>
</div>
<?php endif; ?>
<?php if ( $error === 'access_locked' ) : ?>
<div class="fb-notice fb-notice-error">
	<span>⚠️</span> <?php echo esc_html__( 'Selling chapters is not enabled on this site, so the reading access was left as it was. Everything else you changed was saved.', 'fictbase' ); ?>
</div>
<?php endif; ?>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="fb-story-form">
<input type="hidden" name="action"   value="fictbase_save_story">
<input type="hidden" name="story_id" value="<?php echo $is_new ? '' : absint( $story->id ); ?>">
<?php wp_nonce_field( 'fictbase_story_nonce' ); ?>

<div class="fb-story-wrap">
	<!-- Completion progress (JS-driven) -->
	<div class="fb-progress-wrap">
		<div class="fb-progress-label">
			<span><?php echo esc_html__( 'Story setup progress', 'fictbase' ); ?></span>
			<span id="fb-progress-pct">0%</span>
		</div>
		<div class="fb-progress-bar"><div class="fb-progress-fill" id="fb-progress-fill" style="width:0%"></div></div>
	</div>

	<div class="fb-story-layout">

		<!-- ── Left column ── -->
		<div>

			<!-- Title -->
			<div class="fb-card">
				<p class="fb-card-title"><?php echo esc_html__( '📝 Story Details', 'fictbase' ); ?></p>

				<div class="fb-field">
					<label class="fb-label" for="fb-title">
						<?php echo esc_html__( 'Story Title', 'fictbase' ); ?><span class="req">*</span>
					</label>
					<input type="text" id="fb-title" name="title" class="fb-input"
						value="<?php echo esc_attr( $cur_title ); ?>"
						placeholder="<?php echo esc_attr__( 'e.g. The Last Kingdom of Aethon…', 'fictbase' ); ?>"
						maxlength="160" required>
					<span class="fb-char-count"><span id="fb-title-count"><?php echo absint( strlen( $cur_title ) ); ?></span>/160</span>
					<p class="fb-hint"><?php echo esc_html__( 'Make it memorable. This is the first thing readers see — a strong title earns the click.', 'fictbase' ); ?></p>
				</div>

				<div class="fb-field">
					<label class="fb-label" for="fb_description">
						<?php echo esc_html__( 'Description / Blurb', 'fictbase' ); ?>
					</label>
					<p class="fb-hint" style="margin-bottom:10px"><?php echo esc_html__( 'Hook readers in 2–3 sentences. Think of the back-of-book blurb — hint at conflict, intrigue, or emotion without spoiling.', 'fictbase' ); ?></p>
					<?php
					wp_editor(
						$is_new ? '' : wp_kses_post( $story->description ),
						'fb_description',
						[
							'textarea_name' => 'description',
							'textarea_rows' => 7,
							'media_buttons' => false,
							'teeny'         => true,
						]
					);
					?>
				</div>
			</div>

			<!-- Genre -->
			<div class="fb-card">
				<p class="fb-card-title"><?php echo esc_html__( '🎭 Genre', 'fictbase' ); ?></p>
				<p class="fb-hint" style="margin:-8px 0 16px"><?php echo esc_html__( 'Pick the genre that best fits your story. Readers use this to discover work they love.', 'fictbase' ); ?></p>
				<div class="fb-genre-grid">
					<?php foreach ( $genres as $g ) :
						$icon = $genre_icons[ $g ] ?? '📚';
					?>
					<div class="fb-genre-item">
						<input type="radio" id="fb-genre-<?php echo esc_attr( sanitize_title( $g ) ); ?>"
							name="genre" value="<?php echo esc_attr( $g ); ?>"
							<?php checked( $cur_genre, $g ); ?>>
						<label class="fb-genre-label" for="fb-genre-<?php echo esc_attr( sanitize_title( $g ) ); ?>">
							<span class="icon"><?php echo esc_html( $icon ); ?></span>
							<?php echo esc_html( $g ); ?>
						</label>
					</div>
					<?php endforeach; ?>
				</div>
			</div>

			<!-- Tags -->
			<div class="fb-card">
				<p class="fb-card-title"><?php echo esc_html__( '🏷️ Tags', 'fictbase' ); ?></p>
				<p class="fb-hint" style="margin:-8px 0 16px"><?php
					/* translators: %d: the maximum number of tags allowed on one story */
					printf( esc_html__( 'Separate with commas. Each tag gets its own page that readers and search engines can find, so use the words someone would actually search for. Up to %d.', 'fictbase' ), absint( Fictbase_Tag::MAX_PER_STORY ) );
				?></p>

				<?php
				// Same marker rule as the ratings card below: an empty field
				// has to mean "remove every tag", so the save handler needs to
				// know the form carried the field at all.
				?>
				<input type="hidden" name="fb_tags_present" value="1">

				<div class="fb-field">
					<label class="fb-label" for="fb-tags"><?php echo esc_html__( 'Tags', 'fictbase' ); ?></label>
					<input type="text" id="fb-tags" name="tags" class="fb-input"
						value="<?php echo esc_attr( $cur_tags ); ?>"
						placeholder="<?php echo esc_attr__( 'enemies to lovers, slow burn, found family', 'fictbase' ); ?>">
				</div>

				<?php if ( $all_tags ) : ?>
				<div class="fb-tag-suggest">
					<span class="fb-tag-suggest__label"><?php echo esc_html__( 'Already used:', 'fictbase' ); ?></span>
					<?php foreach ( array_slice( $all_tags, 0, 24 ) as $fb_t ) : ?>
					<button type="button" class="fb-tag-chip" data-fb-tag="<?php echo esc_attr( $fb_t->name ); ?>">
						<?php echo esc_html( $fb_t->name ); ?>
						<span class="fb-tag-chip__count"><?php echo absint( $fb_t->story_count ); ?></span>
					</button>
					<?php endforeach; ?>
				</div>
				<?php endif; ?>
			</div>

			<!-- Status -->
			<div class="fb-card">
				<p class="fb-card-title"><?php echo esc_html__( '📡 Publication Status', 'fictbase' ); ?></p>
				<p class="fb-hint" style="margin:-8px 0 16px"><?php echo esc_html__( 'Let readers know where you are in the writing journey.', 'fictbase' ); ?></p>
				<div class="fb-status-grid">
					<?php foreach ( $statuses as $val => $info ) : ?>
					<div class="fb-status-item">
						<input type="radio" id="fb-status-<?php echo esc_attr( $val ); ?>"
							name="story_status" value="<?php echo esc_attr( $val ); ?>"
							<?php checked( $cur_status, $val ); ?>>
						<?php
						// Set unconditionally as custom properties and let CSS apply them on
						// :checked. This used to print the colours inline only on the selected
						// option, via `selected( ... ) ? print( ... )` -- but selected() echoes
						// by default, so it emitted ` selected="selected"` *inside* the style
						// attribute, closing it early. The markup was malformed and the colour
						// never applied. Doing it in CSS also means the highlight follows a
						// click immediately instead of waiting for a save and reload.
						?>
						<label class="fb-status-label" for="fb-status-<?php echo esc_attr( $val ); ?>"
							style="--fb-status-color:<?php echo esc_attr( $info['color'] ); ?>;--fb-status-bg:<?php echo esc_attr( $info['bg'] ); ?>;">
							<span class="fb-status-icon"><?php echo esc_html( $info['icon'] ); ?></span>
							<span class="fb-status-text">
								<strong><?php echo esc_html( $info['label'] ); ?></strong>
								<span><?php echo esc_html( $info['desc'] ); ?></span>
							</span>
						</label>
					</div>
					<?php endforeach; ?>
				</div>
			</div>

			<!-- Author -->
			<?php if ( $can_set_author ) : ?>
			<div class="fb-card">
				<p class="fb-card-title"><?php echo esc_html__( '✍️ Author', 'fictbase' ); ?></p>
				<p class="fb-hint" style="margin:-8px 0 16px"><?php echo esc_html__( 'Whose name appears on this story and in its RSS feed. Pick the person who actually wrote or edited it rather than leaving it on the account that happened to create the row.', 'fictbase' ); ?></p>

				<?php
				// Marker, for the same reason as the cards below: the importer
				// and the REST API also reach Fictbase_Story::update(), and
				// neither posts this field.
				?>
				<input type="hidden" name="fb_author_present" value="1">

				<div class="fb-field">
					<label class="fb-label" for="fb-author"><?php echo esc_html__( 'Attributed to', 'fictbase' ); ?></label>
					<select name="wp_author_id" id="fb-author" style="width:100%;max-width:420px;padding:8px">
						<?php foreach ( $author_choices as $fb_user ) : ?>
						<option value="<?php echo absint( $fb_user->ID ); ?>" <?php selected( $cur_author, (int) $fb_user->ID ); ?>>
							<?php
							printf(
								/* translators: 1: user display name 2: user login */
								esc_html__( '%1$s (%2$s)', 'fictbase' ),
								esc_html( $fb_user->display_name ),
								esc_html( $fb_user->user_login )
							);
							?>
						</option>
						<?php endforeach; ?>
					</select>
					<p class="fb-hint">
						<?php echo esc_html__( 'Anyone who can write on this site can be credited, including an Editor. Changing this also moves who may edit the story and its chapters, so an administrator is the only role that can set it.', 'fictbase' ); ?>
					</p>
				</div>
			</div>
			<?php endif; ?>

			<!-- Rating and content warnings -->
			<div class="fb-card">
				<p class="fb-card-title"><?php echo esc_html__( '⚠️ Rating &amp; Content Warnings', 'fictbase' ); ?></p>
				<p class="fb-hint" style="margin:-8px 0 16px"><?php echo esc_html__( 'Tell readers what they are walking into. This labels the story on its page and in search — it does not hide anything from anyone.', 'fictbase' ); ?></p>

				<?php
				// One marker for the whole card, so the save handler can tell
				// "the writer cleared every warning" from "this form never
				// carried the field". Without it, an importer or an older form
				// posting without this section would wipe the warnings off
				// every story it touched.
				?>
				<input type="hidden" name="fb_ratings_present" value="1">

				<div class="fb-field">
					<label class="fb-label"><?php echo esc_html__( 'Content Rating', 'fictbase' ); ?></label>
					<div class="fb-status-grid">
						<?php foreach ( Fictbase_Ratings::options() as $fb_val => $fb_label ) : ?>
						<div class="fb-status-item">
							<input type="radio" id="fb-rating-<?php echo esc_attr( $fb_val ); ?>"
								name="content_rating" value="<?php echo esc_attr( $fb_val ); ?>"
								<?php checked( $cur_rating, $fb_val ); ?>>
							<label class="fb-status-label" for="fb-rating-<?php echo esc_attr( $fb_val ); ?>">
								<span class="fb-status-icon"><?php echo esc_html( Fictbase_Ratings::icon( $fb_val ) ); ?></span>
								<span class="fb-status-text">
									<strong><?php echo esc_html( $fb_label ); ?></strong>
									<span><?php echo esc_html( Fictbase_Ratings::description( $fb_val ) ); ?></span>
								</span>
							</label>
						</div>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="fb-field" style="margin-top:18px">
					<label class="fb-label"><?php echo esc_html__( 'Content Warnings', 'fictbase' ); ?></label>
					<p class="fb-hint" style="margin-bottom:10px"><?php echo esc_html__( 'Optional. Tick anything that appears in this story. Readers see these above the blurb and before chapter one.', 'fictbase' ); ?></p>
					<div class="fb-warn-grid">
						<?php foreach ( $fb_suggested as $fb_i => $fb_warning ) : ?>
						<div class="fb-warn-item">
							<input type="checkbox" id="fb-warn-<?php echo absint( $fb_i ); ?>"
								name="content_warnings[]" value="<?php echo esc_attr( $fb_warning ); ?>"
								<?php checked( in_array( strtolower( $fb_warning ), array_map( 'strtolower', $cur_warnings ), true ) ); ?>>
							<label class="fb-warn-label" for="fb-warn-<?php echo absint( $fb_i ); ?>">
								<?php echo esc_html( $fb_warning ); ?>
							</label>
						</div>
						<?php endforeach; ?>
					</div>
					<label class="fb-label" for="fb-warn-custom" style="margin-top:14px;display:block">
						<?php echo esc_html__( 'Anything else', 'fictbase' ); ?>
					</label>
					<input type="text" id="fb-warn-custom" name="content_warnings_custom" class="fb-input"
						value="<?php echo esc_attr( implode( ', ', $cur_custom ) ); ?>"
						placeholder="<?php echo esc_attr__( 'Separate with commas', 'fictbase' ); ?>">
				</div>
			</div>

			<!-- Comments -->
			<div class="fb-card">
				<p class="fb-card-title"><?php echo esc_html__( '💬 Comments', 'fictbase' ); ?></p>
				<?php
				// The marker, for the same reason as the ratings and tags cards
				// above: 'inherit' is a real choice, so a form that never
				// carried the field must not be read as one.
				?>
				<input type="hidden" name="fb_comments_present" value="1">
				<select id="fb-story-comments" name="comments_enabled" style="width:100%;max-width:420px;padding:8px">
					<?php
					$fb_default_label = Fictbase_Comments::enabled_globally()
						? __( 'Use the site setting (currently on)', 'fictbase' )
						: __( 'Use the site setting (currently off)', 'fictbase' );

					foreach ( [
						Fictbase_Comments::SETTING_INHERIT => $fb_default_label,
						Fictbase_Comments::SETTING_OPEN    => __( 'On for this story', 'fictbase' ),
						Fictbase_Comments::SETTING_CLOSED  => __( 'Off for this story', 'fictbase' ),
					] as $fb_value => $fb_label ) : ?>
					<option value="<?php echo esc_attr( $fb_value ); ?>" <?php selected( $cur_comments, $fb_value ); ?>>
						<?php echo esc_html( $fb_label ); ?>
					</option>
					<?php endforeach; ?>
				</select>
				<p class="fb-hint" style="margin-top:10px">
					<?php echo esc_html__( 'Turning comments off keeps the conversation that is already there — it just stops new replies.', 'fictbase' ); ?>
				</p>
			</div>

			<!-- Who can read it -->
			<?php if ( $is_pro ) : ?>
			<div class="fb-card">
				<p class="fb-card-title"><?php echo esc_html__( '🔒 Who Can Read It', 'fictbase' ); ?> <span class="fb-pro-badge">PRO</span></p>
				<p class="fb-hint" style="margin:-8px 0 16px"><?php echo esc_html__( 'This sets the default for every chapter. Any single chapter can override it, which is how you leave the first few free inside a locked story.', 'fictbase' ); ?></p>
				<select id="fb-story-access" name="access_level" style="width:100%;max-width:420px;padding:8px">
					<?php foreach ( Fictbase_Access::options( false, $cur_access ) as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $cur_access, $value ); ?>>
						<?php echo esc_html( $label ); ?>
					</option>
					<?php endforeach; ?>
					<?php
					// Levels an add-on wants shown but not picked. Disabled here and
					// refused again on save, so forcing one open in devtools buys
					// nothing.
					foreach ( Fictbase_Access::locked_options( false, $cur_access ) as $locked_value => $locked_label ) :
					?>
					<option value="<?php echo esc_attr( $locked_value ); ?>" disabled><?php echo esc_html( $locked_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php do_action( 'fictbase_after_access_field', 'story' ); ?>

				<?php
				// Prices only render where the site can actually sell. A writer
				// on Pro rather than Author must not be shown a price field
				// that can never become a checkout button.
				if ( Fictbase_Access::selling_enabled() ) :
					// And only while the story is actually paid. A price typed against
					// a public story sits in the row doing nothing until someone flips
					// the level, and then it applies without anyone re-reading it.
					$fb_show_prices = ( Fictbase_Access::LEVEL_PAID === $cur_access );
				?>
				<div data-fb-price-block data-fb-access="fb-story-access"<?php echo $fb_show_prices ? '' : ' style="display:none"'; ?>>
				<hr style="margin:20px 0;border:0;border-top:1px solid #e4e4e7">

				<?php
				$fb_price = [
					'id'          => 'fb-story-price',
					'name'        => 'price_cents',
					'label'       => __( 'Whole-story bundle', 'fictbase' ),
					'hint'        => __( 'One payment unlocks every paid chapter, including ones you have not written yet. Leave empty to sell chapters individually only.', 'fictbase' ),
					'cents'       => (int) ( $story->price_cents ?? 0 ),
					'placeholder' => __( 'none', 'fictbase' ),
				];
				include FICTBASE_PLUGIN_DIR . 'admin/views/partials/price-field.php';

				$fb_price = [
					'id'          => 'fb-story-chapter-price',
					'name'        => 'chapter_price_cents',
					'label'       => __( 'Default price per chapter', 'fictbase' ),
					'hint'        => __( 'Every paid chapter in this story costs this, unless the chapter sets its own. This is how you avoid typing a price three hundred times.', 'fictbase' ),
					'cents'       => (int) ( $story->chapter_price_cents ?? 0 ),
					'placeholder' => __( 'none', 'fictbase' ),
				];
				include FICTBASE_PLUGIN_DIR . 'admin/views/partials/price-field.php';
				?>
				</div>
				<?php endif; ?>
			</div>
			<?php endif; ?>

			<!-- Submit -->
			<div class="fb-card" style="padding:20px 28px">
				<div class="fb-submit-area">
					<button type="submit" class="fb-btn-primary">
						<span><?php echo $is_new ? '🚀' : '💾'; ?></span>
						<?php echo esc_html( $is_new ? __( 'Create Story', 'fictbase' ) : __( 'Save Changes', 'fictbase' ) ); ?>
					</button>
					<a href="<?php echo esc_url( $back_url ); ?>" class="fb-btn-secondary">
						<?php echo esc_html__( '← Back to Stories', 'fictbase' ); ?>
					</a>
					<?php if ( ! $is_new ) : ?>
					<a href="<?php echo esc_url( $chapters_url ); ?>" class="fb-chapters-btn">
						📚 <?php echo esc_html__( 'Manage Chapters', 'fictbase' ); ?>
					</a>
					<a href="<?php echo esc_url( home_url( '/story/' . $story->slug . '/' ) ); ?>" target="_blank" rel="noopener"
						class="fb-chapters-btn" style="border-color:#71717a;color:#71717a">
						👁 <?php echo esc_html__( 'Preview', 'fictbase' ); ?>
					</a>
					<?php endif; ?>
				</div>
			</div>
		</div><!-- /left -->

		<!-- ── Right column (sidebar) ── -->
		<div>

			<!-- Cover image -->
			<div class="fb-card">
				<p class="fb-card-title"><?php echo esc_html__( '🖼️ Cover Image', 'fictbase' ); ?></p>
				<div class="fb-cover-drop <?php echo $cur_cover ? 'has-image' : ''; ?>" id="fb-cover-drop">
					<?php if ( $cur_cover ) : ?>
						<img src="<?php echo esc_url( $cur_cover ); ?>" id="fb-cover-preview" alt="">
					<?php else : ?>
						<div class="fb-cover-placeholder" id="fb-cover-placeholder">
							<span>🖼️</span>
							<p><?php echo esc_html__( 'No cover yet', 'fictbase' ); ?></p>
							<p style="font-size:11px;margin-top:4px;color:#c4c4c4"><?php echo esc_html__( 'Recommended: 400 × 600 px', 'fictbase' ); ?></p>
						</div>
						<img src="" id="fb-cover-preview" alt="" style="display:none;width:100%;height:100%;object-fit:cover">
					<?php endif; ?>
				</div>
				<input type="url" id="fb-cover" name="cover_image_url"
					value="<?php echo esc_attr( $cur_cover ); ?>"
					placeholder="https://…" class="fb-input" style="margin-top:10px;font-size:12px">
				<div class="fb-cover-actions">
					<button type="button" class="fb-cover-btn primary fb-media-picker" data-target="fb-cover">
						📁 <?php echo esc_html__( 'Choose from Media', 'fictbase' ); ?>
					</button>
				</div>
				<p class="fb-hint" style="margin-top:10px">
					<strong style="color:#c4c4c4"><?php echo esc_html__( 'Recommended size: 400 × 600 px (2:3 portrait ratio)', 'fictbase' ); ?></strong><br>
					<?php echo esc_html__( 'A square or landscape image will be cropped to fit the portrait box. For best results use any size at 2:3 ratio — e.g. 400×600, 600×900, or 800×1200 px.', 'fictbase' ); ?>
				</p>
			</div>

			<!-- Tips -->
			<div class="fb-card">
				<p class="fb-card-title"><?php echo esc_html__( '💡 Writing Tips', 'fictbase' ); ?></p>
				<div class="fb-tip">
					<span class="fb-tip-icon">✍️</span>
					<div class="fb-tip-text">
						<strong><?php echo esc_html__( 'Title first, genre second', 'fictbase' ); ?></strong>
						<?php echo esc_html__( 'Write the title that excites you, then pick the genre that fits — not the other way around.', 'fictbase' ); ?>
					</div>
				</div>
				<div class="fb-tip">
					<span class="fb-tip-icon">🪝</span>
					<div class="fb-tip-text">
						<strong><?php echo esc_html__( 'The blurb is a hook, not a summary', 'fictbase' ); ?></strong>
						<?php echo esc_html__( 'End your description on a question or tension. Give readers a reason to click Chapter 1.', 'fictbase' ); ?>
					</div>
				</div>
				<div class="fb-tip">
					<span class="fb-tip-icon">🟢</span>
					<div class="fb-tip-text">
						<strong><?php echo esc_html__( 'Start as "Ongoing"', 'fictbase' ); ?></strong>
						<?php echo esc_html__( 'Readers follow ongoing stories more than completed ones — they want the journey, not just the destination.', 'fictbase' ); ?>
					</div>
				</div>
				<div class="fb-tip">
					<span class="fb-tip-icon">📅</span>
					<div class="fb-tip-text">
						<strong><?php echo esc_html__( 'Publish on a schedule', 'fictbase' ); ?></strong>
						<?php echo esc_html__( 'Even one chapter a week builds a loyal audience. Use Pro drip scheduling to automate releases.', 'fictbase' ); ?>
					</div>
				</div>
			</div>

		</div><!-- /sidebar -->

	</div><!-- /layout -->
</div><!-- /wrap -->
</form>

<script>
// Clicking a chip adds that tag to the field, or removes it if it is already
// there. Compared on the sanitised name, so "Slow Burn" does not get added a
// second time next to "slow burn".
( function () {
	var input = document.getElementById( 'fb-tags' );
	if ( ! input ) { return; }

	function norm( s ) { return s.trim().toLowerCase().replace( /\s+/g, ' ' ); }
	function list() {
		return input.value.split( ',' ).map( function ( s ) { return s.trim(); } )
			.filter( function ( s ) { return s !== ''; } );
	}

	document.querySelectorAll( '.fb-tag-chip' ).forEach( function ( chip ) {
		chip.addEventListener( 'click', function () {
			var name  = chip.getAttribute( 'data-fb-tag' );
			var items = list();
			var at    = items.findIndex( function ( s ) { return norm( s ) === norm( name ); } );
			if ( at === -1 ) { items.push( name ); } else { items.splice( at, 1 ); }
			input.value = items.join( ', ' );
			chip.classList.toggle( 'is-on', at === -1 );
			input.focus();
		} );

		// Reflect what is already in the field on load.
		if ( list().some( function ( s ) { return norm( s ) === norm( chip.getAttribute( 'data-fb-tag' ) ); } ) ) {
			chip.classList.add( 'is-on' );
		}
	} );
} )();
</script>
</div>
