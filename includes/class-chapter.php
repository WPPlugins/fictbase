<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Fictbase_Chapter {

	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'fictbase_chapters';
	}

	/** All chapters for a story, ordered by chapter_number. */
	public static function get_by_story( $story_id, $published_only = false ) {
		global $wpdb;
		$t = self::table();
		if ( $published_only ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return $wpdb->get_results( $wpdb->prepare(
				"SELECT * FROM {$t} WHERE story_id = %d AND chapter_status = 'published' ORDER BY chapter_number ASC",
				absint( $story_id )
			) );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$t} WHERE story_id = %d ORDER BY chapter_number ASC",
			absint( $story_id )
		) );
	}

	public static function get_by_id( $id ) {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", absint( $id ) ) );
	}

	/** Get a specific chapter number within a story (for clean URLs). */
	public static function get_by_number( $story_id, $number ) {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$t} WHERE story_id = %d AND chapter_number = %d",
			absint( $story_id ),
			absint( $number )
		) );
	}

	/** Previous published chapter (lower chapter_number). */
	public static function get_prev( $story_id, $current_number ) {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$t} WHERE story_id = %d AND chapter_number < %d AND chapter_status = 'published'
			 ORDER BY chapter_number DESC LIMIT 1",
			absint( $story_id ),
			absint( $current_number )
		) );
	}

	/** Next published chapter (higher chapter_number). */
	public static function get_next( $story_id, $current_number ) {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare(
			"SELECT * FROM {$t} WHERE story_id = %d AND chapter_number > %d AND chapter_status = 'published'
			 ORDER BY chapter_number ASC LIMIT 1",
			absint( $story_id ),
			absint( $current_number )
		) );
	}

	/** Next available chapter number for a story. */
	public static function next_number( $story_id ) {
		global $wpdb;
		$t   = self::table();
		$max = $wpdb->get_var( $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			"SELECT MAX(chapter_number) FROM {$t} WHERE story_id = %d",
			absint( $story_id )
		) );
		return $max ? (int) $max + 1 : 1;
	}

	/** Insert a new chapter. Returns insert ID or false. */
	/**
	 * A price the column will accept: a clamped integer, or NULL for unset.
	 *
	 * The last gate before the database, and not only the admin form gets
	 * here -- the importer calls create() too.
	 */
	private static function price_or_null( $value ): ?int {
		if ( $value === null || $value === '' ) {
			return null;
		}

		$cents = Fictbase_Pricing::parse( $value );

		return ( $cents === null || $cents <= 0 ) ? null : Fictbase_Pricing::clamp( $cents );
	}

	public static function create( $data ) {
		global $wpdb;
		$data = wp_parse_args( $data, [
			'chapter_status' => 'draft',
			'is_premium'     => 0,
			'access_level'   => Fictbase_Access::LEVEL_INHERIT,
			'scheduled_at'   => null,
			'published_at'   => null,
			'content'        => '',
			'recap'          => '',
		] );

		$word_count     = self::count_words( $data['content'] );
		$chapter_number = self::next_number( absint( $data['story_id'] ) );
		$published_at   = null;
		if ( $data['chapter_status'] === 'published' && empty( $data['published_at'] ) ) {
			$published_at = current_time( 'mysql' );
		} elseif ( ! empty( $data['published_at'] ) ) {
			$published_at = $data['published_at'];
		}

		$slug = sanitize_title( $data['title'] ) . '-' . $chapter_number;

		$label = isset( $data['chapter_label'] ) ? sanitize_text_field( $data['chapter_label'] ) : null;

		$inserted = $wpdb->insert( self::table(), [
			'story_id'       => absint( $data['story_id'] ),
			'title'          => sanitize_text_field( $data['title'] ),
			'slug'           => $slug,
			'content'        => self::clean_content( wp_kses_post( $data['content'] ) ),
			'recap'          => sanitize_textarea_field( $data['recap'] ),
			'chapter_number' => $chapter_number,
			'chapter_label'  => $label !== '' ? $label : null,
			'chapter_status' => self::valid_status( $data['chapter_status'] ),
			'is_premium'     => absint( $data['is_premium'] ),
			'access_level'   => Fictbase_Access::sanitize_level_for_save( $data['access_level'], true ),
			'scheduled_at'   => $data['scheduled_at'] ?: null,
			'published_at'   => $published_at,
			'word_count'     => $word_count,
			// NULL, not 0, so an unpriced chapter inherits the story default.
			'price_cents'    => self::price_or_null( $data['price_cents'] ?? null ),
		], [ '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d' ] );

		if ( $inserted === false ) {
			return new WP_Error( 'db_insert_failed', __( 'Failed to save chapter. Please try again.', 'fictbase' ), [ 'db_error' => $wpdb->last_error ] );
		}

		$new_id = $wpdb->insert_id;

		if ( self::valid_status( $data['chapter_status'] ) === 'published' ) {
			$chapter_obj = self::get_by_id( $new_id );
			if ( $chapter_obj ) {
				// Before the hook, so anything listening to a publish already
				// has somewhere to hang a comment.
				Fictbase_Comments::sync_chapter( $chapter_obj );
				do_action( 'fictbase_chapter_published', $chapter_obj->story_id, $chapter_obj );
			}
		}

		return $new_id;
	}

	/** Update a chapter. */
	public static function update( $id, $data ) {
		global $wpdb;
		$id             = absint( $id );
		$update         = [];
		$formats        = [];
		$fire_published = false;

		if ( isset( $data['title'] ) ) {
			$update['title'] = sanitize_text_field( $data['title'] );
			$formats[]       = '%s';
		}
		if ( array_key_exists( 'content', $data ) ) {
			$update['content']    = self::clean_content( wp_kses_post( $data['content'] ) );
			$update['word_count'] = self::count_words( $data['content'] );
			$formats[]            = '%s';
			$formats[]            = '%d';
		}
		if ( isset( $data['chapter_status'] ) ) {
			$new_status               = self::valid_status( $data['chapter_status'] );
			$update['chapter_status'] = $new_status;
			$formats[]                = '%s';
			if ( $new_status === 'published' ) {
				$existing = self::get_by_id( $id );
				// Only fire the published hook when transitioning from a non-published status
				if ( $existing && $existing->chapter_status !== 'published' ) {
					$fire_published = true;
				}
				// Use supplied published_at (from drip scheduler) or fall back to now
				if ( ! empty( $data['published_at'] ) ) {
					$update['published_at'] = $data['published_at'];
					$formats[]              = '%s';
				} elseif ( $existing && empty( $existing->published_at ) ) {
					$update['published_at'] = current_time( 'mysql' );
					$formats[]              = '%s';
				}
			}
		}
		if ( array_key_exists( 'scheduled_at', $data ) ) {
			$update['scheduled_at'] = ! empty( $data['scheduled_at'] ) ? $data['scheduled_at'] : null;
			$formats[]              = '%s';
		}
		if ( array_key_exists( 'recap', $data ) ) {
			$update['recap'] = sanitize_textarea_field( $data['recap'] );
			$formats[]       = '%s';
		}
		if ( isset( $data['is_premium'] ) ) {
			$update['is_premium'] = $data['is_premium'] ? 1 : 0;
			$formats[]            = '%d';
		}
		if ( isset( $data['access_level'] ) ) {
			// See Fictbase_Access::sanitize_level_for_save(): the stored level is
			// what lets an already-paid chapter stay paid on a lapsed licence.
			$stored = (string) $wpdb->get_var( $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table() is a literal built from $wpdb->prefix, which prepare() cannot parameterise; the id is prepared.
				'SELECT access_level FROM ' . self::table() . ' WHERE id = %d',
				$id
			) );
			$update['access_level'] = Fictbase_Access::sanitize_level_for_save( $data['access_level'], true, $stored );
			$formats[]              = '%s';
		}

		// array_key_exists, not isset: null means the writer cleared the price
		// and the chapter should go back to inheriting the story's default.
		if ( array_key_exists( 'price_cents', $data ) ) {
			$update['price_cents'] = self::price_or_null( $data['price_cents'] );
			$formats[]             = '%d';
		}
		if ( array_key_exists( 'chapter_label', $data ) ) {
			$label                  = sanitize_text_field( $data['chapter_label'] );
			$update['chapter_label'] = $label !== '' ? $label : null;
			$formats[]              = '%s';
		}

		$update['updated_at'] = current_time( 'mysql' );
		$formats[]            = '%s';

		$result = $wpdb->update( self::table(), $update, [ 'id' => $id ], $formats, [ '%d' ] );

		// Keeps the shadow post's title and comment_status in step with the
		// chapter. Cheap when nothing has changed -- it is one wp_update_post
		// on a row that already exists -- and it is the only thing that closes
		// comments when a chapter is pulled back to draft.
		$synced = self::get_by_id( $id );
		if ( $synced ) {
			Fictbase_Comments::sync_chapter( $synced );
		}

		if ( $fire_published ) {
			$chapter_obj = self::get_by_id( $id );
			if ( $chapter_obj ) {
				do_action( 'fictbase_chapter_published', $chapter_obj->story_id, $chapter_obj );
			}
		}

		return $result;
	}

	/** Delete a chapter, its views, and its comment thread. */
	public static function delete( $id ) {
		global $wpdb;
		$id = absint( $id );
		// First, while the row is still there to read wp_post_id from. There is
		// no foreign key to cascade, so a shadow post left behind here would
		// keep answering on a URL whose chapter no longer exists.
		Fictbase_Comments::delete_for_chapter( $id );
		$wpdb->delete( $wpdb->prefix . 'fictbase_chapter_views', [ 'chapter_id' => $id ], [ '%d' ] );
		return $wpdb->delete( self::table(), [ 'id' => $id ], [ '%d' ] );
	}

	/** Count words in raw content (strips HTML). */
	public static function count_words( $content ) {
		$text = wp_strip_all_tags( $content );
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		return $text ? str_word_count( $text ) : 0;
	}

	// Remove empty paragraphs and Word/Docs paste artifacts. Called on save.
	public static function clean_content( $content ) {
		// If plain text (no block tags), wrap in paragraphs first
		if ( ! preg_match( '/<(p|div|br|ul|ol|blockquote)[\s>]/i', $content ) ) {
			$content = wpautop( $content );
		}
		// Convert double <br> (soft-return Word pastes) into real paragraph breaks
		$content = preg_replace( '/(<br\s*\/?>\s*){2,}/i', '</p><p>', $content );
		// Strip empty <p> tags — including ones containing only <br>, whitespace, or &nbsp;
		$content = preg_replace( '/<p>(\s|&nbsp;|<br\s*\/?>)*<\/p>/i', '', $content );
		// Remove Word's paragraph-indent &nbsp; right after opening <p>
		$content = preg_replace( '/<p>(\s*&nbsp;)+\s*/i', '<p>', $content );
		// Collapse 2+ consecutive &nbsp; to a single space (Word sentence gaps)
		$content = preg_replace( '/(&nbsp;){2,}/i', ' ', $content );
		// Remove stray empty paragraphs that may remain after above passes
		$content = preg_replace( '/<p>\s*<\/p>/i', '', $content );
		return trim( $content );
	}

	// Format content for display — handles both plain text (old) and HTML (new) chapters.
	public static function format_content( $content ) {
		// Plain text stored without any block tags: convert to paragraphs
		if ( ! preg_match( '/<(p|div|br|ul|ol|blockquote)[\s>]/i', $content ) ) {
			$content = wpautop( $content );
		}
		// Strip empty paragraphs (whitespace / &nbsp; / <br> only)
		$content = preg_replace( '/<p>(\s|&nbsp;|<br\s*\/?>)*<\/p>/i', '', $content );
		// Collapse 2+ consecutive &nbsp; to a single space
		$content = preg_replace( '/(&nbsp;){2,}/i', ' ', $content );
		return $content;
	}

	private static function valid_status( $status ) {
		$allowed = [ 'draft', 'published', 'scheduled' ];
		return in_array( $status, $allowed, true ) ? $status : 'draft';
	}
}
