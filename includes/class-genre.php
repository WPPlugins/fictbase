<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Fictbase_Genre {

	private static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'fictbase_genres';
	}

	public static function get_all(): array {
		global $wpdb;
		return $wpdb->get_results(
			'SELECT * FROM ' . self::table() . ' ORDER BY sort_order ASC, name ASC'
		) ?: [];
	}

	public static function get_by_id( int $id ): ?object {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare(
			'SELECT * FROM ' . self::table() . ' WHERE id = %d', $id
		) ) ?: null;
	}

	public static function create( array $data ): int|WP_Error {
		global $wpdb;
		$name = sanitize_text_field( $data['name'] ?? '' );
		if ( $name === '' ) {
			return new WP_Error( 'empty_name', __( 'Genre name is required.', 'fictbase' ) );
		}
		$slug = self::unique_slug( sanitize_title( $name ) );
		$ok   = $wpdb->insert( self::table(), [
			'name'       => $name,
			'slug'       => $slug,
			'icon'       => sanitize_text_field( $data['icon'] ?? '' ),
			'sort_order' => absint( $data['sort_order'] ?? 0 ),
		], [ '%s', '%s', '%s', '%d' ] );
		if ( $ok === false ) {
			return new WP_Error( 'db_error', __( 'Failed to save genre.', 'fictbase' ) );
		}
		return $wpdb->insert_id;
	}

	public static function update( int $id, array $data ): bool {
		global $wpdb;
		$update = [];
		$fmt    = [];
		if ( isset( $data['name'] ) ) {
			$update['name'] = sanitize_text_field( $data['name'] );
			$fmt[]          = '%s';
		}
		if ( isset( $data['icon'] ) ) {
			$update['icon'] = sanitize_text_field( $data['icon'] );
			$fmt[]          = '%s';
		}
		if ( isset( $data['sort_order'] ) ) {
			$update['sort_order'] = absint( $data['sort_order'] );
			$fmt[]                = '%d';
		}
		if ( empty( $update ) ) return false;
		return $wpdb->update( self::table(), $update, [ 'id' => $id ], $fmt, [ '%d' ] ) !== false;
	}

	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), [ 'id' => $id ], [ '%d' ] );
	}

	private static function unique_slug( string $base, int $exclude_id = 0 ): string {
		global $wpdb;
		$slug = $base;
		$i    = 1;
		while ( true ) {
			$row = $wpdb->get_var( $wpdb->prepare(
				'SELECT id FROM ' . self::table() . ' WHERE slug = %s', $slug
			) );
			if ( ! $row || (int) $row === $exclude_id ) break;
			$slug = $base . '-' . ( ++$i );
		}
		return $slug;
	}
}
