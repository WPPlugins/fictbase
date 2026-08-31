<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<?php
// Public listing: publicly visible stories only. This passed status => '',
// which applies no filter at all and so included every draft on the site.
$stories = Fictbase_Story::get_all( [ 'statuses' => Fictbase_Story::public_statuses() ] );
?>

<div class="fictbase-stories">
	<?php if ( empty( $stories ) ) : ?>
		<p class="fb-no-content"><?php echo esc_html__( 'No stories yet. Check back soon!', 'fictbase' ); ?></p>
	<?php else : ?>
	<div class="fb-story-grid">
		<?php foreach ( $stories as $story ) :
			$url = home_url( '/story/' . $story->slug . '/' );
		?>
		<article class="fb-story-card">
			<?php if ( $story->cover_image_url ) : ?>
			<a href="<?php echo esc_url( $url ); ?>" class="fb-story-card__cover">
				<img src="<?php echo esc_url( $story->cover_image_url ); ?>"
					alt="<?php echo esc_attr( $story->title ); ?>"
					loading="lazy"
					style="width:100%;height:100%;object-fit:cover;display:block;max-width:none;">
			</a>
			<?php endif; ?>
			<div class="fb-story-card__body">
				<?php if ( $story->genre ) : ?>
				<span class="fb-story-card__genre"><?php echo esc_html( $story->genre ); ?></span>
				<?php endif; ?>
				<h3 class="fb-story-card__title">
					<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $story->title ); ?></a>
				</h3>
				<?php if ( $story->description ) : ?>
				<p class="fb-story-card__desc"><?php echo esc_html( wp_trim_words( wp_strip_all_tags( $story->description ), 20 ) ); ?></p>
				<?php endif; ?>
				<div class="fb-story-card__meta">
					<span><?php
					/* translators: %d: number of chapters in the story */
					printf( esc_html( _n( '%d chapter', '%d chapters', absint( $story->chapter_count ), 'fictbase' ) ), absint( $story->chapter_count ) ); ?></span>
					<span class="fb-badge fb-badge--<?php echo esc_attr( $story->story_status ); ?>">
						<?php echo esc_html( ucfirst( $story->story_status ) ); ?>
					</span>
				</div>
				<a href="<?php echo esc_url( $url ); ?>" class="fb-btn fb-btn--primary"><?php echo esc_html__( 'Read Now', 'fictbase' ); ?></a>
			</div>
		</article>
		<?php endforeach; ?>
	</div>
	<?php endif; ?>
</div>
