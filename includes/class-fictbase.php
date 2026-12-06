<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Fictbase {

	public function run() {
		// Run DB migrations when plugin version advances
		Fictbase_Activator::maybe_upgrade();

		// No load_plugin_textdomain() call: WordPress has loaded translations for
		// a plugin's own text domain automatically since 4.6.
		add_action( 'init',           [ $this, 'register_post_types' ] );
		add_action( 'init',           [ $this, 'add_rewrite_rules' ] );
		add_filter( 'query_vars',     [ $this, 'add_query_vars' ] );

		require_once FICTBASE_PLUGIN_DIR . 'includes/class-genre.php';
		// Before class-story.php: Fictbase_Story::create() sanitises through it.
		require_once FICTBASE_PLUGIN_DIR . 'includes/class-ratings.php';
		require_once FICTBASE_PLUGIN_DIR . 'includes/class-tag.php';
		require_once FICTBASE_PLUGIN_DIR . 'includes/class-story.php';
		require_once FICTBASE_PLUGIN_DIR . 'includes/class-chapter.php';
		require_once FICTBASE_PLUGIN_DIR . 'includes/class-analytics.php';
		require_once FICTBASE_PLUGIN_DIR . 'includes/class-license.php';
		require_once FICTBASE_PLUGIN_DIR . 'includes/class-api.php';
		require_once FICTBASE_PLUGIN_DIR . 'includes/class-sitemap.php';
		require_once FICTBASE_PLUGIN_DIR . 'includes/class-feed.php';
		require_once FICTBASE_PLUGIN_DIR . 'includes/class-search.php';

		( new Fictbase_API() )->init();
		( new Fictbase_Sitemap() )->init();
		( new Fictbase_Feed() )->init();
		( new Fictbase_Search() )->init();
		( new Fictbase_Comments() )->init();

		// Before `fictbase_loaded`: Pro checks for this class to decide whether
		// to register its own unsubscribe handler, so it has to exist by then.
		require_once FICTBASE_PLUGIN_DIR . 'includes/class-unsubscribe.php';
		( new Fictbase_Unsubscribe() )->init();

		// Allow Pro plugin to hook in after core classes are loaded.
		do_action( 'fictbase_loaded' );

		require_once FICTBASE_PLUGIN_DIR . 'public/class-public.php';
		( new Fictbase_Public() )->init();

		if ( is_admin() ) {
			require_once FICTBASE_PLUGIN_DIR . 'admin/class-admin.php';
			( new Fictbase_Admin() )->init();

			// Admin-only by nature: it renders a notice and handles two
			// admin-post submissions. Nothing it registers can fire on a
			// front-end request.
			require_once FICTBASE_PLUGIN_DIR . 'includes/class-export.php';
			( new Fictbase_Export() )->init();

			require_once FICTBASE_PLUGIN_DIR . 'includes/class-optin.php';
			( new Fictbase_Optin() )->init();
		}
	}

	/** Custom rewrite rules for /story/{slug}/ and /story/{slug}/chapter/{n}/ */
	public function add_rewrite_rules() {
		add_rewrite_rule(
			'^story/([^/]+)/chapter/([0-9]+)/?$',
			'index.php?fictbase_story=$matches[1]&fictbase_chapter=$matches[2]',
			'top'
		);
		// Before the bare story rule. Both are anchored so they cannot collide,
		// but the specific pattern belongs first regardless -- the day someone
		// relaxes the anchor, the order is what stops /feed/ being read as a
		// story slug.
		add_rewrite_rule(
			'^story/([^/]+)/feed/?$',
			'index.php?fictbase_story=$matches[1]&fictbase_feed=1',
			'top'
		);
		add_rewrite_rule(
			'^story/([^/]+)/?$',
			'index.php?fictbase_story=$matches[1]',
			'top'
		);
		add_rewrite_rule(
			'^my-bookmarks/?$',
			'index.php?fictbase_bookmarks=1',
			'top'
		);
		add_rewrite_rule(
			'^stories/feed/?$',
			'index.php?fictbase_feed=all',
			'top'
		);
		add_rewrite_rule(
			'^stories/search/?$',
			'index.php?fictbase_search=1',
			'top'
		);
		add_rewrite_rule(
			'^stories/tag/([^/]+)/?$',
			'index.php?fictbase_tag=$matches[1]',
			'top'
		);
		add_rewrite_rule(
			'^stories/?$',
			'index.php?fictbase_stories=1',
			'top'
		);
		add_rewrite_rule(
			'^fictbase-sitemap\.xml$',
			'index.php?fictbase_sitemap=1',
			'top'
		);
	}

	public function add_query_vars( $vars ) {
		$vars[] = 'fictbase_story';
		$vars[] = 'fictbase_chapter';
		$vars[] = 'fictbase_bookmarks';
		$vars[] = 'fictbase_stories';
		$vars[] = 'fictbase_sitemap';
		$vars[] = 'fictbase_feed';
		$vars[] = 'fictbase_search';
		$vars[] = 'fictbase_tag';
		return $vars;
	}

	public function register_post_types() {
		register_post_type( 'fb_story', [
			'labels'      => [
				'name'          => __( 'Stories',    'fictbase' ),
				'singular_name' => __( 'Story',      'fictbase' ),
				'add_new_item'  => __( 'Add Story',  'fictbase' ),
				'edit_item'     => __( 'Edit Story',  'fictbase' ),
			],
			'public'       => false,
			'show_ui'      => false,
			'show_in_rest' => true,
			'rewrite'      => false,
			'supports'     => [ 'title', 'editor', 'thumbnail', 'author' ],
		] );

		register_post_type( 'fb_chapter', [
			'labels'      => [
				'name'          => __( 'Chapters',   'fictbase' ),
				'singular_name' => __( 'Chapter',    'fictbase' ),
				'add_new_item'  => __( 'Add Chapter','fictbase' ),
				'edit_item'     => __( 'Edit Chapter','fictbase' ),
			],
			'public'       => false,
			'show_ui'      => false,
			'show_in_rest' => true,
			'rewrite'      => false,
			// 'comments' is what the whole shadow-post bridge rests on: without
			// it get_default_comment_status() closes every post this plugin
			// creates. See Fictbase_Comments.
			'supports'     => [ 'title', 'editor', 'author', 'comments' ],
		] );
	}

	// register_taxonomies() was removed in 2.7.0.
	//
	// It registered fb_genre and fb_tag against the fb_story post type. No
	// fb_story post is ever created -- stories are rows in fictbase_stories --
	// so neither taxonomy could ever hold a term, and nothing in the plugin
	// read from them. fb_genre was additionally shadowed by the real
	// fictbase_genres table, and fb_tag is now the fictbase_tags join table.
	// Nothing to migrate: both taxonomies were empty on every install by
	// construction.
}
