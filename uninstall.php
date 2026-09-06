<?php
/**
 * Runs when the site owner deletes the free plugin from wp-admin.
 *
 * Deleting the free plugin retires the whole product — Pro cannot run without
 * it — so this clears the licence options too, rather than leaving a key in the
 * database of a site that no longer has anything to license.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;

global $wpdb;

// Orders and entitlements are dropped with everything else. They are a
// financial record, so this is not a decision to take lightly -- but the whole
// point of uninstall.php is that deleting the plugin removes its data, and a
// site owner who wants to keep the record has to export it before deleting. WP
// only runs this on an explicit Delete, never on a deactivate or an update.
$tables = [
	$wpdb->prefix . 'fictbase_entitlements',
	$wpdb->prefix . 'fictbase_orders',
	$wpdb->prefix . 'fictbase_bookmarks',
	$wpdb->prefix . 'fictbase_subscribers',
	$wpdb->prefix . 'fictbase_chapter_views',
	$wpdb->prefix . 'fictbase_chapters',
	$wpdb->prefix . 'fictbase_stories',
	$wpdb->prefix . 'fictbase_genres',
	$wpdb->prefix . 'fictbase_license',
];

foreach ( $tables as $table ) {
	// Dropping the plugin's own tables is the entire purpose of uninstall.php;
	// the names are built from $wpdb->prefix and never contain input.
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
}

// The free plugin's own options.
delete_option( 'fictbase_version' );
delete_option( 'fictbase_settings' );
delete_option( 'fictbase_drip_secret' );

// Licence options. Written by the Pro add-on, cleared here as well: a site that
// has removed the free plugin has no use for a licence key, and leaving one
// behind means an uninstall does not actually remove the customer's key.
delete_option( 'fictbase_license_key' );
delete_option( 'fictbase_license_data' );
delete_option( 'fictbase_pro_license_key' );
delete_option( 'fictbase_license_last_known' );
delete_option( 'fictbase_license_cached_at' );
delete_option( 'fictbase_license_refreshed_at' );
delete_option( 'fictbase_access_level_migrated' );

// Cached update checks left behind by earlier versions of this plugin. This
// version does not write them, but a site upgrading from one that did will
// still have them sitting in the options table.
delete_transient( 'fictbase_version_info' );
delete_transient( 'fictbase_pro_version_info' );

// Scheduled events. Both hooks are cleared even though the drip event belongs
// to Pro — a schedule whose callback no longer exists is left running forever
// otherwise, which is exactly what we found on a real site.
wp_clear_scheduled_hook( 'fictbase_license_recheck' );
wp_clear_scheduled_hook( 'fictbase_publish_scheduled' );

// Remove custom role
remove_role( 'fb_author' );
