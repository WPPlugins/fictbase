<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Fictbase_Activator {

	public static function activate(): void {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		self::run_migrations( $charset );
		add_option( 'fictbase_version', FICTBASE_VERSION );
		$plugin = new Fictbase();
		$plugin->add_rewrite_rules();
		flush_rewrite_rules();
		self::register_author_role();
	}

	/** Called on plugins_loaded — runs dbDelta only when the stored version is behind. */
	public static function maybe_upgrade(): void {
		$installed = get_option( 'fictbase_version', '0.0.0' );
		if ( version_compare( $installed, FICTBASE_VERSION, '>=' ) ) return;
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		self::run_migrations( $charset );
		update_option( 'fictbase_version', FICTBASE_VERSION );
		self::register_author_role();

		// Deferred, and this is not a style choice.
		//
		// maybe_upgrade() runs on plugins_loaded. Rewrite rules -- this
		// plugin's, registered on init, and every other plugin's -- do not
		// exist yet at that point, so flushing here writes a rule set with
		// none of them in it. That is why an upgrade used to leave
		// /story/{slug}/ 404ing until someone opened Settings > Permalinks and
		// pressed Save, while a fresh activation worked: activate() registers
		// the rules itself before flushing. Any release that adds a rule --
		// 2.5.0 adds two, for the feeds -- depends on this being late.
		//
		// Priority 99 is after the default-priority init callbacks that
		// register the rules. The did_action() branch is for the case where
		// something calls this after init has already run.
		if ( did_action( 'init' ) ) {
			flush_rewrite_rules();
		} else {
			add_action( 'init', 'flush_rewrite_rules', 99 );
		}
	}

	private static function run_migrations( string $charset ): void {
		global $wpdb;

		dbDelta( "CREATE TABLE {$wpdb->prefix}fictbase_stories (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  wp_author_id    BIGINT UNSIGNED NOT NULL,
  title           VARCHAR(255) NOT NULL,
  slug            VARCHAR(255) NOT NULL,
  description     TEXT,
  cover_image_url VARCHAR(500),
  genre           VARCHAR(100),
  story_status    VARCHAR(20) NOT NULL DEFAULT 'draft',
  access_level    VARCHAR(20) NOT NULL DEFAULT 'public',
  price_cents     INT UNSIGNED DEFAULT NULL,
  chapter_price_cents INT UNSIGNED DEFAULT NULL,
  content_rating  VARCHAR(20) NOT NULL DEFAULT 'general',
  content_warnings TEXT DEFAULT NULL,
  comments_enabled VARCHAR(10) NOT NULL DEFAULT 'inherit',
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug)
) $charset;" );

		dbDelta( "CREATE TABLE {$wpdb->prefix}fictbase_chapters (
  id             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  story_id       BIGINT UNSIGNED NOT NULL,
  title          VARCHAR(255) NOT NULL,
  slug           VARCHAR(255) NOT NULL,
  content        LONGTEXT,
  recap          TEXT DEFAULT NULL,
  chapter_number INT UNSIGNED NOT NULL DEFAULT 0,
  chapter_label  VARCHAR(255) DEFAULT NULL,
  chapter_status VARCHAR(20) NOT NULL DEFAULT 'draft',
  is_premium     TINYINT(1) NOT NULL DEFAULT 0,
  access_level   VARCHAR(20) NOT NULL DEFAULT 'inherit',
  price_cents    INT UNSIGNED DEFAULT NULL,
  scheduled_at   DATETIME DEFAULT NULL,
  published_at   DATETIME DEFAULT NULL,
  word_count     INT UNSIGNED NOT NULL DEFAULT 0,
  wp_post_id     BIGINT UNSIGNED DEFAULT NULL,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY story_id (story_id),
  KEY wp_post_id (wp_post_id)
) $charset;" );

		dbDelta( "CREATE TABLE {$wpdb->prefix}fictbase_genres (
  id         SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name       VARCHAR(100) NOT NULL,
  slug       VARCHAR(100) NOT NULL,
  icon       VARCHAR(10) NOT NULL DEFAULT '',
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug)
) $charset;" );

		self::seed_default_genres();

		dbDelta( "CREATE TABLE {$wpdb->prefix}fictbase_tags (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name       VARCHAR(60) NOT NULL,
  slug       VARCHAR(80) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug)
) $charset;" );

		// (story_id, tag_id) is the primary key rather than a surrogate id
		// with a unique index on top. It is the same guarantee with one fewer
		// column and one fewer index, and it is what lets Fictbase_Tag::attach()
		// be an INSERT IGNORE instead of a check-then-insert race.
		dbDelta( "CREATE TABLE {$wpdb->prefix}fictbase_story_tags (
  story_id   BIGINT UNSIGNED NOT NULL,
  tag_id     BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (story_id, tag_id),
  KEY tag_id (tag_id)
) $charset;" );

		dbDelta( "CREATE TABLE {$wpdb->prefix}fictbase_chapter_views (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  chapter_id  BIGINT UNSIGNED NOT NULL,
  ip_hash     VARCHAR(64) DEFAULT NULL,
  wp_user_id  BIGINT UNSIGNED DEFAULT NULL,
  viewed_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY chapter_id (chapter_id)
) $charset;" );

		dbDelta( "CREATE TABLE {$wpdb->prefix}fictbase_license (
  id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  license_key     VARCHAR(64) NOT NULL DEFAULT '',
  license_status  VARCHAR(20) NOT NULL DEFAULT 'invalid',
  plan            VARCHAR(50) NOT NULL DEFAULT 'pro',
  activated_at    DATETIME DEFAULT NULL,
  expires_at      DATETIME DEFAULT NULL,
  last_checked_at DATETIME DEFAULT NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY license_key (license_key)
) $charset;" );

		// confirmed defaults to 0: sign-up is double opt-in, and a row only
		// counts as a subscriber once the reader has clicked the link in the
		// confirmation email. Rows written before 2.13.0 are already 1 and
		// are left alone -- those people did opt in, under the old flow.
		dbDelta( "CREATE TABLE {$wpdb->prefix}fictbase_subscribers (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  story_id    BIGINT UNSIGNED NOT NULL,
  email       VARCHAR(255) NOT NULL,
  token       VARCHAR(64) NOT NULL DEFAULT '',
  confirmed   TINYINT(1) NOT NULL DEFAULT 0,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY story_email (story_id, email),
  KEY story_id (story_id)
) $charset;" );

		dbDelta( "CREATE TABLE {$wpdb->prefix}fictbase_bookmarks (
  id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  wp_user_id       BIGINT UNSIGNED NOT NULL,
  story_id         BIGINT UNSIGNED NOT NULL,
  chapter_id       BIGINT UNSIGNED NOT NULL,
  scroll_position  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  UNIQUE KEY user_story (wp_user_id, story_id),
  KEY chapter_id (chapter_id)
) $charset;" );

		// Who may read what. Written only by a verified payment webhook, never
		// by anything the browser can reach. Kept narrow on purpose: this is a
		// permission lookup hit on every gated chapter render.
		//
		// The UNIQUE KEY is the double-purchase backstop. Two webhook deliveries
		// for the same reader and the same chapter cannot become two rows, so
		// the worst case is one refused insert rather than a duplicate grant.
		// It also means a reader who was refunded and buys again updates the
		// existing row and clears revoked_at, rather than growing a second one.
		dbDelta( "CREATE TABLE {$wpdb->prefix}fictbase_entitlements (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  wp_user_id   BIGINT UNSIGNED NOT NULL,
  object_type  VARCHAR(20) NOT NULL DEFAULT 'chapter',
  object_id    BIGINT UNSIGNED NOT NULL,
  order_ref    VARCHAR(191) NOT NULL DEFAULT '',
  source       VARCHAR(20) NOT NULL DEFAULT 'purchase',
  granted_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  revoked_at   DATETIME NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY user_object (wp_user_id, object_type, object_id),
  KEY object (object_type, object_id),
  KEY order_ref (order_ref)
) $charset;" );

		// The financial record. Rows here are never deleted -- a refund flips
		// status and stamps revoked_at on the entitlement instead, so there is
		// always a trail for a payment that is later disputed.
		//
		// The provider columns are NULL rather than '' so the UNIQUE KEY on the
		// session ID gives real replay protection: MySQL allows many NULLs in a
		// unique index, so a manually granted order with no session still fits,
		// while two deliveries of one Stripe session cannot become two orders.
		// The payment intent is indexed because a refund arrives keyed on it.
		dbDelta( "CREATE TABLE {$wpdb->prefix}fictbase_orders (
  id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  wp_user_id               BIGINT UNSIGNED NOT NULL,
  object_type              VARCHAR(20) NOT NULL DEFAULT 'chapter',
  object_id                BIGINT UNSIGNED NOT NULL,
  amount_cents             INT UNSIGNED NOT NULL DEFAULT 0,
  currency                 VARCHAR(3) NOT NULL DEFAULT 'usd',
  provider_session_id      VARCHAR(191) NULL DEFAULT NULL,
  provider_payment_intent  VARCHAR(191) NULL DEFAULT NULL,
  status                   VARCHAR(20) NOT NULL DEFAULT 'pending',
  created_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  paid_at                  DATETIME NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY provider_session (provider_session_id),
  KEY provider_payment_intent (provider_payment_intent),
  KEY user_status (wp_user_id, status),
  KEY status_created (status, created_at),
  KEY object (object_type, object_id)
) $charset;" );

		self::migrate_premium_to_access_level();
		self::ensure_fulltext_indexes();
		self::schedule_comment_backfill();
	}

	/**
	 * Queue the one-time shadow-post backfill for chapters that predate 2.8.0.
	 *
	 * Deliberately not done inline. This runs on plugins_loaded during
	 * somebody's page load, and wp_insert_post() on a catalogue of a few
	 * thousand chapters would blow through max_execution_time and leave the
	 * upgrade half-applied. So the work goes to cron in batches, and the queue
	 * is only ever primed once -- see Fictbase_Comments::run_backfill().
	 *
	 * Nothing depends on the backfill finishing. A chapter whose shadow post
	 * has not been made yet gets one lazily the first time its page renders, so
	 * a site whose cron never fires still ends up with comments on every
	 * chapter a reader actually visits.
	 */
	private static function schedule_comment_backfill(): void {
		if ( get_option( Fictbase_Comments::OPTION_BACKFILL_DONE ) ) {
			return;
		}

		if ( ! wp_next_scheduled( Fictbase_Comments::BACKFILL_HOOK ) ) {
			wp_schedule_single_event( time() + 30, Fictbase_Comments::BACKFILL_HOOK );
		}
	}

	/**
	 * Add the FULLTEXT indexes search uses, once, without ever being fatal.
	 *
	 * Not part of the CREATE TABLE blocks above on purpose. dbDelta creates a
	 * FULLTEXT KEY inside a CREATE TABLE for a fresh install, but its index
	 * comparison does not reliably recognise one on a table that already
	 * exists, so on every upgrade it can decide the index is missing and
	 * re-issue the ADD. One mechanism that works everywhere beats two that
	 * disagree on existing sites, so both cases come through here.
	 *
	 * Three things this has to survive:
	 *
	 * 1. The index already being there -- checked first, so this is a no-op on
	 *    every upgrade after the one that adds it.
	 * 2. The ALTER being refused. Old MySQL without InnoDB FULLTEXT, a locked
	 *    table, a host that forbids DDL. Errors are suppressed and the search
	 *    falls back to LIKE, which returns the same rows more slowly.
	 * 3. The ALTER being *slow*. Building a FULLTEXT index over a LONGTEXT
	 *    column on a large catalogue can outlast max_execution_time, and this
	 *    runs on plugins_loaded during somebody's page load. So the attempt is
	 *    recorded before it is made, never after: a request that dies halfway
	 *    through must not leave the next request retrying the same slow ALTER
	 *    forever. One attempt per index per site, and a site that lost the
	 *    race stays on LIKE rather than becoming unusable.
	 */
	private static function ensure_fulltext_indexes(): void {
		global $wpdb;

		require_once FICTBASE_PLUGIN_DIR . 'includes/class-search.php';

		$targets = [
			[ $wpdb->prefix . 'fictbase_chapters', Fictbase_Search::INDEX_CHAPTERS, 'title, content' ],
			[ $wpdb->prefix . 'fictbase_stories',  Fictbase_Search::INDEX_STORIES,  'title, description' ],
		];

		$attempted = (array) get_option( 'fictbase_fulltext_attempted', [] );
		$changed   = false;

		foreach ( $targets as list( $table, $index, $columns ) ) {
			if ( in_array( $index, $attempted, true ) || self::index_exists( $table, $index ) ) {
				continue;
			}

			$attempted[] = $index;
			update_option( 'fictbase_fulltext_attempted', $attempted, false );

			$suppress = $wpdb->suppress_errors( true );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "ALTER TABLE {$table} ADD FULLTEXT {$index} ({$columns})" );
			$wpdb->suppress_errors( $suppress );
			$changed = true;
		}

		if ( $changed ) {
			Fictbase_Search::forget_engine();
		}
	}

	private static function index_exists( string $table, string $index ): bool {
		global $wpdb;

		return (bool) $wpdb->get_var( $wpdb->prepare(
			"SELECT COUNT(*) FROM information_schema.STATISTICS
			 WHERE table_schema = DATABASE() AND table_name = %s AND index_name = %s",
			$table,
			$index
		) );
	}

	/**
	 * One-time backfill: is_premium = 1 becomes access_level = 'members'.
	 *
	 * 'members' and not 'paid'. A site running today's login wall must keep
	 * behaving exactly as it does now -- nobody's chapters start asking their
	 * readers for money because a plugin updated itself overnight. Selling is
	 * something a writer opts into, chapter by chapter, after the Author tier
	 * exists.
	 *
	 * is_premium itself is left alone and simply stops being read. Dropping it
	 * in the same release that starts writing its replacement would leave no
	 * way back if the backfill got it wrong.
	 */
	private static function migrate_premium_to_access_level(): void {
		if ( get_option( 'fictbase_access_level_migrated' ) ) {
			return;
		}

		global $wpdb;
		$chapters = $wpdb->prefix . 'fictbase_chapters';

		// Only rows still on the default are touched, so re-running this can
		// never overwrite a level a writer has since chosen by hand.
		$wpdb->query( $wpdb->prepare(
			"UPDATE {$chapters} SET access_level = %s WHERE is_premium = 1 AND access_level = %s",
			Fictbase_Access::LEVEL_MEMBERS,
			Fictbase_Access::LEVEL_INHERIT
		) );

		add_option( 'fictbase_access_level_migrated', 1 );
	}

	private static function seed_default_genres(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'fictbase_genres';
		if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) > 0 ) {
			return;
		}
		$defaults = [
			[ 'Fantasy',          'fantasy',          '🧙', 1  ],
			[ 'Romance',          'romance',          '💕', 2  ],
			[ 'Sci-Fi',           'sci-fi',           '🚀', 3  ],
			[ 'Horror',           'horror',           '👻', 4  ],
			[ 'Mystery',          'mystery',          '🔍', 5  ],
			[ 'Thriller',         'thriller',         '⚡', 6  ],
			[ 'Historical Fiction','historical-fiction','🏛️',7  ],
			[ 'Literary Fiction', 'literary-fiction', '📖', 8  ],
			[ 'Adventure',        'adventure',        '🗺️', 9  ],
			[ 'Werewolf',         'werewolf',         '🐺', 10 ],
			[ 'Vampire',          'vampire',          '🧛', 11 ],
			[ 'Other',            'other',            '✨', 12 ],
		];
		foreach ( $defaults as [ $name, $slug, $icon, $order ] ) {
			$wpdb->insert( $table, [
				'name'       => $name,
				'slug'       => $slug,
				'icon'       => $icon,
				'sort_order' => $order,
			], [ '%s', '%s', '%s', '%d' ] );
		}
	}

	public static function register_author_role(): void {
		// Reserved for future multi-author support. Not yet enforced in admin pages.
		// Adding the role now so the capability exists; admin pages still require manage_options.
		if ( ! get_role( 'fb_author' ) ) {
			add_role( 'fb_author', __( 'Fiction Author', 'fictbase' ), [
				'read' => true,
			] );
		}
	}
}
