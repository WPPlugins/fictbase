<?php if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Reusable breadcrumb trail.
 *
 * @var array $crumbs  [['label' => string, 'url' => string], ...]
 *                     Last item should have an empty 'url' (current page).
 */
if ( empty( $crumbs ) ) return;
?>
<nav class="fb-breadcrumb" aria-label="<?php echo esc_attr__( 'Breadcrumb', 'fictbase' ); ?>">
	<ol class="fb-breadcrumb__list">
		<?php foreach ( $crumbs as $i => $crumb ) :
			$is_last  = ( $i === count( $crumbs ) - 1 );
			$is_first = ( $i === 0 );
		?>
		<li class="fb-breadcrumb__item">

			<?php if ( ! $is_last && ! empty( $crumb['url'] ) ) : ?>

				<a href="<?php echo esc_url( $crumb['url'] ); ?>" class="fb-breadcrumb__link">
					<?php if ( $is_first ) : ?>
					<svg class="fb-breadcrumb__home-icon" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
						<path d="M10.707 2.293a1 1 0 0 0-1.414 0l-7 7A1 1 0 0 0 3 11h1v6a1 1 0 0 0 1 1h4v-4h2v4h4a1 1 0 0 0 1-1v-6h1a1 1 0 0 0 .707-1.707l-7-7z"/>
					</svg>
					<?php endif; ?>
					<?php echo esc_html( $crumb['label'] ); ?>
				</a>

				<svg class="fb-breadcrumb__chevron" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
					<path d="M6 4l4 4-4 4" stroke-linecap="round" stroke-linejoin="round"/>
				</svg>

			<?php else : ?>

				<span class="fb-breadcrumb__current" aria-current="page">
					<?php echo esc_html( $crumb['label'] ); ?>
				</span>

			<?php endif; ?>

		</li>
		<?php endforeach; ?>
	</ol>
</nav>
