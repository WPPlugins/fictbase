<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Search across stories and chapters.
 *
 * Core WordPress search reads wp_posts. Stories and chapters are rows in this
 * plugin's own tables, so a reader who typed a character's name into the site
 * search box got an empty page on a site with two hundred chapters about that
 * character. Same root cause as the missing feeds in 2.5.0, same shape of fix:
 * our own route, our own query.
 *
 *   /stories/search/?fb_q=<term>
 *
 * ---------------------------------------------------------------------------
 * Gated chapters match on title, never on body
 * ---------------------------------------------------------------------------
 * A search box is a read primitive. If it matched the text of a paid chapter,
 * anyone could confirm a phrase appears in work they have not bought, and a
 * snippet would hand them the sentence around it. So a chapter that does not
 * resolve to `public` survives only if the term is in its *title*, and it
 * never carries a content snippet.
 *
 * That decision is made in PHP by Fictbase_Access::resolve(), deliberately,
 * rather than by an equivalent expression in the WHERE clause. The resolution
 * rule (chapter wins unless `inherit`, unknown values fall to the safe end) is
 * subtle enough that a second copy of it in SQL would eventually disagree with
 * the first, and the copy that disagrees quietly is the one that leaks. SQL
 * fetches candidates; Fictbase_Access decides. One authority.
 *
 * ---------------------------------------------------------------------------
 * Two engines, one result set
 * ---------------------------------------------------------------------------
 * FULLTEXT is added by a guarded ALTER in Fictbase_Activator. It needs InnoDB
 * on MySQL 5.6+ / MariaDB 10.0.5+, and the ALTER can fail on a locked or very
 * large table on shared hosting. So the index is never assumed: has_fulltext()
 * checks, and everything falls back to LIKE when it is absent. Slower, same
 * rows, never a fatal on somebody's host.
 */
class Fictbase_Search {

	/** Chapter results per page. */
	const PER_PAGE = 20;

	/** Matching stories shown above the chapter results, on page 1 only. */
	const MAX_STORIES = 12;

	/**
	 * How many chapter rows the SQL may return before PHP filters them.
	 *
	 * The access filter runs after the query, so the query cannot also do the
	 * LIMIT/OFFSET -- it does not know how many rows will survive. Reading a
	 * bounded candidate set and paginating in PHP is exact for any realistic
	 * catalogue and cannot be made to allocate without bound by a crafted
	 * search term.
	 */
	const MAX_CANDIDATES = 300;

	/** Shorter than InnoDB's default ft_min_token_size, so FULLTEXT ignores it. */
	const MIN_TOKEN = 3;

	/** Longest term accepted, before words are extracted. */
	const MAX_TERM_LEN = 100;

	/** Index names, also referenced by Fictbase_Activator. */
	const INDEX_CHAPTERS = 'ft_chapter';
	const INDEX_STORIES  = 'ft_story';

	/** Cached answer to "does this database have the indexes". */
	const TRANSIENT = 'fictbase_fulltext_ready';

	private static ?bool $fulltext_memo = null;

	public function init(): void {
		add_action( 'template_redirect', [ $this, 'maybe_rescue_core_search' ] );
	}

	// -------------------------------------------------------------------------
	// URLs and input
	// -------------------------------------------------------------------------

	public static function url( string $term = '' ): string {
		$base = home_url( '/stories/search/' );
		return $term === '' ? $base : add_query_arg( 'fb_q', rawurlencode( $term ), $base );
	}

	/** The search term as typed, trimmed and capped. */
	public static function sanitize_term( $raw ): string {
		$term = is_string( $raw ) ? sanitize_text_field( wp_unslash( $raw ) ) : '';
		// A /u pattern returns null on a subject that is not valid UTF-8, and
		// trim(null) is deprecated in PHP 8.1+. Keep the unnormalised string
		// rather than turning a mangled paste into a fatal.
		$term = trim( preg_replace( '/\s+/u', ' ', $term ) ?? $term );
		if ( function_exists( 'mb_substr' ) && mb_strlen( $term ) > self::MAX_TERM_LEN ) {
			$term = mb_substr( $term, 0, self::MAX_TERM_LEN );
		}
		return $term;
	}

	/** The term split into the words a match must contain. */
	public static function words( string $term ): array {
		$words = preg_split( '/\s+/u', $term, -1, PREG_SPLIT_NO_EMPTY );
		// Capped, because every word becomes another LIKE pair in the WHERE
		// clause on the fallback path.
		return $words ? array_slice( $words, 0, 10 ) : [];
	}

	// -------------------------------------------------------------------------
	// Engine detection
	// -------------------------------------------------------------------------

	/**
	 * Are both FULLTEXT indexes present?
	 *
	 * Cached for a day. A missing index is not an error -- it is the LIKE path
	 * -- so this must never be allowed to become an exception or a notice.
	 */
	public static function has_fulltext(): bool {
		if ( null !== self::$fulltext_memo ) {
			return self::$fulltext_memo;
		}

		$cached = get_transient( self::TRANSIENT );
		if ( false !== $cached ) {
			self::$fulltext_memo = ( '1' === $cached );
			return self::$fulltext_memo;
		}

		global $wpdb;
		$found = (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(DISTINCT index_name) FROM information_schema.STATISTICS
			 WHERE table_schema = DATABASE()
			   AND ( ( table_name = %s AND index_name = %s )
			      OR ( table_name = %s AND index_name = %s ) )",
			$wpdb->prefix . 'fictbase_chapters', self::INDEX_CHAPTERS,
			$wpdb->prefix . 'fictbase_stories',  self::INDEX_STORIES
		) );

		self::$fulltext_memo = ( 2 === $found );
		set_transient( self::TRANSIENT, self::$fulltext_memo ? '1' : '0', DAY_IN_SECONDS );
		return self::$fulltext_memo;
	}

	/** Called after the ALTERs run, so the next search does not use a stale answer. */
	public static function forget_engine(): void {
		self::$fulltext_memo = null;
		delete_transient( self::TRANSIENT );
	}

	/** 'fulltext' or 'like'. Shown nowhere; used by tests and the filter below. */
	public static function engine(): string {
		return self::has_fulltext() ? 'fulltext' : 'like';
	}

	/**
	 * The term as a FULLTEXT BOOLEAN MODE expression, or '' when it cannot be
	 * expressed as one.
	 *
	 * Every word becomes a required prefix match: `dragon` -> `+dragon*`.
	 * Operator characters are stripped rather than escaped, because a reader
	 * typing `c++` means the language, not a boolean expression, and a term
	 * that reaches the parser as an expression can return either everything or
	 * a syntax error depending on the server.
	 *
	 * Words below MIN_TOKEN are not in the index at all, so a term made only
	 * of them returns '' and the caller uses LIKE instead. Otherwise `+of*`
	 * would be an unsatisfiable requirement and the search would look broken.
	 */
	public static function boolean_expression( string $term ): string {
		$parts = [];
		foreach ( self::words( $term ) as $word ) {
			$word = preg_replace( '/[+\-~<>()*"@]+/u', '', $word );
			if ( $word === '' || self::len( $word ) < self::MIN_TOKEN ) {
				continue;
			}
			$parts[] = '+' . $word . '*';
		}
		return implode( ' ', $parts );
	}

	// -------------------------------------------------------------------------
	// The search
	// -------------------------------------------------------------------------

	/**
	 * Everything the results page needs, in one call.
	 *
	 * @param string $term  As typed.
	 * @param array  $args  paged, plus anything fictbase_search_filters adds.
	 */
	public static function search( string $term, array $args = [] ): array {
		$term = self::sanitize_term( $term );
		$args = wp_parse_args( $args, [
			'paged'  => 1,
			'genre'  => '',
			'status' => '',
			'rating' => '',
		] );

		/**
		 * Extra criteria, for Pro's advanced filters.
		 *
		 * An array of understood keys, never a SQL fragment: a filter that
		 * could inject WHERE clauses would put every add-on one typo away
		 * from listing drafts.
		 */
		$args = array_merge( $args, (array) apply_filters( 'fictbase_search_filters', [], $term ) );

		$args['paged'] = max( 1, absint( $args['paged'] ) );

		$empty = [
			'term'          => $term,
			'engine'        => self::engine(),
			'stories'       => [],
			'story_total'   => 0,
			'chapters'      => [],
			'chapter_total' => 0,
			'paged'         => $args['paged'],
			'pages'         => 0,
		];

		if ( $term === '' ) {
			return $empty;
		}

		$stories  = 1 === $args['paged'] ? self::stories( $term, $args ) : [];
		$chapters = self::chapters( $term, $args );

		$total  = count( $chapters );
		$pages  = (int) ceil( $total / self::PER_PAGE );
		$offset = ( $args['paged'] - 1 ) * self::PER_PAGE;

		$result = [
			'term'          => $term,
			'engine'        => self::engine(),
			'stories'       => array_slice( $stories, 0, self::MAX_STORIES ),
			'story_total'   => count( $stories ),
			'chapters'      => array_slice( $chapters, $offset, self::PER_PAGE ),
			'chapter_total' => $total,
			'paged'         => $args['paged'],
			'pages'         => $pages,
		];

		/** Last word on what is shown. Pro reorders; it must not add rows. */
		return apply_filters( 'fictbase_search_results', $result, $term, $args );
	}

	/** Stories whose title or description matches. Public statuses only. */
	public static function stories( string $term, array $args = [] ): array {
		global $wpdb;

		$t          = $wpdb->prefix . 'fictbase_stories';
		$statuses   = Fictbase_Story::public_statuses();
		$where      = [ 's.story_status IN ( ' . implode( ', ', array_fill( 0, count( $statuses ), '%s' ) ) . ' )' ];
		$params     = $statuses;

		if ( ! empty( $args['genre'] ) ) {
			$where[]  = 's.genre = %s';
			$params[] = sanitize_text_field( $args['genre'] );
		}
		if ( ! empty( $args['rating'] ) ) {
			$where[]  = 's.content_rating = %s';
			$params[] = Fictbase_Ratings::sanitize( $args['rating'] );
		}

		$expression = self::boolean_expression( $term );
		if ( self::has_fulltext() && $expression !== '' ) {
			$where[]  = 'MATCH ( s.title, s.description ) AGAINST ( %s IN BOOLEAN MODE )';
			$params[] = $expression;
			$order    = 'MATCH ( s.title, s.description ) AGAINST ( %s IN BOOLEAN MODE ) DESC, s.title ASC';
			$params[] = $expression;
		} else {
			foreach ( self::words( $term ) as $word ) {
				$like     = '%' . $wpdb->esc_like( $word ) . '%';
				$where[]  = '( s.title LIKE %s OR s.description LIKE %s )';
				$params[] = $like;
				$params[] = $like;
			}
			$order = 's.title ASC';
		}

		$params[] = self::MAX_CANDIDATES;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT s.*,
			 ( SELECT COUNT(*) FROM {$wpdb->prefix}fictbase_chapters c
			   WHERE c.story_id = s.id AND c.chapter_status = 'published' ) AS chapter_count
			 FROM {$t} s
			 WHERE " . implode( ' AND ', $where ) . "
			 ORDER BY {$order} LIMIT %d",
			...$params
		) );

		return $rows ?: [];
	}

	/**
	 * Chapters whose title or body matches, with the access filter applied.
	 *
	 * Returns every surviving row, not a page of them: search() slices. See
	 * MAX_CANDIDATES for why the LIMIT cannot live in SQL.
	 */
	public static function chapters( string $term, array $args = [] ): array {
		global $wpdb;

		$ct       = $wpdb->prefix . 'fictbase_chapters';
		$st       = $wpdb->prefix . 'fictbase_stories';
		$statuses = Fictbase_Story::public_statuses();

		$where = [
			"c.chapter_status = 'published'",
			's.story_status IN ( ' . implode( ', ', array_fill( 0, count( $statuses ), '%s' ) ) . ' )',
		];
		$params = $statuses;

		if ( ! empty( $args['genre'] ) ) {
			$where[]  = 's.genre = %s';
			$params[] = sanitize_text_field( $args['genre'] );
		}
		if ( ! empty( $args['rating'] ) ) {
			$where[]  = 's.content_rating = %s';
			$params[] = Fictbase_Ratings::sanitize( $args['rating'] );
		}

		$expression = self::boolean_expression( $term );
		if ( self::has_fulltext() && $expression !== '' ) {
			$where[]  = 'MATCH ( c.title, c.content ) AGAINST ( %s IN BOOLEAN MODE )';
			$params[] = $expression;
			$order    = 'MATCH ( c.title, c.content ) AGAINST ( %s IN BOOLEAN MODE ) DESC, c.chapter_number ASC';
			$params[] = $expression;
		} else {
			foreach ( self::words( $term ) as $word ) {
				$like     = '%' . $wpdb->esc_like( $word ) . '%';
				$where[]  = '( c.title LIKE %s OR c.content LIKE %s )';
				$params[] = $like;
				$params[] = $like;
			}
			$order = 'c.story_id ASC, c.chapter_number ASC';
		}

		$params[] = self::MAX_CANDIDATES;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT c.id, c.story_id, c.title, c.content, c.chapter_number,
			        c.access_level, c.published_at, c.created_at,
			        s.title AS story_title, s.slug AS story_slug,
			        s.access_level AS story_access_level, s.wp_author_id,
			        s.content_rating, s.content_warnings
			 FROM {$ct} c
			 INNER JOIN {$st} s ON s.id = c.story_id
			 WHERE " . implode( ' AND ', $where ) . "
			 ORDER BY {$order} LIMIT %d",
			...$params
		) );

		return self::apply_access( $rows ?: [], $term );
	}

	/**
	 * Drop what this reader must not be told matched, and strip what they must
	 * not be shown.
	 *
	 * Fictbase_Access::resolve() and not can_read(): resolve() answers "what
	 * level is this chapter", which is a property of the chapter, while
	 * can_read() answers "may this viewer see it", which is a property of the
	 * request. Only the first belongs here.
	 *
	 * That is the same conclusion the feed reached by passing an explicit 0,
	 * and for the same reason -- a results page is cacheable, so the copy an
	 * author generates must not be the copy a stranger is handed -- but it
	 * arrives at it without a user id in the call at all, so there is nothing
	 * here that a later edit can accidentally make viewer-dependent.
	 *
	 * A subscriber who *can* read a members-only chapter still gets the
	 * title-only treatment for it in search. That is a deliberate trade: one
	 * shared, cacheable results page for everyone beats a per-viewer one, and
	 * the chapter is one click away with its full text intact.
	 */
	private static function apply_access( array $rows, string $term ): array {
		$out = [];

		foreach ( $rows as $row ) {
			// Work on a copy. This method strips the body off the row it
			// returns, and doing that to the caller's object would mean the
			// same rows searched twice come back stripped the second time --
			// harmless with rows straight off the database, wrong the moment
			// anything hands them over again.
			$row = clone $row;

			$story = (object) [
				'id'           => $row->story_id,
				'title'        => $row->story_title,
				'slug'         => $row->story_slug,
				'access_level' => $row->story_access_level,
				'wp_author_id' => $row->wp_author_id,
			];

			$level  = Fictbase_Access::resolve( $row, $story );
			$locked = ( Fictbase_Access::LEVEL_PUBLIC !== $level );

			// A locked chapter is in the results only because its *title*
			// says so. If the term was found in the body, the reader never
			// learns that.
			if ( $locked && ! self::title_matches( $row->title, $term ) ) {
				continue;
			}

			$row->fb_locked  = $locked;
			$row->fb_level   = $level;
			$row->fb_url     = home_url( '/story/' . $row->story_slug . '/chapter/' . absint( $row->chapter_number ) . '/' );
			$row->fb_excerpt = $locked ? '' : self::snippet( $row->content, $term );

			// The body has done its job. Unset it so nothing downstream --
			// a template, a filter, a var_dump in a support session -- can
			// put a chapter's full text on a search results page.
			unset( $row->content );

			$out[] = $row;
		}

		return $out;
	}

	/** Every word of the term present in the title, case-insensitively. */
	public static function title_matches( string $title, string $term ): bool {
		foreach ( self::words( $term ) as $word ) {
			if ( false === self::pos( $title, $word ) ) {
				return false;
			}
		}
		return true;
	}

	// -------------------------------------------------------------------------
	// Snippets
	// -------------------------------------------------------------------------

	/**
	 * ~30 words of plain text around the first match, with the term marked.
	 *
	 * Escaped first, then marked: the <mark> tags are inserted into text that
	 * is already safe, matching on the escaped form of the word so a term
	 * containing & or < still highlights.
	 */
	public static function snippet( ?string $content, string $term, int $words = 30 ): string {
		$plain = wp_strip_all_tags( (string) $content );
		$text  = trim( preg_replace( '/\s+/u', ' ', $plain ) ?? $plain );
		if ( $text === '' ) {
			return '';
		}

		$first = null;
		foreach ( self::words( $term ) as $word ) {
			$at = self::pos( $text, $word );
			if ( false !== $at && ( null === $first || $at < $first ) ) {
				$first = $at;
			}
		}

		if ( null === $first ) {
			// The match was in the title. Open with the chapter instead of
			// with nothing.
			$snippet = wp_trim_words( $text, $words, '…' );
		} else {
			$start   = max( 0, $first - 120 );
			$slice   = self::sub( $text, $start, 400 );
			$snippet = ( $start > 0 ? '…' : '' ) . wp_trim_words( $slice, $words, '…' );
		}

		$safe = esc_html( $snippet );
		foreach ( self::words( $term ) as $word ) {
			$needle = preg_quote( esc_html( $word ), '/' );
			if ( $needle === '' ) {
				continue;
			}
			$safe = preg_replace( '/(' . $needle . ')/iu', '<mark>$1</mark>', $safe ) ?? $safe;
		}

		return $safe;
	}

	// -------------------------------------------------------------------------
	// Core search rescue
	// -------------------------------------------------------------------------

	/**
	 * Send a fruitless core search to the one that can answer it.
	 *
	 * Core search queries wp_posts and will never see a chapter, so on a site
	 * that is nothing but stories the theme's search box is a box that always
	 * says "nothing found". This fires only when core found zero posts and we
	 * have something, so it cannot take a working search away from anyone.
	 *
	 * Prepending a block to the loop instead would have been less abrupt, but
	 * there is no loop to hook when a search returns nothing, and no hook in
	 * the content area that every theme runs in that case.
	 */
	public function maybe_rescue_core_search(): void {
		if ( ! is_search() || is_admin() || is_feed() ) {
			return;
		}

		global $wp_query;
		if ( ! empty( $wp_query->posts ) ) {
			return;
		}

		/** Set false to leave core search alone. */
		if ( ! apply_filters( 'fictbase_search_rescue_core', true ) ) {
			return;
		}

		$term = self::sanitize_term( get_search_query( false ) );
		if ( $term === '' ) {
			return;
		}

		$found = self::search( $term );
		if ( ! $found['stories'] && ! $found['chapters'] ) {
			return;
		}

		wp_safe_redirect( add_query_arg( 'fb_from', 'site', self::url( $term ) ), 302 );
		exit;
	}

	// -------------------------------------------------------------------------
	// mbstring, optional
	// -------------------------------------------------------------------------

	private static function len( string $s ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $s ) : strlen( $s );
	}

	private static function pos( string $haystack, string $needle ) {
		if ( $needle === '' ) {
			return false;
		}
		return function_exists( 'mb_stripos' ) ? mb_stripos( $haystack, $needle ) : stripos( $haystack, $needle );
	}

	private static function sub( string $s, int $start, int $length ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $s, $start, $length ) : substr( $s, $start, $length );
	}
}
