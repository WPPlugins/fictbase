<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Content ratings and content warnings for a story.
 *
 * Two separate things, deliberately kept apart:
 *
 *   rating   one value, chosen from a fixed ladder, describing how strong the
 *            content is overall. Every story has one.
 *   warnings a free list of specific things a reader may want to know about
 *            before starting. Most stories have none.
 *
 * A rating is not a gate. Nothing in this class hides anything -- it labels.
 * Turning a label into an enforced age check is the job of an add-on, which
 * hooks `fictbase_content_gate` in the reader views. Keeping the label in the
 * free plugin is what makes that add-on possible: an enforcement layer with
 * nothing to enforce against would have to invent its own field, and every
 * story on the site would start unrated.
 *
 * The ladder mirrors the vocabulary readers already know from the large
 * fiction archives, so a writer moving a back catalogue in does not have to
 * translate anything.
 */
class Fictbase_Ratings {

	const RATING_GENERAL  = 'general';
	const RATING_TEEN     = 'teen';
	const RATING_MATURE   = 'mature';
	const RATING_EXPLICIT = 'explicit';

	/** How many warnings one story may carry, and how long each may be. */
	const MAX_WARNINGS    = 20;
	const MAX_WARNING_LEN = 60;

	/** The ladder, weakest first. Order is meaningful: see at_least(). */
	public static function levels(): array {
		return [
			self::RATING_GENERAL,
			self::RATING_TEEN,
			self::RATING_MATURE,
			self::RATING_EXPLICIT,
		];
	}

	public static function default_rating(): string {
		return self::RATING_GENERAL;
	}

	/** value => label, for a select or a radio group. */
	public static function options(): array {
		return [
			self::RATING_GENERAL  => __( 'General audiences', 'fictbase' ),
			self::RATING_TEEN     => __( 'Teen and up', 'fictbase' ),
			self::RATING_MATURE   => __( 'Mature', 'fictbase' ),
			self::RATING_EXPLICIT => __( 'Explicit', 'fictbase' ),
		];
	}

	public static function label( string $rating ): string {
		$options = self::options();
		return $options[ self::sanitize( $rating ) ] ?? $options[ self::default_rating() ];
	}

	/** One line telling the writer what the rating actually means. */
	public static function description( string $rating ): string {
		switch ( self::sanitize( $rating ) ) {
			case self::RATING_TEEN:
				return __( 'Some violence, mild language, or themes that suit teenagers and up.', 'fictbase' );
			case self::RATING_MATURE:
				return __( 'Strong themes, graphic violence, or sex that is described rather than shown.', 'fictbase' );
			case self::RATING_EXPLICIT:
				return __( 'Explicit sex or extreme violence, written on the page.', 'fictbase' );
			case self::RATING_GENERAL:
			default:
				return __( 'Suitable for anyone. No content a reader would need warning about.', 'fictbase' );
		}
	}

	/** An emoji badge, matching how the rest of the admin labels things. */
	public static function icon( string $rating ): string {
		switch ( self::sanitize( $rating ) ) {
			case self::RATING_TEEN:
				return '🌤️';
			case self::RATING_MATURE:
				return '🌙';
			case self::RATING_EXPLICIT:
				return '🔞';
			case self::RATING_GENERAL:
			default:
				return '☀️';
		}
	}

	/**
	 * Anything unrecognised becomes the weakest rating, never the strongest.
	 *
	 * The safe failure here is the opposite of the one in Fictbase_Access. A
	 * bad access level must fail closed, because failing open leaks a paid
	 * chapter. A bad rating must fail *down*, because failing up would stamp
	 * "Explicit" on a children's story every time a typo reached the column,
	 * and an add-on gating on the rating would then hide it.
	 */
	public static function sanitize( $value ): string {
		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';
		return in_array( $value, self::levels(), true ) ? $value : self::default_rating();
	}

	/** Is $rating at or above $floor on the ladder? */
	public static function at_least( string $rating, string $floor ): bool {
		$levels = self::levels();
		return array_search( self::sanitize( $rating ), $levels, true )
			>= array_search( self::sanitize( $floor ), $levels, true );
	}

	/**
	 * Does this rating describe adult content?
	 *
	 * The one question an age-gate add-on needs answered, asked here so the
	 * answer is the same everywhere and can be moved in one place if the
	 * ladder ever grows a rung.
	 */
	public static function is_adult( string $rating ): bool {
		return self::at_least( $rating, self::RATING_MATURE );
	}

	/**
	 * The warnings offered as checkboxes in the editor.
	 *
	 * A starting set, not a closed vocabulary -- the editor also takes typed
	 * ones, and this list is filterable so a site with its own house style can
	 * replace it wholesale.
	 */
	public static function suggested(): array {
		$suggested = [
			__( 'Graphic violence', 'fictbase' ),
			__( 'Sexual content', 'fictbase' ),
			__( 'Non-consent', 'fictbase' ),
			__( 'Self-harm', 'fictbase' ),
			__( 'Suicide', 'fictbase' ),
			__( 'Death of a major character', 'fictbase' ),
			__( 'Child abuse', 'fictbase' ),
			__( 'Substance abuse', 'fictbase' ),
			__( 'Eating disorders', 'fictbase' ),
			__( 'Animal cruelty', 'fictbase' ),
			__( 'Strong language', 'fictbase' ),
			__( 'Body horror', 'fictbase' ),
		];

		$filtered = apply_filters( 'fictbase_suggested_warnings', $suggested );

		return is_array( $filtered ) ? array_values( array_filter( array_map( 'strval', $filtered ) ) ) : $suggested;
	}

	/**
	 * A warnings list on its way into the column: one comma-separated string.
	 *
	 * Stored as text rather than as a taxonomy on purpose. Warnings are read
	 * back whole, on one screen, for one story -- they are never queried
	 * across stories, and a taxonomy would buy a join and an admin UI nobody
	 * asked for. Multi-tag browsing is a separate release with its own table.
	 *
	 * Takes either an array (the checkbox group) or a string (a pasted list),
	 * and always returns a string, so callers do not have to care which the
	 * writer used.
	 */
	public static function sanitize_warnings( $value ): string {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}
		if ( ! is_array( $value ) ) {
			return '';
		}

		$clean = [];
		foreach ( $value as $item ) {
			if ( ! is_scalar( $item ) ) {
				continue;
			}
			// Commas are the separator, so one inside a warning would split it
			// into two on the way back out. Stripped rather than escaped: a
			// warning is a short label, not a sentence.
			$item = str_replace( ',', ' ', (string) $item );
			$item = sanitize_text_field( $item );
			$item = trim( preg_replace( '/\s+/', ' ', $item ) );
			if ( $item === '' ) {
				continue;
			}
			if ( function_exists( 'mb_substr' ) ) {
				$item = mb_substr( $item, 0, self::MAX_WARNING_LEN );
			} else {
				$item = substr( $item, 0, self::MAX_WARNING_LEN );
			}
			// Case-insensitive de-duplication, first spelling wins, so
			// "Self-harm" typed next to the "self-harm" checkbox stores once.
			$key = strtolower( $item );
			if ( ! isset( $clean[ $key ] ) ) {
				$clean[ $key ] = $item;
			}
		}

		return implode( ', ', array_slice( array_values( $clean ), 0, self::MAX_WARNINGS ) );
	}

	/** The stored string back as a list, for rendering. */
	public static function warnings_list( $value ): array {
		if ( is_array( $value ) ) {
			$value = implode( ',', $value );
		}
		if ( ! is_string( $value ) || trim( $value ) === '' ) {
			return [];
		}

		return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ), 'strlen' ) );
	}

	/** The rating on a story row, defaulted for rows written before 2.5.0. */
	public static function story_rating( $story ): string {
		return self::sanitize( $story->content_rating ?? '' );
	}

	/** The warnings on a story row, as a list. */
	public static function story_warnings( $story ): array {
		return self::warnings_list( $story->content_warnings ?? '' );
	}

	/**
	 * Is there anything worth showing a reader before they start?
	 *
	 * False for the ordinary case -- a General story with no warnings -- so the
	 * reader views can skip the whole block rather than render an empty box on
	 * every story on the site.
	 */
	public static function has_advisory( $story ): bool {
		return self::story_rating( $story ) !== self::default_rating()
			|| self::story_warnings( $story ) !== [];
	}
}
