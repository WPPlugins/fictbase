<?php if ( ! defined( 'ABSPATH' ) ) exit;
/**
 * Search box. Included by the stories archive and the results page.
 *
 * @var string $fb_search_term    Prefills the field. Optional.
 * @var bool   $fb_search_compact Narrower, for above a listing. Optional.
 */

$fb_search_value = isset( $fb_search_term ) ? (string) $fb_search_term : '';
$fb_search_small = ! empty( $fb_search_compact );

// The archive renders this above its listing and the results page renders it
// again at the top of the results, so the id has to be unique per render or
// the second label points at the first field.
global $fb_search_form_seq;
$fb_search_form_seq = isset( $fb_search_form_seq ) ? $fb_search_form_seq + 1 : 1;
$fb_search_field_id = 'fb-search-q-' . $fb_search_form_seq;
?>
<form class="fb-search-form<?php echo $fb_search_small ? ' fb-search-form--compact' : ''; ?>"
	role="search"
	method="get"
	action="<?php echo esc_url( home_url( '/stories/search/' ) ); ?>">

	<label class="fb-search-form__label" for="<?php echo esc_attr( $fb_search_field_id ); ?>">
		<?php echo esc_html__( 'Search stories and chapters', 'fictbase' ); ?>
	</label>

	<div class="fb-search-form__row">
		<input type="search"
			id="<?php echo esc_attr( $fb_search_field_id ); ?>"
			class="fb-search-form__input"
			name="fb_q"
			value="<?php echo esc_attr( $fb_search_value ); ?>"
			placeholder="<?php echo esc_attr__( 'Title, character, a line you remember…', 'fictbase' ); ?>"
			autocomplete="off">
		<button type="submit" class="fb-btn fb-btn--primary fb-search-form__submit">
			<?php echo esc_html__( 'Search', 'fictbase' ); ?>
		</button>
	</div>
</form>
