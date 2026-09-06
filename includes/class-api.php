<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Fictbase_API {

	const NAMESPACE = 'fictbase/v1';

	public function init() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes() {
		register_rest_route( self::NAMESPACE, '/stories', [
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => [ $this, 'get_stories' ],
			'permission_callback' => '__return_true',
		] );

		register_rest_route( self::NAMESPACE, '/stories/(?P<id>\d+)', [
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => [ $this, 'get_story' ],
			'permission_callback' => '__return_true',
			'args'                => [
				'id' => [ 'validate_callback' => fn( $v ) => is_numeric( $v ) ],
			],
		] );

		register_rest_route( self::NAMESPACE, '/stories/(?P<id>\d+)/chapters', [
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => [ $this, 'get_story_chapters' ],
			'permission_callback' => '__return_true',
			'args'                => [
				'id' => [ 'validate_callback' => fn( $v ) => is_numeric( $v ) ],
			],
		] );

		register_rest_route( self::NAMESPACE, '/chapters/(?P<id>\d+)', [
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => [ $this, 'get_chapter' ],
			'permission_callback' => '__return_true',
			'args'                => [
				'id' => [ 'validate_callback' => fn( $v ) => is_numeric( $v ) ],
			],
		] );

		register_rest_route( self::NAMESPACE, '/chapters/(?P<id>\d+)/view', [
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'track_view' ],
			'permission_callback' => '__return_true',
			'args'                => [
				'id' => [ 'validate_callback' => fn( $v ) => is_numeric( $v ) ],
			],
		] );

		// Server-side drip webhook — called hourly by the Laravel API.
		// Auth is via X-Fictbase-Drip-Secret header (no WP user session needed).
		register_rest_route( self::NAMESPACE, '/drip-fire', [
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => [ $this, 'drip_fire' ],
			'permission_callback' => [ $this, 'drip_fire_permission' ],
		] );
	}

	public function get_stories( WP_REST_Request $request ) {
		// Every publicly visible status, not just 'ongoing' -- a completed story
		// is exactly what a reader is most likely to be looking for.
		$stories = Fictbase_Story::get_all( [
			'statuses' => Fictbase_Story::public_statuses(),
			'limit'    => 20,
		] );
		$data    = array_map( [ $this, 'format_story' ], $stories );
		return rest_ensure_response( $data );
	}

	/**
	 * These routes are intentionally public -- they serve published fiction to
	 * readers, which is the whole point of the plugin -- so the permission
	 * callback stays __return_true and the visibility check lives here, on the
	 * row that was actually fetched. A draft answers 404, exactly as an
	 * unknown id does, so the endpoint does not confirm that a hidden story
	 * exists.
	 */
	public function get_story( WP_REST_Request $request ) {
		$story = Fictbase_Story::get_by_id( $request['id'] );
		if ( ! Fictbase_Story::is_viewable( $story ) ) {
			return new WP_Error( 'not_found', __( 'Story not found.', 'fictbase' ), [ 'status' => 404 ] );
		}
		return rest_ensure_response( $this->format_story( $story ) );
	}

	public function get_story_chapters( WP_REST_Request $request ) {
		$story = Fictbase_Story::get_by_id( $request['id'] );
		// Published chapters of an unpublished story are still unpublished
		// work. The parent has to be checked, not just the chapters.
		if ( ! Fictbase_Story::is_viewable( $story ) ) {
			return new WP_Error( 'not_found', __( 'Story not found.', 'fictbase' ), [ 'status' => 404 ] );
		}
		$chapters = Fictbase_Chapter::get_by_story( $request['id'], true );
		$data     = array_map(
			fn( $chapter ) => $this->format_chapter_summary( $chapter, $story ),
			$chapters
		);
		return rest_ensure_response( $data );
	}

	/**
	 * A single chapter, with its body only if the caller is allowed it.
	 *
	 * This endpoint used to return every chapter's full text to anyone who
	 * asked, premium or not -- a complete bypass of the reader-facing wall
	 * that needed nothing more than the URL. It is gated now, and gated the
	 * same way every other exit point is: the row is handed to
	 * Fictbase_Access::redact() and what comes back is what gets serialised.
	 * The full body is never in scope here, so it cannot be serialised by
	 * accident again.
	 */
	public function get_chapter( WP_REST_Request $request ) {
		$chapter = Fictbase_Chapter::get_by_id( $request['id'] );
		if ( ! $this->chapter_is_readable( $chapter ) ) {
			return new WP_Error( 'not_found', __( 'Chapter not found.', 'fictbase' ), [ 'status' => 404 ] );
		}

		$story    = Fictbase_Story::get_by_id( $chapter->story_id );
		$redacted = Fictbase_Access::redact( $chapter, $story );

		// The answer depends on who asked, so no shared cache may keep it.
		if ( Fictbase_Access::resolve( $chapter, $story ) !== Fictbase_Access::LEVEL_PUBLIC ) {
			Fictbase_Access::mark_private();
		}

		return rest_ensure_response( $this->format_chapter_full( $redacted ) );
	}

	public function track_view( WP_REST_Request $request ) {
		$chapter = Fictbase_Chapter::get_by_id( $request['id'] );
		if ( ! $this->chapter_is_readable( $chapter ) ) {
			return new WP_Error( 'not_found', __( 'Chapter not found.', 'fictbase' ), [ 'status' => 404 ] );
		}
		Fictbase_Analytics::track_view( $request['id'] );
		return rest_ensure_response( [ 'success' => true ] );
	}

	/**
	 * A chapter is readable when it is published *and* its story is visible.
	 *
	 * Checking only the chapter was not enough: a published chapter belonging
	 * to a draft story is still unreleased work, and both of these routes
	 * previously served it.
	 */
	private function chapter_is_readable( $chapter ): bool {
		if ( ! $chapter || $chapter->chapter_status !== 'published' ) {
			return false;
		}
		return Fictbase_Story::is_viewable( Fictbase_Story::get_by_id( $chapter->story_id ) );
	}

	public function drip_fire_permission( WP_REST_Request $request ): bool {
		$stored = get_option( 'fictbase_drip_secret', '' );
		if ( empty( $stored ) ) {
			return false;
		}
		$provided = $request->get_header( 'X-Fictbase-Drip-Secret' );
		return hash_equals( $stored, (string) $provided );
	}

	public function drip_fire( WP_REST_Request $request ) {
		$published = class_exists( 'Fictbase_Drip' ) ? Fictbase_Drip::publish_due() : 0;
		return rest_ensure_response( [ 'success' => true, 'published' => $published ] );
	}

	private function format_story( $story ) {
		return [
			'id'          => (int) $story->id,
			'access'      => Fictbase_Access::story_level( $story ),
			'title'       => $story->title,
			'slug'        => $story->slug,
			'description' => wp_strip_all_tags( $story->description ?? '' ),
			'cover_image' => $story->cover_image_url,
			'genre'       => $story->genre,
			'status'      => $story->story_status,
			'chapters'    => isset( $story->chapter_count ) ? (int) $story->chapter_count : 0,
		];
	}

	/**
	 * Titles, numbers and word counts only. Never a body, at any access level.
	 *
	 * $story is optional so the resolved level can be reported; without it the
	 * chapter's own level is all that can be known, which is still safe
	 * because nothing gated is being returned either way.
	 */
	private function format_chapter_summary( $chapter, $story = null ) {
		return [
			'id'             => (int) $chapter->id,
			'title'          => $chapter->title,
			'chapter_number' => (int) $chapter->chapter_number,
			'word_count'     => (int) $chapter->word_count,
			'published_at'   => $chapter->published_at,
			// fb_level is set by redact() and already accounts for the story,
			// so prefer it -- resolving again without the story row would
			// report a chapter's unresolved 'inherit' as 'public'.
			'access'         => $chapter->fb_level ?? Fictbase_Access::resolve( $chapter, $story ),
		];
	}

	/**
	 * @param object $chapter A chapter already through Fictbase_Access::redact().
	 */
	private function format_chapter_full( $chapter ) {
		return array_merge( $this->format_chapter_summary( $chapter ), [
			'content'  => $chapter->content,
			'locked'   => ! empty( $chapter->fb_locked ),
			'unlock'   => $chapter->fb_lock_reason ?? '',
			'story_id' => (int) $chapter->story_id,
		] );
	}
}
