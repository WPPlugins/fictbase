<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Fictbase_License {

	/**
	 * Check whether the FICTBASE Pro add-on plugin is installed and active.
	 * This is the single source of truth used by all Pro feature gates.
	 */
	public static function is_pro_active(): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( 'fictbase-pro/fictbase-pro.php' );
	}

	/** Compatibility stub — Pro plugin calls this on activation. */
	public static function get_stored_key(): string {
		return '';
	}

	/** Deactivate the Pro add-on plugin. */
	public static function remove_pro(): void {
		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		deactivate_plugins( 'fictbase-pro/fictbase-pro.php' );
	}
}
