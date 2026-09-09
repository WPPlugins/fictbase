<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * RSS 2.0 feeds for stories and chapters.
 *
 * WordPress generates a feed for anything living in wp_posts. Stories and
 * chapters do not live there -- they are rows in the plugin's own tables -- so
 * core's feed machinery has nothing to enumerate and a serialized novel on
 * FICTBASE has, until now, been the one kind of serialized publication on the
 * web with no feed. This class fills that hole the same way class-sitemap.php
 * fills the sitemap one: its own rewrite rule, its own query, its own output,
 * no dependency on an SEO plugin or a theme.
 *
 * Two feeds:
 *
 *   /story/{slug}/feed/  every published chapter of one story, newest first
 *   /stories/feed/       the latest chapters across every public story
 *
 * ---------------------------------------------------------------------------
 * The one rule that matters here
 * ---------------------------------------------------------------------------
 * A feed is fetched by a robot with no cookies, and the result is cached and
 * re-served to strangers. So access is resolved for user 0 *explicitly*, never
 * for "the current user":
 *
 *     Fictbase_Access::redact( $chapter, $story, 0 )
 *
 * Passing null there would let Fictbase_Access read the current user, and a
 * logged-in author who opened their own feed in a browser -- or any cache that
 * warmed itself from an authenticated request -- would produce a public
 * document containing the full text of every paid chapter on the site. The 0
 * is the whole safety argument, and it is why every item goes through redact()
 * rather than reading `content` off the row.
 */
class Fictbase_Feed {

	/** How many items a feed carries before it is truncated. */
	const DEFAULT_ITEMS = 20;

	public function init(): void {
		add_action( 'template_redirect', [ $this, 'maybe_output' ], 1 );
		add_action( 'wp_head',           [ $this, 'autodiscovery' ] );
	}

	/** /story/{slug}/feed/ */
	public static function story_url( string $slug ): string {
		return home_url( '/story/' . $slug . '/feed/' );
	}

	/** /stories/feed/ */
	public static function all_url(): string {
		return home_url( '/stories/feed/' );
	}

	/**
	 * The <link rel="alternate"> tags that make a browser and a reader app
	 * find the feed without being told about it.
	 *
	 * Emitted on the story page and the chapter page (both carry the story
	 * slug in the query vars) and on the stories archive.
	 */
	public function autodiscovery(): void {
		$slug = get_query_var( 'fictbase_story' );

		if ( $slug ) {
			$story = Fictbase_Story::get_by_slug( $slug );
			// Not is_viewable(): that says yes to an editor looking at a draft,
			// and a draft has no feed to point at.
			if ( $story && in_array( $story->story_status, Fictbase_Story::public_statuses(), true ) ) {
				printf(
					'<link rel="alternate" type="application/rss+xml" title="%s" href="%s" />' . "\n",
					esc_attr( sprintf(
						/* translators: %s: story title */
						__( '%s — new chapters', 'fictbase' ),
						$story->title
					) ),
					esc_url( self::story_url( $story->slug ) )
				);
			}
			return;
		}

		if ( get_query_var( 'fictbase_stories' ) ) {
			printf(
				'<link rel="alternate" type="application/rss+xml" title="%s" href="%s" />' . "\n",
				esc_attr( sprintf(
					/* translators: %s: site name */
					__( '%s — latest chapters', 'fictbase' ),
					get_bloginfo( 'name' )
				) ),
				esc_url( self::all_url() )
			);
		}
	}

	public function maybe_output(): void {
		$scope = get_query_var( 'fictbase_feed' );
		if ( ! $scope ) {
			return;
		}

		if ( 'all' === $scope ) {
			$this->render_site_feed();
			return;
		}

		$story = Fictbase_Story::get_by_slug( (string) get_query_var( 'fictbase_story' ) );

		// Same test as the sitemap, and for the same reason: a draft is not
		// public, and current_user_can() must not enter into it. A feed that
		// existed only while its author was logged in would be cached and
		// served to everyone else.
		if ( ! $story || ! in_array( $story->story_status, Fictbase_Story::public_statuses(), true ) ) {
			$this->not_found();
			return;
		}

		$this->render(
			$story->title,
			home_url( '/story/' . $story->slug . '/' ),
			self::story_url( $story->slug ),
			$story->description ? wp_strip_all_tags( $story->description ) : '',
			$this->story_items( $story ),
			$story->cover_image_url ?: ''
		);
	}

	/** The site-wide feed: newest chapters from every public story. */
	private function render_site_feed(): void {
		$this->render(
			sprintf(
				/* translators: %s: site name */
				__( '%s — latest chapters', 'fictbase' ),
				get_bloginfo( 'name' )
			),
			home_url( '/stories/' ),
			self::all_url(),
			get_bloginfo( 'description' ),
			$this->site_items(),
			''
		);
	}

	/** How many items to emit. Filterable, clamped to something sane. */
	private function limit(): int {
		$limit = (int) apply_filters( 'fictbase_feed_items', self::DEFAULT_ITEMS );
		return max( 1, min( 200, $limit ) );
	}

	/**
	 * Published chapters of one story, newest first.
	 *
	 * Ordered on COALESCE(published_at, created_at) because published_at was
	 * added after the first chapters were written and is NULL on those rows;
	 * ordering on it alone would sort a plugin's whole back catalogue to the
	 * bottom in an arbitrary order.
	 */
	private function story_items( $story ): array {
		global $wpdb;
		$ct = $wpdb->prefix . 'fictbase_chapters';

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$ct}
			 WHERE story_id = %d AND chapter_status = 'published'
			 ORDER BY COALESCE( published_at, created_at ) DESC, chapter_number DESC
			 LIMIT %d",
			(int) $story->id,
			$this->limit()
		) );

		$items = [];
		foreach ( $rows as $row ) {
			$items[] = $this->item( $row, $story );
		}

		return $items;
	}

	/** Newest chapters across every public story. */
	private function site_items(): array {
		global $wpdb;
		$ct = $wpdb->prefix . 'fictbase_chapters';
		$st = $wpdb->prefix . 'fictbase_stories';

		$public       = Fictbase_Story::public_statuses();
		$placeholders = implode( ', ', array_fill( 0, count( $public ), '%s' ) );
		$params       = array_merge( $public, [ $this->limit() ] );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT c.*,
			        s.id AS fb_story_id, s.title AS fb_story_title, s.slug AS fb_story_slug,
			        s.access_level AS fb_story_access, s.wp_author_id AS fb_story_author
			 FROM {$ct} c
			 INNER JOIN {$st} s ON s.id = c.story_id
			 WHERE c.chapter_status = 'published'
			   AND s.story_status IN ( {$placeholders} )
			 ORDER BY COALESCE( c.published_at, c.created_at ) DESC, c.id DESC
			 LIMIT %d",
			$params
		) );

		$items = [];
		foreach ( $rows as $row ) {
			// Only the fields Fictbase_Access actually reads. Rebuilt from the
			// join rather than looked up per row, so a 20-item feed is two
			// queries and not twenty-one.
			$story = (object) [
				'id'           => $row->fb_story_id,
				'title'        => $row->fb_story_title,
				'slug'         => $row->fb_story_slug,
				'access_level' => $row->fb_story_access,
				'wp_author_id' => $row->fb_story_author,
			];
			$items[] = $this->item( $row, $story, true );
		}

		return $items;
	}

	/**
	 * One chapter as a feed item.
	 *
	 * @param object $chapter     Raw chapter row -- never rendered directly.
	 * @param object $story       Its story.
	 * @param bool   $prefix_story Put the story title in front of the chapter
	 *                             title, for the mixed site-wide feed where an
	 *                             item's story is not otherwise obvious.
	 */
	private function item( $chapter, $story, bool $prefix_story = false ): array {
		// The 0 is deliberate and load-bearing. See the class docblock.
		$safe = Fictbase_Access::redact( $chapter, $story, 0 );

		$url = home_url( '/story/' . $story->slug . '/chapter/' . absint( $chapter->chapter_number ) . '/' );

		$title = $chapter->title;
		if ( ! empty( $chapter->chapter_label ) ) {
			$title = $chapter->chapter_label . ': ' . $title;
		} else {
			$title = sprintf(
				/* translators: 1: chapter number, 2: chapter title */
				__( 'Chapter %1$d: %2$s', 'fictbase' ),
				absint( $chapter->chapter_number ),
				$title
			);
		}
		if ( $prefix_story ) {
			$title = $story->title . ' — ' . $title;
		}

		if ( $safe->fb_locked ) {
			// `content` is already the teaser; the body is not on the object.
			$body = wpautop( esc_html( $safe->content ) );
			$body .= '<p><a href="' . esc_url( $url ) . '">'
				. esc_html(
					Fictbase_Access::LEVEL_PAID === $safe->fb_lock_reason
						? __( 'Unlock the rest of this chapter →', 'fictbase' )
						: __( 'Sign in to read the rest →', 'fictbase' )
				)
				. '</a></p>';
		} elseif ( apply_filters( 'fictbase_feed_full_content', true, $chapter, $story ) ) {
			$body = Fictbase_Chapter::format_content( $safe->content ?? '' );
		} else {
			$body = wpautop( esc_html( Fictbase_Access::teaser( $safe->content ?? '' ) ) );
			$body .= '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Read this chapter →', 'fictbase' ) . '</a></p>';
		}

		$author = get_userdata( (int) ( $story->wp_author_id ?? 0 ) );

		return [
			'title'   => $title,
			'link'    => $url,
			'date'    => $chapter->published_at ?: $chapter->created_at,
			'author'  => $author ? $author->display_name : '',
			'excerpt' => wp_html_excerpt( wp_strip_all_tags( $body ), 300, '…' ),
			'body'    => $body,
		];
	}

	/** Emit the document. */
	private function render( string $title, string $link, string $self, string $description, array $items, string $image ): void {
		header( 'Content-Type: application/rss+xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<rss version="2.0"'
			. ' xmlns:content="http://purl.org/rss/1.0/modules/content/"'
			. ' xmlns:dc="http://purl.org/dc/elements/1.1/"'
			. ' xmlns:atom="http://www.w3.org/2005/Atom">' . "\n";
		echo "<channel>\n";
		echo '<title>' . esc_xml( $title ) . '</title>' . "\n";
		echo '<link>' . esc_url( $link ) . '</link>' . "\n";
		echo '<atom:link href="' . esc_url( $self ) . '" rel="self" type="application/rss+xml" />' . "\n";
		echo '<description>' . esc_xml( $description ) . '</description>' . "\n";
		echo '<language>' . esc_xml( get_bloginfo( 'language' ) ) . '</language>' . "\n";
		echo '<generator>FICTBASE ' . esc_xml( FICTBASE_VERSION ) . '</generator>' . "\n";

		$latest = $items ? ( $items[0]['date'] ?? '' ) : '';
		echo '<lastBuildDate>' . esc_xml( $latest ? self::rfc2822( $latest ) : gmdate( 'D, d M Y H:i:s +0000' ) ) . '</lastBuildDate>' . "\n";

		if ( $image ) {
			echo "<image>\n";
			echo '<url>' . esc_url( $image ) . '</url>' . "\n";
			echo '<title>' . esc_xml( $title ) . '</title>' . "\n";
			echo '<link>' . esc_url( $link ) . '</link>' . "\n";
			echo "</image>\n";
		}

		foreach ( $items as $item ) {
			echo "<item>\n";
			echo '<title>' . esc_xml( $item['title'] ) . '</title>' . "\n";
			echo '<link>' . esc_url( $item['link'] ) . '</link>' . "\n";
			echo '<guid isPermaLink="true">' . esc_url( $item['link'] ) . '</guid>' . "\n";
			if ( $item['date'] ) {
				echo '<pubDate>' . esc_xml( self::rfc2822( $item['date'] ) ) . '</pubDate>' . "\n";
			}
			if ( $item['author'] ) {
				echo '<dc:creator>' . self::cdata( $item['author'] ) . '</dc:creator>' . "\n";
			}
			echo '<description>' . self::cdata( $item['excerpt'] ) . '</description>' . "\n";
			echo '<content:encoded>' . self::cdata( $item['body'] ) . '</content:encoded>' . "\n";
			echo "</item>\n";
		}

		echo "</channel>\n</rss>";
		exit;
	}

	/** A feed URL that names nothing. Still XML, so readers report it cleanly. */
	private function not_found(): void {
		status_header( 404 );
		header( 'Content-Type: application/rss+xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">' . "\n";
		echo "<channel>\n";
		echo '<title>' . esc_xml( __( 'Not found', 'fictbase' ) ) . '</title>' . "\n";
		echo '<link>' . esc_url( home_url( '/stories/' ) ) . '</link>' . "\n";
		echo '<description>' . esc_xml( __( 'This story is not published.', 'fictbase' ) ) . '</description>' . "\n";
		echo "</channel>\n</rss>";
		exit;
	}

	/**
	 * A stored datetime as RFC 2822 in GMT.
	 *
	 * Stored values are site-local -- they come from current_time('mysql') and
	 * from MySQL's CURRENT_TIMESTAMP -- so they are converted rather than
	 * formatted. WordPress fixes PHP's default timezone to UTC, so a bare
	 * strtotime() on a site-local string would silently label it UTC and every
	 * pubDate on a site outside London would be wrong by the offset.
	 */
	private static function rfc2822( string $mysql_datetime ): string {
		// get_gmt_from_date() never fails loudly -- an unparseable string comes
		// back as the epoch -- so the empty and zero-date cases are caught here
		// rather than shipping "01 Jan 1970" to a reader as a real date.
		$mysql_datetime = trim( $mysql_datetime );
		if ( $mysql_datetime === '' || strpos( $mysql_datetime, '0000-00-00' ) === 0 ) {
			return gmdate( 'D, d M Y H:i:s +0000' );
		}

		return get_gmt_from_date( $mysql_datetime, 'D, d M Y H:i:s' ) . ' +0000';
	}

	/**
	 * Wrap in CDATA, and make it survive a payload that contains "]]>".
	 *
	 * A chapter is arbitrary prose written by someone else. The sequence can
	 * appear in it, and unguarded it closes the section early and produces a
	 * feed no reader can parse.
	 *
	 * Public only so the guard can be tested directly; nothing outside this
	 * class calls it.
	 */
	public static function cdata( string $value ): string {
		return '<![CDATA[' . str_replace( ']]>', ']]]]><![CDATA[>', $value ) . ']]>';
	}
}
