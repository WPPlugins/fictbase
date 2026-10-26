<?php if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Variables provided by caller before include.
 *
 * @var object      $story
 * @var object|null $bookmark
 */
if ( empty( $story ) ) {
	echo '<p>' . esc_html__( 'Story not found.', 'fictbase' ) . '</p>';
	return;
}
/**
 * The seam an age-gate add-on hooks.
 *
 * Free labels; it never hides. An add-on that enforces the label returns true
 * here and renders its own interstitial on `fictbase_content_gate_render`,
 * and this view stops -- `return`, not a CSS overlay, so the prose is never in
 * the response at all. Same argument as Fictbase_Access::redact(): what is not
 * in the output cannot be leaked by a template, a cache or a view-source.
 */
if ( apply_filters( 'fictbase_content_gate', false, $story, null ) ) {
	do_action( 'fictbase_content_gate_render', $story, null );
	return;
}

$bookmark   = isset( $bookmark ) ? $bookmark : null;
$story_tags = Fictbase_Tag::for_story( (int) $story->id );
$chapters   = Fictbase_Chapter::get_by_story( $story->id, true );
$first_url = $chapters
	? home_url( '/story/' . $story->slug . '/chapter/1/' )
	: '';
$continue_url = $bookmark
	? home_url( '/story/' . $story->slug . '/chapter/' . $bookmark->chapter_number . '/' )
	: '';

// Sign-up is double opt-in, so a form post ends in "check your email"
// ($sub_pending) and the list only grows when the link is clicked
// ($confirmed). $subscribed is the old one-step flag, kept separate on
// purpose: Pro sets it only in versions that subscribe in one step and send
// no confirmation email, so it must never show the "check your email"
// message -- there would be no email to check. It also covers a link already
// sitting in someone's history.
$sub_pending   = isset( $_GET['fb_sub_pending'] );   // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$confirmed     = isset( $_GET['fb_confirmed'] );     // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$confirm_error = isset( $_GET['fb_confirm_error'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$subscribed    = isset( $_GET['fb_subscribed'] );    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$sub_error     = isset( $_GET['fb_sub_error'] );     // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$unsubbed      = isset( $_GET['fb_unsubbed'] );      // phpcs:ignore WordPress.Security.NonceVerification.Recommended

// FICTBASE > Settings > Email Notifications. A site that would rather hold no
// reader email addresses at all switches this off; readers keep the RSS link.
$follow_form = Fictbase_License::is_pro_active() && ! empty( Fictbase_Public::get_settings()['email_subscribe'] );

$chapter_count = count( $chapters );
$read_time_total = 0;
foreach ( $chapters as $ch ) {
	$read_time_total += max( 1, (int) ceil( $ch->word_count / 200 ) );
}
?>

<div class="fictbase-story-page <?php echo esc_attr( $theme_class ?? 'fb-theme-light' ); ?>">

	<?php
	$crumbs = [
		[ 'label' => __( 'Home', 'fictbase' ),    'url' => home_url( '/' ) ],
		[ 'label' => __( 'Stories', 'fictbase' ), 'url' => home_url( '/stories/' ) ],
		[ 'label' => $story->title,               'url' => '' ],
	];
	include FICTBASE_PLUGIN_DIR . 'public/views/partials/breadcrumb.php';
	?>

	<!-- Hero card: cover + info -->
	<div class="fb-story-hero">

		<?php if ( $story->cover_image_url ) : ?>
		<div class="fb-story-cover">
			<img src="<?php echo esc_url( $story->cover_image_url ); ?>"
				alt="<?php echo esc_attr( $story->title ); ?>"
				style="width:200px;height:300px;object-fit:cover;border-radius:12px;display:block;max-width:none;flex-shrink:0;">
		</div>
		<?php endif; ?>

		<div class="fb-story-info">

			<?php if ( $story->genre ) : ?>
			<div class="fb-story-genre-row">
				<span class="fb-badge"><?php echo esc_html( $story->genre ); ?></span>
				<span class="fb-badge fb-badge--<?php echo esc_attr( $story->story_status ); ?>">
					<?php echo esc_html( ucfirst( $story->story_status ) ); ?>
				</span>
			</div>
			<?php endif; ?>

			<h1 class="fb-story-title"><?php echo esc_html( $story->title ); ?></h1>

			<div class="fb-story-stats">
				<?php if ( $chapter_count ) : ?>
				<span><?php
				/* translators: %d: number of chapters in the story */
				printf( esc_html( _n( '%d chapter', '%d chapters', absint( $chapter_count ), 'fictbase' ) ), absint( $chapter_count ) ); ?></span>
				<?php if ( $read_time_total ) : ?>
				<span class="fb-story-stats__sep">·</span>
				<span><?php
				/* translators: %d: estimated total read time in minutes */
				printf( esc_html__( '%d min total read', 'fictbase' ), absint( $read_time_total ) ); ?></span>
				<?php endif; ?>
				<?php endif; ?>
			</div>

			<?php
			$fb_advisory_story   = $story;
			$fb_advisory_compact = false;
			include FICTBASE_PLUGIN_DIR . 'public/views/partials/content-advisory.php';
			?>

			<?php if ( $story->description ) : ?>
			<div class="fb-story-description">
				<?php echo wp_kses_post( $story->description ); ?>
			</div>
			<?php endif; ?>

			<?php if ( $story_tags ) : ?>
			<div class="fb-story-tags">
				<?php foreach ( $story_tags as $fb_tag ) : ?>
				<a class="fb-tag-chip" href="<?php echo esc_url( Fictbase_Tag::url( $fb_tag->slug ) ); ?>"
					rel="tag"><?php echo esc_html( $fb_tag->name ); ?></a>
				<?php endforeach; ?>
			</div>
			<?php endif; ?>

			<?php
			/**
			 * Fires after a story's tags, whether or not it has any.
			 *
			 * The seam a related-stories add-on hooks: tags are the only
			 * signal in the free plugin that says two stories are alike, and
			 * this is the point in the page where a reader is already
			 * deciding what to read next.
			 *
			 * @param object   $story
			 * @param object[] $story_tags
			 */
			do_action( 'fictbase_after_story_tags', $story, $story_tags );
			?>

			<div class="fb-story-actions">
				<?php if ( $continue_url ) : ?>
				<a href="<?php echo esc_url( $continue_url ); ?>" class="fb-btn fb-btn--primary fb-btn--lg">
					▶&nbsp;<?php printf(
						/* translators: %d: chapter number to continue reading from */
						esc_html__( 'Continue — Ch.%d', 'fictbase' ),
						absint( $bookmark->chapter_number )
					); ?>
				</a>
				<?php if ( $first_url ) : ?>
				<a href="<?php echo esc_url( $first_url ); ?>" class="fb-btn fb-btn--outline">
					<?php echo esc_html__( 'Start from beginning', 'fictbase' ); ?>
				</a>
				<?php endif; ?>
				<?php elseif ( $first_url ) : ?>
				<a id="fb-start-btn" href="<?php echo esc_url( $first_url ); ?>" class="fb-btn fb-btn--primary fb-btn--lg">
					▶&nbsp;<?php echo esc_html__( 'Start Reading', 'fictbase' ); ?>
				</a>
				<?php endif; ?>
				<div id="fb-ls-inject"
					data-story-id="<?php echo absint( $story->id ); ?>"
					data-story-slug="<?php echo esc_attr( $story->slug ); ?>"
					style="display:none"></div>
			</div>

		</div>
	</div><!-- /hero -->

	<?php if ( $chapters ) : ?>
	<div class="fb-chapter-section">
		<p class="fb-chapter-section__heading">
			<?php echo esc_html__( 'Chapters', 'fictbase' ); ?>
			<?php
			// Only for a story a feed actually exists for. An author previewing
			// a draft can see this page; the feed would 404 for them.
			if ( in_array( $story->story_status, Fictbase_Story::public_statuses(), true ) ) :
			?>
			<a class="fb-feed-link" href="<?php echo esc_url( Fictbase_Feed::story_url( $story->slug ) ); ?>"
				title="<?php echo esc_attr__( 'Follow this story in any RSS reader', 'fictbase' ); ?>">
				<?php echo esc_html__( 'RSS', 'fictbase' ); ?>
			</a>
			<?php endif; ?>
		</p>
		<?php include FICTBASE_PLUGIN_DIR . 'public/views/chapter-list.php'; ?>
	</div>
	<?php endif; ?>

	<!-- Email follow widget — needs Pro (notifications) and the setting on.
	     The confirm and unsubscribe outcomes get through either way: someone
	     clicking a link in an old email is owed an answer even once the form
	     itself is gone. -->
	<?php if ( $follow_form || $unsubbed || $confirmed || $confirm_error ) : ?>
	<div class="fb-follow-widget">
		<?php if ( $confirmed ) : ?>
		<p class="fb-follow-widget__success">✓ <?php echo esc_html__( "You're subscribed! We'll email you when new chapters drop.", 'fictbase' ); ?></p>
		<?php elseif ( $unsubbed ) : ?>
		<p class="fb-follow-widget__success"><?php echo esc_html__( "You've been unsubscribed.", 'fictbase' ); ?></p>
		<?php elseif ( $sub_pending ) : ?>
		<p class="fb-follow-widget__success"><?php echo esc_html__( 'Almost there. Check your email and click the link to confirm. Nothing is sent until you do.', 'fictbase' ); ?></p>
		<?php elseif ( $subscribed ) : ?>
		<p class="fb-follow-widget__success">✓ <?php echo esc_html__( "You're subscribed! We'll email you when new chapters drop.", 'fictbase' ); ?></p>
		<?php elseif ( $follow_form ) : ?>
		<h3><?php echo esc_html__( 'Get notified when new chapters drop', 'fictbase' ); ?></h3>
		<p class="fb-follow-widget__sub"><?php echo esc_html__( 'No spam. One email per chapter. Unsubscribe any time.', 'fictbase' ); ?></p>
		<?php if ( $sub_error ) : ?>
		<p class="fb-follow-widget__error"><?php echo esc_html__( 'Invalid email address. Please try again.', 'fictbase' ); ?></p>
		<?php endif; ?>
		<?php if ( $confirm_error ) : ?>
		<p class="fb-follow-widget__error"><?php echo esc_html__( 'That confirmation link has expired or has already been used. Sign up again below.', 'fictbase' ); ?></p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fb-follow-form">
			<input type="hidden" name="action"   value="fictbase_subscribe">
			<input type="hidden" name="story_id" value="<?php echo absint( $story->id ); ?>">
			<?php wp_nonce_field( 'fictbase_subscribe_nonce' ); ?>
			<input type="email" name="subscriber_email" class="fb-follow-form__input"
				placeholder="<?php echo esc_attr__( 'your@email.com', 'fictbase' ); ?>" required>
			<button type="submit" class="fb-btn fb-btn--primary"><?php echo esc_html__( 'Follow', 'fictbase' ); ?></button>
		</form>
		<?php elseif ( $confirm_error ) : ?>
		<p class="fb-follow-widget__error"><?php echo esc_html__( 'That confirmation link has expired or has already been used.', 'fictbase' ); ?></p>
		<?php endif; ?>
	</div>
	<?php endif; ?>

</div>
