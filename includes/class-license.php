<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Fictbase_License {

	/**
	 * Is the Pro add-on plugin installed and switched on?
	 *
	 * Note what this does *not* answer: whether there is a licence behind it.
	 * That is deliberate -- the callers are the ones deciding whether Pro's
	 * own UI is present to render, and Pro gates its features itself. Anything
	 * that puts a plan in front of the writer wants `tier()` below instead.
	 */
	public static function is_pro_active(): bool {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( 'fictbase-pro/fictbase-pro.php' );
	}

	/** No add-on at all. */
	const TIER_FREE = 'free';

	/** Add-on active, but no valid licence behind it. */
	const TIER_UNLICENSED = 'unlicensed';

	/**
	 * What this site is actually entitled to, as one word.
	 *
	 * `is_pro_active()` answers a question about a plugin file and was being
	 * read as an answer about a subscription, so an install with no key -- or
	 * an expired one -- told the writer "Pro license active" on the very first
	 * screen while every real gate said no. Four states, not two, because
	 * "add-on on, licence dead" is the one a writer most needs named.
	 *
	 * Asks Pro rather than reading the option: the stored licence data is
	 * signed, and Pro owns the signature.
	 *
	 * @return string free|unlicensed|pro|author
	 */
	public static function tier(): string {
		if ( ! self::is_pro_active() ) {
			return self::TIER_FREE;
		}

		if ( ! class_exists( 'Fictbase_Pro_License' ) || ! Fictbase_Pro_License::is_valid() ) {
			return self::TIER_UNLICENSED;
		}

		return Fictbase_Pro_License::tier();
	}

	/** Does this site's licence cover selling chapters? */
	public static function can_sell(): bool {
		return self::tier() === 'author';
	}

	/**
	 * The licence key the Pro add-on stored, or '' when there is none.
	 *
	 * Reads the option directly rather than calling into Fictbase_Pro_License,
	 * so it stays safe when the Pro add-on is absent or has not loaded yet.
	 * This returned '' unconditionally, which meant every Pro install looked
	 * unlicensed to the code that asked.
	 */
	public static function get_stored_key(): string {
		return (string) get_option( 'fictbase_pro_license_key', '' );
	}

	/** Deactivate the Pro add-on plugin. */
	public static function remove_pro(): void {
		if ( ! function_exists( 'deactivate_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		deactivate_plugins( 'fictbase-pro/fictbase-pro.php' );
	}
}
