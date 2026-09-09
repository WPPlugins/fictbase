<?php if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Rating badge and content warnings for a story.
 *
 * Rendered above the blurb on the story page and under the header on a
 * chapter, so a reader meets it before the prose either way.
 *
 * @var object $fb_advisory_story Story row.
 * @var bool   $fb_advisory_compact Chapter pages pass true: badge and warnings
 *                                  on one line, no heading.
 */
if ( empty( $fb_advisory_story ) || ! Fictbase_Ratings::has_advisory( $fb_advisory_story ) ) {
	return;
}

$fb_rating   = Fictbase_Ratings::story_rating( $fb_advisory_story );
$fb_warnings = Fictbase_Ratings::story_warnings( $fb_advisory_story );
$fb_compact  = ! empty( $fb_advisory_compact );
$fb_show_rating = ( $fb_rating !== Fictbase_Ratings::default_rating() );
?>
<div class="fb-advisory<?php echo $fb_compact ? ' fb-advisory--compact' : ''; ?>">

	<?php if ( ! $fb_compact ) : ?>
	<p class="fb-advisory__heading"><?php echo esc_html__( 'Before you start', 'fictbase' ); ?></p>
	<?php endif; ?>

	<div class="fb-advisory__row">
		<?php if ( $fb_show_rating ) : ?>
		<span class="fb-advisory__rating fb-advisory__rating--<?php echo esc_attr( $fb_rating ); ?>">
			<span aria-hidden="true"><?php echo esc_html( Fictbase_Ratings::icon( $fb_rating ) ); ?></span>
			<?php echo esc_html( Fictbase_Ratings::label( $fb_rating ) ); ?>
		</span>
		<?php endif; ?>

		<?php if ( $fb_warnings ) : ?>
		<span class="fb-advisory__label"><?php echo esc_html__( 'Content warnings:', 'fictbase' ); ?></span>
		<?php foreach ( $fb_warnings as $fb_warning ) : ?>
		<span class="fb-advisory__warning"><?php echo esc_html( $fb_warning ); ?></span>
		<?php endforeach; ?>
		<?php endif; ?>
	</div>

</div>
