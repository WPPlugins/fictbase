<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

global $wpdb;

$tables = [
	$wpdb->prefix . 'fictbase_bookmarks',
	$wpdb->prefix . 'fictbase_subscribers',
	$wpdb->prefix . 'fictbase_chapter_views',
	$wpdb->prefix . 'fictbase_chapters',
	$wpdb->prefix . 'fictbase_stories',
	$wpdb->prefix . 'fictbase_license',
];

foreach ( $tables as $table ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
}

delete_option( 'fictbase_version' );
delete_option( 'fictbase_settings' );
delete_option( 'fictbase_license_key' );
delete_option( 'fictbase_license_data' );

// Remove custom role
remove_role( 'fb_author' );
