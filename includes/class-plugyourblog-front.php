<?php
/**
 * The blog on the website: posts at <your site>/<blog path>/<post>, the list at <blog path>/,
 * the connection check address, and SEO tags (only when Yoast SEO / Rank Math aren't installed).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PlugYourBlog_Front {

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
		add_action( 'parse_request', array( __CLASS__, 'health' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'title' ), 20 );
		add_filter( 'get_canonical_url', array( __CLASS__, 'canonical' ), 10, 2 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ) );
		add_filter( 'post_type_link', array( __CLASS__, 'permalink' ), 10, 2 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'redirect' ), 10, 2 );
		add_filter( 'the_author', array( __CLASS__, 'author' ) );
		add_filter( 'get_the_author_display_name', array( __CLASS__, 'author' ) );
		add_filter( 'author_link', array( __CLASS__, 'author_link' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'include_in_archives' ) );
	}

	/** Category and tag pages list blog posts from PlugYourBlog too. */
	public static function include_in_archives( $q ) {
		if ( is_admin() || ! $q->is_main_query() || ! ( $q->is_category() || $q->is_tag() ) ) {
			return;
		}
		$types = (array) ( $q->get( 'post_type' ) ? $q->get( 'post_type' ) : 'post' );
		if ( ! in_array( PLUGYOURBLOG_POST_TYPE, $types, true ) ) {
			$types[] = PLUGYOURBLOG_POST_TYPE;
		}
		$q->set( 'post_type', $types );
	}

	public static function author_link( $link ) {
		$post = get_post();
		return $post && PLUGYOURBLOG_POST_TYPE === $post->post_type ? get_post_type_archive_link( PLUGYOURBLOG_POST_TYPE ) : $link;
	}

	/** The writer named in PlugYourBlog (or the business name), not the WordPress user who connected. */
	public static function author( $name ) {
		$post = get_post();
		if ( ! $post || PLUGYOURBLOG_POST_TYPE !== $post->post_type ) {
			return $name;
		}
		$a = (string) get_post_meta( $post->ID, '_plugyourblog_author', true );
		return '' !== $a ? $a : (string) PlugYourBlog_Settings::get( 'site_name', $name );
	}

	/** One address per post: /blog/post (the "/blog/post/" form redirects there). */
	public static function redirect( $redirect, $requested ) {
		if ( ! is_singular( PLUGYOURBLOG_POST_TYPE ) || ! get_option( 'permalink_structure' ) ) {
			return $redirect;
		}
		$target = get_permalink( get_queried_object_id() );
		$parts  = explode( '?', (string) $requested, 2 );
		if ( untrailingslashit( $parts[0] ) !== untrailingslashit( $target ) ) {
			return $redirect; // e.g. an old address: let WordPress handle it
		}
		return $parts[0] === $target ? false : $target . ( isset( $parts[1] ) ? '?' . $parts[1] : '' );
	}

	/** Post addresses exactly as in PlugYourBlog (no trailing slash), so links, sitemaps and canonicals agree. */
	public static function permalink( $url, $post ) {
		return PLUGYOURBLOG_POST_TYPE === $post->post_type && get_option( 'permalink_structure' ) ? untrailingslashit( $url ) : $url;
	}

	public static function register_post_type() {
		$slug = PlugYourBlog_Settings::blog_slug();
		$live = PlugYourBlog_Settings::has_address();
		register_post_type(
			PLUGYOURBLOG_POST_TYPE,
			array(
				'labels'              => array(
					'name'          => 'Blog',
					'singular_name' => 'Blog post',
					'menu_name'     => 'PlugYourBlog',
					'all_items'     => 'Posts from PlugYourBlog',
					'edit_item'     => 'Post from PlugYourBlog',
				),
				'description'         => 'Posts published from PlugYourBlog.',
				'public'              => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_rest'        => false,
				'menu_icon'           => 'dashicons-welcome-write-blog',
				// No address until connected, so activating the plugin never covers an existing page.
				'has_archive'         => $live ? $slug : false,
				'rewrite'             => $live ? array( 'slug' => $slug, 'with_front' => false, 'feeds' => true ) : false,
				'supports'            => array( 'title', 'editor', 'excerpt', 'thumbnail', 'author' ),
				'taxonomies'          => array( 'category', 'post_tag' ),
				// Posts are written in PlugYourBlog; editing them here would be overwritten.
				'capability_type'     => 'post',
				'capabilities'        => array( 'create_posts' => 'do_not_allow' ),
				'map_meta_cap'        => true,
				'exclude_from_search' => false,
			)
		);
	}

	/**
	 * What on this WordPress site already uses an address, or '' if it's free. PlugYourBlog never
	 * takes an address that shows the owner's own content (a page, the Posts page, their posts).
	 */
	public static function clash( $slug ) {
		$slug = trim( (string) $slug, '/' );
		if ( '' === $slug ) {
			return '';
		}
		$page = get_page_by_path( $slug );
		if ( $page && 'trash' !== $page->post_status ) {
			return sprintf( 'your page "%s"', $page->post_title );
		}
		$posts_page = (int) get_option( 'page_for_posts' );
		if ( $posts_page && get_page_uri( $posts_page ) === $slug ) {
			return 'your Posts page';
		}
		$structure = trim( (string) get_option( 'permalink_structure' ), '/' );
		if ( '' !== $structure && 0 === strpos( $structure . '/', $slug . '/' ) ) {
			return 'your post addresses (Settings → Permalinks)';
		}
		foreach ( array( 'category_base', 'tag_base' ) as $base ) {
			if ( trim( (string) get_option( $base ), '/' ) === $slug ) {
				return 'category or tag addresses (Settings → Permalinks)';
			}
		}
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( PLUGYOURBLOG_POST_TYPE === $type->name ) {
				continue;
			}
			$archive = is_string( $type->has_archive ) ? trim( $type->has_archive, '/' ) : '';
			$rewrite = is_array( $type->rewrite ) && isset( $type->rewrite['slug'] ) ? trim( (string) $type->rewrite['slug'], '/' ) : '';
			if ( $slug === $archive || $slug === $rewrite ) {
				return sprintf( 'the "%s" section', $type->labels->name );
			}
		}
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $tax ) {
			$rewrite = is_array( $tax->rewrite ) && isset( $tax->rewrite['slug'] ) ? trim( (string) $tax->rewrite['slug'], '/' ) : '';
			if ( $slug === $rewrite ) {
				return sprintf( 'the "%s" addresses', $tax->labels->name );
			}
		}
		return '';
	}

	public static function maybe_flush() {
		if ( PlugYourBlog_Settings::get( 'flush' ) ) {
			flush_rewrite_rules( false );
			PlugYourBlog_Settings::update( array( 'flush' => 0 ) );
		}
	}

	/** <blog path>/plugyourblog-health answers PlugYourBlog's "Check connection". */
	public static function health( $wp ) {
		$home = wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home = trim( (string) $home, '/' );
		$want = trim( ( '' !== $home ? $home . '/' : '' ) . PlugYourBlog_Settings::blog_slug() . '/plugyourblog-health', '/' );
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( $path !== $want || ! PlugYourBlog_Settings::connected() ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex' );
		wp_send_json(
			array(
				'service' => 'plugyourblog',
				'siteId'  => (string) PlugYourBlog_Settings::get( 'site_id' ),
				'via'     => 'wordpress',
				'version' => PLUGYOURBLOG_VERSION,
			)
		);
	}

	public static function styles() {
		if ( is_singular( PLUGYOURBLOG_POST_TYPE ) ) {
			wp_enqueue_style( 'plugyourblog', plugins_url( 'assets/plugyourblog.css', PLUGYOURBLOG_FILE ), array(), PLUGYOURBLOG_VERSION );
		}
	}

	private static function seo_plugin_active() {
		return defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' ) || defined( 'AIOSEO_VERSION' ) || defined( 'SEOPRESS_VERSION' );
	}

	/** @return array<string,mixed> */
	private static function seo( $id ) {
		$s = json_decode( (string) get_post_meta( $id, '_plugyourblog_seo', true ), true );
		return is_array( $s ) ? $s : array();
	}

	public static function title( $title ) {
		if ( is_singular( PLUGYOURBLOG_POST_TYPE ) && ! self::seo_plugin_active() ) {
			$s = self::seo( get_queried_object_id() );
			if ( ! empty( $s['title'] ) ) {
				return (string) $s['title'];
			}
		}
		return $title;
	}

	public static function canonical( $url, $post ) {
		if ( $post && PLUGYOURBLOG_POST_TYPE === $post->post_type ) {
			$s = self::seo( $post->ID );
			if ( ! empty( $s['canonical_url'] ) && untrailingslashit( (string) $s['canonical_url'] ) !== untrailingslashit( (string) get_post_meta( $post->ID, '_plugyourblog_url', true ) ) ) {
				return esc_url_raw( (string) $s['canonical_url'] ); // a custom canonical set in PlugYourBlog
			}
		}
		return $url;
	}

	public static function robots( $robots ) {
		if ( is_singular( PLUGYOURBLOG_POST_TYPE ) && ! self::seo_plugin_active() ) {
			$s = self::seo( get_queried_object_id() );
			if ( ! empty( $s['noindex'] ) ) {
				$robots['noindex'] = true;
			} else {
				$robots['max-image-preview'] = 'large';
			}
		}
		return $robots;
	}

	public static function head() {
		if ( ! is_singular( PLUGYOURBLOG_POST_TYPE ) || self::seo_plugin_active() ) {
			return; // Yoast SEO / Rank Math print these from the fields we fill in
		}
		$id   = get_queried_object_id();
		$s    = self::seo( $id );
		$desc = isset( $s['description'] ) ? (string) $s['description'] : '';
		if ( '' !== $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n";
		}
		echo '<meta property="og:type" content="article">' . "\n";
		echo '<meta property="og:title" content="' . esc_attr( ! empty( $s['title'] ) ? (string) $s['title'] : get_the_title( $id ) ) . '">' . "\n";
		echo '<meta property="og:url" content="' . esc_url( get_permalink( $id ) ) . '">' . "\n";
		if ( '' !== $desc ) {
			echo '<meta property="og:description" content="' . esc_attr( $desc ) . '">' . "\n";
		}
		$img = get_the_post_thumbnail_url( $id, 'large' );
		if ( $img ) {
			echo '<meta property="og:image" content="' . esc_url( $img ) . '">' . "\n";
			echo '<meta name="twitter:card" content="summary_large_image">' . "\n";
		}
		$ld = get_post_meta( $id, '_plugyourblog_jsonld', true );
		if ( $ld && 'null' !== $ld ) {
			// JSON from PlugYourBlog, re-encoded so it can't break out of the script tag.
			$data = json_decode( (string) $ld, true );
			if ( is_array( $data ) ) {
				echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . "\n";
			}
		}
	}
}
