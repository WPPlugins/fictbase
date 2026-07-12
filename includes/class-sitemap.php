<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Registers story and chapter URLs with WordPress's built-in sitemap API
 * (wp-sitemap.xml, available since WP 5.5). Works with any SEO plugin that
 * reads the core sitemap, including SiteSEO, Yoast, and RankMath.
 */
class Fictbase_Sitemap {

	public function init(): void {
		add_action( 'init', [ $this, 'register_providers' ] );
	}

	public function register_providers(): void {
		$registry = wp_sitemaps_get_server()->registry;
		$registry->add_provider( 'fictbase-stories',  new Fictbase_Sitemap_Stories_Provider() );
		$registry->add_provider( 'fictbase-chapters', new Fictbase_Sitemap_Chapters_Provider() );
	}
}

class Fictbase_Sitemap_Stories_Provider extends WP_Sitemaps_Provider {

	public function __construct() {
		$this->name        = 'fictbase-stories';
		$this->object_type = 'fictbase_story';
	}

	public function get_url_list( $page_num, $object_subtype = '' ): array {
		global $wpdb;
		$per_page = $this->get_max_num_urls();
		$offset   = ( $page_num - 1 ) * $per_page;
		$table    = $wpdb->prefix . 'fictbase_stories';

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT slug, updated_at FROM {$table}
			 WHERE story_status IN ('ongoing','completed')
			 ORDER BY id ASC LIMIT %d OFFSET %d",
			$per_page, $offset
		) );

		$urls = [];
		foreach ( $rows as $row ) {
			$urls[] = [
				'loc'     => home_url( '/story/' . rawurlencode( $row->slug ) . '/' ),
				'lastmod' => $row->updated_at ? gmdate( 'c', strtotime( $row->updated_at ) ) : '',
			];
		}
		return $urls;
	}

	public function get_max_num_pages( $object_subtype = '' ): int {
		global $wpdb;
		$table = $wpdb->prefix . 'fictbase_stories';
		$count = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$table} WHERE story_status IN ('ongoing','completed')"
		);
		return (int) ceil( $count / $this->get_max_num_urls() );
	}
}

class Fictbase_Sitemap_Chapters_Provider extends WP_Sitemaps_Provider {

	public function __construct() {
		$this->name        = 'fictbase-chapters';
		$this->object_type = 'fictbase_chapter';
	}

	public function get_url_list( $page_num, $object_subtype = '' ): array {
		global $wpdb;
		$per_page  = $this->get_max_num_urls();
		$offset    = ( $page_num - 1 ) * $per_page;
		$ct        = $wpdb->prefix . 'fictbase_chapters';
		$st        = $wpdb->prefix . 'fictbase_stories';

		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT c.chapter_number, c.updated_at, s.slug AS story_slug
			 FROM {$ct} c
			 INNER JOIN {$st} s ON s.id = c.story_id
			 WHERE c.chapter_status = 'published'
			   AND s.story_status IN ('ongoing','completed')
			 ORDER BY c.id ASC LIMIT %d OFFSET %d",
			$per_page, $offset
		) );

		$urls = [];
		foreach ( $rows as $row ) {
			$urls[] = [
				'loc'     => home_url( '/story/' . rawurlencode( $row->story_slug ) . '/chapter/' . absint( $row->chapter_number ) . '/' ),
				'lastmod' => $row->updated_at ? gmdate( 'c', strtotime( $row->updated_at ) ) : '',
			];
		}
		return $urls;
	}

	public function get_max_num_pages( $object_subtype = '' ): int {
		global $wpdb;
		$ct    = $wpdb->prefix . 'fictbase_chapters';
		$st    = $wpdb->prefix . 'fictbase_stories';
		$count = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$ct} c
			 INNER JOIN {$st} s ON s.id = c.story_id
			 WHERE c.chapter_status = 'published'
			   AND s.story_status IN ('ongoing','completed')"
		);
		return (int) ceil( $count / $this->get_max_num_urls() );
	}
}
