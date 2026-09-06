<?php if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * "Unlocked by you" — one reader's purchases.
 *
 * Lives in the free plugin, like the entitlements it reads. Pro takes the
 * money; nothing about a lapsed licence should stop a reader finding what they
 * already paid for.
 *
 * Prints nothing at all when the reader owns nothing. A site that has never
 * sold anything should not grow an empty shelf on its bookmarks page.
 *
 * @var object[] $library Rows from Fictbase_Entitlements::library_for_user().
 */

if ( empty( $library ) ) {
	return;
}
?>
<div class="fb-library" id="fb-library">

	<div class="fb-library__header">
		<h2 class="fb-library__title"><?php echo esc_html__( 'Unlocked by you', 'fictbase' ); ?></h2>
		<p class="fb-library__count">
			<?php
			/* translators: %d: number of purchased items */
			$fb_lib_count = _n( '%d purchase', '%d purchases', count( $library ), 'fictbase' );
			printf( esc_html( $fb_lib_count ), count( $library ) );
			?>
		</p>
	</div>

	<div class="fb-bookmarks-list fb-library__list">
		<?php foreach ( $library as $item ) :

			$is_story = ( $item->object_type === Fictbase_Entitlements::TYPE_STORY );

			// The content behind the purchase can be gone, or pulled back to
			// draft. Both are the writer's doing, not the reader's, so the row
			// stays and says so rather than vanishing or linking to a 404.
			$missing = $is_story
				? ( null === $item->story_title )
				: ( null === $item->chapter_title || null === $item->story_slug );

			$readable = ! $missing && ( $is_story
				? in_array( $item->story_status, Fictbase_Story::public_statuses(), true )
				: $item->chapter_status === 'published' );

			$story_url = $missing ? '' : home_url( '/story/' . $item->story_slug . '/' );
			$url       = $is_story
				? $story_url
				: ( $missing ? '' : home_url( '/story/' . $item->story_slug . '/chapter/' . absint( $item->chapter_number ) . '/' ) );

			$title = $is_story
				? ( $missing ? __( 'A story that is no longer on this site', 'fictbase' ) : $item->story_title )
				: ( $missing ? __( 'A chapter that is no longer on this site', 'fictbase' ) : $item->chapter_title );

			$unlocked_on = date_i18n( get_option( 'date_format' ), strtotime( (string) $item->granted_at ) );
		?>
		<div class="fb-bookmark-card fb-library-card">
			<?php if ( $readable ) : ?>
			<a href="<?php echo esc_url( $url ); ?>" class="fb-bookmark-card__cover <?php echo empty( $item->cover_image_url ) ? 'fb-bookmark-card__cover--empty' : ''; ?>">
				<?php if ( $item->cover_image_url ) : ?>
				<img src="<?php echo esc_url( $item->cover_image_url ); ?>"
					alt="<?php echo esc_attr( (string) $item->story_title ); ?>" loading="lazy">
				<?php endif; ?>
			</a>
			<?php else : ?>
			<span class="fb-bookmark-card__cover <?php echo empty( $item->cover_image_url ) ? 'fb-bookmark-card__cover--empty' : ''; ?>">
				<?php if ( $item->cover_image_url ) : ?>
				<img src="<?php echo esc_url( $item->cover_image_url ); ?>"
					alt="<?php echo esc_attr( (string) $item->story_title ); ?>" loading="lazy">
				<?php endif; ?>
			</span>
			<?php endif; ?>

			<div class="fb-bookmark-card__info">
				<h3 class="fb-bookmark-card__title">
					<?php if ( $readable ) : ?>
					<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $title ); ?></a>
					<?php else : ?>
					<?php echo esc_html( $title ); ?>
					<?php endif; ?>
				</h3>

				<p class="fb-bookmark-card__pos">
					<?php
					if ( $is_story ) {
						echo esc_html__( 'The whole story', 'fictbase' );
					} elseif ( $missing ) {
						echo esc_html__( 'A single chapter', 'fictbase' );
					} else {
						printf(
							/* translators: 1: chapter number, 2: story title */
							esc_html__( 'Chapter %1$d of %2$s', 'fictbase' ),
							absint( $item->chapter_number ),
							esc_html( (string) $item->story_title )
						);
					}
					?>
				</p>

				<p class="fb-bookmark-card__date">
					<?php
					/* translators: %s: date the reader gained access */
					printf( esc_html__( 'Unlocked %s', 'fictbase' ), esc_html( $unlocked_on ) );
					?>
				</p>

				<?php if ( $missing ) : ?>
				<p class="fb-library-card__note">
					<?php echo esc_html__( 'The writer has taken this down. Your access is kept, so it comes back if they put it back.', 'fictbase' ); ?>
				</p>
				<?php elseif ( ! $readable ) : ?>
				<p class="fb-library-card__note">
					<?php echo esc_html__( 'Not published right now. Your access is kept for when it returns.', 'fictbase' ); ?>
				</p>
				<?php elseif ( ! empty( $item->covered_by_story ) ) : ?>
				<p class="fb-library-card__note">
					<?php echo esc_html__( 'Also covered by the whole story you own.', 'fictbase' ); ?>
				</p>
				<?php endif; ?>

				<?php if ( $readable ) : ?>
				<div class="fb-bookmark-card__actions">
					<a href="<?php echo esc_url( $url ); ?>" class="fb-btn fb-btn--primary fb-btn--sm">
						<?php echo esc_html__( 'Read', 'fictbase' ); ?>
					</a>
					<?php if ( ! $is_story ) : ?>
					<a href="<?php echo esc_url( $story_url ); ?>" class="fb-btn fb-btn--outline fb-btn--sm">
						<?php echo esc_html__( 'All chapters', 'fictbase' ); ?>
					</a>
					<?php endif; ?>
				</div>
				<?php endif; ?>
			</div>
		</div>
		<?php endforeach; ?>
	</div>

</div><!-- .fb-library -->
