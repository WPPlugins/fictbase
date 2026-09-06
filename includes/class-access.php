<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * The single authority on whether a reader may see a chapter's body.
 *
 * Every exit point asks this class and nothing else. Content used to leak
 * because the rule was written out again at each call site -- the chapter
 * template checked `is_premium && ! is_user_logged_in()`, the REST endpoint
 * checked nothing at all, and the two drifted apart the moment either changed.
 *
 * Two rules make that failure mode structural rather than a matter of
 * remembering:
 *
 * 1. One function decides. `resolve()` turns a chapter and its story into a
 *    level, and `can_read()` is the only place that level is compared against
 *    the viewer.
 * 2. Redact before render. `redact()` hands back an object whose `content` has
 *    already been replaced by the teaser. A template bug cannot leak a body
 *    that is not in the variable it was given.
 */
class Fictbase_Access {

	/** Anyone, logged in or not. */
	const LEVEL_PUBLIC = 'public';

	/** Any logged-in user. The wall the free plugin has always had. */
	const LEVEL_MEMBERS = 'members';

	/** Requires an entitlement. Sold in Phase 2; denied by default until then. */
	const LEVEL_PAID = 'paid';

	/** Chapters only: "whatever the story says". The default for every chapter. */
	const LEVEL_INHERIT = 'inherit';

	/** Words of a locked chapter shown above the wall. */
	const TEASER_WORDS = 200;

	/** Levels a story may be set to. */
	public static function story_levels(): array {
		return [ self::LEVEL_PUBLIC, self::LEVEL_MEMBERS, self::LEVEL_PAID ];
	}

	/** Levels a chapter may be set to. */
	public static function chapter_levels(): array {
		return array_merge( [ self::LEVEL_INHERIT ], self::story_levels() );
	}

	/**
	 * May this site offer chapters for sale at all?
	 *
	 * False in the free plugin, and false in Pro until the Author tier exists.
	 * It gates the *option in the admin*, not the gate itself: a chapter
	 * already set to `paid` stays locked whatever this returns, because a
	 * writer whose plan lapsed must never accidentally publish a paid
	 * catalogue for free.
	 */
	public static function selling_enabled(): bool {
		return (bool) apply_filters( 'fictbase_selling_enabled', false );
	}

	/**
	 * The levels the admin may actually offer, as value => label.
	 *
	 * `paid` is offered only where selling is enabled, but is kept in the list
	 * when the row is already set to it, so an existing setting is never
	 * silently rewritten by a form that could not display it.
	 */
	public static function options( bool $allow_inherit = false, string $current = '' ): array {
		$levels = $allow_inherit ? self::chapter_levels() : self::story_levels();
		$out    = [];
		foreach ( $levels as $level ) {
			if ( $level === self::LEVEL_PAID && ! self::selling_enabled() && $current !== self::LEVEL_PAID ) {
				continue;
			}
			$out[ $level ] = self::label( $level );
		}
		return $out;
	}

	/**
	 * Levels to render greyed out beside the real ones, as value => label.
	 *
	 * Empty here, and deliberately so: the free plugin advertises nothing. It
	 * offers the seam and lets an add-on decide whether a level is worth
	 * showing a writer they cannot pick yet. Whatever comes back is display
	 * only -- a locked option is never submittable, and the save path validates
	 * against the levels, not against this list.
	 *
	 * Anything already selectable is dropped, so a filter can never turn a
	 * working option into a dead one.
	 */
	public static function locked_options( bool $allow_inherit = false, string $current = '' ): array {
		$locked = apply_filters( 'fictbase_access_locked_options', [], $allow_inherit, $current );
		if ( ! is_array( $locked ) ) {
			return [];
		}
		return array_diff_key( $locked, self::options( $allow_inherit, $current ) );
	}

	/** Human labels, for admin selects. */
	public static function label( string $level ): string {
		switch ( $level ) {
			case self::LEVEL_MEMBERS:
				return __( 'Members only — reader must log in', 'fictbase' );
			case self::LEVEL_PAID:
				return __( 'Paid — reader must buy it', 'fictbase' );
			case self::LEVEL_INHERIT:
				return __( 'Same as the story', 'fictbase' );
			default:
				return __( 'Public — anyone can read it', 'fictbase' );
		}
	}

	/**
	 * Coerce anything into a level this class understands.
	 *
	 * Unknown values fall back to the *safe* end, not the permissive one: a
	 * chapter falls back to `inherit` so it follows its story, and a story
	 * falls back to `public` because that is what every story was before this
	 * column existed and silently locking an installed site's catalogue would
	 * be worse than the alternative.
	 */
	public static function sanitize_level( $value, bool $allow_inherit = false ): string {
		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';
		$valid = $allow_inherit ? self::chapter_levels() : self::story_levels();
		if ( in_array( $value, $valid, true ) ) {
			return $value;
		}
		return $allow_inherit ? self::LEVEL_INHERIT : self::LEVEL_PUBLIC;
	}

	/**
	 * The level to actually store, given what a form submitted.
	 *
	 * sanitize_level() alone is not enough on the way in. It accepts `paid`
	 * whatever the licence says, because it is also the *read* path -- every
	 * row goes through it on the way out -- and refusing `paid` there would
	 * turn every chapter a site already sells public the day a licence lapsed.
	 *
	 * So the licence check lives here, on the write path only, and mirrors
	 * what options() does on screen: a site that cannot sell cannot newly set
	 * `paid`, but a row already on `paid` keeps it. Without this, `paid` was
	 * only ever missing from the dropdown, and a forged POST stored it.
	 *
	 * @param mixed  $value  What the form submitted.
	 * @param bool   $allow_inherit True for chapters.
	 * @param string $stored The level already on the row, '' when creating.
	 */
	public static function sanitize_level_for_save( $value, bool $allow_inherit = false, string $stored = '' ): string {
		$levels = $allow_inherit ? self::chapter_levels() : self::story_levels();
		$clean  = is_string( $value ) ? strtolower( trim( $value ) ) : '';
		$known  = in_array( $clean, $levels, true );

		// `paid` needs a licence behind it. A row already on `paid` keeps it,
		// so a lapsed Author licence stops new sales without giving away work
		// the site is already selling.
		$refused = self::LEVEL_PAID === $clean
			&& ! self::selling_enabled()
			&& self::LEVEL_PAID !== self::sanitize_level( $stored, $allow_inherit );

		if ( $known && ! $refused ) {
			return $clean;
		}

		// Nothing usable came in. Keep what the row already has rather than
		// falling back to a level nobody chose: the submitted value here is
		// either junk or something the licence refuses, and neither is a
		// reason to change who can read a story. This is what a blank
		// `access_level` used to do -- one forged submission and a
		// members-only story was public, which is the opposite of the
		// mistake worth making.
		if ( '' !== $stored ) {
			return self::sanitize_level( $stored, $allow_inherit );
		}

		// Creating, so there is nothing to keep. Falls back the same way an
		// unknown value does: a chapter follows its story, a story stays as
		// every story was before this column existed.
		return $allow_inherit ? self::LEVEL_INHERIT : self::LEVEL_PUBLIC;
	}

	/**
	 * Would this submission be refused, and is it worth telling the writer?
	 *
	 * Separate from the sanitiser because they answer different questions.
	 * The sanitiser decides what to store and must never fail; this decides
	 * whether the screen owes the writer an explanation. Only `paid` counts:
	 * junk in the field is a broken form or a forged request, and neither
	 * wants a message written for a human.
	 */
	public static function save_was_refused( $value, bool $allow_inherit = false, string $stored = '' ): bool {
		$clean = is_string( $value ) ? strtolower( trim( $value ) ) : '';

		return self::LEVEL_PAID === $clean
			&& ! self::selling_enabled()
			&& self::LEVEL_PAID !== self::sanitize_level( $stored, $allow_inherit );
	}

	/** The story's own level. */
	public static function story_level( $story ): string {
		if ( ! $story ) {
			return self::LEVEL_PUBLIC;
		}
		return self::sanitize_level( $story->access_level ?? self::LEVEL_PUBLIC );
	}

	/**
	 * The level actually in force for a chapter.
	 *
	 * The chapter's own level wins unless it is `inherit`, in which case the
	 * story's applies. One rule, no special cases -- which is what makes "free
	 * samples inside a paid story" work without a second concept: the story is
	 * `paid` and the sample chapters are explicitly `public`.
	 */
	public static function resolve( $chapter, $story ): string {
		$own = self::sanitize_level( $chapter->access_level ?? self::LEVEL_INHERIT, true );
		if ( $own !== self::LEVEL_INHERIT ) {
			return $own;
		}
		return self::story_level( $story );
	}

	/**
	 * May this viewer read the full body?
	 *
	 * @param object      $chapter Chapter row.
	 * @param object|null $story   Its story row.
	 * @param int|null    $user_id Defaults to the current user.
	 */
	public static function can_read( $chapter, $story = null, ?int $user_id = null ): bool {
		return self::denial_reason( $chapter, $story, $user_id ) === '';
	}

	/**
	 * Why the body is withheld: '' (it isn't), 'members', or 'paid'.
	 *
	 * Returning the reason rather than a bool is what lets one wall render two
	 * different calls to action without the template deciding anything.
	 */
	public static function denial_reason( $chapter, $story = null, ?int $user_id = null ): string {
		$level = self::resolve( $chapter, $story );
		if ( $level === self::LEVEL_PUBLIC ) {
			return '';
		}

		$user_id = null === $user_id ? get_current_user_id() : $user_id;

		// The writer and the site owner always see their own work. Without
		// this they cannot preview what they are about to charge for.
		if ( self::can_manage( $story, $user_id ) ) {
			return '';
		}

		if ( ! $user_id ) {
			// Not logged in. Even a paid chapter asks for a login first --
			// there is no guest checkout, so this is the true next step.
			return $level === self::LEVEL_PAID ? self::LEVEL_PAID : self::LEVEL_MEMBERS;
		}

		if ( $level === self::LEVEL_MEMBERS ) {
			return '';
		}

		// Paid. False unless the entitlements table says this reader bought it,
		// which is the correct default: the gate is closed unless something can
		// prove it should be open.
		if ( self::has_entitlement( $user_id, $chapter, $story ) ) {
			return '';
		}

		return self::LEVEL_PAID;
	}

	/**
	 * Does this user hold an entitlement covering the chapter?
	 *
	 * Answered by the free plugin from its own table, deliberately. Payment
	 * lives in Pro, but the answer must survive Pro being deactivated or a
	 * licence lapsing: a writer whose licence expires should stop being able to
	 * sell, and the readers who already bought must not lose what they bought.
	 *
	 * A story-level entitlement covers every chapter in that story, including
	 * ones published after the purchase.
	 *
	 * The filter is an override, not the source. Anything hooking it is
	 * granting paid access, so it belongs in exactly one place.
	 */
	public static function has_entitlement( int $user_id, $chapter, $story = null ): bool {
		$chapter_id = (int) ( $chapter->id ?? 0 );
		$story_id   = (int) ( $story->id ?? ( $chapter->story_id ?? 0 ) );

		$has = class_exists( 'Fictbase_Entitlements' )
			&& Fictbase_Entitlements::covers_chapter( $user_id, $chapter_id, $story_id );

		return (bool) apply_filters( 'fictbase_user_has_entitlement', $has, $user_id, $chapter, $story );
	}

	/** The site owner, or the story's own author. */
	public static function can_manage( $story, ?int $user_id = null ): bool {
		$user_id = null === $user_id ? get_current_user_id() : $user_id;
		if ( ! $user_id ) {
			return false;
		}
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}
		return $story && (int) ( $story->wp_author_id ?? 0 ) === $user_id;
	}

	/**
	 * The chapter as this viewer is allowed to receive it.
	 *
	 * Returns a *copy*. When the chapter is locked, `content` is the teaser and
	 * nothing else -- the full body never reaches the caller, so it cannot
	 * reach a template, a REST response, a feed or a cache. Three fields are
	 * added for whoever renders it:
	 *
	 *   fb_locked      bool    is the body withheld
	 *   fb_lock_reason string  '' | 'members' | 'paid'
	 *   fb_level       string  the resolved level, for badges
	 */
	public static function redact( $chapter, $story = null, ?int $user_id = null ) {
		if ( ! $chapter ) {
			return $chapter;
		}

		$copy   = clone $chapter;
		$level  = self::resolve( $chapter, $story );
		$reason = self::denial_reason( $chapter, $story, $user_id );

		$copy->fb_level       = $level;
		$copy->fb_lock_reason = $reason;
		$copy->fb_locked      = ( $reason !== '' );

		if ( $copy->fb_locked ) {
			$copy->content = self::teaser( $chapter->content ?? '' );
		}

		return $copy;
	}

	/**
	 * The free opening of a locked chapter. Plain text, no markup carried over.
	 *
	 * Capped at half the chapter as well as at the word limit. Without the
	 * second cap a chapter shorter than the limit is handed over in full, and
	 * the shortest chapters are exactly the ones a writer is most likely to
	 * price cheaply -- a 180-word chapter behind a 200-word teaser is not
	 * behind anything.
	 */
	public static function teaser( string $content ): string {
		$plain = wp_strip_all_tags( $content );
		if ( $plain === '' ) {
			return '';
		}

		$limit = (int) apply_filters( 'fictbase_teaser_words', self::TEASER_WORDS );
		$total = count( preg_split( '/\s+/', trim( $plain ), -1, PREG_SPLIT_NO_EMPTY ) ?: [] );
		$limit = min( max( 0, $limit ), intdiv( $total, 2 ) );

		return wp_trim_words( $plain, $limit, '' );
	}

	/**
	 * Tell every cache layer not to store this response.
	 *
	 * The bypass nobody sees coming: a full-page cache stores the *unlocked*
	 * page rendered for a logged-in reader and serves it to the next anonymous
	 * visitor. Nothing in the browser is involved and no plugin code runs on
	 * the second request, so no amount of gating in PHP helps.
	 *
	 * Called whenever the response depended on who was asking -- which means
	 * whenever the level is not public, including for the reader who *can*
	 * read it, since theirs is the copy that would leak.
	 */
	/**
	 * Is anything on this site behind a gate at all -- members or paid?
	 *
	 * Asked by the admin so it can tell a site that merely *could* lock things
	 * from one that has. Warnings about the reader's way in are noise on the
	 * first and the whole point on the second.
	 *
	 * Deliberately ignores `selling_enabled()` and the licence: `members` is
	 * offered by the free plugin to everyone, and a lapsed Author licence
	 * hides the paid option but leaves the rows locked. Both still need
	 * saying so.
	 */
	public static function has_gated_content(): bool {
		global $wpdb;

		$stories  = $wpdb->prefix . 'fictbase_stories';
		$chapters = $wpdb->prefix . 'fictbase_chapters';

		// Two cheap lookups rather than a union, stories first because it is
		// the smaller table and usually answers it. `LIMIT 1` because the
		// count is never wanted -- only whether there is one.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT 1 FROM {$stories} WHERE access_level != %s LIMIT 1",
			self::LEVEL_PUBLIC
		) );

		if ( $found ) {
			return true;
		}

		// A chapter on `inherit` is not itself a gate -- it follows a story,
		// and that story was just checked.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT 1 FROM {$chapters} WHERE access_level NOT IN ( %s, %s ) LIMIT 1",
			self::LEVEL_INHERIT,
			self::LEVEL_PUBLIC
		) );
	}

	public static function mark_private(): void {
		if ( headers_sent() ) {
			return;
		}

		// WordPress core, and anything honouring its headers.
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );

		// The constants the major page caches look for.
		foreach ( [ 'DONOTCACHEPAGE', 'DONOTCACHEOBJECT', 'DONOTCACHEDB', 'DONOTMINIFY' ] as $flag ) {
			if ( ! defined( $flag ) ) {
				define( $flag, true );
			}
		}

		// LiteSpeed, which is what our own managed sites run on.
		do_action( 'litespeed_control_set_nocache', 'fictbase gated content' );
	}
}
