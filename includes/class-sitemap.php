<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Outputs a standalone sitemap at /fictbase-sitemap.xml.
 * Works independently of any SEO plugin — submit the URL directly to
 * Google Search Console. The rewrite rule is registered in class-fictbase.php.
 */
class Fictbase_Sitemap {

	public function init(): void {
		add_action( 'template_redirect', [ $this, 'maybe_output' ], 1 );
		add_action( 'admin_notices',     [ $this, 'admin_notice' ] );
	}

	public function maybe_output(): void {
		if ( ! get_query_var( 'fictbase_sitemap' ) ) {
			return;
		}

		global $wpdb;
		$st = $wpdb->prefix . 'fictbase_stories';
		$ct = $wpdb->prefix . 'fictbase_chapters';

		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		$stories = $wpdb->get_results(
			"SELECT slug, updated_at FROM {$st}
			 WHERE story_status IN ('ongoing','completed')
			 ORDER BY id ASC"
		);
		foreach ( $stories as $s ) {
			echo '<url>';
			echo '<loc>' . esc_url( home_url( '/story/' . $s->slug . '/' ) ) . '</loc>';
			if ( $s->updated_at ) {
				echo '<lastmod>' . esc_xml( gmdate( 'c', strtotime( $s->updated_at ) ) ) . '</lastmod>';
			}
			echo '<changefreq>weekly</changefreq>';
			echo '</url>' . "\n";
		}

		$chapters = $wpdb->get_results(
			"SELECT c.chapter_number, c.updated_at, s.slug AS story_slug
			 FROM {$ct} c
			 INNER JOIN {$st} s ON s.id = c.story_id
			 WHERE c.chapter_status = 'published'
			   AND s.story_status IN ('ongoing','completed')
			 ORDER BY c.id ASC"
		);
		foreach ( $chapters as $c ) {
			echo '<url>';
			echo '<loc>' . esc_url( home_url( '/story/' . $c->story_slug . '/chapter/' . absint( $c->chapter_number ) . '/' ) ) . '</loc>';
			if ( $c->updated_at ) {
				echo '<lastmod>' . esc_xml( gmdate( 'c', strtotime( $c->updated_at ) ) ) . '</lastmod>';
			}
			echo '<changefreq>monthly</changefreq>';
			echo '</url>' . "\n";
		}

		echo '</urlset>';
		exit;
	}

	/** Show the sitemap URL on every FICTBASE admin screen. */
	public function admin_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || strpos( $screen->id, 'fictbase' ) === false ) {
			return;
		}
		$url = home_url( '/fictbase-sitemap.xml' );
		?>
		<div class="notice notice-info" style="display:flex;align-items:center;gap:.75rem;">
			<strong><?php echo esc_html__( 'FICTBASE Sitemap:', 'fictbase' ); ?></strong>
			<code><?php echo esc_url( $url ); ?></code>
			<span style="color:#555;">— <?php echo esc_html__( 'Submit this URL to Google Search Console to get your stories and chapters indexed.', 'fictbase' ); ?></span>
		</div>
		<?php
	}
}
