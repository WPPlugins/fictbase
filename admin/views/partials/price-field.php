<?php
/**
 * A price input with a live net breakdown beside it.
 *
 * Included by both the story and the chapter editor, so everything it needs
 * arrives in $fb_price:
 *
 *   name        string  form field name
 *   id          string  element id, unique on the page
 *   label       string  what the writer is pricing
 *   hint        string  one line under the field, may be ''
 *   cents       int     current value, 0 for unset
 *   placeholder string  shown when empty, e.g. the inherited price
 *
 * The zero FICTBASE row is printed, not omitted. It is the whole pitch, and it
 * lands hardest next to a number the writer is already reading.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$fb_currency = Fictbase_Pricing::currency();
$fb_unit     = Fictbase_Pricing::unit( $fb_currency );
$fb_value    = $fb_price['cents'] > 0
	? number_format( $fb_price['cents'] / $fb_unit, $fb_unit === 1 ? 0 : 2, '.', '' )
	: '';
?>
<p class="fb-price-field" style="margin-bottom:18px">
	<label for="<?php echo esc_attr( $fb_price['id'] ); ?>"><strong><?php echo esc_html( $fb_price['label'] ); ?></strong></label><br>
	<span style="display:inline-flex;align-items:center;gap:6px">
		<span style="color:#71717a;font-size:0.9rem"><?php echo esc_html( strtoupper( $fb_currency ) ); ?></span>
		<input type="text" inputmode="decimal" autocomplete="off"
			id="<?php echo esc_attr( $fb_price['id'] ); ?>"
			name="<?php echo esc_attr( $fb_price['name'] ); ?>"
			value="<?php echo esc_attr( $fb_value ); ?>"
			placeholder="<?php echo esc_attr( $fb_price['placeholder'] ); ?>"
			style="width:110px;padding:6px 8px"
			data-fb-price
			data-fb-min="<?php echo esc_attr( Fictbase_Pricing::MIN_CENTS ); ?>"
			data-fb-max="<?php echo esc_attr( Fictbase_Pricing::MAX_CENTS ); ?>"
			data-fb-unit="<?php echo esc_attr( $fb_unit ); ?>"
			data-fb-symbol="<?php echo esc_attr( Fictbase_Pricing::symbol( $fb_currency ) ); ?>"
			data-fb-code="<?php echo esc_attr( strtoupper( $fb_currency ) ); ?>"
			data-fb-fee-percent="<?php echo esc_attr( Fictbase_Pricing::FEE_PERCENT ); ?>"
			data-fb-fee-fixed="<?php echo esc_attr( Fictbase_Pricing::FEE_FIXED_CENTS ); ?>"
			data-fb-breakdown="<?php echo esc_attr( $fb_price['id'] ); ?>-net">
	</span>

	<?php if ( ! empty( $fb_price['hint'] ) ) : ?>
		<br><em style="font-size:0.8rem;color:#71717a"><?php echo esc_html( $fb_price['hint'] ); ?></em>
	<?php endif; ?>

	<span id="<?php echo esc_attr( $fb_price['id'] ); ?>-net" class="fb-price-net"
		style="display:block;margin-top:8px;font-size:0.82rem;line-height:1.7;color:#3f3f46"></span>
</p>
