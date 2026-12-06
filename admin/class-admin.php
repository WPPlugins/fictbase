<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Fictbase_Admin {

	public function init() {
		add_action( 'admin_menu',            [ $this, 'register_menus' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'admin_init',            [ $this, 'handle_deletes' ] );
		add_action( 'admin_notices',         [ $this, 'warn_about_page_cache' ] );
		add_action( 'admin_notices',         [ $this, 'warn_about_registration' ] );
		add_action( 'admin_post_fictbase_save_story',    [ $this, 'save_story' ] );
		add_action( 'admin_post_fictbase_save_chapter',  [ $this, 'save_chapter' ] );
		add_action( 'admin_post_fictbase_save_settings', [ $this, 'save_settings' ] );
		add_action( 'admin_post_fictbase_save_license',  [ $this, 'save_license' ] );
		add_action( 'admin_post_fictbase_save_genre',    [ $this, 'save_genre' ] );
		add_action( 'admin_post_fictbase_delete_genre',  [ $this, 'delete_genre' ] );
		add_action( 'admin_post_fictbase_save_tag',      [ $this, 'save_tag' ] );
		add_action( 'admin_post_fictbase_delete_tag',    [ $this, 'delete_tag' ] );
		add_action( 'admin_post_fictbase_unpublish_chapter', [ $this, 'unpublish_chapter' ] );
	}

	/**
	 * Warn when a full-page cache is running alongside locked chapters.
	 *
	 * This is the bypass that has nothing to do with the browser: a page cache
	 * stores the unlocked page rendered for a logged-in reader and hands it to
	 * the next anonymous visitor. No plugin code runs on that second request,
	 * so the gate never gets a chance to say no.
	 *
	 * Fictbase_Access::mark_private() sets every exclusion signal these plugins
	 * document, which is enough for a default configuration. It is not enough
	 * for a misconfigured one, and a writer cannot be expected to know that --
	 * hence the notice, shown only on our own screens and only once there is
	 * actually something locked to leak.
	 */
	public function warn_about_page_cache(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! str_contains( (string) $screen->id, 'fictbase' ) ) {
			return;
		}

		$cache = $this->detect_page_cache();
		if ( ! $cache || ! $this->site_has_locked_content() ) {
			return;
		}

		echo '<div class="notice notice-warning"><p><strong>'
			. esc_html__( 'FICTBASE: check your page cache.', 'fictbase' )
			. '</strong> '
			. sprintf(
				/* translators: %s: name of the detected caching plugin or server cache */
				esc_html__( '%s is running on this site and you have chapters that are not public. FICTBASE marks those pages private, but if your cache is set to ignore that, a logged-in reader\'s unlocked page can be served to everyone else. Exclude /story/ from your full-page cache to be certain.', 'fictbase' ),
				'<strong>' . esc_html( $cache ) . '</strong>'
			)
			. '</p></div>';
	}

	/** Name of a full-page cache we can see, or '' if none is obvious. */
	private function detect_page_cache(): string {
		$known = [
			'LiteSpeed Cache' => 'litespeed-cache/litespeed-cache.php',
			'WP Rocket'       => 'wp-rocket/wp-rocket.php',
			'W3 Total Cache'  => 'w3-total-cache/w3-total-cache.php',
			'WP Super Cache'  => 'wp-super-cache/wp-cache.php',
			'WP Fastest Cache'=> 'wp-fastest-cache/wpFastestCache.php',
		];

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		foreach ( $known as $name => $file ) {
			if ( is_plugin_active( $file ) ) {
				return $name;
			}
		}

		return '';
	}

	/** Is anything on this site actually gated? */
	private function site_has_locked_content(): bool {
		return Fictbase_Access::has_gated_content();
	}

	/**
	 * A gate nobody can get through.
	 *
	 * Every level above public ends at the same place for a stranger: a login
	 * form. With registration off there is no way past it and no way to make an
	 * account, so the reader's journey stops dead -- and on a paid chapter the
	 * buy button never renders either, because it only renders for someone
	 * logged in. Selling to readers who cannot open an account is selling to
	 * nobody, and nothing else in wp-admin connects those two settings.
	 *
	 * Not tier-gated on purpose. `members` is in the free plugin, so this is as
	 * true on a licence-free install as it is on Author.
	 */
	public function warn_about_registration(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! str_contains( (string) $screen->id, 'fictbase' ) ) {
			return;
		}

		if ( get_option( 'users_can_register' ) || ! Fictbase_Access::has_gated_content() ) {
			return;
		}

		echo '<div class="notice notice-warning"><p><strong>'
			. esc_html__( 'FICTBASE: readers cannot create an account.', 'fictbase' )
			. '</strong> '
			. esc_html__( 'You have chapters that are not public, but registration is switched off on this site. A reader who does not already have an account here can never get past the login wall, and on a paid chapter the buy button never appears at all.', 'fictbase' )
			. ' <a href="' . esc_url( admin_url( 'options-general.php' ) ) . '">'
			. esc_html__( 'Turn on "Anyone can register" in Settings → General', 'fictbase' )
			. '</a> '
			. esc_html__( 'and leave the default role as Subscriber.', 'fictbase' )
			. '</p></div>';
	}

	// -------------------------------------------------------------------------
	// Menus
	// -------------------------------------------------------------------------

	public function register_menus() {
		add_menu_page(
			__( 'FICTBASE', 'fictbase' ),
			__( 'FICTBASE', 'fictbase' ),
			'edit_posts',
			'fictbase',
			[ $this, 'page_stories' ],
			'dashicons-book-alt',
			58
		);
		add_submenu_page( 'fictbase', __( 'Stories',         'fictbase' ), __( 'Stories',         'fictbase' ), 'edit_posts',     'fictbase',                 [ $this, 'page_stories'         ] );
		add_submenu_page( 'fictbase', __( 'Analytics',       'fictbase' ), __( 'Analytics',       'fictbase' ), 'manage_options', 'fictbase-analytics',       [ $this, 'page_analytics'       ] );
		add_submenu_page( 'fictbase', __( 'Genres',          'fictbase' ), __( 'Genres',          'fictbase' ), 'manage_options', 'fictbase-genres',          [ $this, 'page_genres'          ] );
		add_submenu_page( 'fictbase', __( 'Tags',            'fictbase' ), __( 'Tags',            'fictbase' ), 'manage_options', 'fictbase-tags',            [ $this, 'page_tags'            ] );
		add_submenu_page( 'fictbase', __( 'Settings',        'fictbase' ), __( 'Settings',        'fictbase' ), 'manage_options', 'fictbase-settings',        [ $this, 'page_settings'        ] );
		add_submenu_page( 'fictbase', __( 'Export / Import', 'fictbase' ), __( 'Export / Import', 'fictbase' ), 'manage_options', 'fictbase-export',          [ $this, 'page_export'          ] );
		add_submenu_page( 'fictbase', __( 'License',         'fictbase' ), __( 'License ✦',       'fictbase' ), 'manage_options', 'fictbase-license',         [ $this, 'page_license'         ] );
		add_submenu_page( 'fictbase', __( 'Getting Started', 'fictbase' ), __( 'Getting Started', 'fictbase' ), 'manage_options', 'fictbase-getting-started', [ $this, 'page_getting_started' ] );
		// Pro plugin registers its own menu items here.
		do_action( 'fictbase_admin_menu_pro' );
	}

	// -------------------------------------------------------------------------
	// Page router
	// -------------------------------------------------------------------------

	public function page_stories() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'fictbase' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : 'list';

		switch ( $action ) {
			case 'new':
				include FICTBASE_PLUGIN_DIR . 'admin/views/story-edit.php';
				break;
			case 'edit':
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$story_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
				$story    = $story_id ? Fictbase_Story::get_by_id( $story_id ) : null;
				if ( ! $story ) {
					wp_die( esc_html__( 'Story not found.', 'fictbase' ) );
				}
				if ( ! $this->user_can_edit_story( $story ) ) {
					wp_die( esc_html__( 'You do not have permission to edit this story.', 'fictbase' ) );
				}
				include FICTBASE_PLUGIN_DIR . 'admin/views/story-edit.php';
				break;
			case 'chapters':
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$story_id = isset( $_GET['story_id'] ) ? absint( $_GET['story_id'] ) : 0;
				$story    = $story_id ? Fictbase_Story::get_by_id( $story_id ) : null;
				if ( ! $story ) {
					wp_die( esc_html__( 'Story not found.', 'fictbase' ) );
				}
				if ( ! $this->user_can_edit_story( $story ) ) {
					wp_die( esc_html__( 'You do not have permission to view this story\'s chapters.', 'fictbase' ) );
				}
				include FICTBASE_PLUGIN_DIR . 'admin/views/chapters-list.php';
				break;
			case 'chapter-new':
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$story_id = isset( $_GET['story_id'] ) ? absint( $_GET['story_id'] ) : 0;
				$story    = $story_id ? Fictbase_Story::get_by_id( $story_id ) : null;
				if ( ! $story ) {
					wp_die( esc_html__( 'Story not found.', 'fictbase' ) );
				}
				if ( ! $this->user_can_edit_story( $story ) ) {
					wp_die( esc_html__( 'You do not have permission to add chapters to this story.', 'fictbase' ) );
				}
				$chapter = null;
				include FICTBASE_PLUGIN_DIR . 'admin/views/chapter-edit.php';
				break;
			case 'chapter-edit':
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$chapter_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
				$chapter    = $chapter_id ? Fictbase_Chapter::get_by_id( $chapter_id ) : null;
				if ( ! $chapter ) {
					wp_die( esc_html__( 'Chapter not found.', 'fictbase' ) );
				}
				$story_id = (int) $chapter->story_id;
				$story    = Fictbase_Story::get_by_id( $story_id );
				if ( ! $story || ! $this->user_can_edit_story( $story ) ) {
					wp_die( esc_html__( 'You do not have permission to edit this chapter.', 'fictbase' ) );
				}
				include FICTBASE_PLUGIN_DIR . 'admin/views/chapter-edit.php';
				break;
			default:
				include FICTBASE_PLUGIN_DIR . 'admin/views/stories-list.php';
				break;
		}
	}

	/** Returns true if the current user may create/edit/delete the given story. */
	private function user_can_edit_story( $story ): bool {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}
		return (int) $story->wp_author_id === get_current_user_id();
	}

	public function page_genres() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'fictbase' ) );
		}
		include FICTBASE_PLUGIN_DIR . 'admin/views/genres.php';
	}


	public function page_tags() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Access denied.', 'fictbase' ) );
		}
		include FICTBASE_PLUGIN_DIR . 'admin/views/tags.php';
	}
	public function page_analytics() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'fictbase' ) );
		}
		include FICTBASE_PLUGIN_DIR . 'admin/views/analytics.php';
	}

	public function page_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'fictbase' ) );
		}
		include FICTBASE_PLUGIN_DIR . 'admin/views/settings.php';
	}

	public function page_license() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'fictbase' ) );
		}
		include FICTBASE_PLUGIN_DIR . 'admin/views/license.php';
	}

	public function page_export() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'fictbase' ) );
		}
		include FICTBASE_PLUGIN_DIR . 'admin/views/export.php';
	}

	public function page_getting_started() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'fictbase' ) );
		}
		include FICTBASE_PLUGIN_DIR . 'admin/views/getting-started.php';
	}

	// -------------------------------------------------------------------------
	// Form handlers
	// -------------------------------------------------------------------------

	public function save_story() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'fictbase' ) );
		}
		check_admin_referer( 'fictbase_story_nonce' );

		$story_id = isset( $_POST['story_id'] ) ? absint( $_POST['story_id'] ) : 0;
		if ( $story_id ) {
			$existing = Fictbase_Story::get_by_id( $story_id );
			if ( ! $existing || ! $this->user_can_edit_story( $existing ) ) {
				wp_die( esc_html__( 'Permission denied.', 'fictbase' ) );
			}
		}
		$data     = [
			'title'           => sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ),
			'description'     => wp_kses_post( wp_unslash( $_POST['description'] ?? '' ) ),
			'cover_image_url' => esc_url_raw( wp_unslash( $_POST['cover_image_url'] ?? '' ) ),
			'genre'           => sanitize_text_field( wp_unslash( $_POST['genre'] ?? '' ) ),
			'story_status'    => sanitize_text_field( wp_unslash( $_POST['story_status'] ?? 'draft' ) ),
		];

		// Only when the form actually carried the field. The access control is
		// only rendered while Pro is active, and defaulting a missing field
		// would quietly unlock the whole story the next time someone on the
		// free plugin edited its title.
		$access_refused = false;
		if ( isset( $_POST['access_level'] ) ) {
			// sanitize_level_for_save() is what validates it, down in the
			// model; anything unrecognised or unlicensed leaves the stored
			// level alone. Asked here only so the screen can say so.
			$data['access_level'] = sanitize_text_field( wp_unslash( $_POST['access_level'] ) );
			$access_refused       = Fictbase_Access::save_was_refused(
				$data['access_level'],
				false,
				$existing->access_level ?? ''
			);
		}

		// The rating card is unconditional -- it is a free feature -- but it is
		// still read behind its own marker rather than assumed, because the
		// importer and the REST API also reach Fictbase_Story::update() and
		// neither of them posts this form. Without the marker, saving a story
		// from anywhere else would clear its warnings.
		if ( isset( $_POST['fb_ratings_present'] ) ) {
			$data['content_rating'] = sanitize_text_field( wp_unslash( $_POST['content_rating'] ?? '' ) );

			// Checkboxes send nothing at all when none are ticked, which is why
			// the marker above exists: [] here has to mean "cleared".
			$warnings = isset( $_POST['content_warnings'] ) && is_array( $_POST['content_warnings'] )
				? array_map( 'sanitize_text_field', wp_unslash( $_POST['content_warnings'] ) )
				: [];

			$custom = sanitize_text_field( wp_unslash( $_POST['content_warnings_custom'] ?? '' ) );
			if ( $custom !== '' ) {
				$warnings = array_merge( $warnings, explode( ',', $custom ) );
			}

			// Fictbase_Ratings does the trimming, de-duplication and capping.
			$data['content_warnings'] = Fictbase_Ratings::sanitize_warnings( $warnings );
		}

		// Tags, read behind their own marker for the same reason as the
		// ratings above: an empty field has to mean "remove them all", so the
		// only way to tell that apart from "this caller does not know about
		// tags" is a hidden input the form always sends. The importer and the
		// REST API reach Fictbase_Story::update() without one, and must not
		// strip a story's tags as a side effect of touching its title.
		// Same marker reasoning again. 'inherit' is a real, chosen value here --
		// it means "follow the site setting" -- so a missing field cannot be
		// defaulted to it without overwriting a writer's explicit choice.
		if ( isset( $_POST['fb_comments_present'] ) ) {
			$data['comments_enabled'] = Fictbase_Comments::sanitize_setting(
				sanitize_text_field( wp_unslash( $_POST['comments_enabled'] ?? '' ) )
			);
		}

		// Who the story is attributed to. Behind a marker like the rest, and
		// behind a capability check as well: the field is only rendered for an
		// administrator, and the model would otherwise take an id posted by
		// anyone who can reach this handler.
		if ( isset( $_POST['fb_author_present'] ) && current_user_can( 'manage_options' ) ) {
			$data['wp_author_id'] = absint( $_POST['wp_author_id'] ?? 0 );
		}

		$tag_names = null;
		if ( isset( $_POST['fb_tags_present'] ) ) {
			$tag_names = Fictbase_Tag::parse_input( $_POST['tags'] ?? '' );
		}

		// Prices follow the same rule, for the same reason.
		foreach ( [ 'price_cents', 'chapter_price_cents' ] as $field ) {
			list( $present, $cents ) = $this->price_from_post( $field );
			if ( $present ) {
				$data[ $field ] = $cents;
			}
		}

		if ( empty( $data['title'] ) ) {
			wp_safe_redirect( add_query_arg( 'fb_error', 'title_required',
				admin_url( 'admin.php?page=fictbase&action=' . ( $story_id ? 'edit&id=' . $story_id : 'new' ) ) ) );
			exit;
		}

		if ( $story_id ) {
			$result = Fictbase_Story::update( $story_id, $data );
			if ( $result === false ) {
				wp_safe_redirect( add_query_arg( 'fb_error', 'save_failed', admin_url( 'admin.php?page=fictbase&action=edit&id=' . $story_id ) ) );
				exit;
			}
		} else {
			$story_id = Fictbase_Story::create( $data );
			if ( is_wp_error( $story_id ) ) {
				wp_safe_redirect( add_query_arg( 'fb_error', 'save_failed', admin_url( 'admin.php?page=fictbase&action=new' ) ) );
				exit;
			}
		}

		// After the row exists, because a new story has no id until it does.
		if ( null !== $tag_names ) {
			Fictbase_Tag::set_for_story( $story_id, $tag_names );
		}

		$args = [ 'fb_saved' => '1' ];
		if ( $access_refused ) {
			$args['fb_error'] = 'access_locked';
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=fictbase&action=edit&id=' . $story_id ) ) );
		exit;
	}

	public function save_chapter() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'fictbase' ) );
		}
		check_admin_referer( 'fictbase_chapter_nonce' );

		$chapter_id     = isset( $_POST['chapter_id'] ) ? absint( $_POST['chapter_id'] ) : 0;
		$story_id       = absint( $_POST['story_id'] ?? 0 );
		$story          = $story_id ? Fictbase_Story::get_by_id( $story_id ) : null;
		if ( ! $story || ! $this->user_can_edit_story( $story ) ) {
			wp_die( esc_html__( 'Permission denied.', 'fictbase' ) );
		}
		$chapter_status = sanitize_text_field( wp_unslash( $_POST['chapter_status'] ?? 'draft' ) );
		$scheduled_at   = '';

		if ( $chapter_status === 'scheduled' ) {
			$scheduled_at = sanitize_text_field( wp_unslash( $_POST['scheduled_at'] ?? '' ) );
			if ( empty( $scheduled_at ) ) {
				// Demote to draft if no date provided
				$chapter_status = 'draft';
			}
		}

		$data = [
			'story_id'       => $story_id,
			'title'          => sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ),
			'content'        => wp_kses_post( wp_unslash( $_POST['chapter_content'] ?? '' ) ),
			'recap'          => sanitize_textarea_field( wp_unslash( $_POST['recap'] ?? '' ) ),
			'chapter_label'  => sanitize_text_field( wp_unslash( $_POST['chapter_label'] ?? '' ) ),
			'chapter_status' => $chapter_status,
			'is_premium'     => isset( $_POST['is_premium'] ) ? 1 : 0,
			'scheduled_at'   => $scheduled_at,
		];

		// Same reasoning as the story form: absent means "not offered", not
		// "set it back to inherit".
		$access_refused = false;
		if ( isset( $_POST['access_level'] ) ) {
			$data['access_level'] = sanitize_text_field( wp_unslash( $_POST['access_level'] ) );
			$stored_access        = $chapter_id ? Fictbase_Chapter::get_by_id( $chapter_id ) : null;
			$access_refused       = Fictbase_Access::save_was_refused(
				$data['access_level'],
				true,
				$stored_access->access_level ?? ''
			);
		}

		list( $price_present, $price_cents ) = $this->price_from_post( 'price_cents' );
		if ( $price_present ) {
			$data['price_cents'] = $price_cents;
		}

		if ( empty( $data['title'] ) ) {
			wp_safe_redirect( add_query_arg( 'fb_error', 'title_required',
				admin_url( 'admin.php?page=fictbase&action=' . ( $chapter_id ? 'chapter-edit&id=' . $chapter_id : 'chapter-new&story_id=' . $story_id ) ) ) );
			exit;
		}

		if ( $chapter_id ) {
			$result = Fictbase_Chapter::update( $chapter_id, $data );
			if ( $result === false ) {
				wp_safe_redirect( add_query_arg( 'fb_error', 'save_failed', admin_url( 'admin.php?page=fictbase&action=chapter-edit&id=' . $chapter_id . '&story_id=' . $story_id ) ) );
				exit;
			}
		} else {
			$chapter_id = Fictbase_Chapter::create( $data );
			if ( is_wp_error( $chapter_id ) ) {
				wp_safe_redirect( add_query_arg( 'fb_error', 'save_failed', admin_url( 'admin.php?page=fictbase&action=chapter-new&story_id=' . $story_id ) ) );
				exit;
			}
		}

		$args = [ 'fb_saved' => '1' ];
		if ( $access_refused ) {
			$args['fb_error'] = 'access_locked';
		}
		wp_safe_redirect( add_query_arg( $args,
			admin_url( 'admin.php?page=fictbase&action=chapter-edit&id=' . $chapter_id . '&story_id=' . $story_id ) ) );
		exit;
	}

	public function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'fictbase' ) );
		}
		check_admin_referer( 'fictbase_settings_nonce' );

		$allowed_fonts  = [ 'small', 'medium', 'large' ];
		$allowed_widths = [ 'narrow', 'medium', 'wide' ];
		$allowed_themes = [ 'light', 'dark', 'auto' ];

		$font_size     = sanitize_text_field( wp_unslash( $_POST['font_size'] ?? 'medium' ) );
		$reading_width = sanitize_text_field( wp_unslash( $_POST['reading_width'] ?? 'medium' ) );
		$theme         = sanitize_text_field( wp_unslash( $_POST['theme'] ?? 'light' ) );

		// A checkbox sends nothing when it is off, so absence is "closed". Safe
		// here in a way it is not on the story form: this handler is only ever
		// reached by the settings screen, which always renders the field.
		$comments = isset( $_POST['comments'] ) ? Fictbase_Comments::SETTING_OPEN : Fictbase_Comments::SETTING_CLOSED;

		// Same reasoning as $comments above: the settings screen always renders
		// this field, so an absent key means the box was unticked.
		$hide_widget_areas = isset( $_POST['hide_widget_areas'] );
		$show_author_bio   = isset( $_POST['show_author_bio'] );

		// This one is different: its row is only rendered while Pro is active,
		// so an absent checkbox does not mean "unticked" -- it usually means the
		// row was never on the screen. The row carries a marker field, and
		// without that marker the stored value is carried forward untouched.
		// Otherwise saving any other setting on a site whose licence had lapsed
		// would switch the follow form off behind the owner's back.
		$email_subscribe = isset( $_POST['email_subscribe_shown'] )
			? isset( $_POST['email_subscribe'] )
			: ! empty( Fictbase_Public::get_settings()['email_subscribe'] );

		// Every key this option carries is rewritten here, so a key left out of
		// this array is silently dropped the next time anyone saves settings.
		update_option( 'fictbase_settings', [
			'font_size'         => in_array( $font_size, $allowed_fonts, true )      ? $font_size     : 'medium',
			'reading_width'     => in_array( $reading_width, $allowed_widths, true ) ? $reading_width : 'medium',
			'theme'             => in_array( $theme, $allowed_themes, true )         ? $theme         : 'light',
			'comments'          => $comments,
			'hide_widget_areas' => $hide_widget_areas,
			'show_author_bio'   => $show_author_bio,
			'email_subscribe'   => $email_subscribe,
		] );

		wp_safe_redirect( add_query_arg( 'fb_saved', '1', admin_url( 'admin.php?page=fictbase-settings' ) ) );
		exit;
	}

	public function save_license() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'fictbase' ) );
		}
		check_admin_referer( 'fictbase_license_nonce' );

		$fb_action = sanitize_text_field( wp_unslash( $_POST['fb_action'] ?? '' ) );

		if ( $fb_action === 'remove' ) {
			Fictbase_License::remove_pro();
			wp_safe_redirect( add_query_arg( 'fb_removed', '1', admin_url( 'admin.php?page=fictbase-license' ) ) );
			exit;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=fictbase-license' ) );
		exit;
	}

	// -------------------------------------------------------------------------
	// Delete handlers
	// -------------------------------------------------------------------------

	public function handle_deletes() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';

		if ( $action === 'delete' && isset( $_GET['page'] ) && $_GET['page'] === 'fictbase' ) {
			check_admin_referer( 'fictbase_delete_story' );
			$story_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
			if ( $story_id ) {
				$story = Fictbase_Story::get_by_id( $story_id );
				if ( $story && $this->user_can_edit_story( $story ) ) {
					// Somebody paid for this. Deleting it is not editing, it is
					// taking back what was sold, and the writer almost always
					// means "stop showing it" -- which is what unpublishing does
					// without breaking anyone's library.
					$sold = Fictbase_Entitlements::sold_count_for_story( $story_id );

					if ( $sold > 0 ) {
						wp_safe_redirect( add_query_arg( [ 'fb_sold' => $sold, 'fb_sold_id' => $story_id ],
							admin_url( 'admin.php?page=fictbase' ) ) );
						exit;
					}

					Fictbase_Story::delete( $story_id );
				}
			}
			wp_safe_redirect( add_query_arg( 'fb_deleted', '1', admin_url( 'admin.php?page=fictbase' ) ) );
			exit;
		}

		if ( $action === 'chapter-delete' && isset( $_GET['page'] ) && $_GET['page'] === 'fictbase' ) {
			check_admin_referer( 'fictbase_delete_chapter' );
			$chapter_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
			$story_id   = isset( $_GET['story_id'] ) ? absint( $_GET['story_id'] ) : 0;
			if ( $chapter_id ) {
				$chapter = Fictbase_Chapter::get_by_id( $chapter_id );
				if ( $chapter ) {
					$chap_story = Fictbase_Story::get_by_id( (int) $chapter->story_id );
					if ( $chap_story && $this->user_can_edit_story( $chap_story ) ) {
						$sold = Fictbase_Entitlements::sold_count_for_chapter( $chapter_id, (int) $chapter->story_id );

						if ( $sold > 0 ) {
							wp_safe_redirect( add_query_arg(
								[ 'fb_sold' => $sold, 'fb_sold_id' => $chapter_id ],
								admin_url( 'admin.php?page=fictbase&action=chapters&story_id=' . $story_id )
							) );
							exit;
						}

						Fictbase_Chapter::delete( $chapter_id );
					}
				}
			}
			wp_safe_redirect( add_query_arg( 'fb_deleted', '1',
				admin_url( 'admin.php?page=fictbase&action=chapters&story_id=' . $story_id ) ) );
			exit;
		}

	}

	/**
	 * Unpublish, the thing the writer usually wanted when they pressed delete.
	 *
	 * A sold chapter cannot be removed, but it can stop being listed and stop
	 * being sold. Readers who bought it keep it; nobody new finds it.
	 */
	public function unpublish_chapter() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'fictbase' ) );
		}

		check_admin_referer( 'fictbase_unpublish_chapter' );

		$chapter_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		$chapter    = $chapter_id ? Fictbase_Chapter::get_by_id( $chapter_id ) : null;
		$story_id   = $chapter ? (int) $chapter->story_id : 0;

		if ( $chapter ) {
			$story = Fictbase_Story::get_by_id( $story_id );

			if ( $story && $this->user_can_edit_story( $story ) ) {
				Fictbase_Chapter::update( $chapter_id, [ 'chapter_status' => 'draft' ] );
			}
		}

		wp_safe_redirect( add_query_arg( 'fb_unpublished', '1',
			admin_url( 'admin.php?page=fictbase&action=chapters&story_id=' . $story_id ) ) );
		exit;
	}

	public function save_genre() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'fictbase' ) );
		}
		check_admin_referer( 'fictbase_genre_nonce' );

		$id   = isset( $_POST['genre_id'] ) ? absint( $_POST['genre_id'] ) : 0;
		$data = [
			'name'       => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'icon'       => sanitize_text_field( wp_unslash( $_POST['icon'] ?? '' ) ),
			'sort_order' => absint( $_POST['sort_order'] ?? 0 ),
		];

		if ( $id ) {
			Fictbase_Genre::update( $id, $data );
		} else {
			Fictbase_Genre::create( $data );
		}

		wp_safe_redirect( add_query_arg( 'fb_saved', '1', admin_url( 'admin.php?page=fictbase-genres' ) ) );
		exit;
	}

	public function delete_genre() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'fictbase' ) );
		}
		check_admin_referer( 'fictbase_delete_genre' );
		$id = absint( $_POST['genre_id'] ?? 0 );
		if ( $id ) {
			Fictbase_Genre::delete( $id );
		}
		wp_safe_redirect( add_query_arg( 'fb_deleted', '1', admin_url( 'admin.php?page=fictbase-genres' ) ) );
		exit;
	}

	/**
	 * Rename an existing tag, or add a new one by hand.
	 *
	 * There is no slug field. The slug is a tag's identity -- it is the URL of
	 * its archive and it is what stops "Slow Burn" and "slow burn" becoming two
	 * tags -- so it is set once, from the name, and never edited. Letting an
	 * admin change it would silently 404 an indexed page.
	 */
	public function save_tag() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'fictbase' ) );
		}
		check_admin_referer( 'fictbase_tag_nonce' );

		$id   = isset( $_POST['tag_id'] ) ? absint( $_POST['tag_id'] ) : 0;
		$name = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );

		if ( '' === Fictbase_Tag::sanitize_name( $name ) ) {
			wp_safe_redirect( add_query_arg( 'fb_error', 'name_required', admin_url( 'admin.php?page=fictbase-tags' ) ) );
			exit;
		}

		if ( $id ) {
			Fictbase_Tag::rename( $id, $name );
		} else {
			Fictbase_Tag::find_or_create( $name );
		}

		wp_safe_redirect( add_query_arg( 'fb_saved', '1', admin_url( 'admin.php?page=fictbase-tags' ) ) );
		exit;
	}

	public function delete_tag() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'fictbase' ) );
		}
		check_admin_referer( 'fictbase_delete_tag' );
		$id = absint( $_POST['tag_id'] ?? 0 );
		if ( $id ) {
			Fictbase_Tag::delete( $id );
		}
		wp_safe_redirect( add_query_arg( 'fb_deleted', '1', admin_url( 'admin.php?page=fictbase-tags' ) ) );
		exit;
	}

	// -------------------------------------------------------------------------
	// Assets
	// -------------------------------------------------------------------------

	/**
	 * Read a price off a submitted form, or null to leave it alone.
	 *
	 * Three states, and they are not the same: the field was absent (selling is
	 * off, so do not touch the stored price), the field was empty (the writer
	 * cleared it, so store NULL and let inheritance take over), or it carried a
	 * number (clamp it into the bounds and store it). The clamp happens here
	 * rather than in the browser because the browser is where an attacker
	 * types.
	 */
	private function price_from_post( string $field ): array {
		if ( ! isset( $_POST[ $field ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return [ false, null ];
		}

		// The price inputs are only rendered for a site that can sell, so a
		// submission carrying one from a site that cannot is forged. Treated
		// as absent rather than as zero: refusing a price is no reason to wipe
		// one an Author licence set before it lapsed.
		if ( ! Fictbase_Access::selling_enabled() ) {
			return [ false, null ];
		}

		$raw = sanitize_text_field( wp_unslash( $_POST[ $field ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		if ( trim( $raw ) === '' ) {
			return [ true, null ];
		}

		$cents = Fictbase_Pricing::parse( $raw );

		if ( $cents === null || $cents <= 0 ) {
			return [ true, null ];
		}

		return [ true, Fictbase_Pricing::clamp( $cents ) ];
	}

	public function enqueue_assets( string $hook ) {
		if ( strpos( $hook, 'fictbase' ) === false ) {
			return;
		}
		wp_enqueue_style(  'fictbase-admin', FICTBASE_PLUGIN_URL . 'admin/css/admin.css',  [], FICTBASE_VERSION );
		wp_enqueue_script( 'fictbase-admin', FICTBASE_PLUGIN_URL . 'admin/js/admin.js',   [], FICTBASE_VERSION, true );

		// Strings for the live price breakdown. The numbers themselves come
		// from data attributes on each field, so this is only the wording.
		wp_localize_script( 'fictbase-admin', 'fictbasePricing', [
			/* translators: %s: the amount the author keeps after fees, already formatted as money */
			'youReceive'  => __( 'You receive %s', 'fictbase' ),
			'stripeFee'   => __( 'Stripe processing', 'fictbase' ),
			'always'      => __( 'always', 'fictbase' ),
			'estimate'    => __( 'Stripe estimate at standard card rates. Your actual fee depends on the card and the country.', 'fictbase' ),
			/* translators: 1: minimum price, 2: maximum price */
			'outOfBounds' => __( 'Price must be between %1$s and %2$s.', 'fictbase' ),
		] );

		wp_enqueue_media();
	}
}
