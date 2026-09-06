<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Who may read what.
 *
 * This lives in the free plugin on purpose, and so does the table. Payment
 * code stays in Pro, but the *answer* to "has this reader paid for this?" must
 * survive Pro being deactivated or a licence lapsing. A writer whose licence
 * expires should stop being able to sell; the people who already bought must
 * not lose what they bought.
 *
 * Rows are written only by a verified payment webhook or by an admin acting
 * deliberately. Nothing the browser can reach writes here.
 */
class Fictbase_Entitlements {

	const TYPE_CHAPTER = 'chapter';
	const TYPE_STORY   = 'story';

	const SOURCE_PURCHASE = 'purchase';
	const SOURCE_MANUAL   = 'manual';
	const SOURCE_IMPORT   = 'import';

	/** Per-request memo. A gated story page asks about every chapter it lists. */
	private static array $cache = [];

	/**
	 * $wpdb, or null.
	 *
	 * Null only happens outside a booted WordPress. Every caller treats that as
	 * "no entitlement", which is the fail-safe direction: with no way to check,
	 * the gate stays shut.
	 */
	private static function db() {
		global $wpdb;
		return is_object( $wpdb ) ? $wpdb : null;
	}

	private static function table(): string {
		return self::db()->prefix . 'fictbase_entitlements';
	}

	private static function valid_type( string $type ): string {
		return $type === self::TYPE_STORY ? self::TYPE_STORY : self::TYPE_CHAPTER;
	}

	/**
	 * Does this user hold a live entitlement for exactly this object?
	 *
	 * A revoked row is not an entitlement. It is kept rather than deleted so a
	 * refund that is later disputed still has a trail.
	 */
	public static function has( int $user_id, string $object_type, int $object_id ): bool {
		if ( $user_id <= 0 || $object_id <= 0 || ! self::db() ) {
			return false;
		}

		$type = self::valid_type( $object_type );
		$key  = $user_id . ':' . $type . ':' . $object_id;

		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}

		$wpdb  = self::db();
		$table = self::table();

		$found = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$table}
			 WHERE wp_user_id = %d AND object_type = %s AND object_id = %d
			   AND revoked_at IS NULL
			 LIMIT 1",
			$user_id,
			$type,
			$object_id
		) );

		return self::$cache[ $key ] = ( null !== $found );
	}

	/**
	 * Does this user hold an entitlement covering this chapter?
	 *
	 * Either the chapter itself, or the story it belongs to — buying a story
	 * bundle unlocks every chapter in it, including ones published later.
	 */
	public static function covers_chapter( int $user_id, int $chapter_id, int $story_id = 0 ): bool {
		if ( self::has( $user_id, self::TYPE_CHAPTER, $chapter_id ) ) {
			return true;
		}

		return $story_id > 0 && self::has( $user_id, self::TYPE_STORY, $story_id );
	}

	/**
	 * Grant, or un-revoke a row that already exists.
	 *
	 * The UNIQUE KEY on (user, type, id) means a reader who was refunded and
	 * buys again updates their existing row rather than growing a second one,
	 * so this is an upsert and not an insert. Returns true if the entitlement
	 * is live afterwards.
	 */
	public static function grant( int $user_id, string $object_type, int $object_id, string $order_ref = '', string $source = self::SOURCE_PURCHASE ): bool {
		if ( $user_id <= 0 || $object_id <= 0 || ! self::db() ) {
			return false;
		}

		$wpdb  = self::db();
		$table = self::table();
		$type  = self::valid_type( $object_type );

		$existing = $wpdb->get_var( $wpdb->prepare(
			"SELECT id FROM {$table} WHERE wp_user_id = %d AND object_type = %s AND object_id = %d LIMIT 1",
			$user_id,
			$type,
			$object_id
		) );

		if ( $existing ) {
			$wpdb->update(
				$table,
				[
					'revoked_at' => null,
					'order_ref'  => $order_ref,
					'source'     => $source,
					'granted_at' => current_time( 'mysql' ),
				],
				[ 'id' => (int) $existing ],
				[ '%s', '%s', '%s', '%s' ],
				[ '%d' ]
			);
		} else {
			$wpdb->insert(
				$table,
				[
					'wp_user_id'  => $user_id,
					'object_type' => $type,
					'object_id'   => $object_id,
					'order_ref'   => $order_ref,
					'source'      => $source,
					'granted_at'  => current_time( 'mysql' ),
				],
				[ '%d', '%s', '%d', '%s', '%s', '%s' ]
			);
		}

		self::flush_cache();

		/**
		 * Fires after a reader gains access to something.
		 *
		 * @param int    $user_id
		 * @param string $type      'chapter' or 'story'
		 * @param int    $object_id
		 * @param string $order_ref
		 */
		do_action( 'fictbase_entitlement_granted', $user_id, $type, $object_id, $order_ref );

		return true;
	}

	/**
	 * Take access away. Stamps the row rather than deleting it.
	 *
	 * Called on a refund. Returns true if a live entitlement was revoked.
	 */
	public static function revoke( int $user_id, string $object_type, int $object_id ): bool {
		if ( $user_id <= 0 || $object_id <= 0 || ! self::db() ) {
			return false;
		}

		$wpdb = self::db();

		$rows = $wpdb->update(
			self::table(),
			[ 'revoked_at' => current_time( 'mysql' ) ],
			[
				'wp_user_id'  => $user_id,
				'object_type' => self::valid_type( $object_type ),
				'object_id'   => $object_id,
				'revoked_at'  => null,
			],
			[ '%s' ],
			[ '%d', '%s', '%d', '%s' ]
		);

		self::flush_cache();

		if ( $rows ) {
			do_action( 'fictbase_entitlement_revoked', $user_id, self::valid_type( $object_type ), $object_id );
		}

		return (bool) $rows;
	}

	/** Every live entitlement held by one reader, newest first. */
	public static function for_user( int $user_id ): array {
		if ( $user_id <= 0 || ! self::db() ) {
			return [];
		}

		$wpdb  = self::db();
		$table = self::table();

		return (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT object_type, object_id, order_ref, source, granted_at
			 FROM {$table}
			 WHERE wp_user_id = %d AND revoked_at IS NULL
			 ORDER BY granted_at DESC",
			$user_id
		) );
	}

	/**
	 * One reader's purchases, with enough about each to put it on a page.
	 *
	 * Two queries rather than one UNION: a chapter reaches its story through a
	 * join and a story bundle does not, so the two shapes have nothing useful
	 * in common until they are merged here.
	 *
	 * The joins are LEFT, not INNER. A row whose chapter has since been
	 * deleted still stands for money the reader paid, and dropping it silently
	 * turns "where is the thing I bought" into a page showing nothing at all.
	 * Missing content comes back with a null title for the caller to label.
	 *
	 * @return array<int,object> Newest purchase first.
	 */
	public static function library_for_user( int $user_id ): array {
		if ( $user_id <= 0 || ! self::db() ) {
			return [];
		}

		$wpdb     = self::db();
		$table    = self::table();
		$stories  = $wpdb->prefix . 'fictbase_stories';
		$chapters = $wpdb->prefix . 'fictbase_chapters';

		$story_rows = (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT e.object_type, e.object_id, e.granted_at, e.source, e.order_ref,
			        e.object_id AS story_id, s.title AS story_title, s.slug AS story_slug,
			        s.cover_image_url, s.story_status,
			        NULL AS chapter_number, NULL AS chapter_title, NULL AS chapter_status
			 FROM {$table} e
			 LEFT JOIN {$stories} s ON s.id = e.object_id
			 WHERE e.wp_user_id = %d AND e.revoked_at IS NULL AND e.object_type = %s",
			$user_id,
			self::TYPE_STORY
		) );

		$chapter_rows = (array) $wpdb->get_results( $wpdb->prepare(
			"SELECT e.object_type, e.object_id, e.granted_at, e.source, e.order_ref,
			        c.story_id, s.title AS story_title, s.slug AS story_slug,
			        s.cover_image_url, s.story_status,
			        c.chapter_number, c.title AS chapter_title, c.chapter_status
			 FROM {$table} e
			 LEFT JOIN {$chapters} c ON c.id = e.object_id
			 LEFT JOIN {$stories} s ON s.id = c.story_id
			 WHERE e.wp_user_id = %d AND e.revoked_at IS NULL AND e.object_type = %s",
			$user_id,
			self::TYPE_CHAPTER
		) );

		// A reader who bought a chapter and later the whole story holds both
		// rows. Both are real purchases so both stay on the page, but the
		// chapter is flagged, otherwise it reads as being charged twice for
		// the same text.
		$owned_stories = [];
		foreach ( $story_rows as $row ) {
			$owned_stories[ (int) $row->object_id ] = true;
		}

		$rows = array_merge( $story_rows, $chapter_rows );

		foreach ( $rows as $row ) {
			$row->covered_by_story = ( $row->object_type === self::TYPE_CHAPTER
				&& isset( $owned_stories[ (int) $row->story_id ] ) );
		}

		usort(
			$rows,
			static fn( $a, $b ) => strcmp( (string) $b->granted_at, (string) $a->granted_at )
		);

		return $rows;
	}

	/** How many readers hold a live entitlement for one object. */
	public static function count_for_object( string $object_type, int $object_id ): int {
		if ( $object_id <= 0 || ! self::db() ) {
			return 0;
		}

		$wpdb  = self::db();
		$table = self::table();

		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$table}
			 WHERE object_type = %s AND object_id = %d AND revoked_at IS NULL",
			self::valid_type( $object_type ),
			$object_id
		) );
	}

	/**
	 * How many readers would lose something if this chapter went away.
	 *
	 * Its own buyers plus everyone holding the story bundle, because a bundle
	 * covers every chapter in it. Deleting a chapter twelve people paid for is
	 * not a content decision, it is taking back something that was sold, and
	 * the admin refuses on the strength of this number.
	 */
	public static function sold_count_for_chapter( int $chapter_id, int $story_id ): int {
		return self::count_for_object( self::TYPE_CHAPTER, $chapter_id )
			+ ( $story_id > 0 ? self::count_for_object( self::TYPE_STORY, $story_id ) : 0 );
	}

	/** The same question for a whole story: the bundle plus every chapter sold in it. */
	public static function sold_count_for_story( int $story_id ): int {
		if ( $story_id <= 0 || ! self::db() ) {
			return 0;
		}

		$wpdb     = self::db();
		$table    = self::table();
		$chapters = $wpdb->prefix . 'fictbase_chapters';

		$chapter_sales = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} e
			 INNER JOIN {$chapters} c ON c.id = e.object_id
			 WHERE e.object_type = %s AND e.revoked_at IS NULL AND c.story_id = %d",
			self::TYPE_CHAPTER,
			$story_id
		) );

		return self::count_for_object( self::TYPE_STORY, $story_id ) + $chapter_sales;
	}

	/**
	 * Is there any entitlement row at all, live or revoked?
	 *
	 * The admin uses this to decide whether the access screen is worth showing.
	 * A writer who has never sold anything does not need a support tool for
	 * sales; a writer whose licence lapsed still does, because the people who
	 * bought before it lapsed are still out there.
	 */
	public static function any_exist(): bool {
		if ( ! self::db() ) {
			return false;
		}

		$wpdb  = self::db();
		$table = self::table();

		return (bool) $wpdb->get_var( "SELECT id FROM {$table} LIMIT 1" );
	}

	/**
	 * Entitlements across every reader, for the admin screen.
	 *
	 * Revoked rows are included by default. This is the screen somebody opens
	 * when a reader says "I paid and I cannot read it", and half the time the
	 * answer is a revoked row with a date on it. Hiding those would hide the
	 * answer.
	 *
	 * @param array $args status: all|live|revoked, search: login or email,
	 *                    limit, offset.
	 * @return array<int,object>
	 */
	public static function search( array $args = [] ): array {
		if ( ! self::db() ) {
			return [];
		}

		$wpdb  = self::db();
		$table = self::table();
		$users = $wpdb->users;

		$limit  = max( 1, min( 200, (int) ( $args['limit'] ?? 25 ) ) );
		$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );

		[ $where, $params ] = self::search_where( $args );

		// LIMIT and OFFSET are cast ints, never strings, so they go through
		// prepare() with the rest rather than being concatenated in.
		$params[] = $limit;
		$params[] = $offset;

		$sql = "SELECT e.*, u.user_login, u.user_email, u.display_name
			 FROM {$table} e
			 LEFT JOIN {$users} u ON u.ID = e.wp_user_id
			 {$where}
			 ORDER BY e.granted_at DESC, e.id DESC
			 LIMIT %d OFFSET %d";

		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/** How many rows `search()` would return without the limit. */
	public static function count_search( array $args = [] ): int {
		if ( ! self::db() ) {
			return 0;
		}

		$wpdb  = self::db();
		$table = self::table();
		$users = $wpdb->users;

		[ $where, $params ] = self::search_where( $args );

		$sql = "SELECT COUNT(*)
			 FROM {$table} e
			 LEFT JOIN {$users} u ON u.ID = e.wp_user_id
			 {$where}";

		if ( ! $params ) {
			return (int) $wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * The WHERE shared by search() and count_search(), so a filter can never
	 * mean one thing in the list and another in the count above it.
	 *
	 * @return array{0:string,1:array}
	 */
	private static function search_where( array $args ): array {
		$wpdb   = self::db();
		$clause = [];
		$params = [];

		$status = (string) ( $args['status'] ?? 'all' );
		if ( $status === 'live' ) {
			$clause[] = 'e.revoked_at IS NULL';
		} elseif ( $status === 'revoked' ) {
			$clause[] = 'e.revoked_at IS NOT NULL';
		}

		$search = trim( (string) ( $args['search'] ?? '' ) );
		if ( $search !== '' ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$clause[] = '( u.user_login LIKE %s OR u.user_email LIKE %s OR u.display_name LIKE %s )';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		return [ $clause ? 'WHERE ' . implode( ' AND ', $clause ) : '', $params ];
	}

	public static function flush_cache(): void {
		self::$cache = [];
	}
}
