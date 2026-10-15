<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Comments on chapters, bridged onto WordPress core rather than rebuilt.
 *
 * Chapters are rows in fictbase_chapters, not posts, so core comments have
 * nothing to attach to. Rather than grow a fictbase_comments table -- and with
 * it a spam filter, a moderation screen, threading, notification mail, a REST
 * API, avatars and an edit window, all of which core already ships -- each
 * published chapter gets one shadow post of type fb_chapter that exists purely
 * as a comment anchor. Its body is empty; the prose stays in the chapter row.
 *
 * The post type is `public => false`, so the shadow posts stay out of core
 * queries, the theme and the sitemap. That is also what makes the one filter
 * this design turns on necessary: get_permalink() on a non-public post type
 * returns `?fb_chapter=slug`, and core builds the comment redirect and every
 * comment link out of get_permalink(). filter_post_type_link() maps a shadow
 * post back to its chapter's real URL, which is what makes core's own
 * wp-comments-post.php endpoint work unmodified -- no custom submit handler,
 * and Akismet, flood control and moderation all run exactly as they do on a
 * normal post.
 *
 * Three rules hold the bridge together:
 *
 * 1. The chapter row owns the relationship. `wp_post_id` on the chapter is the
 *    single link; the post carries a `_fb_chapter_id` meta only so a post can
 *    be resolved back without a table scan.
 * 2. Shadow posts exist only for published chapters. An unpublished chapter
 *    keeps any post it already had, with comments closed, so unpublishing
 *    never destroys a conversation.
 * 3. Comments on a gated chapter never leave this class's own render path.
 *    filter_comments_clauses() takes them out of every other comment query on
 *    the site -- REST, feeds, recent-comments widgets -- because a chapter
 *    behind a paywall must not have its discussion readable from an endpoint
 *    that knows nothing about entitlements.
 */
class Fictbase_Comments {

	/** The post type the shadow posts live in. Registered in class-fictbase.php. */
	const POST_TYPE = 'fb_chapter';

	/** Post meta pointing back at the chapter row. */
	const META_CHAPTER = '_fb_chapter_id';

	/** Cron hook for the one-time backfill of chapters that predate 2.8.0. */
	const BACKFILL_HOOK = 'fictbase_comments_backfill';

	const OPTION_BACKFILL_CURSOR = 'fictbase_comments_backfill_cursor';
	const OPTION_BACKFILL_DONE   = 'fictbase_comments_backfill_done';

	/** Chapters per backfill batch. */
	const BACKFILL_BATCH = 50;

	/** Per-story override values. */
	const SETTING_INHERIT = 'inherit';
	const SETTING_OPEN    = 'open';
	const SETTING_CLOSED  = 'closed';

	/**
	 * True while this class is rendering a thread it has already access-checked.
	 *
	 * The gate in filter_comments_clauses() is deliberately blunt: it hides
	 * gated chapters' comments from every comment query on the site. The one
	 * query that is allowed to see them is the one render() makes, after
	 * Fictbase_Access has said this reader may read the chapter.
	 */
	private static bool $rendering = false;

	/** post ID => chapter row (with story slug), for filter_post_type_link(). */
	private static array $chapter_cache = [];

	/** post ID => whether comments are open, for filter_comments_open(). */
	private static array $open_cache = [];

	public function init(): void {
		add_filter( 'post_type_link',   [ $this, 'filter_post_type_link' ], 10, 2 );
		add_filter( 'comments_open',    [ $this, 'filter_comments_open' ], 10, 2 );
		add_filter( 'comments_clauses',    [ $this, 'filter_comments_clauses' ], 10, 2 );
		add_filter( 'comment_feed_where',  [ $this, 'filter_comment_feed_where' ], 10, 2 );
		add_action( 'wp_insert_comment', [ $this, 'on_comment_inserted' ], 10, 2 );
		add_action( self::BACKFILL_HOOK, [ __CLASS__, 'run_backfill' ] );
	}

	private static function chapters_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'fictbase_chapters';
	}

	private static function stories_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'fictbase_stories';
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	/** The site-wide default. Off ships as off: a writer opts into comments. */
	public static function enabled_globally(): bool {
		$settings = (array) get_option( 'fictbase_settings', [] );

		return ( $settings['comments'] ?? 'closed' ) === self::SETTING_OPEN;
	}

	/** 'inherit' | 'open' | 'closed'. Anything else is 'inherit'. */
	public static function sanitize_setting( $value ): string {
		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';

		return in_array( $value, [ self::SETTING_OPEN, self::SETTING_CLOSED ], true )
			? $value
			: self::SETTING_INHERIT;
	}

	/** Whether a story takes comments, resolving its override against the site default. */
	public static function enabled_for_story( $story ): bool {
		$override = self::sanitize_setting( $story->comments_enabled ?? self::SETTING_INHERIT );

		if ( $override === self::SETTING_OPEN ) {
			return true;
		}
		if ( $override === self::SETTING_CLOSED ) {
			return false;
		}

		return self::enabled_globally();
	}

	/**
	 * Whether new comments may be posted on this chapter right now.
	 *
	 * Separate from whether existing comments are shown. Closing comments on a
	 * story stops the thread growing; it does not delete what is already there,
	 * and render() still shows it.
	 */
	public static function open_for( $chapter, $story ): bool {
		if ( ! $chapter || ( $chapter->chapter_status ?? '' ) !== 'published' ) {
			return false;
		}

		return (bool) apply_filters(
			'fictbase_comments_open',
			self::enabled_for_story( $story ),
			$chapter,
			$story
		);
	}

	/* ---------------------------------------------------------------------
	 * The shadow post
	 * ------------------------------------------------------------------ */

	/**
	 * Create or update the shadow post for a chapter. Returns its ID, or 0.
	 *
	 * Idempotent by design: the chapter row's wp_post_id is checked first and a
	 * post that still exists is updated rather than replaced, so re-saving a
	 * chapter a hundred times leaves one post and one thread. If the post has
	 * been deleted out from under us -- someone emptying the trash in
	 * wp-admin -- the stale ID is cleared and a fresh post is made. The
	 * comments that were on the old one are gone either way; core deleted them
	 * with the post.
	 */
	public static function sync_chapter( $chapter, $story = null ): int {
		global $wpdb;

		$chapter = is_object( $chapter ) ? $chapter : Fictbase_Chapter::get_by_id( $chapter );
		if ( ! $chapter ) {
			return 0;
		}

		$story = $story ?: Fictbase_Story::get_by_id( $chapter->story_id );
		if ( ! $story ) {
			return 0;
		}

		$existing = absint( $chapter->wp_post_id ?? 0 );
		if ( $existing && ! get_post( $existing ) ) {
			$existing = 0;
		}

		// Rule 2: no shadow post is created for a chapter that has never been
		// published. One that already exists is kept and closed -- a chapter
		// pulled back to draft for an edit must not lose its discussion.
		if ( ! $existing && ( $chapter->chapter_status ?? '' ) !== 'published' ) {
			return 0;
		}

		$postarr = [
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'publish',
			'post_title'     => $chapter->title,
			'post_name'      => $chapter->slug,
			'post_author'    => absint( $story->wp_author_id ),
			// Empty on purpose. The prose lives in the chapter row, behind
			// Fictbase_Access; copying it here would put a paid chapter's body
			// in wp_posts where nothing checks entitlements.
			'post_content'   => '',
			'comment_status' => self::open_for( $chapter, $story ) ? 'open' : 'closed',
			'ping_status'    => 'closed',
		];

		if ( $existing ) {
			$postarr['ID'] = $existing;
			$post_id       = wp_update_post( $postarr, true );
		} else {
			$post_id = wp_insert_post( $postarr, true );
		}

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return 0;
		}

		$post_id = (int) $post_id;
		update_post_meta( $post_id, self::META_CHAPTER, (int) $chapter->id );

		if ( $post_id !== $existing ) {
			$wpdb->update(
				self::chapters_table(),
				[ 'wp_post_id' => $post_id ],
				[ 'id' => absint( $chapter->id ) ],
				[ '%d' ],
				[ '%d' ]
			);
			$chapter->wp_post_id = $post_id;
		}

		unset( self::$chapter_cache[ $post_id ], self::$open_cache[ $post_id ] );

		return $post_id;
	}

	/**
	 * The chapter's shadow post ID, making one if the backfill has not reached
	 * this chapter yet. This is the lazy half of the backfill: a site whose
	 * cron never runs still gets a working thread on every chapter a reader
	 * opens.
	 */
	public static function ensure( $chapter, $story = null ): int {
		$existing = absint( $chapter->wp_post_id ?? 0 );

		if ( $existing && get_post( $existing ) ) {
			return $existing;
		}

		return self::sync_chapter( $chapter, $story );
	}

	/** Delete a chapter's shadow post, and with it every comment on it. */
	public static function delete_for_chapter( $chapter_id ): void {
		global $wpdb;

		$chapter_id = absint( $chapter_id );
		if ( ! $chapter_id ) {
			return;
		}

		$post_id = (int) $wpdb->get_var( $wpdb->prepare(
			'SELECT wp_post_id FROM %i WHERE id = %d',
			self::chapters_table(),
			$chapter_id
		) );

		if ( $post_id ) {
			// force_delete: the trash would keep the comments alive and leave a
			// post whose chapter no longer exists sitting in wp-admin.
			wp_delete_post( $post_id, true );
			unset( self::$chapter_cache[ $post_id ] );
		}
	}

	/** Delete every shadow post belonging to a story. Called before its chapters go. */
	public static function delete_for_story( $story_id ): void {
		global $wpdb;

		$story_id = absint( $story_id );
		if ( ! $story_id ) {
			return;
		}

		$post_ids = $wpdb->get_col( $wpdb->prepare(
			'SELECT wp_post_id FROM %i WHERE story_id = %d AND wp_post_id IS NOT NULL',
			self::chapters_table(),
			$story_id
		) );

		foreach ( $post_ids as $post_id ) {
			wp_delete_post( absint( $post_id ), true );
			unset( self::$chapter_cache[ absint( $post_id ) ] );
		}
	}

	/**
	 * The chapter a shadow post belongs to, with its story's slug, or null.
	 *
	 * Cached per request because filter_post_type_link() runs once per comment
	 * on a page, and a hundred-comment thread must not be a hundred queries.
	 */
	public static function chapter_for_post( int $post_id ) {
		global $wpdb;

		if ( array_key_exists( $post_id, self::$chapter_cache ) ) {
			return self::$chapter_cache[ $post_id ];
		}

		$row = $wpdb->get_row( $wpdb->prepare(
			'SELECT c.id, c.chapter_number, c.story_id, s.slug AS story_slug
			 FROM %i c INNER JOIN %i s ON s.id = c.story_id
			 WHERE c.wp_post_id = %d',
			self::chapters_table(),
			self::stories_table(),
			$post_id
		) );

		self::$chapter_cache[ $post_id ] = $row ?: null;

		return self::$chapter_cache[ $post_id ];
	}

	/**
	 * Point get_permalink() at the chapter, not at `?fb_chapter=slug`.
	 *
	 * This one filter is what lets core's comment machinery work untouched.
	 * wp-comments-post.php redirects to get_comment_link(), which is built on
	 * get_permalink(); without this a reader who posts a comment lands on a
	 * query-string URL that renders nothing.
	 */
	public function filter_post_type_link( $link, $post ) {
		if ( ! $post || $post->post_type !== self::POST_TYPE ) {
			return $link;
		}

		$chapter = self::chapter_for_post( (int) $post->ID );
		if ( ! $chapter ) {
			return $link;
		}

		return home_url( '/story/' . $chapter->story_slug . '/chapter/' . absint( $chapter->chapter_number ) . '/' );
	}

	/**
	 * The stored comment_status is a cache; this is the answer.
	 *
	 * Without this, switching comments on site-wide would mean rewriting every
	 * shadow post on the site inside one wp-admin request -- and any chapter
	 * the rewrite missed would keep refusing comments with no way for the
	 * writer to tell why. So sync_chapter() still writes comment_status, because
	 * the wp-admin Comments screen reads it, but every question that actually
	 * matters -- does the form render, will wp-comments-post.php accept this --
	 * goes through comments_open(), and comments_open() comes here.
	 */
	public function filter_comments_open( $open, $post_id ) {
		$post_id = (int) $post_id;

		if ( get_post_type( $post_id ) !== self::POST_TYPE ) {
			return $open;
		}

		if ( array_key_exists( $post_id, self::$open_cache ) ) {
			return self::$open_cache[ $post_id ];
		}

		$link    = self::chapter_for_post( $post_id );
		$chapter = $link ? Fictbase_Chapter::get_by_id( $link->id ) : null;
		$story   = $chapter ? Fictbase_Story::get_by_id( $chapter->story_id ) : null;

		// A shadow post whose chapter has gone is not open for anything. It
		// should not exist either; delete_for_chapter() missing one is the only
		// way to get here.
		if ( ! $chapter || ! $story ) {
			self::$open_cache[ $post_id ] = false;

			return false;
		}

		$open = self::open_for( $chapter, $story );

		// And the reader has to be allowed in. Hiding a locked chapter's thread
		// is not enough on its own: wp-comments-post.php takes a post ID in a
		// form field, and without this a stranger who guesses one can post into
		// a paid chapter's discussion they cannot read. Answering through
		// comments_open() rather than a submit-time hook means core produces
		// its own "comments are closed" 403, and the front end -- which never
		// renders the form on a locked chapter anyway -- is unaffected.
		//
		// Moderators are exempt so the wp-admin Comments screen keeps working;
		// the story's own author already passes Fictbase_Access.
		if ( $open && ! current_user_can( 'moderate_comments' ) ) {
			$open = Fictbase_Access::can_read( $chapter, $story );
		}

		self::$open_cache[ $post_id ] = $open;

		return $open;
	}

	/* ---------------------------------------------------------------------
	 * Gating
	 * ------------------------------------------------------------------ */

	/**
	 * Keep comments on gated chapters out of every query but our own.
	 *
	 * The exclusion is by resolved access level, in SQL, and does not consider
	 * the current user at all -- deliberately. Working out per comment whether
	 * this particular reader holds an entitlement would be a query per row, and
	 * would make the result of a generic comment query depend on who is asking,
	 * which is exactly the kind of thing a page cache gets wrong. So gated
	 * threads are simply invisible everywhere except render(), which has
	 * already asked Fictbase_Access about this reader and this chapter.
	 *
	 * Moderators are exempt: someone who can moderate comments has to be able
	 * to see them on the Comments screen, and they can read the chapters
	 * anyway.
	 */
	public function filter_comments_clauses( $clauses, $query ) {
		global $wpdb;

		$clauses['where'] .= self::gated_exclusion( "{$wpdb->comments}.comment_post_ID" );

		return $clauses;
	}

	/**
	 * The same exclusion again, for comment feeds.
	 *
	 * WP_Query does not build its comment feeds through get_comments(), so
	 * `comments_clauses` never fires for /comments/feed/ -- it has its own
	 * `comment_feed_where`. Two filters, one exclusion; forgetting the second
	 * one publishes every paid chapter's discussion as RSS, which is exactly
	 * what the first one exists to prevent.
	 */
	public function filter_comment_feed_where( $where, $query ) {
		global $wpdb;

		return $where . self::gated_exclusion( "{$wpdb->comments}.comment_post_ID" );
	}

	/**
	 * ` AND <column> NOT IN ( <shadow posts of gated chapters> )`, or ''.
	 *
	 * "Gated" is the resolved level: the chapter's own, unless it inherits, in
	 * which case the story's. Same rule as Fictbase_Access::resolve(), written
	 * in SQL so it costs one subquery instead of one query a row.
	 */
	private static function gated_exclusion( string $column ): string {
		global $wpdb;

		if ( self::$rendering || current_user_can( 'moderate_comments' ) ) {
			return '';
		}

		$chapters = self::chapters_table();
		$stories  = self::stories_table();

		$gated = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- both table names are literals built from $wpdb->prefix.
			"SELECT c.wp_post_id FROM {$chapters} c
			 LEFT JOIN {$stories} s ON s.id = c.story_id
			 WHERE c.wp_post_id IS NOT NULL
			   AND ( ( c.access_level = %s AND COALESCE( s.access_level, %s ) <> %s )
			      OR ( c.access_level <> %s AND c.access_level <> %s ) )",
			Fictbase_Access::LEVEL_INHERIT,
			Fictbase_Access::LEVEL_PUBLIC,
			Fictbase_Access::LEVEL_PUBLIC,
			Fictbase_Access::LEVEL_INHERIT,
			Fictbase_Access::LEVEL_PUBLIC
		);

		return " AND {$column} NOT IN ( {$gated} )";
	}

	/* ---------------------------------------------------------------------
	 * Rendering
	 * ------------------------------------------------------------------ */

	/**
	 * The thread and the form, on a chapter the reader is allowed to read.
	 *
	 * Called from chapter-single.php with the reader's already-redacted
	 * chapter. A locked chapter never gets here: its discussion is part of what
	 * is being sold, and the teaser is not.
	 */
	public static function render( $chapter, $story ): void {
		if ( ! $chapter || ! $story || ! empty( $chapter->fb_locked ) ) {
			return;
		}

		$open = self::open_for( $chapter, $story );
		$post_id = absint( $chapter->wp_post_id ?? 0 );

		// Nothing to show and nothing to say: no post, comments off. Making a
		// shadow post here anyway would create one for every chapter on a site
		// that has comments switched off.
		if ( ! $open && ! $post_id ) {
			return;
		}

		$post_id = self::ensure( $chapter, $story );
		if ( ! $post_id ) {
			return;
		}

		$shadow = get_post( $post_id );
		if ( ! $shadow ) {
			return;
		}

		self::$rendering = true;

		$args = [
			'post_id' => $post_id,
			'status'  => 'approve',
			'order'   => 'ASC',
		];

		// Show a reader their own comment while it waits for moderation. On a
		// site whose first rule is "hold a first-time commenter", leaving this
		// out means every reader's first comment vanishes on submit and they
		// write it again. Core does exactly this in comments_template(); the
		// identifying email comes from the moderation hash in the redirect URL
		// or from the commenter cookie, so it proves authorship without a login.
		$user_id = get_current_user_id();
		if ( $user_id ) {
			$args['include_unapproved'] = [ $user_id ];
		} else {
			$unapproved = wp_get_unapproved_comment_author_email();
			if ( $unapproved ) {
				$args['include_unapproved'] = [ $unapproved ];
			}
		}

		$comments = get_comments( $args );

		// The seam Pro's private / author-only comments hook. Filtering here
		// rather than in the query keeps threading intact: a hidden parent
		// still holds its replies' place in the tree.
		$comments = array_values( array_filter(
			$comments,
			static fn( $comment ) => (bool) apply_filters( 'fictbase_comment_visible', true, $comment, $chapter )
		) );

		$count = count( $comments );

		// Comments off and nothing to show. Without this the reader still got
		// a "Comments" heading with an empty section under it: switching the
		// setting off removed the form but left the furniture behind, which
		// reads as a broken page rather than a deliberate choice. A closed
		// chapter that *does* have a thread still shows it -- taking an
		// existing discussion away is a different decision.
		if ( ! $open && ! $count ) {
			self::$rendering = false;
			return;
		}

		// core's comment_form(), wp_list_comments() and comment_reply_link()
		// all read the global post rather than taking an argument, so it is
		// swapped for the length of the block and put back after.
		$previous            = $GLOBALS['post'] ?? null;
		$GLOBALS['post']     = $shadow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $shadow );

		if ( $open && get_option( 'thread_comments' ) ) {
			wp_enqueue_script( 'comment-reply' );
		}

		include FICTBASE_PLUGIN_DIR . 'public/views/chapter-comments.php';

		wp_reset_postdata();
		$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		self::$rendering = false;
	}

	/**
	 * One comment, in FICTBASE's own markup.
	 *
	 * wp_list_comments() defaults to the theme's callback, and on a theme that
	 * has none it falls back to markup built for a blog post -- edit links,
	 * pingback handling, "Your comment is awaiting moderation" wrapped in the
	 * theme's classes. Rendering it here instead means the thread looks like
	 * the reader, not like whichever theme happens to be active.
	 *
	 * Deliberately does not close the <li>: wp_list_comments() opens children
	 * inside it, and render_comment_end() closes it once they are done.
	 */
	public static function render_comment( $comment, $args, $depth ): void {
		$approved = ( (string) $comment->comment_approved === '1' );
		?>
		<li id="comment-<?php echo absint( $comment->comment_ID ); ?>"
			class="fb-comment<?php echo $approved ? '' : ' fb-comment--pending'; ?>">
			<article class="fb-comment__body">
				<div class="fb-comment__head">
					<?php echo get_avatar( $comment, absint( $args['avatar_size'] ?? 48 ), '', '', [ 'class' => 'fb-comment__avatar' ] ); ?>
					<div class="fb-comment__meta">
						<span class="fb-comment__author"><?php echo esc_html( get_comment_author( $comment ) ); ?></span>
						<a class="fb-comment__date" href="<?php echo esc_url( get_comment_link( $comment, $args ) ); ?>">
							<time datetime="<?php echo esc_attr( get_comment_time( 'c', false, false, $comment ) ); ?>">
								<?php echo esc_html( get_comment_date( '', $comment ) ); ?>
							</time>
						</a>
					</div>
				</div>

				<?php if ( ! $approved ) : ?>
					<p class="fb-comment__pending"><?php echo esc_html__( 'Awaiting moderation.', 'fictbase' ); ?></p>
				<?php endif; ?>

				<div class="fb-comment__text"><?php comment_text( $comment ); ?></div>

				<?php
				comment_reply_link( array_merge( $args, [
					'add_below' => 'comment',
					'depth'     => $depth,
					'max_depth' => $args['max_depth'] ?? 5,
					'before'    => '<div class="fb-comment__reply">',
					'after'     => '</div>',
					'reply_text' => __( 'Reply', 'fictbase' ),
				] ), $comment );
				?>
			</article>
		<?php
	}

	/** Closes what render_comment() opened, after any replies nested inside it. */
	public static function render_comment_end(): void {
		echo '</li>';
	}

	/* ---------------------------------------------------------------------
	 * Pro hook
	 * ------------------------------------------------------------------ */

	/**
	 * Re-announce a new comment in FICTBASE's own terms.
	 *
	 * wp_insert_comment rather than comment_post so a reply left from the
	 * wp-admin Comments screen fires it too -- an author answering a reader
	 * there is precisely the case Pro's reply notifications exist for.
	 */
	public function on_comment_inserted( $comment_id, $comment ): void {
		if ( ! $comment || get_post_type( (int) $comment->comment_post_ID ) !== self::POST_TYPE ) {
			return;
		}

		$link = self::chapter_for_post( (int) $comment->comment_post_ID );
		if ( ! $link ) {
			return;
		}

		$chapter = Fictbase_Chapter::get_by_id( $link->id );
		$story   = $chapter ? Fictbase_Story::get_by_id( $chapter->story_id ) : null;
		if ( ! $chapter || ! $story ) {
			return;
		}

		do_action( 'fictbase_comment_posted', (int) $comment_id, $chapter, $story );
	}

	/* ---------------------------------------------------------------------
	 * Backfill
	 * ------------------------------------------------------------------ */

	/**
	 * One batch of shadow posts for chapters published before 2.8.0.
	 *
	 * The cursor advances before the batch is processed, not after. A row that
	 * fatals -- or a request that dies on max_execution_time halfway through --
	 * must not leave every later run retrying the same 50 chapters forever.
	 * Anything skipped that way is picked up lazily by ensure() the first time
	 * the chapter is read, so the cost of losing a batch is nothing worse than
	 * a slightly later shadow post.
	 */
	public static function run_backfill(): void {
		global $wpdb;

		if ( get_option( self::OPTION_BACKFILL_DONE ) ) {
			return;
		}

		$cursor = (int) get_option( self::OPTION_BACKFILL_CURSOR, 0 );

		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM %i WHERE id > %d AND chapter_status = %s ORDER BY id ASC LIMIT %d',
			self::chapters_table(),
			$cursor,
			'published',
			self::BACKFILL_BATCH
		) );

		if ( ! $rows ) {
			update_option( self::OPTION_BACKFILL_DONE, 1, false );
			delete_option( self::OPTION_BACKFILL_CURSOR );
			return;
		}

		update_option( self::OPTION_BACKFILL_CURSOR, (int) end( $rows )->id, false );

		$stories = [];
		foreach ( $rows as $row ) {
			$story_id = absint( $row->story_id );
			if ( ! isset( $stories[ $story_id ] ) ) {
				$stories[ $story_id ] = Fictbase_Story::get_by_id( $story_id );
			}
			if ( $stories[ $story_id ] ) {
				self::sync_chapter( $row, $stories[ $story_id ] );
			}
		}

		if ( count( $rows ) < self::BACKFILL_BATCH ) {
			update_option( self::OPTION_BACKFILL_DONE, 1, false );
			delete_option( self::OPTION_BACKFILL_CURSOR );
			return;
		}

		wp_schedule_single_event( time() + 60, self::BACKFILL_HOOK );
	}
}
