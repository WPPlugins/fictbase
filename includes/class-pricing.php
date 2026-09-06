<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * What a chapter costs, and what the writer actually keeps.
 *
 * Lives in the free plugin for the same reason Fictbase_Entitlements does: the
 * price is part of *reading* a paid chapter, not part of selling one. The
 * unlock button has to show a price with Pro deactivated, and a writer whose
 * licence has lapsed must not have their catalogue silently reprice itself.
 * Pro owns the form that writes these numbers; this owns reading them.
 *
 * Everything here is in integer cents. Floating-point money is a bug waiting
 * for a rounding error.
 */
class Fictbase_Pricing {

	/**
	 * Below this, Stripe's fixed 30c takes an indefensible share -- 18% at
	 * $1.99. This is not our margin to protect; it is arithmetic the writer
	 * did not choose.
	 */
	const MIN_CENTS = 299;

	/**
	 * Partly typos -- 999 meant as 9.99 -- and partly abuse: a compromised
	 * WordPress admin setting a $5,000 chapter and card-testing through it.
	 */
	const MAX_CENTS = 9900;

	/** Stripe's standard card rate. Used for the estimate we show the writer. */
	const FEE_PERCENT   = 2.9;
	const FEE_FIXED_CENTS = 30;

	/**
	 * Currencies Stripe counts in whole units, not hundredths.
	 *
	 * A price of 300 is 300 yen, not 3 yen. Getting this wrong would show a
	 * Japanese writer "¥2.99" and charge a reader a hundredth of what they
	 * meant to, so the smallest-unit amount and the displayed amount have to
	 * part company here.
	 */
	const ZERO_DECIMAL = [ 'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga', 'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf' ];

	/** How many smallest units make one of whatever the writer types. */
	public static function unit( string $currency = '' ): int {
		$currency = $currency !== '' ? $currency : self::currency();
		return in_array( strtolower( $currency ), self::ZERO_DECIMAL, true ) ? 1 : 100;
	}

	/** The symbol to put in front of an amount, or the code if we have none. */
	public static function symbol( string $currency = '' ): string {
		$currency = strtolower( $currency !== '' ? $currency : self::currency() );

		$symbols = [
			'usd' => '$', 'cad' => '$', 'aud' => '$', 'nzd' => '$',
			'eur' => '€', 'gbp' => '£', 'jpy' => '¥', 'inr' => '₹',
		];

		return $symbols[ $currency ] ?? '';
	}

	/**
	 * Turn what a writer typed into cents, or null if it is not a price.
	 *
	 * Returns null rather than 0 for unusable input, because 0 is a meaningful
	 * value here -- "no price set, inherit" -- and guessing it from a typo
	 * would silently give a chapter away.
	 */
	public static function parse( $input, string $currency = '' ): ?int {
		if ( is_int( $input ) ) {
			return $input >= 0 ? $input : null;
		}

		$raw = trim( (string) $input );

		if ( $raw === '' ) {
			return null;
		}

		// Strip a leading currency symbol and thousands separators, but not the
		// decimal point.
		$raw = preg_replace( '/[^0-9.]/', '', $raw );

		if ( $raw === '' || ! is_numeric( $raw ) ) {
			return null;
		}

		$currency = $currency !== '' ? $currency : self::currency();

		return (int) round( ( (float) $raw ) * self::unit( $currency ) );
	}

	/**
	 * Hold a price inside the bounds.
	 *
	 * Zero passes through untouched: it means "not for sale on its own", which
	 * is a legitimate state for both a story bundle and a chapter default.
	 */
	public static function clamp( int $cents ): int {
		if ( $cents <= 0 ) {
			return 0;
		}
		return max( self::MIN_CENTS, min( self::MAX_CENTS, $cents ) );
	}

	/** Would this value survive clamp() unchanged? */
	public static function in_bounds( int $cents ): bool {
		return $cents === 0 || ( $cents >= self::MIN_CENTS && $cents <= self::MAX_CENTS );
	}

	/**
	 * What this chapter costs.
	 *
	 * Same inheritance as access_level: the chapter's own price wins, then the
	 * story's per-chapter default. Nobody types a price three hundred times.
	 * Returns 0 when no price is set anywhere, which callers must read as "not
	 * purchasable" rather than "free" -- a paid chapter with no price is a
	 * misconfiguration, and the gate stays shut.
	 */
	public static function chapter_price( $chapter, $story = null ): int {
		$own = isset( $chapter->price_cents ) && $chapter->price_cents !== null
			? (int) $chapter->price_cents
			: 0;

		if ( $own > 0 ) {
			return self::clamp( $own );
		}

		$inherited = isset( $story->chapter_price_cents ) && $story->chapter_price_cents !== null
			? (int) $story->chapter_price_cents
			: 0;

		return self::clamp( $inherited );
	}

	/** What the whole story costs as a bundle. 0 means no bundle is offered. */
	public static function story_price( $story ): int {
		$price = isset( $story->price_cents ) && $story->price_cents !== null
			? (int) $story->price_cents
			: 0;

		return self::clamp( $price );
	}

	/**
	 * The site's currency, which is the writer's Stripe settlement currency.
	 *
	 * Not the writer's to choose -- selling in a currency their account does
	 * not settle in is a support ticket waiting to happen. Pro answers this
	 * filter from what Stripe reported; without Pro it is USD, and nothing is
	 * on sale anyway.
	 */
	public static function currency(): string {
		$code = apply_filters( 'fictbase_currency', 'usd' );

		// Exactly three letters, not "the first three letters of". Truncating
		// would turn any long string into a currency code that formats
		// plausibly and is wrong.
		$code = strtolower( preg_replace( '/[^A-Za-z]/', '', (string) $code ) );

		return strlen( $code ) === 3 ? $code : 'usd';
	}

	/**
	 * Stripe's cut, as an estimate.
	 *
	 * Deliberately an estimate and labelled as one in the UI: the real rate
	 * depends on the card, the country and the writer's own Stripe agreement,
	 * and we cannot know it. The point of showing it is not accounting
	 * accuracy, it is that the writer sees a fee they are paying to Stripe and
	 * a zero they are paying to us.
	 */
	public static function estimated_fee( int $cents ): int {
		if ( $cents <= 0 ) {
			return 0;
		}
		return (int) round( $cents * self::FEE_PERCENT / 100 ) + self::FEE_FIXED_CENTS;
	}

	/** What lands in the writer's account, after Stripe and after our nothing. */
	public static function estimated_net( int $cents ): int {
		return max( 0, $cents - self::estimated_fee( $cents ) );
	}

	/**
	 * The breakdown that goes beside the price field.
	 *
	 * The FICTBASE row is zero and is returned anyway. Omitting it would be the
	 * mistake -- it is the whole pitch, and it lands hardest next to a number
	 * the writer is already reading.
	 */
	public static function breakdown( int $cents ): array {
		$fee = self::estimated_fee( $cents );

		return [
			'price'    => $cents,
			'stripe'   => $fee,
			'fictbase' => 0,
			'net'      => self::estimated_net( $cents ),
		];
	}

	/** "$2.99", or the closest thing we can manage for another currency. */
	public static function format( int $cents, string $currency = '' ): string {
		$currency = $currency !== '' ? strtolower( $currency ) : self::currency();
		$unit     = self::unit( $currency );
		$amount   = $unit === 1
			? number_format( $cents )
			: number_format( $cents / $unit, 2 );
		$symbol   = self::symbol( $currency );

		return $symbol !== ''
			? $symbol . $amount
			: $amount . ' ' . strtoupper( $currency );
	}
}
