<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Fictbase_Public {

	private bool $assets_enqueued = false;

	public function init() {
		add_shortcode( 'fictbase_list',     [ $this, 'shortcode_list'     ] );
		add_shortcode( 'fictbase_story',    [ $this, 'shortcode_story'    ] );
		add_shortcode( 'fictbase_chapters', [ $this, 'shortcode_chapters' ] );
		add_shortcode( 'fictbase_login',    [ $this, 'shortcode_login'    ] );
		add_action( 'template_redirect', [ $this, 'handle_reader_template' ] );
	}

	// -------------------------------------------------------------------------
	// Shortcodes
	// -------------------------------------------------------------------------

	public function shortcode_list( array|string $atts ) {
		$this->enqueue_assets_once();
		ob_start();
		include FICTBASE_PLUGIN_DIR . 'public/views/story-archive.php';
		return ob_get_clean();
	}

	public function shortcode_story( array|string $atts ) {
		$atts     = shortcode_atts( [ 'id' => 0 ], $atts, 'fictbase_story' );
		$story_id = absint( $atts['id'] );
		$story    = $story_id ? Fictbase_Story::get_by_id( $story_id ) : null;
		// A draft embedded by id renders as absent rather than as content. The
		// view already handles a null story, so this needs no template change.
		$story    = Fictbase_Story::is_viewable( $story ) ? $story : null;
		$this->enqueue_assets_once();
		// bookmark data injected by Pro plugin via 'fictbase_story_bookmark' filter
		$bookmark = apply_filters( 'fictbase_story_bookmark', null, $story );
		ob_start();
		include FICTBASE_PLUGIN_DIR . 'public/views/story-single.php';
		return ob_get_clean();
	}

	public function shortcode_chapters( array|string $atts ) {
		$atts     = shortcode_atts( [ 'story_id' => 0 ], $atts, 'fictbase_chapters' );
		$story_id = absint( $atts['story_id'] );
		$story    = $story_id ? Fictbase_Story::get_by_id( $story_id ) : null;
		$story    = Fictbase_Story::is_viewable( $story ) ? $story : null;
		$this->enqueue_assets_once();
		ob_start();
		include FICTBASE_PLUGIN_DIR . 'public/views/chapter-list.php';
		return ob_get_clean();
	}

	public function shortcode_login( array|string $atts ) {
		$atts         = shortcode_atts( [ 'redirect' => '' ], $atts, 'fictbase_login' );
		$redirect_url = $atts['redirect'] ? esc_url_raw( $atts['redirect'] ) : wp_login_url( get_permalink() );
		$this->enqueue_assets_once();
		ob_start();
		include FICTBASE_PLUGIN_DIR . 'public/views/login-form.php';
		return ob_get_clean();
	}

	// -------------------------------------------------------------------------
	// Clean URL reader
	// -------------------------------------------------------------------------

	public function handle_reader_template() {
		// My Bookmarks virtual page — Pro plugin hooks 'fictbase_render_bookmarks_page' to serve it.
		if ( get_query_var( 'fictbase_bookmarks' ) ) {
			$this->enqueue_assets_once();
			$theme_class = $this->get_theme_class();
			wp_add_inline_script( 'fictbase-reader', '(function(){var btn=document.getElementById("fb-bm-back");if(btn&&document.referrer&&document.referrer.indexOf(window.location.hostname)!==-1){btn.addEventListener("click",function(e){e.preventDefault();history.back();});}})();' );
			$this->prepare_virtual_page( __( 'My Bookmarks', 'fictbase' ) );
			get_header();
			if ( Fictbase_License::is_pro_active() ) {
				do_action( 'fictbase_render_bookmarks_page' );
			} else {
				// Bookmarks need Pro, but a purchase does not stop being a
				// purchase when a licence lapses. The library is rendered
				// from the free plugin so whoever paid can still find what
				// they paid for.
				$library = is_user_logged_in()
					? Fictbase_Entitlements::library_for_user( get_current_user_id() )
					: [];
				echo '<div class="fictbase-bookmarks-page ' . esc_attr( $theme_class ) . '">';
				echo '<p>' . esc_html__( 'Bookmarks are a FICTBASE Pro feature.', 'fictbase' ) . ' ';
				if ( current_user_can( 'manage_options' ) ) {
					echo '<a href="' . esc_url( admin_url( 'admin.php?page=fictbase-license' ) ) . '">'
						. esc_html__( 'Activate Pro →', 'fictbase' ) . '</a>';
				}
				echo '</p>';
				include FICTBASE_PLUGIN_DIR . 'public/views/partials/library-list.php';
				echo '</div>';
			}
			get_footer();
			exit;
		}

		// Search results virtual page — /stories/search/?fb_q=...
		if ( get_query_var( 'fictbase_search' ) ) {
			$this->enqueue_assets_once();
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$term = Fictbase_Search::sanitize_term( $_GET['fb_q'] ?? '' );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$paged = max( 1, absint( $_GET['paged'] ?? 1 ) );
			// Set by the core-search rescue redirect, so the page can explain
			// why the reader is somewhere they did not click to.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$from_site = isset( $_GET['fb_from'] ) && 'site' === $_GET['fb_from'];

			$results     = Fictbase_Search::search( $term, [ 'paged' => $paged ] );
			$theme_class = $this->get_theme_class();

			// Same reason core marks its own search results noindex: every
			// term is a distinct URL, and letting a crawler enumerate them
			// buries the story pages under near-duplicate result pages.
			add_filter( 'wp_robots', 'wp_robots_no_robots' );

			$this->prepare_virtual_page(
				$term !== ''
					/* translators: %s: the search term */
					? sprintf( __( 'Search results for “%s”', 'fictbase' ), $term )
					: __( 'Search stories', 'fictbase' )
			);
			get_header();
			include FICTBASE_PLUGIN_DIR . 'public/views/search-results.php';
			get_footer();
			exit;
		}

		// Tag archive virtual page — /stories/tag/{slug}/
		if ( get_query_var( 'fictbase_tag' ) ) {
			$tag = Fictbase_Tag::get_by_slug( sanitize_title( get_query_var( 'fictbase_tag' ) ) );

			// An unknown tag is a 404, not an empty archive. A soft 404 is a
			// page a crawler indexes and a reader has to read to find out is
			// empty.
			if ( ! $tag ) {
				global $wp_query;
				$wp_query->set_404();
				status_header( 404 );
				return;
			}

			$per_page = 12;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$paged = max( 1, absint( $_GET['paged'] ?? 1 ) );
			$total = Fictbase_Tag::count_stories_for_tag( (int) $tag->id );
			$pages = (int) ceil( $total / $per_page );

			// Page 4 of a two-page archive is a 404, the same as core gives
			// for an over-run archive. Page 1 of a tag whose only stories are
			// drafts is not: the tag exists, and the empty state says so.
			if ( $paged > 1 && $paged > $pages ) {
				global $wp_query;
				$wp_query->set_404();
				status_header( 404 );
				return;
			}

			$this->enqueue_assets_once();
			$stories = Fictbase_Tag::stories_for_tag( (int) $tag->id, [
				'limit'  => $per_page,
				'offset' => ( $paged - 1 ) * $per_page,
			] );
			$theme_class = $this->get_theme_class();

			/* translators: %s: the tag name */
			$this->prepare_virtual_page( sprintf( __( 'Stories tagged “%s”', 'fictbase' ), $tag->name ) );

			// Deliberately not noindex, unlike the search page above. A tag
			// archive is a finite, stable, editorially-chosen list -- there
			// are as many of them as the author made, not one per string a
			// visitor typed -- and being found for "enemies to lovers" is
			// most of the point of having tags at all.
			$this->add_meta_description( sprintf(
				/* translators: 1: number of stories, 2: the tag name */
				_n(
					'%1$d story tagged “%2$s”.',
					'%1$d stories tagged “%2$s”.',
					absint( $total ),
					'fictbase'
				),
				absint( $total ),
				$tag->name
			) );
			get_header();
			include FICTBASE_PLUGIN_DIR . 'public/views/tag-archive.php';
			get_footer();
			exit;
		}

		// Stories listing virtual page
		if ( get_query_var( 'fictbase_stories' ) ) {
			$this->enqueue_assets_once();
			$per_page = 12;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$genre  = isset( $_GET['genre']  ) ? sanitize_text_field( wp_unslash( $_GET['genre']  ) ) : '';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$status = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '';
			// Only ever filter by a status a visitor is allowed to see. Without
			// this, ?status=draft listed every unpublished story on the site.
			if ( ! in_array( $status, Fictbase_Story::public_statuses(), true ) ) {
				$status = '';
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$paged  = max( 1, absint( $_GET['paged'] ?? 1 ) );
			$offset  = ( $paged - 1 ) * $per_page;
			// statuses[] is the floor: with no status chosen the archive still
			// only ever lists publicly visible stories, never drafts.
			$public_only = [ 'genre' => $genre, 'status' => $status, 'statuses' => Fictbase_Story::public_statuses() ];
			$stories = Fictbase_Story::get_all( $public_only + [ 'limit' => $per_page, 'offset' => $offset ] );
			$total   = Fictbase_Story::get_count( $public_only );
			$genres  = Fictbase_Story::get_genres();
			$pages   = (int) ceil( $total / $per_page );
			$theme_class = $this->get_theme_class();
			$this->prepare_virtual_page( __( 'Stories', 'fictbase' ) );
			get_header();
			include FICTBASE_PLUGIN_DIR . 'public/views/stories-archive.php';
			get_footer();
			exit;
		}

		$story_slug  = get_query_var( 'fictbase_story' );
		$chapter_num = get_query_var( 'fictbase_chapter' );

		if ( ! $story_slug ) {
			return;
		}

		$story = Fictbase_Story::get_by_slug( $story_slug );
		// A draft answers 404 exactly as an unknown slug does, so the URL does
		// not reveal that an unpublished story exists at that address.
		if ( ! Fictbase_Story::is_viewable( $story ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}

		$this->enqueue_assets_once();
		// bookmark data injected by Pro plugin via filter
		$bookmark    = apply_filters( 'fictbase_story_bookmark', null, $story );
		$theme_class = $this->get_theme_class();

		if ( $chapter_num ) {
			$chapter = Fictbase_Chapter::get_by_number( $story->id, absint( $chapter_num ) );
			if ( ! $chapter || $chapter->chapter_status !== 'published' ) {
				global $wp_query;
				$wp_query->set_404();
				status_header( 404 );
				return;
			}
			Fictbase_Analytics::track_view( $chapter->id );

			// Redact here, before anything else is handed the row. From this
			// line on $chapter is the reader's copy: if the chapter is locked
			// its `content` is the teaser and the real body is out of scope
			// entirely, so no template, hook or filter below this point can
			// leak it -- including ones the Pro plugin adds.
			$chapter = Fictbase_Access::redact( $chapter, $story );

			// A page whose content depended on who was looking must never be
			// stored by a shared cache. This fires for the reader who *can*
			// read it too, because theirs is the copy a page cache would keep
			// and hand to the next anonymous visitor.
			if ( $chapter->fb_level !== Fictbase_Access::LEVEL_PUBLIC ) {
				Fictbase_Access::mark_private();
			}

			$prev = Fictbase_Chapter::get_prev( $story->id, $chapter->chapter_number );
			$next = Fictbase_Chapter::get_next( $story->id, $chapter->chapter_number );
			wp_add_inline_script( 'fictbase-reader', 'window.fbChapterMeta = ' . wp_json_encode( [
				'storyId'       => absint( $story->id ),
				'storyTitle'    => $story->title,
				'storySlug'     => $story->slug,
				'coverImageUrl' => $story->cover_image_url ?: '',
				'chapterId'     => absint( $chapter->id ),
				'chapterNumber' => absint( $chapter->chapter_number ),
				'chapterTitle'  => $chapter->title,
			] ) . ';', 'before' );

			add_filter( 'body_class', function( $classes ) {
				$classes[] = 'fictbase-reader-page';
				return $classes;
			} );
			$this->prepare_virtual_page( $chapter->title . ' — ' . $story->title );
			get_header();
			include FICTBASE_PLUGIN_DIR . 'public/views/chapter-single.php';
			get_footer();
		} else {
			$this->prepare_virtual_page( $story->title );
			get_header();
			include FICTBASE_PLUGIN_DIR . 'public/views/story-single.php';
			get_footer();
		}
		exit;
	}

	private function get_theme_class(): string {
		$settings = self::get_settings();
		return 'fb-theme-' . sanitize_html_class( $settings['theme'] );
	}

	/**
	 * Make WordPress look like it's serving a singular page before get_header().
	 * Page-builder themes (Elementor, PopularFX, Divi, etc.) check is_singular()
	 * AND get_queried_object() to resolve their global header/footer conditions.
	 * Without a real queried_object, Pagelayer skips its themed templates even
	 * when is_singular() returns true.
	 */
	private function prepare_virtual_page( string $title = '' ): void {
		global $wp_query;
		$wp_query->is_singular = true;
		$wp_query->is_page     = true;
		$wp_query->is_archive  = false;
		$wp_query->is_home     = false;
		$wp_query->is_404      = false;

		// Attach a real WP_Post so page-builders can resolve header/footer conditions.
		// Use the static front page if set, otherwise any published page.
		if ( ! $wp_query->queried_object_id ) {
			$page_id = (int) get_option( 'page_on_front' );
			if ( ! $page_id ) {
				$pages   = get_posts( [ 'post_type' => 'page', 'numberposts' => 1, 'post_status' => 'publish', 'fields' => 'ids' ] );
				$page_id = $pages ? (int) $pages[0] : 0;
			}
			if ( $page_id ) {
				$page_obj = get_post( $page_id );
				if ( $page_obj ) {
					$wp_query->queried_object    = $page_obj;
					$wp_query->queried_object_id = $page_id;
				}
			}
		}

		if ( $title !== '' ) {
			add_filter( 'document_title_parts', function( $parts ) use ( $title ) {
				$parts['title'] = $title;
				return $parts;
			} );
		}

		// One class present on all six FICTBASE page types. Themes and the Pro
		// Custom CSS panel need a single hook they can rely on; until now only
		// the chapter reader carried one, so story, list, tag, search and
		// bookmarks pages were unstyleable without targeting the borrowed page
		// id that prepare_virtual_page() attaches above. The reader keeps its
		// own more specific class as well.
		add_filter( 'body_class', function( $classes ) {
			$classes[] = 'fictbase-page';
			return $classes;
		} );

		$settings = self::get_settings();

		if ( ! empty( $settings['hide_widget_areas'] ) ) {
			// Empty every widget area, for this request only. Themes guard their
			// sidebar and footer blocks with is_active_sidebar(), which now
			// returns false, so that markup is never emitted at all. Hiding it
			// in CSS instead would leave the empty containers and their padding
			// behind, which is the usual complaint. The rest of the site keeps
			// its widgets: nothing is saved, and the filter dies with the
			// request.
			add_filter( 'sidebars_widgets', function( $widgets ) {
				foreach ( array_keys( $widgets ) as $id ) {
					// wp_inactive_widgets is the holding pen behind Appearance
					// → Widgets. Clearing it would be a real data change.
					if ( 'wp_inactive_widgets' !== $id ) {
						$widgets[ $id ] = [];
					}
				}
				return $widgets;
			}, 99 );
		}
	}

	/**
	 * Emit a meta description for a virtual page.
	 *
	 * Virtual pages are not posts, so an SEO plugin has nothing to read a
	 * description off and leaves them bare. This fills that in -- but only
	 * when no SEO plugin is running, because if one is it owns the tag and a
	 * second copy is at best ignored and at worst the one that gets used.
	 */
	private function add_meta_description( string $text ): void {
		if ( '' === $text ) {
			return;
		}

		if ( defined( 'WPSEO_VERSION' )        // Yoast
			|| defined( 'RANK_MATH_VERSION' )  // Rank Math
			|| defined( 'AIOSEO_VERSION' )     // All in One SEO
			|| defined( 'SEOPRESS_VERSION' )   // SEOPress
			|| defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
			return;
		}

		add_action( 'wp_head', function() use ( $text ) {
			echo '<meta name="description" content="'
				. esc_attr( wp_strip_all_tags( $text ) ) . '">' . "\n";
		}, 1 );
	}

	// -------------------------------------------------------------------------
	// Asset loading
	// -------------------------------------------------------------------------

	private function enqueue_assets_once() {
		if ( $this->assets_enqueued ) return;
		$settings = self::get_settings();

		wp_enqueue_style(  'fictbase-reader', FICTBASE_PLUGIN_URL . 'public/css/reader.css', [], FICTBASE_VERSION );
		wp_enqueue_script( 'fictbase-reader', FICTBASE_PLUGIN_URL . 'public/js/reader.js',  [], FICTBASE_VERSION, true );
		wp_localize_script( 'fictbase-reader', 'fictbaseData', [
			'nonce'             => wp_create_nonce( 'wp_rest' ),
			'apiUrl'            => rest_url( 'fictbase/v1' ),
			'isLoggedIn'        => is_user_logged_in(),
			'homeUrl'           => home_url(),
			'bookmarksUrl'      => home_url( '/my-bookmarks/' ),
			'fontSizeClass'     => 'fb-font-'  . sanitize_html_class( $settings['font_size'] ),
			'readingWidthClass' => 'fb-width-' . sanitize_html_class( $settings['reading_width'] ),
			'themeClass'        => 'fb-theme-' . sanitize_html_class( $settings['theme'] ),
		] );

		$theme_css = '';
		if ( $settings['theme'] === 'dark' ) {
			$theme_css = 'body{background:#111113;color:#f4f4f5;}';
		} elseif ( $settings['theme'] === 'auto' ) {
			$theme_css = '@media(prefers-color-scheme:dark){body{background:#111113;color:#f4f4f5;}}';
		}
		if ( $theme_css ) {
			wp_add_inline_style( 'fictbase-reader', $theme_css );
		}

		$this->assets_enqueued = true;
	}

	/**
	 * Public and static because the views need it too: chapter-single.php asks
	 * whether to print the author box, and a view included from a method of
	 * this class should not have to reach through $this to find out.
	 */
	public static function get_settings(): array {
		return wp_parse_args( get_option( 'fictbase_settings', [] ), [
			'font_size'         => 'medium',
			'reading_width'     => 'medium',
			'theme'             => 'light',
			// Off by default. Switching it on removes markup the theme would
			// otherwise print, so it is a deliberate choice and never something
			// a plugin update does to a live site on the owner's behalf.
			'hide_widget_areas' => false,
			// On by default, which is the behaviour every existing site already
			// has. Switching a default to false here would silently delete the
			// author box from live chapter pages on upgrade.
			'show_author_bio'   => true,
			// On by default for the same reason: Pro sites are showing the
			// email follow form today, and an update that removed it would
			// quietly close the only way a reader has to subscribe.
			'email_subscribe'   => true,
		] );
	}
}
