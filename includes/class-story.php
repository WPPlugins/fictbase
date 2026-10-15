<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Fictbase_Story {

	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'fictbase_stories';
	}

	private static function chapters_table() {
		global $wpdb;
		return $wpdb->prefix . 'fictbase_chapters';
	}

	/** The story/tag join table. Prefix only -- never built from input. */
	private static function story_tags_table() {
		global $wpdb;
		return $wpdb->prefix . 'fictbase_story_tags';
	}

	/**
	 * Return all stories (with chapter_count). Supports status, genre, limit,
	 * offset filters.
	 *
	 * 'status'   — a single status, or '' for no filter (admin listings).
	 * 'statuses' — an array of statuses to restrict to. Anything facing the
	 *              public must pass public_statuses() here: with no status
	 *              filter at all this returns drafts too, which is how the
	 *              stories archive was listing unpublished work.
	 */
	public static function get_all( $args = [] ) {
		global $wpdb;
		$args = wp_parse_args( $args, [
			'status'   => '',
			'statuses' => [],
			'genre'    => '',
			'tag_id'   => 0,
			'limit'    => 100,
			'offset'   => 0,
		] );

		$t      = self::table();
		$ct     = self::chapters_table();
		$where  = [];
		$params = [];
		$join   = '';

		// Tag is a filter on the story list like genre and status are, so it
		// lives here rather than in a second copy of this SELECT inside
		// Fictbase_Tag. One place builds a story listing.
		if ( ! empty( $args['tag_id'] ) ) {
			$join     = 'INNER JOIN ' . self::story_tags_table() . ' jt ON jt.story_id = s.id';
			$where[]  = 'jt.tag_id = %d';
			$params[] = absint( $args['tag_id'] );
		}

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 's.story_status = %s';
			$params[] = sanitize_text_field( $args['status'] );
		} elseif ( ! empty( $args['statuses'] ) ) {
			$list        = array_map( 'sanitize_text_field', (array) $args['statuses'] );
			$where[]     = 's.story_status IN ( ' . implode( ', ', array_fill( 0, count( $list ), '%s' ) ) . ' )';
			$params      = array_merge( $params, $list );
		}
		if ( ! empty( $args['genre'] ) ) {
			$where[]  = 's.genre = %s';
			$params[] = sanitize_text_field( $args['genre'] );
		}

		$where_sql = $where ? 'WHERE ' . implode( ' AND ', $where ) : '';
		$params[]  = absint( $args['limit'] );
		$params[]  = absint( $args['offset'] );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT s.*,
			 ( SELECT COUNT(*) FROM {$ct} c WHERE c.story_id = s.id ) AS chapter_count,
			 ( SELECT COUNT(*) FROM {$ct} c WHERE c.story_id = s.id AND c.chapter_status = 'published' ) AS published_chapter_count
			 FROM {$t} s {$join} {$where_sql} ORDER BY s.created_at DESC LIMIT %d OFFSET %d",
			...$params
		) ) ?: [];
	}

	/** Count stories matching optional status/genre filters (for pagination). */
	public static function get_count( $args = [] ) {
		global $wpdb;
		$args  = wp_parse_args( $args, [ 'status' => '', 'statuses' => [], 'genre' => '', 'tag_id' => 0 ] );
		$t     = self::table();
		$where = [];
		$params = [];
		$join   = '';

		// Aliased s, unlike the rest of this method's history, because the tag
		// filter joins another table and an unqualified story_status would be
		// ambiguous the moment it does.
		if ( ! empty( $args['tag_id'] ) ) {
			$join     = 'INNER JOIN ' . self::story_tags_table() . ' jt ON jt.story_id = s.id';
			$where[]  = 'jt.tag_id = %d';
			$params[] = absint( $args['tag_id'] );
		}

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 's.story_status = %s';
			$params[] = sanitize_text_field( $args['status'] );
		} elseif ( ! empty( $args['statuses'] ) ) {
			// Must mirror get_all, or the pager counts rows the list never shows.
			$list    = array_map( 'sanitize_text_field', (array) $args['statuses'] );
			$where[] = 's.story_status IN ( ' . implode( ', ', array_fill( 0, count( $list ), '%s' ) ) . ' )';
			$params  = array_merge( $params, $list );
		}
		if ( ! empty( $args['genre'] ) ) {
			$where[]  = 's.genre = %s';
			$params[] = sanitize_text_field( $args['genre'] );
		}

		$where_sql = $where ? 'WHERE ' . implode( ' AND ', $where ) : '';

		if ( $params ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} s {$join} {$where_sql}", ...$params ) );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} s" );
	}

	/** Return distinct non-empty genre values for filter UI. */
	public static function get_genres(): array {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_col( "SELECT DISTINCT genre FROM {$t} WHERE genre != '' AND genre IS NOT NULL ORDER BY genre ASC" ) ?: [];
	}

	/**
	 * Story statuses a logged-out visitor is allowed to see.
	 *
	 * Everything except 'draft'. Kept here rather than repeated at each call
	 * site so the REST API, the archive and the single-story route cannot
	 * drift apart -- they did, and drafts were readable through all three.
	 */
	public static function public_statuses(): array {
		return [ 'ongoing', 'completed', 'hiatus' ];
	}

	/**
	 * May the current user view this story?
	 *
	 * Mirrors how WordPress treats a draft post: hidden from visitors, visible
	 * to anyone who can edit content. Takes a row (or null) so callers can pass
	 * a lookup result straight in.
	 */
	public static function is_viewable( $story ): bool {
		if ( ! $story || empty( $story->story_status ) ) {
			return false;
		}
		if ( in_array( $story->story_status, self::public_statuses(), true ) ) {
			return true;
		}
		return current_user_can( 'edit_posts' );
	}

	public static function get_by_id( $id ) {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", absint( $id ) ) );
	}

	public static function get_by_slug( $slug ) {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE slug = %s", sanitize_title( $slug ) ) );
	}

	public static function count() {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" );
	}

	/** Insert a new story. Returns insert ID or false. */
	public static function create( $data ) {
		global $wpdb;
		$data = wp_parse_args( $data, [
			'wp_author_id'    => get_current_user_id(),
			'story_status'    => 'draft',
			'description'     => '',
			'cover_image_url' => '',
			'genre'           => '',
			'access_level'    => Fictbase_Access::LEVEL_PUBLIC,
			'content_rating'  => Fictbase_Ratings::default_rating(),
			'content_warnings' => '',
			'comments_enabled' => Fictbase_Comments::SETTING_INHERIT,
		] );

		$slug = self::unique_slug( sanitize_title( $data['title'] ) );

		// Same rule as update(): an id that is not a user who can write here
		// falls back to whoever is creating the story, never to nobody.
		$author_id = absint( $data['wp_author_id'] );
		if ( ! self::is_valid_author( $author_id ) ) {
			$author_id = get_current_user_id();
		}

		$inserted = $wpdb->insert( self::table(), [
			'wp_author_id'    => $author_id,
			'title'           => sanitize_text_field( $data['title'] ),
			'slug'            => $slug,
			'description'     => wp_kses_post( $data['description'] ),
			'cover_image_url' => esc_url_raw( $data['cover_image_url'] ),
			'genre'           => sanitize_text_field( $data['genre'] ),
			'story_status'    => self::valid_status( $data['story_status'] ),
			'access_level'    => Fictbase_Access::sanitize_level_for_save( $data['access_level'] ),
			// NULL, not 0. "No price set" and "free" are different states, and
			// only NULL lets a chapter inherit.
			'price_cents'         => self::price_or_null( $data['price_cents'] ?? null ),
			'chapter_price_cents' => self::price_or_null( $data['chapter_price_cents'] ?? null ),
			// A label, not a gate. Fictbase_Ratings fails *down* to 'general'
			// on anything it does not recognise -- the opposite of
			// Fictbase_Access, and deliberately so.
			'content_rating'      => Fictbase_Ratings::sanitize( $data['content_rating'] ),
			'content_warnings'    => Fictbase_Ratings::sanitize_warnings( $data['content_warnings'] ),
			'comments_enabled'    => Fictbase_Comments::sanitize_setting( $data['comments_enabled'] ),
			// $format is positional: anything appended above needs its type
			// appended below, in the same order.
		], [ '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s' ] );

		if ( $inserted === false ) {
			return new WP_Error( 'db_insert_failed', __( 'Failed to save story. Please try again.', 'fictbase' ), [ 'db_error' => $wpdb->last_error ] );
		}

		return $wpdb->insert_id;
	}

	/** Update an existing story. */
	public static function update( $id, $data ) {
		global $wpdb;
		$id = absint( $id );

		$allowed_statuses = [ 'draft', 'ongoing', 'completed', 'hiatus' ];
		$update   = [];
		$formats  = [];

		if ( isset( $data['title'] ) ) {
			$update['title'] = sanitize_text_field( $data['title'] );
			$formats[]       = '%s';
			$update['slug']  = self::unique_slug( sanitize_title( $data['title'] ), $id );
			$formats[]       = '%s';
		}
		if ( array_key_exists( 'description', $data ) ) {
			$update['description'] = wp_kses_post( $data['description'] );
			$formats[]             = '%s';
		}
		if ( array_key_exists( 'cover_image_url', $data ) ) {
			$update['cover_image_url'] = esc_url_raw( $data['cover_image_url'] );
			$formats[]                 = '%s';
		}
		if ( isset( $data['genre'] ) ) {
			$update['genre'] = sanitize_text_field( $data['genre'] );
			$formats[]       = '%s';
		}
		if ( isset( $data['story_status'] ) ) {
			$update['story_status'] = in_array( $data['story_status'], $allowed_statuses, true )
				? $data['story_status'] : 'draft';
			$formats[] = '%s';
		}

		// Reattributing a story. Anything that is not a user who can write
		// here is dropped rather than written: the column is what the byline,
		// the feed and Fictbase_Access::is_story_author() all read, so a bad
		// id would orphan the story instead of just mislabelling it.
		if ( isset( $data['wp_author_id'] ) && self::is_valid_author( absint( $data['wp_author_id'] ) ) ) {
			$update['wp_author_id'] = absint( $data['wp_author_id'] );
			$formats[]              = '%d';
		}
		if ( isset( $data['access_level'] ) ) {
			// The stored level is read back so a row already on `paid` keeps it
			// when the licence that sold it has lapsed. See
			// Fictbase_Access::sanitize_level_for_save().
			$stored = (string) $wpdb->get_var( $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table() is a literal built from $wpdb->prefix, which prepare() cannot parameterise; the id is prepared.
				'SELECT access_level FROM ' . self::table() . ' WHERE id = %d',
				$id
			) );
			$update['access_level'] = Fictbase_Access::sanitize_level_for_save( $data['access_level'], false, $stored );
			$formats[]              = '%s';
		}

		// array_key_exists, not isset: null here means "the writer cleared the
		// price", which has to reach the column as NULL.
		foreach ( [ 'price_cents', 'chapter_price_cents' ] as $price_field ) {
			if ( array_key_exists( $price_field, $data ) ) {
				$update[ $price_field ] = self::price_or_null( $data[ $price_field ] );
				$formats[]              = '%d';
			}
		}

		if ( isset( $data['content_rating'] ) ) {
			$update['content_rating'] = Fictbase_Ratings::sanitize( $data['content_rating'] );
			$formats[]                = '%s';
		}

		// array_key_exists, for the same reason as the prices: an empty list is
		// the writer clearing every warning off the story, and that has to
		// reach the column.
		if ( array_key_exists( 'content_warnings', $data ) ) {
			$update['content_warnings'] = Fictbase_Ratings::sanitize_warnings( $data['content_warnings'] );
			$formats[]                  = '%s';
		}

		if ( isset( $data['comments_enabled'] ) ) {
			$update['comments_enabled'] = Fictbase_Comments::sanitize_setting( $data['comments_enabled'] );
			$formats[]                  = '%s';
		}

		$update['updated_at'] = current_time( 'mysql' );
		$formats[]            = '%s';

		$result = $wpdb->update( self::table(), $update, [ 'id' => $id ], $formats, [ '%d' ] );

		// Turning comments off on a story has to reach the chapters' shadow
		// posts, or the form keeps rendering on every one of them.
		if ( isset( $data['comments_enabled'] ) ) {
			self::resync_comment_status( $id );
		}

		return $result;
	}

	/** Push the story's comment setting down onto every chapter's shadow post. */
	private static function resync_comment_status( int $story_id ): void {
		$story = self::get_by_id( $story_id );
		if ( ! $story ) {
			return;
		}

		foreach ( Fictbase_Chapter::get_by_story( $story_id ) as $chapter ) {
			if ( ! empty( $chapter->wp_post_id ) ) {
				Fictbase_Comments::sync_chapter( $chapter, $story );
			}
		}
	}

	/**
	 * A price the column will accept: a clamped integer, or NULL for unset.
	 *
	 * Clamped here as well as in the admin handler because this is the last
	 * gate before the database, and it is not only the admin form that calls
	 * these methods -- the importer does too.
	 */
	private static function price_or_null( $value ): ?int {
		if ( $value === null || $value === '' ) {
			return null;
		}

		$cents = Fictbase_Pricing::parse( $value );

		return ( $cents === null || $cents <= 0 ) ? null : Fictbase_Pricing::clamp( $cents );
	}

	/** Delete a story and all its chapters/views. */
	public static function delete( $id ) {
		global $wpdb;
		$id = absint( $id );

		// delete views for each chapter first
		$chapter_ids = $wpdb->get_col( $wpdb->prepare(
			'SELECT id FROM %i WHERE story_id = %d',
			self::chapters_table(), $id
		) );
		if ( $chapter_ids ) {
			$placeholders = implode( ',', array_fill( 0, count( $chapter_ids ), '%d' ) );
			$views_table  = $wpdb->prefix . 'fictbase_chapter_views';
			$sql = $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				'DELETE FROM %i WHERE chapter_id IN (' . $placeholders . ')', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				array_merge( [ $views_table ], array_map( 'absint', $chapter_ids ) )
			);
			$wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}

		// Shadow posts before the chapter rows, for the same reason the views go
		// first: wp_post_id lives on the row that is about to be deleted.
		Fictbase_Comments::delete_for_story( $id );

		$wpdb->delete( self::chapters_table(), [ 'story_id' => $id ], [ '%d' ] );

		// Tag attachments, before the story row goes. There is no foreign key
		// to cascade -- dbDelta cannot create one -- so an orphaned join row
		// would survive here forever and keep inflating the tag's story count.
		Fictbase_Tag::detach_all_for_story( $id );

		return $wpdb->delete( self::table(), [ 'id' => $id ], [ '%d' ] );
	}

	/**
	 * The users a story may be attributed to.
	 *
	 * Anyone who can write on this site, which is Contributor upwards. The
	 * byline under a chapter is a credit, not a permission: a site that
	 * publishes everything through one house account still wants the name of
	 * the editor who actually did the work on it.
	 *
	 * @return array<int, \WP_User>
	 */
	public static function author_choices(): array {
		return get_users( [
			'capability' => 'edit_posts',
			'orderby'    => 'display_name',
			'order'      => 'ASC',
			// A site with hundreds of accounts would otherwise build a select
			// nobody can use. Ordered by name, so the cut is at least stable.
			'number'     => 200,
		] );
	}

	/** Whether a story may be attributed to this user. */
	public static function is_valid_author( int $user_id ): bool {
		return $user_id > 0 && user_can( $user_id, 'edit_posts' );
	}

	private static function valid_status( $status ) {
		$allowed = [ 'draft', 'ongoing', 'completed', 'hiatus' ];
		return in_array( $status, $allowed, true ) ? $status : 'draft';
	}

	/** Generate a unique slug, optionally excluding a given row ID (for updates). */
	private static function unique_slug( $slug, $exclude_id = 0 ) {
		global $wpdb;
		$t        = self::table();
		$original = $slug;
		$i        = 1;
		while ( true ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$exists = $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM {$t} WHERE slug = %s AND id != %d",
				$slug,
				absint( $exclude_id )
			) );
			if ( ! $exists ) {
				break;
			}
			$slug = $original . '-' . $i;
			$i++;
		}
		return $slug;
	}
}
