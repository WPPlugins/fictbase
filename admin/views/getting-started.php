<?php
if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'fictbase' ) );

// Four states, not two. This screen used to ask is_pro_active(), which only
// says whether the add-on file is switched on, and then told the writer
// "Pro license active" even when there was no key behind it.
$tier          = Fictbase_License::tier();
$licensed      = in_array( $tier, [ 'pro', 'author' ], true );
$can_sell      = ( 'author' === $tier );
$story_count   = Fictbase_Story::count();
$has_stories   = $story_count > 0;
?>
<div class="wrap">
	<h1><?php echo esc_html__( 'Welcome to FICTBASE', 'fictbase' ); ?></h1>
	<hr class="wp-header-end">

	<div style="max-width:900px;margin-top:24px">

		<!-- Status bar -->
		<div style="display:flex;align-items:center;gap:12px;padding:16px 20px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;margin-bottom:28px">
			<span style="font-size:22px">✅</span>
			<div>
				<strong style="color:#15803d"><?php echo esc_html__( 'FICTBASE is active', 'fictbase' ); ?></strong>
				<span style="margin-left:12px;color:#6b7280;font-size:13px">
					<?php
					if ( 'author' === $tier ) {
						echo esc_html__( 'Author license active', 'fictbase' );
					} elseif ( 'pro' === $tier ) {
						echo esc_html__( 'Pro license active', 'fictbase' );
					} elseif ( 'unlicensed' === $tier ) {
						echo esc_html__( 'Pro add-on installed, license not active', 'fictbase' );
					} else {
						echo esc_html__( 'Free plan', 'fictbase' );
					}
					?> ·
					<?php
					/* translators: %d: number of stories on this site */
					printf( esc_html( _n( '%d story', '%d stories', absint( $story_count ), 'fictbase' ) ), absint( $story_count ) ); ?>
				</span>
			</div>
			<?php if ( ! $licensed ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=fictbase-license' ) ); ?>"
			   style="margin-left:auto;background:#4f46e5;color:#fff;padding:7px 16px;border-radius:6px;text-decoration:none;font-size:13px;font-weight:600">
				<?php
				echo 'unlicensed' === $tier
					? esc_html__( 'Activate your license →', 'fictbase' )
					: esc_html__( 'Upgrade to Pro →', 'fictbase' );
				?>
			</a>
			<?php endif; ?>
		</div>

		<!-- Quick start -->
		<div style="background:#fff;border:1px solid #e4e4e7;border-radius:12px;padding:28px;margin-bottom:24px">
			<h2 style="margin:0 0 20px;font-size:18px"><?php echo esc_html__( 'Quick start', 'fictbase' ); ?></h2>
			<div style="display:flex;flex-direction:column;gap:16px">

				<div style="display:flex;align-items:flex-start;gap:14px">
					<div style="width:32px;height:32px;border-radius:50%;background:<?php echo $has_stories ? '#dcfce7' : '#e0e7ff'; ?>;display:flex;align-items:center;justify-content:center;flex-shrink:0;font-weight:700;color:<?php echo $has_stories ? '#16a34a' : '#4f46e5'; ?>">
						<?php echo $has_stories ? '✓' : '1'; ?>
					</div>
					<div>
						<strong style="display:block;color:#18181b"><?php echo esc_html__( 'Create your first story', 'fictbase' ); ?></strong>
						<span style="font-size:13px;color:#71717a"><?php echo esc_html__( 'Give it a title, cover image, and description. This becomes the story landing page your readers see.', 'fictbase' ); ?></span>
						<?php if ( ! $has_stories ) : ?>
						<div style="margin-top:8px">
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=fictbase&action=new' ) ); ?>"
							   style="font-size:13px;color:#4f46e5;text-decoration:none;font-weight:600"><?php echo esc_html__( 'Create a story →', 'fictbase' ); ?></a>
						</div>
						<?php endif; ?>
					</div>
				</div>

				<div style="display:flex;align-items:flex-start;gap:14px">
					<div style="width:32px;height:32px;border-radius:50%;background:#e0e7ff;display:flex;align-items:center;justify-content:center;flex-shrink:0;font-weight:700;color:#4f46e5">2</div>
					<div>
						<strong style="display:block;color:#18181b"><?php echo esc_html__( 'Write and publish chapters', 'fictbase' ); ?></strong>
						<span style="font-size:13px;color:#71717a"><?php echo esc_html__( 'Use the built-in rich-text editor to write each chapter. Publish immediately or save as a draft. FICTBASE handles numbering, word count, and navigation automatically.', 'fictbase' ); ?></span>
					</div>
				</div>

				<div style="display:flex;align-items:flex-start;gap:14px">
					<div style="width:32px;height:32px;border-radius:50%;background:#e0e7ff;display:flex;align-items:center;justify-content:center;flex-shrink:0;font-weight:700;color:#4f46e5">3</div>
					<div>
						<strong style="display:block;color:#18181b"><?php echo esc_html__( 'Share your story URL', 'fictbase' ); ?></strong>
						<span style="font-size:13px;color:#71717a"><?php echo esc_html__( 'Your story lives at /story/your-title/ — a clean, SEO-friendly URL on your own domain. Share it and readers can start reading immediately.', 'fictbase' ); ?></span>
					</div>
				</div>

				<?php
				// Only a site that has actually locked something needs this
				// step, and only while it is still undone. On a site of public
				// stories it is advice about a problem nobody has.
				if ( ! get_option( 'users_can_register' ) && Fictbase_Access::has_gated_content() ) :
				?>
				<div style="display:flex;align-items:flex-start;gap:14px">
					<div style="width:32px;height:32px;border-radius:50%;background:#fef3c7;display:flex;align-items:center;justify-content:center;flex-shrink:0;font-weight:700;color:#b45309">4</div>
					<div>
						<strong style="display:block;color:#18181b"><?php echo esc_html__( 'Let readers create an account', 'fictbase' ); ?></strong>
						<span style="font-size:13px;color:#71717a"><?php echo esc_html__( 'You have chapters that are not public. Those readers hit a login wall, and with registration switched off they have no way past it. Turn on "Anyone can register" and leave the default role as Subscriber.', 'fictbase' ); ?></span>
						<div style="margin-top:8px">
							<a href="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>"
							   style="font-size:13px;color:#4f46e5;text-decoration:none;font-weight:600"><?php echo esc_html__( 'Open Settings → General →', 'fictbase' ); ?></a>
						</div>
					</div>
				</div>
				<?php endif; ?>

			</div>
		</div>

		<!-- Feature overview -->
		<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:24px">

			<!-- Free features -->
			<div style="background:#fff;border:1px solid #e4e4e7;border-radius:12px;padding:24px">
				<div style="display:flex;align-items:center;gap:8px;margin-bottom:16px">
					<span style="background:#f4f4f5;color:#52525b;font-size:11px;font-weight:700;padding:3px 10px;border-radius:99px;text-transform:uppercase;letter-spacing:.05em"><?php echo esc_html__( 'Free', 'fictbase' ); ?></span>
					<strong style="font-size:15px;color:#18181b"><?php echo esc_html__( 'What you have now', 'fictbase' ); ?></strong>
				</div>
				<ul style="margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:10px">
					<?php
					$free = [
						__( 'Unlimited stories and chapters', 'fictbase' ),
						__( 'Rich-text chapter editor', 'fictbase' ),
						__( 'Clean URLs — /story/title/chapter/1/', 'fictbase' ),
						__( 'Reading progress bar', 'fictbase' ),
						__( 'Prev / next chapter navigation', 'fictbase' ),
						__( 'Story cover images and genres', 'fictbase' ),
						__( 'Light, dark and auto reader themes', 'fictbase' ),
						__( 'Adjustable font size and reading width', 'fictbase' ),
						__( 'Automatic word count on every chapter', 'fictbase' ),
						__( 'REST API (5 endpoints)', 'fictbase' ),
						__( 'Shortcodes for any page or widget', 'fictbase' ),
					];
					foreach ( $free as $item ) :
					?>
					<li style="display:flex;align-items:flex-start;gap:8px;font-size:13px;color:#3f3f46">
						<span style="color:#16a34a;font-weight:700;flex-shrink:0">✓</span>
						<?php echo esc_html( $item ); ?>
					</li>
					<?php endforeach; ?>
				</ul>
			</div>

			<!-- Pro features -->
			<div style="background:<?php echo $licensed ? '#fff' : '#fafaf9'; ?>;border:1px solid <?php echo $licensed ? '#c4b5fd' : '#e4e4e7'; ?>;border-radius:12px;padding:24px">
				<div style="display:flex;align-items:center;gap:8px;margin-bottom:16px">
					<span style="background:#ede9fe;color:#4f46e5;font-size:11px;font-weight:700;padding:3px 10px;border-radius:99px;text-transform:uppercase;letter-spacing:.05em">
						<?php echo $can_sell ? esc_html__( 'Author', 'fictbase' ) : esc_html__( 'Pro', 'fictbase' ); ?>
					</span>
					<strong style="font-size:15px;color:#18181b">
						<?php
						if ( $can_sell ) {
							echo esc_html__( 'Your Author features', 'fictbase' );
						} elseif ( $licensed ) {
							echo esc_html__( 'Your Pro features', 'fictbase' );
						} else {
							echo esc_html__( 'Upgrade to unlock', 'fictbase' );
						}
						?>
					</strong>
				</div>
				<ul style="margin:0;padding:0;list-style:none;display:flex;flex-direction:column;gap:12px">
					<?php
					$pro = [
						[
							'title' => __( 'Drip scheduling', 'fictbase' ),
							'body'  => __( 'Schedule chapters to publish automatically on a date and time you choose. Email notifications fire when each chapter goes live.', 'fictbase' ),
						],
						[
							'title' => __( 'Reader bookmarks', 'fictbase' ),
							'body'  => __( 'Logged-in readers get their position auto-saved every 30 seconds. A "Continue Reading" button brings them right back.', 'fictbase' ),
						],
						[
							'title' => __( 'Analytics dashboard', 'fictbase' ),
							'body'  => __( 'See total views, a 30-day engagement chart, and a top-10 chapter leaderboard — all inside your WordPress admin.', 'fictbase' ),
						],
						[
							'title' => __( 'Email notifications', 'fictbase' ),
							'body'  => __( 'Readers subscribe to your story with one click and get an email every time a new chapter publishes.', 'fictbase' ),
						],
					];

					// Selling is Author-tier only. Named as such for everyone else, so a
					// writer on Pro does not read "your features" and go hunting for a
					// Payments menu their licence never turns on.
					$pro[] = [
						'title' => $can_sell
							? __( 'Paid chapters', 'fictbase' )
							: __( 'Paid chapters (Author plan)', 'fictbase' ),
						'body'  => __( 'Charge for a single chapter or the whole story. Stripe takes the payment and the reader keeps what they bought.', 'fictbase' ),
					];

					foreach ( $pro as $item ) :
					?>
					<li style="display:flex;align-items:flex-start;gap:8px;font-size:13px">
						<span style="color:<?php echo $licensed ? '#4f46e5' : '#a78bfa'; ?>;font-weight:700;flex-shrink:0;margin-top:1px">✓</span>
						<div>
							<strong style="display:block;color:#18181b"><?php echo esc_html( $item['title'] ); ?></strong>
							<span style="color:#71717a"><?php echo esc_html( $item['body'] ); ?></span>
						</div>
					</li>
					<?php endforeach; ?>
				</ul>
				<?php if ( ! $licensed ) : ?>
				<div style="margin-top:20px;padding-top:16px;border-top:1px solid #e4e4e7">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=fictbase-license' ) ); ?>"
					   style="display:inline-block;background:#4f46e5;color:#fff;padding:9px 20px;border-radius:7px;text-decoration:none;font-size:13px;font-weight:600">
						<?php echo esc_html__( 'Enter your license key →', 'fictbase' ); ?>
					</a>
					<a href="https://fictbase.com/pricing" target="_blank" rel="noopener noreferrer"
					   style="display:inline-block;margin-left:10px;font-size:13px;color:#4f46e5;text-decoration:none">
						<?php echo esc_html__( 'Get Pro for $99/year', 'fictbase' ); ?>
					</a>
				</div>
				<?php endif; ?>
			</div>

		</div>

		<!-- Help links -->
		<div style="background:#f9fafb;border:1px solid #e4e4e7;border-radius:10px;padding:20px 24px;display:flex;align-items:center;gap:24px;flex-wrap:wrap">
			<span style="font-size:13px;color:#71717a;font-weight:500"><?php echo esc_html__( 'Need help?', 'fictbase' ); ?></span>
			<a href="https://fictbase.com/docs" target="_blank" rel="noopener noreferrer"
			   style="font-size:13px;color:#4f46e5;text-decoration:none;font-weight:500">📖 <?php echo esc_html__( 'Documentation', 'fictbase' ); ?></a>
			<a href="https://fictbase.com/how-it-works" target="_blank" rel="noopener noreferrer"
			   style="font-size:13px;color:#4f46e5;text-decoration:none;font-weight:500">🚀 <?php echo esc_html__( 'How it works', 'fictbase' ); ?></a>
			<a href="https://fictbase.com/support" target="_blank" rel="noopener noreferrer"
			   style="font-size:13px;color:#4f46e5;text-decoration:none;font-weight:500">✉️ <?php echo esc_html__( 'Get support', 'fictbase' ); ?></a>
		</div>

	</div>
</div>
