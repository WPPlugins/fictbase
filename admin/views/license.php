<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'fictbase' ) );

$pro_installed    = Fictbase_License::is_pro_active();
$pro_license_valid = $pro_installed && class_exists( 'Fictbase_Pro_License' ) && Fictbase_Pro_License::is_valid();
$removed          = isset( $_GET['fb_removed'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<div class="wrap">
	<h1><?php echo esc_html__( 'FICTBASE Pro', 'fictbase' ); ?></h1>
	<hr class="wp-header-end">

	<?php if ( $removed ) : ?>
		<div class="notice notice-info is-dismissible"><p><?php echo esc_html__( 'FICTBASE Pro has been deactivated.', 'fictbase' ); ?></p></div>
	<?php endif; ?>

	<div class="fb-license-box" style="max-width:620px;margin-top:20px">

		<?php if ( $pro_license_valid ) : ?>

		<!-- Pro active + valid license -->
		<div style="padding:20px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;display:flex;align-items:center;gap:14px;margin-bottom:24px">
			<div style="width:12px;height:12px;border-radius:50%;background:#16a34a;flex-shrink:0"></div>
			<div>
				<strong style="color:#15803d"><?php echo esc_html__( 'FICTBASE Pro is active', 'fictbase' ); ?></strong>
				<br><span style="font-size:0.85rem;color:#166534"><?php echo esc_html__( 'All Pro features are enabled on this site.', 'fictbase' ); ?></span>
			</div>
		</div>
		<p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=fictbase-pro-license' ) ); ?>" class="button button-secondary">
				<?php echo esc_html__( 'Manage License →', 'fictbase' ); ?>
			</a>
		</p>

		<?php elseif ( $pro_installed ) : ?>

		<!-- Pro plugin installed but no valid license -->
		<div style="padding:20px;background:#fff7ed;border:1px solid #fed7aa;border-radius:8px;display:flex;align-items:center;gap:14px;margin-bottom:24px">
			<div style="width:12px;height:12px;border-radius:50%;background:#ea580c;flex-shrink:0"></div>
			<div>
				<strong style="color:#c2410c"><?php echo esc_html__( 'FICTBASE Pro is installed but not licensed', 'fictbase' ); ?></strong>
				<br><span style="font-size:0.85rem;color:#9a3412"><?php echo esc_html__( 'Enter your license key to unlock all Pro features.', 'fictbase' ); ?></span>
			</div>
		</div>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=fictbase-pro-license' ) ); ?>" class="button button-primary">
			<?php echo esc_html__( 'Enter License Key →', 'fictbase' ); ?>
		</a>

		<?php else : ?>

		<!-- Pro not installed -->
		<h2 style="margin-top:0"><?php echo esc_html__( 'Get FICTBASE Pro', 'fictbase' ); ?></h2>
		<p><?php echo esc_html__( 'FICTBASE Pro is a separate plugin that unlocks drip scheduling, reader bookmarks, email notifications, advanced analytics, and DOCX manuscript import.', 'fictbase' ); ?></p>
		<p>
			<a href="https://fictbase.com/pro" target="_blank" rel="noopener noreferrer" class="button button-primary">
				<?php echo esc_html__( 'Get FICTBASE Pro at fictbase.com →', 'fictbase' ); ?>
			</a>
		</p>
		<hr style="margin:24px 0">
		<h3 style="margin-top:0"><?php echo esc_html__( 'Already purchased?', 'fictbase' ); ?></h3>
		<ol style="margin-left:1.2em">
			<li style="margin-bottom:6px"><?php echo esc_html__( 'Log in to your account at fictbase.com and download the FICTBASE Pro plugin zip.', 'fictbase' ); ?></li>
			<li style="margin-bottom:6px"><?php
				printf(
					/* translators: %s: WordPress admin menu path */
					esc_html__( 'In your WordPress admin, go to %s and upload the zip.', 'fictbase' ),
					'<strong>' . esc_html__( 'Plugins → Add New Plugin → Upload Plugin', 'fictbase' ) . '</strong>'
				);
			?></li>
			<li><?php echo esc_html__( 'Activate FICTBASE Pro, then go to FICTBASE → Pro License and enter your key.', 'fictbase' ); ?></li>
		</ol>

		<?php endif; ?>

	</div>
</div>
