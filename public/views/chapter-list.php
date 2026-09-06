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

$total        = count( $chapters );
$initial_show = 15;
$has_more     = $total > $initial_show;
$hidden_count = $has_more ? $total - $initial_show : 0;
?>

<ol class="fb-chapter-ol">
	<?php foreach ( $chapters as $i => $ch ) :
		$url       = home_url( '/story/' . $story->slug . '/chapter/' . $ch->chapter_number . '/' );
		$read_mins = max( 1, (int) ceil( $ch->word_count / 200 ) );
		$hidden    = $has_more && $i >= $initial_show ? ' fb-chapter-ol__item--hidden' : '';
		$has_label = ! empty( $ch->chapter_label );
	?>
	<li class="fb-chapter-ol__item<?php echo esc_attr( $hidden ); ?>">
		<a href="<?php echo esc_url( $url ); ?>" class="fb-chapter-ol__link">
			<span class="fb-chapter-ol__num<?php echo $has_label ? ' fb-chapter-ol__num--label' : ''; ?>"><?php
				echo $has_label ? esc_html( $ch->chapter_label ) : absint( $ch->chapter_number );
			?></span>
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
					<?php
					// The badge says what the chapter *is*, not what this
					// reader can do with it. Someone who has already unlocked
					// it still sees the lock, which is how they can tell the
					// paid ones apart in their own library.
					$ch_level = Fictbase_Access::resolve( $ch, $story );
					if ( $ch_level === Fictbase_Access::LEVEL_PAID ) : ?>
					<span class="fb-badge fb-badge--premium"><?php echo esc_html__( 'Paid', 'fictbase' ); ?></span>
					<?php elseif ( $ch_level === Fictbase_Access::LEVEL_MEMBERS ) : ?>
					<span class="fb-badge fb-badge--premium"><?php echo esc_html__( 'Members', 'fictbase' ); ?></span>
					<?php endif; ?>
				</span>
			</span>
			<span class="fb-chapter-ol__arrow">→</span>
		</a>
	</li>
	<?php endforeach; ?>
</ol>

<?php if ( $has_more ) : ?>
<button class="fb-load-more" onclick="
	var list = this.closest('.fb-chapter-section') || this.parentElement;
	list.querySelectorAll('.fb-chapter-ol__item--hidden').forEach(function(el){ el.classList.remove('fb-chapter-ol__item--hidden'); });
	this.style.display = 'none';
">
	<?php
	printf(
		/* translators: %d: number of hidden chapters */
		esc_html__( 'Show %d more chapters', 'fictbase' ),
		absint( $hidden_count )
	); ?>
</button>
<?php endif; ?>
