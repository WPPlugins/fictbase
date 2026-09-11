<?php if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Stories listing virtual page — /stories/
 *
 * @var object[] $stories
 * @var string[] $genres
 * @var string   $genre    active genre filter
 * @var string   $status   active status filter
 * @var int      $paged
 * @var int      $pages    total pages
 * @var int      $total    total matching stories
 * @var int      $per_page
 */

$base_url = home_url( '/stories/' );

// Guarded: this view can be included more than once on a page that uses
// several shortcodes, and a bare declaration would fatal on the second pass.
if ( ! function_exists( 'fictbase_stories_filter_url' ) ) {
	function fictbase_stories_filter_url( $new_args, $base_url, $genre, $status, $paged ) {
		$args = array_filter( array_merge(
			[ 'genre' => $genre, 'status' => $status, 'paged' => $paged > 1 ? $paged : '' ],
			$new_args
		) );
		return $args ? add_query_arg( $args, $base_url ) : $base_url;
	}
}
?>

<div class="fictbase-stories-page <?php echo esc_attr( $theme_class ); ?>">

	<?php
	$crumbs = [
		[ 'label' => __( 'Home', 'fictbase' ),    'url' => home_url( '/' ) ],
		[ 'label' => __( 'Stories', 'fictbase' ), 'url' => '' ],
	];
	include FICTBASE_PLUGIN_DIR . 'public/views/partials/breadcrumb.php';
	?>

	<div class="fb-archive-header">
		<h1 class="fb-archive-title"><?php echo esc_html__( 'Stories', 'fictbase' ); ?></h1>
		<?php if ( $total > 0 ) : ?>
		<p class="fb-archive-count">
			<?php
			/* translators: %d: total number of stories in the archive */
			$fb_story_count_str = _n( '%d story', '%d stories', absint( $total ), 'fictbase' );
			printf( esc_html( $fb_story_count_str ), absint( $total ) ); ?>
		</p>
		<?php endif; ?>
	</div>

	<?php
	$fb_search_term    = '';
	$fb_search_compact = true;
	include FICTBASE_PLUGIN_DIR . 'public/views/partials/search-form.php';
	?>

	<!-- Filter bar -->
	<div class="fb-filter-bar">

		<!-- Genre pills -->
		<?php if ( $genres ) : ?>
		<div class="fb-filter-group">
			<a href="<?php echo esc_url( fictbase_stories_filter_url( [ 'genre' => '', 'paged' => '' ], $base_url, $genre, $status, 1 ) ); ?>"
				class="fb-filter-pill <?php echo ! $genre ? 'fb-filter-pill--active' : ''; ?>">
				<?php echo esc_html__( 'All genres', 'fictbase' ); ?>
			</a>
			<?php foreach ( $genres as $g ) : ?>
			<a href="<?php echo esc_url( fictbase_stories_filter_url( [ 'genre' => $g, 'paged' => '' ], $base_url, $genre, $status, 1 ) ); ?>"
				class="fb-filter-pill <?php echo ( $genre === $g ) ? 'fb-filter-pill--active' : ''; ?>">
				<?php echo esc_html( $g ); ?>
			</a>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>

		<!-- Status pills -->
		<div class="fb-filter-group fb-filter-group--right">
			<?php
			$statuses = [
				''          => __( 'All', 'fictbase' ),
				'ongoing'   => __( 'Ongoing', 'fictbase' ),
				'completed' => __( 'Completed', 'fictbase' ),
			];
			foreach ( $statuses as $sv => $sl ) : ?>
			<a href="<?php echo esc_url( fictbase_stories_filter_url( [ 'status' => $sv, 'paged' => '' ], $base_url, $genre, $status, 1 ) ); ?>"
				class="fb-filter-pill fb-filter-pill--sm <?php echo ( $status === $sv ) ? 'fb-filter-pill--active' : ''; ?>">
				<?php echo esc_html( $sl ); ?>
			</a>
			<?php endforeach; ?>
		</div>

	</div><!-- /filter-bar -->

	<!-- Story grid -->
	<?php if ( empty( $stories ) ) : ?>
	<p class="fb-no-content">
		<?php echo esc_html__( 'No stories found. Try a different filter.', 'fictbase' ); ?>
	</p>
	<?php else : ?>
	<div class="fb-story-grid">
		<?php foreach ( $stories as $story ) :
			$url = home_url( '/story/' . $story->slug . '/' );
		?>
		<article class="fb-story-card">
			<a href="<?php echo esc_url( $url ); ?>" class="fb-story-card__cover <?php echo $story->cover_image_url ? '' : 'fb-story-card__cover--empty'; ?>">
				<?php if ( $story->cover_image_url ) : ?>
				<img src="<?php echo esc_url( $story->cover_image_url ); ?>"
					alt="<?php echo esc_attr( $story->title ); ?>"
					loading="lazy"
					style="width:100%;height:100%;object-fit:cover;display:block;max-width:none;">
				<?php endif; ?>
			</a>
			<div class="fb-story-card__body">
				<div class="fb-story-card__badges">
					<?php if ( $story->genre ) : ?>
					<span class="fb-story-card__genre"><?php echo esc_html( $story->genre ); ?></span>
					<?php endif; ?>
					<span class="fb-badge fb-badge--<?php echo esc_attr( $story->story_status ); ?>">
						<?php echo esc_html( ucfirst( $story->story_status ) ); ?>
					</span>
				</div>
				<h3 class="fb-story-card__title">
					<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $story->title ); ?></a>
				</h3>
				<?php if ( $story->description ) : ?>
				<p class="fb-story-card__desc"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $story->description ), 18 ) ); ?></p>
				<?php endif; ?>
				<div class="fb-story-card__meta">
					<span><?php
					/* translators: %d: number of published chapters in the story */
					$ch_str = _n( '%d chapter', '%d chapters', absint( $story->chapter_count ), 'fictbase' );
					printf( esc_html( $ch_str ),
						absint( $story->chapter_count )
					); ?></span>
				</div>
				<a href="<?php echo esc_url( $url ); ?>" class="fb-btn fb-btn--primary">
					<?php echo esc_html__( 'Read Now', 'fictbase' ); ?>
				</a>
			</div>
		</article>
		<?php endforeach; ?>
	</div><!-- /story-grid -->

	<!-- Pagination -->
	<?php if ( $pages > 1 ) : ?>
	<nav class="fb-pagination" aria-label="<?php echo esc_attr__( 'Stories pagination', 'fictbase' ); ?>">
		<?php if ( $paged > 1 ) : ?>
		<a href="<?php echo esc_url( fictbase_stories_filter_url( [ 'paged' => $paged - 1 ], $base_url, $genre, $status, $paged ) ); ?>"
			class="fb-pagination__btn fb-pagination__btn--prev" aria-label="<?php echo esc_attr__( 'Previous page', 'fictbase' ); ?>">
			&larr; <?php echo esc_html__( 'Previous', 'fictbase' ); ?>
		</a>
		<?php endif; ?>

		<span class="fb-pagination__info">
			<?php
			/* translators: 1: current page number, 2: total page count */
			printf( esc_html__( 'Page %1$d of %2$d', 'fictbase' ), absint( $paged ), absint( $pages ) ); ?>
		</span>

		<?php if ( $paged < $pages ) : ?>
		<a href="<?php echo esc_url( fictbase_stories_filter_url( [ 'paged' => $paged + 1 ], $base_url, $genre, $status, $paged ) ); ?>"
			class="fb-pagination__btn fb-pagination__btn--next" aria-label="<?php echo esc_attr__( 'Next page', 'fictbase' ); ?>">
			<?php echo esc_html__( 'Next', 'fictbase' ); ?> &rarr;
		</a>
		<?php endif; ?>
	</nav>
	<?php endif; ?>

	<?php endif; ?>

</div><!-- .fictbase-stories-page -->
