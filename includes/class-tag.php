<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Story tags.
 *
 * A join table, not a WordPress taxonomy. `register_taxonomy( 'fb_tag',
 * 'fb_story' )` was in this plugin for four releases and could never have
 * worked: it attaches terms to an `fb_story` post, and no `fb_story` post is
 * ever created, because stories are rows in fictbase_stories. 2.7.0 deletes
 * that registration and builds tags the way the rest of the plugin is built.
 *
 * Two tables:
 *
 *   fictbase_tags        one row per tag
 *   fictbase_story_tags  (story_id, tag_id) as the primary key
 *
 * The composite primary key is what makes attach() idempotent, and it is
 * deliberately the database's job rather than this class's. A check-then-insert
 * in PHP is a race: two requests saving the same story at once both see no row
 * and both insert. INSERT IGNORE against a unique key cannot do that.
 *
 * Tags are identified by slug, never by name. "Slow Burn", "slow burn" and
 * "slow-burn" are one tag; the name is what gets displayed, the slug is what
 * decides identity. Without that rule a catalogue accumulates four spellings of
 * enemies-to-lovers and four tag archives, each with a quarter of the stories.
 */
class Fictbase_Tag {

	/**
	 * Tags a single story may carry.
	 *
	 * A cap, not a guideline. Tag archives are indexable pages, and a story
	 * that lists sixty tags is not describing itself, it is farming them.
	 */
	const MAX_PER_STORY = 20;

	/** Longest tag name accepted. Anything longer is a sentence, not a tag. */
	const MAX_NAME_LEN = 60;

	/** Table names are built from $wpdb->prefix alone -- never from input. */
	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'fictbase_tags';
	}

	private static function join_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'fictbase_story_tags';
	}

	private static function stories_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'fictbase_stories';
	}

	/** The public archive for one tag. */
	public static function url( string $slug ): string {
		return home_url( '/stories/tag/' . rawurlencode( $slug ) . '/' );
	}

	// -------------------------------------------------------------------------
	// Reading
	// -------------------------------------------------------------------------

	/**
	 * Every tag, with the number of publicly visible stories on each.
	 *
	 * The count is of stories a visitor could actually reach, which is why it
	 * joins through story_status rather than counting join rows: a tag used
	 * only by drafts is a tag with an empty archive, and the admin screen
	 * should say 0 rather than 3.
	 *
	 * @param array $args in_use_only — drop tags no published story carries.
	 */
	public static function get_all( array $args = [] ): array {
		global $wpdb;
		$t  = self::table();
		$j  = self::join_table();
		$s  = self::stories_table();
		$in = array_fill( 0, count( Fictbase_Story::public_statuses() ), '%s' );

		$having = ! empty( $args['in_use_only'] ) ? 'HAVING story_count > 0' : '';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT t.id, t.name, t.slug, t.created_at,
			        COUNT( s.id ) AS story_count
			   FROM {$t} t
			   LEFT JOIN {$j} j ON j.tag_id = t.id
			   LEFT JOIN {$s} s ON s.id = j.story_id
			                   AND s.story_status IN ( " . implode( ',', $in ) . " )
			  GROUP BY t.id, t.name, t.slug, t.created_at
			  {$having}
			  ORDER BY story_count DESC, t.name ASC",
			Fictbase_Story::public_statuses()
		) ) ?: [];
	}

	public static function get_by_id( int $id ): ?object {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ) ?: null;
	}

	public static function get_by_slug( string $slug ): ?object {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE slug = %s", $slug ) ) ?: null;
	}

	/** The tags on one story, in display order. */
	public static function for_story( int $story_id ): array {
		if ( $story_id < 1 ) {
			return [];
		}
		global $wpdb;
		$t = self::table();
		$j = self::join_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT t.id, t.name, t.slug
			   FROM {$j} j
			   INNER JOIN {$t} t ON t.id = j.tag_id
			  WHERE j.story_id = %d
			  ORDER BY t.name ASC",
			$story_id
		) ) ?: [];
	}

	/**
	 * Tags for many stories at once, keyed by story id.
	 *
	 * One query for a whole archive page. for_story() in a loop is the same
	 * data and twelve more round trips.
	 *
	 * @return array<int,array> story id => list of tag rows
	 */
	public static function for_stories( array $story_ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $story_ids ) ) ) );
		if ( ! $ids ) {
			return [];
		}
		global $wpdb;
		$t            = self::table();
		$j            = self::join_table();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT j.story_id, t.id, t.name, t.slug
			   FROM {$j} j
			   INNER JOIN {$t} t ON t.id = j.tag_id
			  WHERE j.story_id IN ( {$placeholders} )
			  ORDER BY t.name ASC",
			$ids
		) ) ?: [];

		$out = [];
		foreach ( $rows as $row ) {
			$out[ (int) $row->story_id ][] = $row;
		}
		return $out;
	}

	/**
	 * Publicly visible stories carrying a tag.
	 *
	 * Delegated to the story repository rather than joined here. Listing
	 * stories with a filter is what Fictbase_Story::get_all() already does,
	 * chapter counts and all; a second SELECT in this class would be the same
	 * query with one more place to forget something.
	 *
	 * public_statuses() and not is_viewable(): this is an archive an anonymous
	 * visitor reads, so a draft belongs nowhere in it, whoever is logged in.
	 */
	public static function stories_for_tag( int $tag_id, array $args = [] ): array {
		if ( $tag_id < 1 ) {
			return [];
		}
		return Fictbase_Story::get_all( [
			'tag_id'   => $tag_id,
			'statuses' => Fictbase_Story::public_statuses(),
			'limit'    => max( 1, absint( $args['limit'] ?? 12 ) ),
			'offset'   => max( 0, absint( $args['offset'] ?? 0 ) ),
		] );
	}

	public static function count_stories_for_tag( int $tag_id ): int {
		if ( $tag_id < 1 ) {
			return 0;
		}
		return Fictbase_Story::get_count( [
			'tag_id'   => $tag_id,
			'statuses' => Fictbase_Story::public_statuses(),
		] );
	}

	// -------------------------------------------------------------------------
	// Writing
	// -------------------------------------------------------------------------

	/** The display name, trimmed, stripped and capped. '' if there is nothing left. */
	public static function sanitize_name( $raw ): string {
		$name = sanitize_text_field( is_string( $raw ) ? $raw : '' );
		$name = trim( preg_replace( '/\s+/u', ' ', $name ) ?? $name );
		if ( function_exists( 'mb_substr' ) && mb_strlen( $name ) > self::MAX_NAME_LEN ) {
			$name = trim( mb_substr( $name, 0, self::MAX_NAME_LEN ) );
		}
		return $name;
	}

	/**
	 * The tag with this name, creating it if it is new.
	 *
	 * Identity is the slug. A name that slugs to something already stored
	 * returns the existing row rather than a second tag with a different
	 * capitalisation.
	 */
	public static function find_or_create( string $name ): ?object {
		$name = self::sanitize_name( $name );
		if ( '' === $name ) {
			return null;
		}
		$slug = sanitize_title( $name );
		if ( '' === $slug ) {
			// A name made entirely of characters sanitize_title() drops --
			// punctuation, or a script it cannot transliterate. There is no
			// URL to give its archive, so there is no tag to make.
			return null;
		}

		$existing = self::get_by_slug( $slug );
		if ( $existing ) {
			return $existing;
		}

		global $wpdb;
		$ok = $wpdb->insert( self::table(), [
			'name' => $name,
			'slug' => $slug,
		], [ '%s', '%s' ] );

		if ( false === $ok ) {
			// Almost certainly the UNIQUE key: another request created the
			// same tag between the SELECT above and this INSERT. Read it back
			// rather than failing -- the caller wanted a tag with this slug,
			// and now there is one.
			return self::get_by_slug( $slug );
		}
		return self::get_by_id( (int) $wpdb->insert_id );
	}

	/** Rename a tag. The slug is identity and does not move. */
	public static function rename( int $id, string $name ): bool {
		$name = self::sanitize_name( $name );
		if ( $id < 1 || '' === $name ) {
			return false;
		}
		global $wpdb;
		return false !== $wpdb->update(
			self::table(),
			[ 'name' => $name ],
			[ 'id' => $id ],
			[ '%s' ],
			[ '%d' ]
		);
	}

	/** Delete a tag and every attachment to it. */
	public static function delete( int $id ): void {
		if ( $id < 1 ) {
			return;
		}
		global $wpdb;
		$wpdb->delete( self::join_table(), [ 'tag_id' => $id ], [ '%d' ] );
		$wpdb->delete( self::table(), [ 'id' => $id ], [ '%d' ] );
	}

	/**
	 * Attach a tag to a story. Attaching twice is not an error.
	 *
	 * INSERT IGNORE and not a SELECT first: the composite primary key already
	 * refuses the duplicate, and letting the database refuse it is the only
	 * version that is correct when two requests save the same story at once.
	 */
	public static function attach( int $story_id, int $tag_id ): bool {
		if ( $story_id < 1 || $tag_id < 1 ) {
			return false;
		}
		global $wpdb;
		$j = self::join_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return false !== $wpdb->query( $wpdb->prepare(
			"INSERT IGNORE INTO {$j} ( story_id, tag_id, created_at ) VALUES ( %d, %d, %s )",
			$story_id, $tag_id, current_time( 'mysql' )
		) );
	}

	public static function detach( int $story_id, int $tag_id ): bool {
		if ( $story_id < 1 || $tag_id < 1 ) {
			return false;
		}
		global $wpdb;
		return false !== $wpdb->delete(
			self::join_table(),
			[ 'story_id' => $story_id, 'tag_id' => $tag_id ],
			[ '%d', '%d' ]
		);
	}

	/** Every attachment for a story. Called when the story is deleted. */
	public static function detach_all_for_story( int $story_id ): void {
		if ( $story_id < 1 ) {
			return;
		}
		global $wpdb;
		$wpdb->delete( self::join_table(), [ 'story_id' => $story_id ], [ '%d' ] );
	}

	/**
	 * Make a story's tags exactly this list of names.
	 *
	 * Diffed rather than cleared and rewritten. Deleting every row first would
	 * mean a request that dies between the DELETE and the INSERTs leaves the
	 * story with no tags at all, and it would churn created_at on every save
	 * of an unrelated field.
	 *
	 * @return array The tag rows the story now carries.
	 */
	public static function set_for_story( int $story_id, array $names ): array {
		if ( $story_id < 1 ) {
			return [];
		}

		$wanted = [];
		foreach ( $names as $name ) {
			if ( count( $wanted ) >= self::MAX_PER_STORY ) {
				break;
			}
			$tag = self::find_or_create( (string) $name );
			if ( $tag ) {
				$wanted[ (int) $tag->id ] = $tag; // keyed, so a repeat is free
			}
		}

		$current = [];
		foreach ( self::for_story( $story_id ) as $tag ) {
			$current[ (int) $tag->id ] = $tag;
		}

		foreach ( array_diff_key( $wanted, $current ) as $id => $_tag ) {
			self::attach( $story_id, $id );
		}
		foreach ( array_diff_key( $current, $wanted ) as $id => $_tag ) {
			self::detach( $story_id, $id );
		}

		return array_values( $wanted );
	}

	/**
	 * Split what the editor's tag field submitted into names.
	 *
	 * Commas separate. Newlines separate too, because a writer pasting a list
	 * from somewhere else means those as separators whatever the field says.
	 */
	public static function parse_input( $raw ): array {
		$raw   = is_string( $raw ) ? wp_unslash( $raw ) : '';
		$parts = preg_split( '/[,\r\n]+/u', $raw ) ?: [];

		$names = [];
		foreach ( $parts as $part ) {
			$name = self::sanitize_name( $part );
			if ( '' !== $name ) {
				$names[] = $name;
			}
		}
		return $names;
	}

	/** The tag field's value for a story, ready to put in the input. */
	public static function to_input( int $story_id ): string {
		return implode( ', ', array_map(
			static fn( $tag ) => $tag->name,
			self::for_story( $story_id )
		) );
	}
}
