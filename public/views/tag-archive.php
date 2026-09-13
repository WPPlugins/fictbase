<?php if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Tag archive virtual page — /stories/tag/{slug}/
 *
 * @var object   $tag         row from fictbase_tags
 * @var object[] $stories
 * @var int      $paged
 * @var int      $pages
 * @var int      $total
 * @var int      $per_page
 * @var string   $theme_class
 */

$base_url = Fictbase_Tag::url( $tag->slug );

// Only tags that are actually in use, and never this one -- a link back to the
// page you are already on is noise.
$other_tags = array_values( array_filter(
	Fictbase_Tag::get_all( [ 'in_use_only' => true ] ),
	static function( $t ) use ( $tag ) {
		return (int) $t->id !== (int) $tag->id;
	}
) );
?>

<div class="fictbase-tag-page <?php echo esc_attr( $theme_class ); ?>">

	<?php
	$crumbs = [
		[ 'label' => __( 'Home', 'fictbase' ),    'url' => home_url( '/' ) ],
		[ 'label' => __( 'Stories', 'fictbase' ), 'url' => home_url( '/stories/' ) ],
		[ 'label' => $tag->name,                  'url' => '' ],
	];
	include FICTBASE_PLUGIN_DIR . 'public/views/partials/breadcrumb.php';
	?>

	<div class="fb-archive-header">
		<p class="fb-archive-eyebrow"><?php echo esc_html__( 'Tag', 'fictbase' ); ?></p>
		<h1 class="fb-archive-title"><?php echo esc_html( $tag->name ); ?></h1>
		<?php if ( $total > 0 ) : ?>
		<p class="fb-archive-count">
			<?php
			/* translators: %d: number of stories carrying this tag */
			$fb_tag_count_str = _n( '%d story', '%d stories', absint( $total ), 'fictbase' );
			printf( esc_html( $fb_tag_count_str ), absint( $total ) );
			?>
		</p>
		<?php endif; ?>
	</div>

	<?php if ( empty( $stories ) ) : ?>
	<p class="fb-no-content">
		<?php echo esc_html__( 'Nothing is published under this tag yet.', 'fictbase' ); ?>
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
					printf( esc_html( $ch_str ), absint( $story->chapter_count ) );
					?></span>
				</div>
				<a href="<?php echo esc_url( $url ); ?>" class="fb-btn fb-btn--primary">
					<?php echo esc_html__( 'Read Now', 'fictbase' ); ?>
				</a>
			</div>
		</article>
		<?php endforeach; ?>
	</div><!-- /story-grid -->

	<?php if ( $pages > 1 ) : ?>
	<nav class="fb-pagination" aria-label="<?php echo esc_attr__( 'Tag pagination', 'fictbase' ); ?>">
		<?php if ( $paged > 1 ) : ?>
		<a href="<?php echo esc_url( $paged - 1 > 1 ? add_query_arg( 'paged', $paged - 1, $base_url ) : $base_url ); ?>"
			class="fb-pagination__btn fb-pagination__btn--prev" aria-label="<?php echo esc_attr__( 'Previous page', 'fictbase' ); ?>">
			&larr; <?php echo esc_html__( 'Previous', 'fictbase' ); ?>
		</a>
		<?php endif; ?>

		<span class="fb-pagination__info">
			<?php
			/* translators: 1: current page number, 2: total page count */
			printf( esc_html__( 'Page %1$d of %2$d', 'fictbase' ), absint( $paged ), absint( $pages ) );
			?>
		</span>

		<?php if ( $paged < $pages ) : ?>
		<a href="<?php echo esc_url( add_query_arg( 'paged', $paged + 1, $base_url ) ); ?>"
			class="fb-pagination__btn fb-pagination__btn--next" aria-label="<?php echo esc_attr__( 'Next page', 'fictbase' ); ?>">
			<?php echo esc_html__( 'Next', 'fictbase' ); ?> &rarr;
		</a>
		<?php endif; ?>
	</nav>
	<?php endif; ?>

	<?php endif; ?>

	<?php if ( $other_tags ) : ?>
	<div class="fb-tag-cloud">
		<p class="fb-tag-cloud__label"><?php echo esc_html__( 'Browse other tags', 'fictbase' ); ?></p>
		<div class="fb-tag-cloud__list">
			<?php foreach ( array_slice( $other_tags, 0, 24 ) as $t ) : ?>
			<a class="fb-tag-chip" href="<?php echo esc_url( Fictbase_Tag::url( $t->slug ) ); ?>">
				<?php echo esc_html( $t->name ); ?>
				<span class="fb-tag-chip__count"><?php echo absint( $t->story_count ); ?></span>
			</a>
			<?php endforeach; ?>
		</div>
	</div>
	<?php endif; ?>

</div><!-- .fictbase-tag-page -->
