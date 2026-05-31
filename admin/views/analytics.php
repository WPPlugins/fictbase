<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'fictbase' ) );

global $wpdb;
$vt = $wpdb->prefix . 'fictbase_chapter_views';
$ct = $wpdb->prefix . 'fictbase_chapters';
$st = $wpdb->prefix . 'fictbase_stories';

// Totals
$total_views     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$vt}" ); // phpcs:ignore
$total_stories   = Fictbase_Story::count();
$total_chapters  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ct} WHERE chapter_status = 'published'" ); // phpcs:ignore
$total_wordcount = (int) $wpdb->get_var( "SELECT SUM(word_count) FROM {$ct} WHERE chapter_status = 'published'" ); // phpcs:ignore

// Per-story view totals
// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$story_views = $wpdb->get_results(
	"SELECT s.id, s.title, s.slug, COUNT(v.id) AS views
	 FROM {$st} s
	 LEFT JOIN {$ct} c ON c.story_id = s.id
	 LEFT JOIN {$vt} v ON v.chapter_id = c.id
	 GROUP BY s.id
	 ORDER BY views DESC
	 LIMIT 50"
);
?>
<div class="wrap">
	<h1><?php echo esc_html__( 'Analytics', 'fictbase' ); ?></h1>
	<hr class="wp-header-end">

	<div class="notice notice-info is-dismissible">
		<p>
			<?php echo esc_html__( 'Upgrade to FICTBASE Pro for per-chapter analytics, top chapters leaderboard, and a 30-day views chart.', 'fictbase' ); ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=fictbase-license' ) ); ?>"><?php echo esc_html__( 'Enter License Key →', 'fictbase' ); ?></a>
		</p>
	</div>

	<!-- Summary cards -->
	<div class="fb-stat-cards">
		<div class="fb-stat-card">
			<div class="fb-stat-card__value"><?php echo number_format( $total_views ); ?></div>
			<div class="fb-stat-card__label"><?php echo esc_html__( 'Total Views', 'fictbase' ); ?></div>
		</div>
		<div class="fb-stat-card">
			<div class="fb-stat-card__value"><?php echo number_format( $total_stories ); ?></div>
			<div class="fb-stat-card__label"><?php echo esc_html__( 'Stories', 'fictbase' ); ?></div>
		</div>
		<div class="fb-stat-card">
			<div class="fb-stat-card__value"><?php echo number_format( $total_chapters ); ?></div>
			<div class="fb-stat-card__label"><?php echo esc_html__( 'Published Chapters', 'fictbase' ); ?></div>
		</div>
		<div class="fb-stat-card">
			<div class="fb-stat-card__value"><?php echo number_format( $total_wordcount ); ?></div>
			<div class="fb-stat-card__label"><?php echo esc_html__( 'Total Words', 'fictbase' ); ?></div>
		</div>
	</div>

	<!-- Views by story -->
	<h2 style="margin-top:2rem"><?php echo esc_html__( 'Views by Story', 'fictbase' ); ?></h2>
	<?php if ( empty( $story_views ) ) : ?>
		<p><?php echo esc_html__( 'No view data yet.', 'fictbase' ); ?></p>
	<?php else : ?>
	<table class="wp-list-table widefat fixed striped" style="max-width:700px">
		<thead>
			<tr>
				<th><?php echo esc_html__( 'Story', 'fictbase' ); ?></th>
				<th style="width:120px"><?php echo esc_html__( 'Views', 'fictbase' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $story_views as $row ) : ?>
			<tr>
				<td>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=fictbase&action=edit&id=' . absint( $row->id ) ) ); ?>">
						<?php echo esc_html( $row->title ); ?>
					</a>
				</td>
				<td><?php echo number_format( absint( $row->views ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php endif; ?>

	<?php
	// Pro plugin hooks in here to add top chapters and 30-day chart.
	do_action( 'fictbase_analytics_pro_sections' );
	?>
</div>
