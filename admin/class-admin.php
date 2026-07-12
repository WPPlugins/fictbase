<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Fictbase_Admin {

	public function init() {
		add_action( 'admin_menu',            [ $this, 'register_menus' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'admin_init',            [ $this, 'handle_deletes' ] );
		add_action( 'admin_post_fictbase_save_story',    [ $this, 'save_story' ] );
		add_action( 'admin_post_fictbase_save_chapter',  [ $this, 'save_chapter' ] );
		add_action( 'admin_post_fictbase_save_settings', [ $this, 'save_settings' ] );
		add_action( 'admin_post_fictbase_save_license',  [ $this, 'save_license' ] );
		add_action( 'admin_post_fictbase_save_genre',    [ $this, 'save_genre' ] );
		add_action( 'admin_post_fictbase_delete_genre',  [ $this, 'delete_genre' ] );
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
		add_submenu_page( 'fictbase', __( 'Settings',        'fictbase' ), __( 'Settings',        'fictbase' ), 'manage_options', 'fictbase-settings',        [ $this, 'page_settings'        ] );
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

		wp_safe_redirect( add_query_arg( 'fb_saved', '1', admin_url( 'admin.php?page=fictbase&action=edit&id=' . $story_id ) ) );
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

		wp_safe_redirect( add_query_arg( 'fb_saved', '1',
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

		update_option( 'fictbase_settings', [
			'font_size'     => in_array( $font_size, $allowed_fonts, true )      ? $font_size     : 'medium',
			'reading_width' => in_array( $reading_width, $allowed_widths, true ) ? $reading_width : 'medium',
			'theme'         => in_array( $theme, $allowed_themes, true )         ? $theme         : 'light',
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
						Fictbase_Chapter::delete( $chapter_id );
					}
				}
			}
			wp_safe_redirect( add_query_arg( 'fb_deleted', '1',
				admin_url( 'admin.php?page=fictbase&action=chapters&story_id=' . $story_id ) ) );
			exit;
		}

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

	// -------------------------------------------------------------------------
	// Assets
	// -------------------------------------------------------------------------

	public function enqueue_assets( string $hook ) {
		if ( strpos( $hook, 'fictbase' ) === false ) {
			return;
		}
		wp_enqueue_style(  'fictbase-admin', FICTBASE_PLUGIN_URL . 'admin/css/admin.css',  [], FICTBASE_VERSION );
		wp_enqueue_script( 'fictbase-admin', FICTBASE_PLUGIN_URL . 'admin/js/admin.js',   [], FICTBASE_VERSION, true );
		wp_enqueue_media();
	}
}
