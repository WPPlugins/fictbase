<?php if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * My Bookmarks virtual page.
 *
 * @var bool     $is_logged_in
 * @var object[] $bookmarks     Empty array for logged-out users.
 */
?>
<div class="fictbase-bookmarks-page <?php echo esc_attr( $theme_class ); ?>">

	<?php
	$crumbs = [
		[ 'label' => __( 'Home', 'fictbase' ),         'url' => home_url( '/' ) ],
		[ 'label' => __( 'My Bookmarks', 'fictbase' ), 'url' => '' ],
	];
	include FICTBASE_PLUGIN_DIR . 'public/views/partials/breadcrumb.php';
	?>

	<a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="fb-bm-back" id="fb-bm-back">
		← <?php echo esc_html__( 'Back', 'fictbase' ); ?>
	</a>

	<div class="fb-bm-page-header">
		<h1 class="fb-bm-page-title"><?php echo esc_html__( 'My Bookmarks', 'fictbase' ); ?></h1>
		<?php if ( $is_logged_in && ! empty( $bookmarks ) ) : ?>
		<p class="fb-bm-page-count">
			<?php
			/* translators: %d: number of bookmarked stories */
			$bm_count_str = _n( '%d story saved', '%d stories saved', count( $bookmarks ), 'fictbase' );
			printf( esc_html( $bm_count_str ), count( $bookmarks ) ); ?>
		</p>
		<?php endif; ?>
	</div>

	<?php if ( $is_logged_in ) : ?>

		<?php if ( empty( $bookmarks ) ) : ?>
		<p class="fb-bookmarks-empty">
			<?php echo esc_html__( 'No bookmarks yet. Start reading a story to save your place automatically.', 'fictbase' ); ?>
		</p>
		<?php else : ?>
		<div class="fb-bookmarks-list" id="fb-bookmarks-db">
			<?php foreach ( $bookmarks as $bm ) :
				$ch_url    = home_url( '/story/' . $bm->story_slug . '/chapter/' . absint( $bm->chapter_number ) . '/' );
				$story_url = home_url( '/story/' . $bm->story_slug . '/' );
				$saved_on  = date_i18n( get_option( 'date_format' ), strtotime( $bm->updated_at ) );
			?>
			<div class="fb-bookmark-card" data-story-id="<?php echo absint( $bm->story_id ); ?>">
				<a href="<?php echo esc_url( $story_url ); ?>" class="fb-bookmark-card__cover <?php echo empty( $bm->cover_image_url ) ? 'fb-bookmark-card__cover--empty' : ''; ?>">
					<?php if ( $bm->cover_image_url ) : ?>
					<img src="<?php echo esc_url( $bm->cover_image_url ); ?>"
						alt="<?php echo esc_attr( $bm->story_title ); ?>" loading="lazy">
					<?php endif; ?>
				</a>
				<div class="fb-bookmark-card__info">
					<h3 class="fb-bookmark-card__title">
						<a href="<?php echo esc_url( $story_url ); ?>"><?php echo esc_html( $bm->story_title ); ?></a>
					</h3>
					<p class="fb-bookmark-card__pos">
						<?php printf(
							/* translators: 1: chapter number, 2: scroll percentage through the chapter */
							esc_html__( 'Chapter %1$d · %2$d%% through', 'fictbase' ),
							absint( $bm->chapter_number ),
							absint( $bm->scroll_position )
						); ?>
					</p>
					<p class="fb-bookmark-card__date">
						<?php
						/* translators: %s: human-readable date the bookmark was saved, e.g. "2 days ago" */
						printf( esc_html__( 'Saved %s', 'fictbase' ), esc_html( $saved_on ) ); ?>
					</p>
					<div class="fb-bookmark-card__actions">
						<a href="<?php echo esc_url( $ch_url ); ?>" class="fb-btn fb-btn--primary fb-btn--sm">
							<?php echo esc_html__( 'Continue Reading', 'fictbase' ); ?>
						</a>
						<button class="fb-btn fb-btn--ghost fb-btn--sm fb-bm-remove"
							data-story-id="<?php echo absint( $bm->story_id ); ?>">
							<?php echo esc_html__( 'Remove', 'fictbase' ); ?>
						</button>
					</div>
				</div>
			</div>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>

	<?php else : ?>

		<!-- Logged-out: JS populates from localStorage -->
		<div id="fb-bookmarks-ls" class="fb-bookmarks-list">
			<p class="fb-bookmarks-loading">
				<?php echo esc_html__( 'Loading your bookmarks…', 'fictbase' ); ?>
			</p>
		</div>

	<?php endif; ?>

</div><!-- .fictbase-bookmarks-page -->
