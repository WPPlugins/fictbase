<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Fictbase_Analytics {

	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'fictbase_chapter_views';
	}

	/**
	 * Record a chapter view. Rate-limited: same IP/user can only record one view per chapter per hour.
	 */
	public static function track_view( $chapter_id ) {
		global $wpdb;
		$chapter_id = absint( $chapter_id );
		if ( ! $chapter_id ) {
			return false;
		}

		$user_id = get_current_user_id();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated
		$ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip_hash = $ip ? hash( 'sha256', $ip ) : null;

		// check if already viewed in last hour (prevent spam)
		$t        = self::table();
		$one_hour = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );
		if ( $user_id ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$recent = $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM {$t} WHERE chapter_id = %d AND wp_user_id = %d AND viewed_at > %s LIMIT 1",
				$chapter_id, $user_id, $one_hour
			) );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$recent = $wpdb->get_var( $wpdb->prepare(
				"SELECT id FROM {$t} WHERE chapter_id = %d AND ip_hash = %s AND viewed_at > %s LIMIT 1",
				$chapter_id, $ip_hash, $one_hour
			) );
		}

		if ( $recent ) {
			return false;
		}

		return $wpdb->insert( self::table(), [
			'chapter_id' => $chapter_id,
			'ip_hash'    => $ip_hash,
			'wp_user_id' => $user_id ?: null,
		], [ '%d', '%s', $user_id ? '%d' : '%s' ] );
	}

	/** Total views for a chapter. */
	public static function get_chapter_views( $chapter_id ) {
		global $wpdb;
		$t = self::table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE chapter_id = %d", absint( $chapter_id ) ) );
	}

	/** Total views across all chapters of a story. */
	public static function get_story_views( $story_id ) {
		global $wpdb;
		$vt = self::table();
		$ct = $wpdb->prefix . 'fictbase_chapters';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM {$vt} v
			 INNER JOIN {$ct} c ON c.id = v.chapter_id
			 WHERE c.story_id = %d",
			absint( $story_id )
		) );
	}
}
