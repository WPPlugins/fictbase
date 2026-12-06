<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Taking your stories out of FICTBASE, and putting them back in somewhere else.
 *
 * Stories and chapters are rows in this plugin's own tables, not posts. That is
 * what makes the reader fast and the schema honest, and it is also why
 * WordPress's own Tools -> Export is no help here: the WXR it writes contains
 * the fb_chapter shadow posts that hold comments and not one word of actual
 * chapter text. A writer who moves host the normal WordPress way arrives with
 * an empty library and only finds out after the import finishes.
 *
 * The readme has promised "no platform lock-in" since the first release, and
 * uninstall.php tells a site owner to "export it before deleting". This is the
 * export both of those were referring to.
 *
 * What travels: stories, their chapters, genres, tags, and which tags are on
 * which story. What does not: subscribers, bookmarks, view counts, orders and
 * entitlements. Those are reader records rather than the writer's work -- email
 * addresses and purchase history -- and a one-click download of other people's
 * personal data is not a feature, it is a breach waiting for somewhere to
 * happen. WordPress already has Tools -> Export Personal Data for a reader who
 * asks for theirs.
 */
class Fictbase_Export {

	/**
	 * Bumped only when the shape changes in a way an older importer would read
	 * wrongly. import() refuses anything newer than it understands rather than
	 * guessing at fields it has never seen.
	 */
	const FORMAT_VERSION = 1;

	/** Stories read per query while building the file. */
	const BATCH = 100;

	/** Largest upload import() will look at, before JSON decoding. */
	const MAX_UPLOAD_BYTES = 52428800; // 50 MB

	public function init(): void {
		add_action( 'admin_post_fictbase_export', [ $this, 'handle_export' ] );
		add_action( 'admin_post_fictbase_import', [ $this, 'handle_import' ] );
	}

	// -------------------------------------------------------------------------
	// Export
	// -------------------------------------------------------------------------

	/**
	 * The whole library as a plain array, ready to be JSON encoded.
	 *
	 * Authors are written as a user_login, never the numeric wp_author_id. User
	 * ids are local to one install, so carrying the number across would credit
	 * a story on the new site to whichever unrelated account happened to land
	 * on that id.
	 */
	public static function build(): array {
		$stories = [];
		$offset  = 0;

		while ( true ) {
			$batch = Fictbase_Story::get_all( [ 'limit' => self::BATCH, 'offset' => $offset ] );
			if ( empty( $batch ) ) {
				break;
			}

			foreach ( $batch as $story ) {
				$stories[] = self::story_to_array( $story );
			}

			$offset += self::BATCH;
		}

		$genres = [];
		foreach ( Fictbase_Genre::get_all() as $genre ) {
			$genres[] = [
				'name'       => (string) $genre->name,
				'slug'       => (string) $genre->slug,
				'icon'       => (string) $genre->icon,
				'sort_order' => (int) $genre->sort_order,
			];
		}

		$tags = [];
		foreach ( Fictbase_Tag::get_all() as $tag ) {
			$tags[] = [
				'name' => (string) $tag->name,
				'slug' => (string) $tag->slug,
			];
		}

		$chapter_count = 0;
		foreach ( $stories as $story ) {
			$chapter_count += count( $story['chapters'] );
		}

		return [
			'fictbase_export' => [
				'format_version' => self::FORMAT_VERSION,
				'plugin_version' => FICTBASE_VERSION,
				'generated_at'   => gmdate( 'c' ),
				'site_url'       => home_url(),
				'counts'         => [
					'stories'  => count( $stories ),
					'chapters' => $chapter_count,
					'genres'   => count( $genres ),
					'tags'     => count( $tags ),
				],
			],
			'genres'  => $genres,
			'tags'    => $tags,
			'stories' => $stories,
		];
	}

	/** One story, with its chapters nested underneath it. */
	private static function story_to_array( object $story ): array {
		$chapters = [];
		foreach ( (array) Fictbase_Chapter::get_by_story( (int) $story->id ) as $chapter ) {
			$chapters[] = [
				'title'          => (string) ( $chapter->title ?? '' ),
				'content'        => (string) ( $chapter->content ?? '' ),
				'recap'          => (string) ( $chapter->recap ?? '' ),
				'chapter_number' => (int) ( $chapter->chapter_number ?? 0 ),
				'chapter_label'  => isset( $chapter->chapter_label ) ? (string) $chapter->chapter_label : null,
				'chapter_status' => (string) ( $chapter->chapter_status ?? 'draft' ),
				'is_premium'     => (int) ( $chapter->is_premium ?? 0 ),
				'access_level'   => (string) ( $chapter->access_level ?? Fictbase_Access::LEVEL_INHERIT ),
				'price_cents'    => self::price( $chapter->price_cents ?? null ),
				'scheduled_at'   => $chapter->scheduled_at ?? null,
				'published_at'   => $chapter->published_at ?? null,
				'created_at'     => $chapter->created_at ?? null,
			];
		}

		$tags = [];
		foreach ( Fictbase_Tag::for_story( (int) $story->id ) as $tag ) {
			$tags[] = (string) $tag->name;
		}

		$author = get_userdata( (int) ( $story->wp_author_id ?? 0 ) );

		return [
			'title'               => (string) ( $story->title ?? '' ),
			'slug'                => (string) ( $story->slug ?? '' ),
			'description'         => (string) ( $story->description ?? '' ),
			'cover_image_url'     => (string) ( $story->cover_image_url ?? '' ),
			'genre'               => (string) ( $story->genre ?? '' ),
			'story_status'        => (string) ( $story->story_status ?? 'draft' ),
			'access_level'        => (string) ( $story->access_level ?? Fictbase_Access::LEVEL_PUBLIC ),
			'price_cents'         => self::price( $story->price_cents ?? null ),
			'chapter_price_cents' => self::price( $story->chapter_price_cents ?? null ),
			'content_rating'      => (string) ( $story->content_rating ?? '' ),
			'content_warnings'    => (string) ( $story->content_warnings ?? '' ),
			'comments_enabled'    => (string) ( $story->comments_enabled ?? Fictbase_Comments::SETTING_INHERIT ),
			'author_login'        => $author ? (string) $author->user_login : '',
			'created_at'          => $story->created_at ?? null,
			'tags'                => $tags,
			'chapters'            => $chapters,
		];
	}

	/** Send the export to the browser as a download and stop. */
	public function handle_export(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'fictbase' ) );
		}
		check_admin_referer( 'fictbase_export' );

		$json = wp_json_encode( self::build(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		if ( $json === false ) {
			// Almost always invalid UTF-8 somewhere in a pasted chapter. Saying
			// so beats handing the writer a zero-byte file and no reason.
			wp_die( esc_html__( 'FICTBASE could not build the export file. One of your chapters contains characters that are not valid UTF-8. Open the most recently edited chapter, re-save it, and try again.', 'fictbase' ) );
		}

		$filename = sprintf(
			'fictbase-export-%s-%s.json',
			sanitize_title( wp_parse_url( home_url(), PHP_URL_HOST ) ?: 'site' ),
			gmdate( 'Y-m-d' )
		);

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( $json ) );

		// The payload is JSON being sent as a file download, not markup, and it
		// has just been built by wp_json_encode().
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	// -------------------------------------------------------------------------
	// Import
	// -------------------------------------------------------------------------

	/**
	 * Read an uploaded export file back in.
	 *
	 * Everything is created, nothing is overwritten. An import into a site that
	 * already has a story of the same name produces a second story with a
	 * numbered slug, which is recoverable by deleting one. Matching on title
	 * and silently merging is not: it would overwrite a draft the writer was
	 * part way through with an older copy of itself, and there is no undo for
	 * that anywhere in WordPress.
	 */
	public static function import( array $data ): array {
		$result = [
			'stories'  => 0,
			'chapters' => 0,
			'genres'   => 0,
			'tags'     => 0,
			'errors'   => [],
		];

		$header  = $data['fictbase_export'] ?? null;
		$version = is_array( $header ) ? (int) ( $header['format_version'] ?? 0 ) : 0;

		if ( $version < 1 ) {
			$result['errors'][] = __( 'That file is not a FICTBASE export.', 'fictbase' );
			return $result;
		}

		if ( $version > self::FORMAT_VERSION ) {
			$result['errors'][] = __( 'That file was written by a newer version of FICTBASE than the one on this site. Update the plugin here first, then import it.', 'fictbase' );
			return $result;
		}

		// Publishing a chapter normally tells every subscriber about it. An
		// import is not a publication -- it is the same chapters arriving on a
		// new site -- so a writer restoring a backup of forty chapters must not
		// send forty emails to a list that has already read them. The handlers
		// are dropped for the rest of this request, which ends in a redirect.
		remove_all_actions( 'fictbase_chapter_published' );

		foreach ( (array) ( $data['genres'] ?? [] ) as $genre ) {
			if ( ! is_array( $genre ) || empty( $genre['name'] ) ) {
				continue;
			}
			// Every install is seeded with the default genres, so the common
			// case here is a slug that already exists and must not be doubled.
			if ( self::genre_slug_exists( (string) ( $genre['slug'] ?? sanitize_title( $genre['name'] ) ) ) ) {
				continue;
			}
			$created = Fictbase_Genre::create( [
				'name'       => $genre['name'],
				'icon'       => $genre['icon'] ?? '',
				'sort_order' => $genre['sort_order'] ?? 0,
			] );
			if ( ! is_wp_error( $created ) ) {
				$result['genres']++;
			}
		}

		foreach ( (array) ( $data['tags'] ?? [] ) as $tag ) {
			if ( ! is_array( $tag ) || empty( $tag['name'] ) ) {
				continue;
			}
			if ( Fictbase_Tag::get_by_slug( (string) ( $tag['slug'] ?? sanitize_title( $tag['name'] ) ) ) ) {
				continue;
			}
			if ( Fictbase_Tag::find_or_create( (string) $tag['name'] ) ) {
				$result['tags']++;
			}
		}

		foreach ( (array) ( $data['stories'] ?? [] ) as $story ) {
			if ( ! is_array( $story ) || empty( $story['title'] ) ) {
				continue;
			}

			$story_id = self::import_story( $story, $result );
			if ( $story_id ) {
				$result['stories']++;
			}
		}

		return $result;
	}

	/** One story and its chapters. Returns the new story id, or 0. */
	private static function import_story( array $story, array &$result ): int {
		$author = ! empty( $story['author_login'] ) ? get_user_by( 'login', (string) $story['author_login'] ) : null;

		$created = Fictbase_Story::create( [
			// An unknown login falls through to 0, and Story::create() already
			// rewrites an author who cannot write here to the current user.
			'wp_author_id'        => $author ? (int) $author->ID : 0,
			'title'               => $story['title'],
			'description'         => $story['description'] ?? '',
			'cover_image_url'     => $story['cover_image_url'] ?? '',
			'genre'               => $story['genre'] ?? '',
			'story_status'        => $story['story_status'] ?? 'draft',
			'access_level'        => $story['access_level'] ?? Fictbase_Access::LEVEL_PUBLIC,
			'price_cents'         => $story['price_cents'] ?? null,
			'chapter_price_cents' => $story['chapter_price_cents'] ?? null,
			'content_rating'      => $story['content_rating'] ?? '',
			'content_warnings'    => $story['content_warnings'] ?? '',
			'comments_enabled'    => $story['comments_enabled'] ?? Fictbase_Comments::SETTING_INHERIT,
		] );

		if ( is_wp_error( $created ) ) {
			/* translators: %1$s: story title, %2$s: the reason the database gave. */
			$result['errors'][] = sprintf( __( 'Could not import "%1$s": %2$s', 'fictbase' ), $story['title'], $created->get_error_message() );
			return 0;
		}

		$story_id = (int) $created;

		if ( ! empty( $story['tags'] ) && is_array( $story['tags'] ) ) {
			Fictbase_Tag::set_for_story( $story_id, $story['tags'] );
		}

		// In file order, which build() wrote sorted by chapter_number, because
		// Chapter::create() numbers each new chapter by counting the ones
		// already on the story rather than reading the number given here.
		foreach ( (array) ( $story['chapters'] ?? [] ) as $chapter ) {
			if ( ! is_array( $chapter ) || ! isset( $chapter['title'] ) ) {
				continue;
			}

			$made = Fictbase_Chapter::create( [
				'story_id'       => $story_id,
				'title'          => $chapter['title'],
				'content'        => $chapter['content'] ?? '',
				'recap'          => $chapter['recap'] ?? '',
				'chapter_label'  => $chapter['chapter_label'] ?? '',
				'chapter_status' => $chapter['chapter_status'] ?? 'draft',
				'is_premium'     => $chapter['is_premium'] ?? 0,
				'access_level'   => $chapter['access_level'] ?? Fictbase_Access::LEVEL_INHERIT,
				'price_cents'    => $chapter['price_cents'] ?? null,
				'scheduled_at'   => $chapter['scheduled_at'] ?? null,
				'published_at'   => $chapter['published_at'] ?? null,
			] );

			if ( is_wp_error( $made ) ) {
				/* translators: %1$s: chapter title, %2$s: the reason the database gave. */
				$result['errors'][] = sprintf( __( 'Could not import chapter "%1$s": %2$s', 'fictbase' ), $chapter['title'], $made->get_error_message() );
				continue;
			}

			$result['chapters']++;
		}

		return $story_id;
	}

	/**
	 * A price as the file should carry it.
	 *
	 * The columns hold either 0 or NULL for "no price of its own", and
	 * Fictbase_Pricing reads both the same way, but create() only ever writes
	 * NULL. Normalising here means an export, imported and exported again,
	 * comes back identical instead of turning every 0 into a null and looking
	 * like it lost something.
	 */
	private static function price( $value ): ?int {
		$cents = (int) $value;
		return $cents > 0 ? $cents : null;
	}

	private static function genre_slug_exists( string $slug ): bool {
		foreach ( Fictbase_Genre::get_all() as $genre ) {
			if ( (string) $genre->slug === $slug ) {
				return true;
			}
		}
		return false;
	}

	/** Take the uploaded file, run the import, and report back on the screen. */
	public function handle_import(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'fictbase' ) );
		}
		check_admin_referer( 'fictbase_import' );

		$redirect = admin_url( 'admin.php?page=fictbase-export' );

		// Not sanitised on the way in on purpose: every field this reads is
		// either compared to a constant or cast below, and tmp_name is only
		// ever handed to is_uploaded_file(), which is the check that decides
		// whether this is a real upload at all.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$file = $_FILES['fictbase_import_file'] ?? null;

		if ( ! is_array( $file ) || ! isset( $file['tmp_name'] ) || ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK ) {
			self::redirect_with_notice( $redirect, 'error', __( 'No file was uploaded, or it was larger than this server accepts.', 'fictbase' ) );
		}

		$tmp = (string) $file['tmp_name'];

		// The one check that distinguishes a real upload from a path a request
		// supplied in the hope of reading something else off the disk.
		if ( ! is_uploaded_file( $tmp ) ) {
			self::redirect_with_notice( $redirect, 'error', __( 'That upload could not be verified. Please try again.', 'fictbase' ) );
		}

		if ( (int) ( $file['size'] ?? 0 ) > self::MAX_UPLOAD_BYTES ) {
			self::redirect_with_notice( $redirect, 'error', __( 'That file is too large to import.', 'fictbase' ) );
		}

		$raw = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( $raw === false || $raw === '' ) {
			self::redirect_with_notice( $redirect, 'error', __( 'That file is empty.', 'fictbase' ) );
		}

		$data = json_decode( $raw, true );

		if ( ! is_array( $data ) ) {
			self::redirect_with_notice( $redirect, 'error', __( 'That file is not valid JSON. Upload the .json file FICTBASE gave you, not a zip or a document.', 'fictbase' ) );
		}

		$result = self::import( $data );

		if ( ! empty( $result['errors'] ) && $result['stories'] === 0 ) {
			self::redirect_with_notice( $redirect, 'error', (string) $result['errors'][0] );
		}

		// Built from four counted phrases rather than one sentence with four
		// numbers in it, so a site that imports a single story is not told it
		// imported "1 stories". Languages with more than two plural forms get
		// the same treatment for free.
		$parts = [
			/* translators: %d: number of stories. */
			sprintf( _n( '%d story', '%d stories', $result['stories'], 'fictbase' ), $result['stories'] ),
			/* translators: %d: number of chapters. */
			sprintf( _n( '%d chapter', '%d chapters', $result['chapters'], 'fictbase' ), $result['chapters'] ),
			/* translators: %d: number of genres. */
			sprintf( _n( '%d genre', '%d genres', $result['genres'], 'fictbase' ), $result['genres'] ),
			/* translators: %d: number of tags. */
			sprintf( _n( '%d tag', '%d tags', $result['tags'], 'fictbase' ), $result['tags'] ),
		];

		$message = sprintf(
			/* translators: %s: a list such as "1 story, 2 chapters, 0 genres and 1 tag". */
			__( 'Imported %s.', 'fictbase' ),
			// wp_sprintf_l() builds the list with the separators the site's
			// own language uses, which are not always comma-and-"and".
			trim( wp_sprintf_l( '%l', $parts ) )
		);

		if ( ! empty( $result['errors'] ) ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of items that could not be imported. */
				_n( '%d item could not be imported.', '%d items could not be imported.', count( $result['errors'] ), 'fictbase' ),
				count( $result['errors'] )
			);
		}

		self::redirect_with_notice( $redirect, 'success', $message );
	}

	/** Bounce back to the screen carrying one message, and stop. */
	private static function redirect_with_notice( string $url, string $type, string $message ): void {
		wp_safe_redirect( add_query_arg( [
			'fb_import'     => $type,
			'fb_import_msg' => $message,
		], $url ) );
		exit;
	}
}
