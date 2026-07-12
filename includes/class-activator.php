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
		flush_rewrite_rules();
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
  scheduled_at   DATETIME DEFAULT NULL,
  published_at   DATETIME DEFAULT NULL,
  word_count     INT UNSIGNED NOT NULL DEFAULT 0,
  created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id),
  KEY story_id (story_id)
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

		dbDelta( "CREATE TABLE {$wpdb->prefix}fictbase_subscribers (
  id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  story_id    BIGINT UNSIGNED NOT NULL,
  email       VARCHAR(255) NOT NULL,
  token       VARCHAR(64) NOT NULL DEFAULT '',
  confirmed   TINYINT(1) NOT NULL DEFAULT 1,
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
