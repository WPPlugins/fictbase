<?php if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Variables provided by Fictbase_Public::handle_reader_template() before include.
 *
 * @var object      $story
 * @var object      $chapter Already through Fictbase_Access::redact(): when
 *                            fb_locked is true, `content` is the teaser and the
 *                            full body is not present on the object at all.
 * @var object|null $prev
 * @var object|null $next
 */

/**
 * The seam an age-gate add-on hooks.
 *
 * Free labels; it never hides. An add-on that enforces the label returns true
 * here and renders its own interstitial on `fictbase_content_gate_render`,
 * and this view stops -- `return`, not a CSS overlay, so the prose is never in
 * the response at all. Same argument as Fictbase_Access::redact(): what is not
 * in the output cannot be leaked by a template, a cache or a view-source.
 */
if ( apply_filters( 'fictbase_content_gate', false, $story, $chapter ) ) {
	do_action( 'fictbase_content_gate_render', $story, $chapter );
	return;
}

$read_mins = max( 1, (int) ceil( $chapter->word_count / 200 ) );
$story_url = home_url( '/story/' . $story->slug . '/' );
$prev_url  = $prev ? home_url( '/story/' . $story->slug . '/chapter/' . $prev->chapter_number . '/' ) : '';
$next_url  = $next ? home_url( '/story/' . $story->slug . '/chapter/' . $next->chapter_number . '/' ) : '';
$author    = get_userdata( $story->wp_author_id );

// FICTBASE > Settings > Page Layout. A site whose stories are all published
// under one house account gets no value from a box repeating that account's
// name under every chapter, so it can be switched off. On by default: this is
// what every site already shows.
$show_author_bio = ! empty( Fictbase_Public::get_settings()['show_author_bio'] );
?>
<div id="fb-reader" class="fb-reader fb-font-medium fb-width-medium fb-theme-light"
	data-story-id="<?php echo absint( $story->id ); ?>"
	data-chapter-id="<?php echo absint( $chapter->id ); ?>">

	<!-- Reading progress bar -->
	<div id="fb-progress-bar" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>

	<!-- Top nav -->
	<nav class="fb-reader-nav fb-reader-nav--top" aria-label="<?php echo esc_attr__( 'Chapter navigation', 'fictbase' ); ?>">
		<a href="<?php echo esc_url( $story_url ); ?>" class="fb-reader-nav__back">
			← <?php echo esc_html( $story->title ); ?>
		</a>
		<span class="fb-reader-nav__chapter">
			<?php if ( ! empty( $chapter->chapter_label ) ) {
				echo esc_html( $chapter->chapter_label );
			} else {
				/* translators: %d: chapter number */
				printf( esc_html__( 'Chapter %d', 'fictbase' ), absint( $chapter->chapter_number ) );
			} ?>
		</span>
		<div class="fb-reader-nav__tools">
			<?php
			// Pro plugin hooks here to add bookmark button and My Bookmarks link.
			do_action( 'fictbase_chapter_nav_tools', $chapter, $story );
			?>
		</div>
	</nav>

	<!-- Breadcrumb -->
	<?php
	$crumbs = [
		[ 'label' => __( 'Home', 'fictbase' ),    'url' => home_url( '/' ) ],
		[ 'label' => __( 'Stories', 'fictbase' ), 'url' => home_url( '/stories/' ) ],
		[ 'label' => $story->title,               'url' => $story_url ],
		[
			'label' => ! empty( $chapter->chapter_label )
				? $chapter->chapter_label . ': ' . $chapter->title
				/* translators: 1: chapter number, 2: chapter title */
				: sprintf( __( 'Ch.%1$d: %2$s', 'fictbase' ), absint( $chapter->chapter_number ), $chapter->title ),
			'url'   => '',
		],
	];
	include FICTBASE_PLUGIN_DIR . 'public/views/partials/breadcrumb.php';
	?>

	<!-- Chapter header -->
	<header class="fb-reader-header">
		<h1 class="fb-reader-title"><?php echo esc_html( $chapter->title ); ?></h1>
		<div class="fb-reader-meta">
			<?php if ( $chapter->word_count ) : ?>
			<span><?php echo number_format( absint( $chapter->word_count ) ); ?> <?php echo esc_html__( 'words', 'fictbase' ); ?></span>
			<span>·</span>
			<span><?php
			/* translators: %d: estimated chapter read time in minutes */
			printf( esc_html( _n( '%d min read', '%d min read', absint( $read_mins ), 'fictbase' ) ), absint( $read_mins ) ); ?></span>
			<?php endif; ?>
		</div>
	</header>

	<?php
	// The story's rating and warnings, compact -- a reader who arrived on a
	// deep link never saw the story page, so this is their only sight of it.
	$fb_advisory_story   = $story;
	$fb_advisory_compact = true;
	include FICTBASE_PLUGIN_DIR . 'public/views/partials/content-advisory.php';

	// Pro plugin hooks here to add "Previously On" recap, premium gate, etc.
	do_action( 'fictbase_before_chapter_content', $chapter, $story );
	?>

	<!-- Chapter content -->
	<main id="fb-reader-content" class="fb-reader-content entry-content" data-chapter-id="<?php echo absint( $chapter->id ); ?>">
	<?php if ( ! empty( $chapter->fb_locked ) ) : ?>
		<?php
		$this_url  = home_url( '/story/' . $story->slug . '/chapter/' . $chapter->chapter_number . '/' );
		$login_url = wp_login_url( $this_url );
		$paid      = ( $chapter->fb_lock_reason === Fictbase_Access::LEVEL_PAID );

		// A reader who has no account cannot be sold anything: the buy button
		// only renders for someone logged in. Sending them to a login form with
		// no way out of it is the one dead end on this page, so offer the way
		// out whenever the site is open for it.
		//
		// wp-login.php carries `redirect_to` through the register form and
		// honours it once the account exists, so the reader comes back to the
		// chapter they wanted rather than landing on wp-login.php with it lost.
		// The flag rides along in that URL because core adds nothing of its own
		// to say a registration just happened.
		$can_register = (bool) get_option( 'users_can_register' );
		$register_url = $can_register
			? add_query_arg(
				'redirect_to',
				add_query_arg( 'fb_registered', 1, $this_url ),
				wp_registration_url()
			)
			: '';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only, grants nothing.
		$just_registered = ! is_user_logged_in() && ! empty( $_GET['fb_registered'] );

		// Pro fills this with the unlock button once the Author tier exists.
		// Until then a paid chapter falls back to the login wall, which is the
		// honest next step anyway: there is no guest checkout.
		$unlock = apply_filters( 'fictbase_chapter_unlock_cta', '', $chapter, $story );

		// wp_kses_post() would strip the whole control: the post allowlist has
		// no form, input or button in it, because posts do not normally contain
		// one. A buy button does. So the allowlist is post tags plus exactly
		// the three elements a nonce-carrying form needs -- and nothing that
		// takes a src or a style.
		$unlock_tags = array_merge( wp_kses_allowed_html( 'post' ), [
			'form'   => [ 'action' => true, 'method' => true, 'class' => true ],
			'input'  => [ 'type' => true, 'name' => true, 'value' => true ],
			'button' => [ 'type' => true, 'class' => true, 'disabled' => true ],
		] );
		?>
		<div class="fb-premium-teaser">
			<?php echo wp_kses_post( wpautop( $chapter->content ) ); ?>
		</div>
		<div class="fb-premium-gate">
			<svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" viewBox="0 0 24 24" fill="none"
				stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
				<rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
				<path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
			</svg>
			<h2>
				<?php echo $paid
					? esc_html__( 'Paid Chapter', 'fictbase' )
					: esc_html__( 'Members Only', 'fictbase' ); ?>
			</h2>
			<p>
				<?php
				if ( $just_registered ) {
					// Core does not sign a new account in -- it emails a link to
					// set a password. Say that, or the reader reads "account
					// created" and cannot work out why they still cannot read.
					echo esc_html__( 'Account created. Check your email for a link to set your password, then log in to read this chapter.', 'fictbase' );
				} elseif ( $paid && is_user_logged_in() ) {
					echo esc_html__( 'This chapter has not been unlocked on your account.', 'fictbase' );
				} elseif ( $paid ) {
					echo esc_html__( 'This chapter is for sale. Log in to unlock it.', 'fictbase' );
				} else {
					echo esc_html__( 'This chapter is for members. Log in to continue reading.', 'fictbase' );
				}
				?>
			</p>
			<div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap">
				<?php if ( $unlock ) : ?>
					<?php echo wp_kses( $unlock, $unlock_tags ); ?>
				<?php elseif ( ! is_user_logged_in() ) : ?>
					<a href="<?php echo esc_url( $login_url ); ?>" class="fb-btn fb-btn--primary fb-btn--lg">
						<?php echo esc_html__( 'Log in to read', 'fictbase' ); ?>
					</a>
					<?php if ( $register_url && ! $just_registered ) : ?>
						<a href="<?php echo esc_url( $register_url ); ?>" class="fb-btn fb-btn--outline fb-btn--lg">
							<?php echo esc_html__( 'Create an account', 'fictbase' ); ?>
						</a>
					<?php endif; ?>
				<?php endif; ?>
				<a href="<?php echo esc_url( home_url( '/stories/' ) ); ?>" class="fb-btn fb-btn--outline fb-btn--lg">
					<?php echo esc_html__( 'Browse free stories', 'fictbase' ); ?>
				</a>
			</div>
		</div>
	<?php else : ?>
		<?php echo wp_kses_post( Fictbase_Chapter::format_content( $chapter->content ) ); ?>
	<?php endif; ?>
	</main>

	<?php
	// Pro plugin hooks here to add content after chapter (e.g. subscription form).
	do_action( 'fictbase_after_chapter_content', $chapter, $story );
	?>

	<!-- Prev / Next -->
	<footer class="fb-reader-footer">
		<nav class="fb-reader-chapnav" aria-label="<?php echo esc_attr__( 'Previous and next chapter', 'fictbase' ); ?>">
			<?php if ( $prev_url ) : ?>
			<a href="<?php echo esc_url( $prev_url ); ?>" class="fb-btn fb-chapnav__prev" rel="prev">
				← <?php echo esc_html( $prev->title ); ?>
			</a>
			<?php else : ?>
			<span class="fb-chapnav__placeholder"></span>
			<?php endif; ?>

			<a href="<?php echo esc_url( $story_url ); ?>" class="fb-chapnav__toc">
				<?php echo esc_html__( 'Table of Contents', 'fictbase' ); ?>
			</a>

			<?php if ( $next_url ) : ?>
			<a href="<?php echo esc_url( $next_url ); ?>" class="fb-btn fb-btn--primary fb-chapnav__next" rel="next">
				<?php echo esc_html( $next->title ); ?> →
			</a>
			<?php else : ?>
			<span class="fb-chapnav__end"><?php echo esc_html__( 'End of story', 'fictbase' ); ?></span>
			<?php endif; ?>
		</nav>

		<!-- Author bio -->
		<?php if ( $author && $show_author_bio ) : ?>
		<div class="fb-author-bio">
			<?php echo get_avatar( $author->ID, 64, '', esc_attr( $author->display_name ), [ 'class' => 'fb-author-bio__avatar' ] ); ?>
			<div class="fb-author-bio__text">
				<strong class="fb-author-bio__name"><?php echo esc_html( $author->display_name ); ?></strong>
				<?php if ( $author->description ) : ?>
				<p><?php echo esc_html( $author->description ); ?></p>
				<?php endif; ?>
			</div>
		</div>
		<?php endif; ?>
	</footer>

	<?php
	// Below the prev/next nav on purpose: a reader who finished the chapter
	// wants the next one first, and the discussion second.
	Fictbase_Comments::render( $chapter, $story );
	?>

</div><!-- #fb-reader -->
