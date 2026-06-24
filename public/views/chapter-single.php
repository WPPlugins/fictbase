<?php if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Variables provided by Fictbase_Public::handle_reader_template() before include.
 *
 * @var object      $story
 * @var object      $chapter
 * @var object|null $prev
 * @var object|null $next
 */

$read_mins = max( 1, (int) ceil( $chapter->word_count / 200 ) );
$story_url = home_url( '/story/' . $story->slug . '/' );
$prev_url  = $prev ? home_url( '/story/' . $story->slug . '/chapter/' . $prev->chapter_number . '/' ) : '';
$next_url  = $next ? home_url( '/story/' . $story->slug . '/chapter/' . $next->chapter_number . '/' ) : '';
$author    = get_userdata( $story->wp_author_id );
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo esc_html( $chapter->title ); ?> — <?php echo esc_html( $story->title ); ?></title>
	<?php wp_head(); ?>
</head>
<body class="fictbase-reader-page">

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
			<?php
			/* translators: %d: chapter number */
			printf( esc_html__( 'Chapter %d', 'fictbase' ), absint( $chapter->chapter_number ) ); ?>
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
		/* translators: 1: chapter number, 2: chapter title */
		[ 'label' => sprintf( __( 'Ch.%1$d: %2$s', 'fictbase' ), absint( $chapter->chapter_number ), $chapter->title ), 'url' => '' ],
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
	// Pro plugin hooks here to add "Previously On" recap, premium gate, etc.
	do_action( 'fictbase_before_chapter_content', $chapter, $story );
	?>

	<!-- Chapter content -->
	<main id="fb-reader-content" class="fb-reader-content entry-content" data-chapter-id="<?php echo absint( $chapter->id ); ?>">
	<?php if ( ! empty( $chapter->is_premium ) && ! is_user_logged_in() ) : ?>
		<?php
		$teaser_words = 200;
		$plain        = wp_strip_all_tags( $chapter->content );
		$teaser_text  = wp_trim_words( $plain, $teaser_words, '' );
		$login_url    = wp_login_url( home_url( '/story/' . $story->slug . '/chapter/' . $chapter->chapter_number . '/' ) );
		?>
		<div class="fb-premium-teaser">
			<?php echo wp_kses_post( wpautop( $teaser_text ) ); ?>
		</div>
		<div class="fb-premium-gate">
			<svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" viewBox="0 0 24 24" fill="none"
				stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
				<rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
				<path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
			</svg>
			<h2><?php echo esc_html__( 'Premium Chapter', 'fictbase' ); ?></h2>
			<p><?php echo esc_html__( 'This chapter is for subscribers only. Log in to continue reading.', 'fictbase' ); ?></p>
			<div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap">
				<a href="<?php echo esc_url( $login_url ); ?>" class="fb-btn fb-btn--primary fb-btn--lg">
					<?php echo esc_html__( 'Log in to read', 'fictbase' ); ?>
				</a>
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
		<?php if ( $author ) : ?>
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

</div><!-- #fb-reader -->

<?php wp_footer(); ?>
</body>
</html>
