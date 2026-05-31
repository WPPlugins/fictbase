<?php if ( ! defined( 'ABSPATH' ) ) exit;
// $story is set by the caller; $chapters may already be set (from story-single.php include)
if ( empty( $chapters ) && ! empty( $story ) ) {
	$chapters = Fictbase_Chapter::get_by_story( $story->id, true );
}
if ( empty( $chapters ) || empty( $story ) ) {
	if ( empty( $chapters ) ) {
		echo '<p class="fb-no-content">' . esc_html__( 'No chapters published yet.', 'fictbase' ) . '</p>';
	}
	return;
}
?>

<ol class="fb-chapter-ol">
	<?php foreach ( $chapters as $ch ) :
		$url       = home_url( '/story/' . $story->slug . '/chapter/' . $ch->chapter_number . '/' );
		$read_mins = max( 1, (int) ceil( $ch->word_count / 200 ) );
	?>
	<li class="fb-chapter-ol__item">
		<a href="<?php echo esc_url( $url ); ?>" class="fb-chapter-ol__link">
			<span class="fb-chapter-ol__num"><?php echo absint( $ch->chapter_number ); ?></span>
			<span class="fb-chapter-ol__body">
				<span class="fb-chapter-ol__title"><?php echo esc_html( $ch->title ); ?></span>
				<span class="fb-chapter-ol__meta">
					<?php if ( $ch->word_count ) : ?>
					<span><?php echo number_format( absint( $ch->word_count ) ); ?> <?php echo esc_html__( 'words', 'fictbase' ); ?></span>
					<span class="fb-chapter-ol__meta-sep">·</span>
					<span><?php
					/* translators: %d: estimated read time in minutes */
					printf( esc_html( _n( '%d min', '%d min', absint( $read_mins ), 'fictbase' ) ), absint( $read_mins ) ); ?></span>
					<?php endif; ?>
					<?php if ( $ch->published_at ) : ?>
					<span class="fb-chapter-ol__meta-sep">·</span>
					<span><?php echo esc_html( gmdate( 'M j, Y', strtotime( $ch->published_at ) ) ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $ch->is_premium ) ) : ?>
					<span class="fb-badge fb-badge--premium"><?php echo esc_html__( 'Premium', 'fictbase' ); ?></span>
					<?php endif; ?>
				</span>
			</span>
			<span class="fb-chapter-ol__arrow">→</span>
		</a>
	</li>
	<?php endforeach; ?>
</ol>
