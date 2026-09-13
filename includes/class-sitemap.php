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

		// One source of truth for "publicly visible", shared with the reader and
		// the REST API, so a status can never be public in one place and not
		// another. Built as placeholders because the list is not a literal here.
		$public      = Fictbase_Story::public_statuses();
		$placeholders = implode( ', ', array_fill( 0, count( $public ), '%s' ) );

		$stories = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT slug, updated_at FROM {$st}
				 WHERE story_status IN ( {$placeholders} )
				 ORDER BY id ASC",
				$public
			)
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
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT c.chapter_number, c.updated_at, s.slug AS story_slug
				 FROM {$ct} c
				 INNER JOIN {$st} s ON s.id = c.story_id
				 WHERE c.chapter_status = 'published'
				   AND s.story_status IN ( {$placeholders} )
				 ORDER BY c.id ASC",
				$public
			)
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

		// Tag archives, but only tags that have at least one public story on
		// them: get_all( in_use_only ) counts by public_statuses(), the same
		// list the two queries above filter on, so a tag whose only story is
		// a draft is left out rather than listed as a page that renders empty.
		foreach ( Fictbase_Tag::get_all( [ 'in_use_only' => true ] ) as $t ) {
			echo '<url>';
			echo '<loc>' . esc_url( Fictbase_Tag::url( $t->slug ) ) . '</loc>';
			echo '<changefreq>weekly</changefreq>';
			echo '</url>' . "\n";
		}

		echo '</urlset>';
		exit;
	}

	/** Show the sitemap and feed URLs on every FICTBASE admin screen. */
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
		<div class="notice notice-info">
			<p style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;">
				<strong><?php echo esc_html__( 'FICTBASE Sitemap:', 'fictbase' ); ?></strong>
				<code><?php echo esc_url( $url ); ?></code>
				<span style="color:#555;">— <?php echo esc_html__( 'Submit this URL to Google Search Console to get your stories and chapters indexed.', 'fictbase' ); ?></span>
			</p>
			<p style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;">
				<strong><?php echo esc_html__( 'FICTBASE Feed:', 'fictbase' ); ?></strong>
				<code><?php echo esc_url( Fictbase_Feed::all_url() ); ?></code>
				<span style="color:#555;">— <?php echo esc_html__( 'Your latest chapters as RSS. Each story also has its own feed at /story/{slug}/feed/.', 'fictbase' ); ?></span>
			</p>
		</div>
		<?php
	}
}
