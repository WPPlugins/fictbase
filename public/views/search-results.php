<?php if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Search results — /stories/search/?fb_q=...
 *
 * Chapter rows arrive from Fictbase_Search with `content` already removed and
 * `fb_excerpt` empty on anything gated, so there is no body text on this page
 * to leak by accident. The lock is applied before the view, never in it.
 *
 * @var array  $results     From Fictbase_Search::search()
 * @var string $term
 * @var int    $paged
 * @var bool   $from_site   Arrived here from an empty core search
 * @var string $theme_class
 */

$fb_stories  = $results['stories'];
$fb_chapters = $results['chapters'];
$fb_total    = (int) $results['chapter_total'];
$fb_pages    = (int) $results['pages'];
$fb_found    = $fb_stories || $fb_chapters;

$fb_page_url = function ( $n ) use ( $term ) {
	$url = Fictbase_Search::url( $term );
	return $n > 1 ? add_query_arg( 'paged', absint( $n ), $url ) : $url;
};
?>

<div class="fictbase-search-page <?php echo esc_attr( $theme_class ); ?>">

	<?php
	$crumbs = [
		[ 'label' => __( 'Home', 'fictbase' ),    'url' => home_url( '/' ) ],
		[ 'label' => __( 'Stories', 'fictbase' ), 'url' => home_url( '/stories/' ) ],
		[ 'label' => __( 'Search', 'fictbase' ),  'url' => '' ],
	];
	include FICTBASE_PLUGIN_DIR . 'public/views/partials/breadcrumb.php';
	?>

	<div class="fb-archive-header">
		<h1 class="fb-archive-title">
			<?php
			if ( $term === '' ) {
				echo esc_html__( 'Search stories', 'fictbase' );
			} else {
				/* translators: %s: the search term */
				printf( esc_html__( 'Results for “%s”', 'fictbase' ), esc_html( $term ) );
			}
			?>
		</h1>
	</div>

	<?php
	$fb_search_term = $term;
	include FICTBASE_PLUGIN_DIR . 'public/views/partials/search-form.php';
	?>

	<?php if ( $from_site && $fb_found ) : ?>
	<p class="fb-search-notice">
		<?php echo esc_html__( 'Nothing on the rest of the site matched, so here is what turned up in the stories.', 'fictbase' ); ?>
	</p>
	<?php endif; ?>

	<?php if ( $term === '' ) : ?>

		<p class="fb-no-content">
			<?php echo esc_html__( 'Type a title, a character, or a line you remember.', 'fictbase' ); ?>
		</p>

	<?php elseif ( ! $fb_found ) : ?>

		<p class="fb-no-content">
			<?php
			/* translators: %s: the search term */
			printf( esc_html__( 'Nothing matched “%s”.', 'fictbase' ), esc_html( $term ) );
			?>
			<br>
			<?php echo esc_html__( 'Try a single word, or check the spelling of a name.', 'fictbase' ); ?>
		</p>
		<p class="fb-search-back">
			<a href="<?php echo esc_url( home_url( '/stories/' ) ); ?>">
				<?php echo esc_html__( 'Browse all stories', 'fictbase' ); ?> &rarr;
			</a>
		</p>

	<?php else : ?>

		<?php if ( $fb_stories ) : ?>
		<section class="fb-search-section">
			<h2 class="fb-search-section__title">
				<?php
				/* translators: %d: number of matching stories */
				$fb_s_str = _n( '%d story', '%d stories', absint( $results['story_total'] ), 'fictbase' );
				printf( esc_html( $fb_s_str ), absint( $results['story_total'] ) );
				?>
			</h2>

			<ul class="fb-search-list">
				<?php foreach ( $fb_stories as $fb_story ) :
					$fb_url = home_url( '/story/' . $fb_story->slug . '/' );
				?>
				<li class="fb-search-hit fb-search-hit--story">
					<h3 class="fb-search-hit__title">
						<a href="<?php echo esc_url( $fb_url ); ?>"><?php echo esc_html( $fb_story->title ); ?></a>
					</h3>
					<p class="fb-search-hit__meta">
						<?php if ( $fb_story->genre ) : ?>
							<span class="fb-search-hit__genre"><?php echo esc_html( $fb_story->genre ); ?></span>
						<?php endif; ?>
						<span><?php
						/* translators: %d: number of published chapters */
						$fb_c_str = _n( '%d chapter', '%d chapters', absint( $fb_story->chapter_count ), 'fictbase' );
						printf( esc_html( $fb_c_str ), absint( $fb_story->chapter_count ) );
						?></span>
					</p>
					<?php if ( $fb_story->description ) : ?>
					<p class="fb-search-hit__excerpt">
						<?php echo wp_kses_post( Fictbase_Search::snippet( $fb_story->description, $term, 28 ) ); ?>
					</p>
					<?php endif; ?>
				</li>
				<?php endforeach; ?>
			</ul>

			<?php if ( $results['story_total'] > count( $fb_stories ) ) : ?>
			<p class="fb-search-more">
				<?php
				/* translators: %d: how many further matching stories are not shown */
				$fb_more_str = _n( '%d more story matched.', '%d more stories matched.', absint( $results['story_total'] - count( $fb_stories ) ), 'fictbase' );
				printf( esc_html( $fb_more_str ), absint( $results['story_total'] - count( $fb_stories ) ) );
				?>
			</p>
			<?php endif; ?>
		</section>
		<?php endif; ?>

		<?php if ( $fb_chapters ) : ?>
		<section class="fb-search-section">
			<h2 class="fb-search-section__title">
				<?php
				/* translators: %d: number of matching chapters */
				$fb_ch_str = _n( '%d chapter', '%d chapters', absint( $fb_total ), 'fictbase' );
				printf( esc_html( $fb_ch_str ), absint( $fb_total ) );
				?>
			</h2>

			<ul class="fb-search-list">
				<?php foreach ( $fb_chapters as $fb_hit ) : ?>
				<li class="fb-search-hit">
					<p class="fb-search-hit__story">
						<a href="<?php echo esc_url( home_url( '/story/' . $fb_hit->story_slug . '/' ) ); ?>">
							<?php echo esc_html( $fb_hit->story_title ); ?>
						</a>
					</p>
					<h3 class="fb-search-hit__title">
						<a href="<?php echo esc_url( $fb_hit->fb_url ); ?>">
							<?php
							/* translators: 1: chapter number, 2: chapter title */
							printf( esc_html__( 'Chapter %1$d — %2$s', 'fictbase' ), absint( $fb_hit->chapter_number ), esc_html( $fb_hit->title ) );
							?>
						</a>
						<?php if ( $fb_hit->fb_locked ) : ?>
						<span class="fb-search-hit__lock">
							<?php echo Fictbase_Access::LEVEL_PAID === $fb_hit->fb_level
								? esc_html__( '🔒 Paid', 'fictbase' )
								: esc_html__( '🔒 Members', 'fictbase' ); ?>
						</span>
						<?php endif; ?>
					</h3>
					<?php if ( $fb_hit->fb_excerpt ) : ?>
					<p class="fb-search-hit__excerpt"><?php echo wp_kses_post( $fb_hit->fb_excerpt ); ?></p>
					<?php elseif ( $fb_hit->fb_locked ) : ?>
					<p class="fb-search-hit__excerpt fb-search-hit__excerpt--locked">
						<?php echo esc_html__( 'The title matched. This chapter has to be unlocked to read it.', 'fictbase' ); ?>
					</p>
					<?php endif; ?>
				</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php endif; ?>

		<?php if ( $fb_pages > 1 ) : ?>
		<nav class="fb-pagination" aria-label="<?php echo esc_attr__( 'Search results pagination', 'fictbase' ); ?>">
			<?php if ( $paged > 1 ) : ?>
			<a href="<?php echo esc_url( $fb_page_url( $paged - 1 ) ); ?>"
				class="fb-pagination__btn fb-pagination__btn--prev">
				&larr; <?php echo esc_html__( 'Previous', 'fictbase' ); ?>
			</a>
			<?php endif; ?>

			<span class="fb-pagination__info">
				<?php
				/* translators: 1: current page number, 2: total page count */
				printf( esc_html__( 'Page %1$d of %2$d', 'fictbase' ), absint( $paged ), absint( $fb_pages ) );
				?>
			</span>

			<?php if ( $paged < $fb_pages ) : ?>
			<a href="<?php echo esc_url( $fb_page_url( $paged + 1 ) ); ?>"
				class="fb-pagination__btn fb-pagination__btn--next">
				<?php echo esc_html__( 'Next', 'fictbase' ); ?> &rarr;
			</a>
			<?php endif; ?>
		</nav>
		<?php endif; ?>

	<?php endif; ?>

</div><!-- .fictbase-search-page -->
