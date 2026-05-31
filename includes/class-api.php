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
		$stories = Fictbase_Story::get_all( [ 'status' => 'ongoing', 'limit' => 20 ] );
		$data    = array_map( [ $this, 'format_story' ], $stories );
		return rest_ensure_response( $data );
	}

	public function get_story( WP_REST_Request $request ) {
		$story = Fictbase_Story::get_by_id( $request['id'] );
		if ( ! $story ) {
			return new WP_Error( 'not_found', __( 'Story not found.', 'fictbase' ), [ 'status' => 404 ] );
		}
		return rest_ensure_response( $this->format_story( $story ) );
	}

	public function get_story_chapters( WP_REST_Request $request ) {
		$story = Fictbase_Story::get_by_id( $request['id'] );
		if ( ! $story ) {
			return new WP_Error( 'not_found', __( 'Story not found.', 'fictbase' ), [ 'status' => 404 ] );
		}
		$chapters = Fictbase_Chapter::get_by_story( $request['id'], true );
		$data     = array_map( [ $this, 'format_chapter_summary' ], $chapters );
		return rest_ensure_response( $data );
	}

	public function get_chapter( WP_REST_Request $request ) {
		$chapter = Fictbase_Chapter::get_by_id( $request['id'] );
		if ( ! $chapter || $chapter->chapter_status !== 'published' ) {
			return new WP_Error( 'not_found', __( 'Chapter not found.', 'fictbase' ), [ 'status' => 404 ] );
		}
		return rest_ensure_response( $this->format_chapter_full( $chapter ) );
	}

	public function track_view( WP_REST_Request $request ) {
		$chapter = Fictbase_Chapter::get_by_id( $request['id'] );
		if ( ! $chapter || $chapter->chapter_status !== 'published' ) {
			return new WP_Error( 'not_found', __( 'Chapter not found.', 'fictbase' ), [ 'status' => 404 ] );
		}
		Fictbase_Analytics::track_view( $request['id'] );
		return rest_ensure_response( [ 'success' => true ] );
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
			'title'       => $story->title,
			'slug'        => $story->slug,
			'description' => $story->description,
			'cover_image' => $story->cover_image_url,
			'genre'       => $story->genre,
			'status'      => $story->story_status,
			'chapters'    => isset( $story->chapter_count ) ? (int) $story->chapter_count : 0,
		];
	}

	private function format_chapter_summary( $chapter ) {
		return [
			'id'             => (int) $chapter->id,
			'title'          => $chapter->title,
			'chapter_number' => (int) $chapter->chapter_number,
			'word_count'     => (int) $chapter->word_count,
			'published_at'   => $chapter->published_at,
		];
	}

	private function format_chapter_full( $chapter ) {
		return array_merge( $this->format_chapter_summary( $chapter ), [
			'content'  => $chapter->content,
			'story_id' => (int) $chapter->story_id,
		] );
	}
}
