<?php
/**
 * Keeps this site's copy of the posts in step with PlugYourBlog.
 * Instant: a signed webhook per change (class-plugyourblog-webhook.php). Backup: a full check every 15 minutes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PlugYourBlog_Sync {

	/** Most posts fetched in one run; the rest follow on the next run. */
	const BATCH = 25;

	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		add_action( PLUGYOURBLOG_CRON, array( __CLASS__, 'full_sync' ) );
	}

	public static function schedules( $s ) {
		$s['plugyourblog_15min'] = array( 'interval' => 15 * MINUTE_IN_SECONDS, 'display' => 'Every 15 minutes (PlugYourBlog)' );
		return $s;
	}

	public static function activate() {
		PlugYourBlog_Front::register_post_type();
		flush_rewrite_rules();
		if ( PlugYourBlog_Settings::connected() ) {
			self::schedule();
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( PLUGYOURBLOG_CRON );
		flush_rewrite_rules();
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( PLUGYOURBLOG_CRON ) ) {
			wp_schedule_event( time() + 60, 'plugyourblog_15min', PLUGYOURBLOG_CRON );
		}
	}

	/** The local post for a PlugYourBlog post ID (any status, including trash), or 0. */
	public static function local_id( $remote_id ) {
		$ids = get_posts(
			array(
				'post_type'   => PLUGYOURBLOG_POST_TYPE,
				'post_status' => 'any,trash',
				// One indexed lookup by our own meta key, only when a post arrives (not on page views).
				'meta_key'    => '_plugyourblog_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'  => (string) $remote_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'fields'      => 'ids',
				'numberposts' => 1,
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/** Fetch one post by slug and save it. @return true|string */
	public static function pull( $slug ) {
		$r = PlugYourBlog_Api::get( '/posts/' . rawurlencode( $slug ) );
		if ( ! $r['ok'] ) {
			return $r['error'];
		}
		return self::save( $r['data'] );
	}

	/**
	 * Create or update the local copy of one post (full API post).
	 *
	 * @param array<string,mixed> $p
	 * @return true|string
	 */
	public static function save( $p ) {
		if ( empty( $p['id'] ) || empty( $p['slug'] ) ) {
			return 'Unexpected post data.';
		}
		$id   = self::local_id( $p['id'] );
		$when = strtotime( (string) $p['published_at'] );
		$gmt  = gmdate( 'Y-m-d H:i:s', $when ? $when : time() );
		$arr  = array(
			'post_type'     => PLUGYOURBLOG_POST_TYPE,
			'post_status'   => 'publish',
			'post_title'    => sanitize_text_field( (string) $p['title'] ),
			'post_name'     => sanitize_title( (string) $p['slug'] ),
			'post_content'  => wp_kses_post( self::content( $p ) ), // remote HTML: only tags allowed in posts
			'post_excerpt'  => sanitize_textarea_field( (string) $p['excerpt'] ),
			'post_date_gmt' => $gmt,
			'post_date'     => get_date_from_gmt( $gmt ),
			'post_author'   => (int) PlugYourBlog_Settings::get( 'author_id', 0 ),
			'comment_status' => 'closed',
			'ping_status'   => 'closed',
		);
		if ( $id ) {
			$arr['ID'] = $id;
			if ( 'trash' === get_post_status( $id ) ) {
				wp_untrash_post( $id );
			}
		}

		// The body was already cleaned by PlugYourBlog; keep its markup as is (headings, tables, figures).
		$had_kses = has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $had_kses ) {
			kses_remove_filters();
		}
		$result = $id ? wp_update_post( wp_slash( $arr ), true ) : wp_insert_post( wp_slash( $arr ), true );
		if ( $had_kses ) {
			kses_init_filters();
		}
		if ( is_wp_error( $result ) ) {
			return $result->get_error_message();
		}
		$id  = (int) $result;
		$seo = isset( $p['seo'] ) && is_array( $p['seo'] ) ? $p['seo'] : array();

		update_post_meta( $id, '_plugyourblog_id', sanitize_text_field( (string) $p['id'] ) );
		update_post_meta( $id, '_plugyourblog_updated', sanitize_text_field( (string) $p['updated_at'] ) );
		update_post_meta( $id, '_plugyourblog_url', esc_url_raw( (string) $p['url'] ) );
		update_post_meta( $id, '_plugyourblog_seo', wp_slash( wp_json_encode( $seo ) ) );
		update_post_meta( $id, '_plugyourblog_jsonld', wp_slash( wp_json_encode( isset( $p['json_ld'] ) ? $p['json_ld'] : null ) ) );
		update_post_meta( $id, '_plugyourblog_author', isset( $p['author'] ) ? sanitize_text_field( (string) $p['author'] ) : '' );

		// Yoast SEO and Rank Math read their own fields: fill them so they show the right details.
		$title = isset( $seo['title'] ) ? sanitize_text_field( (string) $seo['title'] ) : '';
		$desc  = isset( $seo['description'] ) ? sanitize_text_field( (string) $seo['description'] ) : '';
		$canon = isset( $seo['canonical_url'] ) ? esc_url_raw( (string) $seo['canonical_url'] ) : '';
		$noidx = ! empty( $seo['noindex'] );
		update_post_meta( $id, '_yoast_wpseo_title', $title );
		update_post_meta( $id, '_yoast_wpseo_metadesc', $desc );
		update_post_meta( $id, '_yoast_wpseo_canonical', $canon );
		update_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', $noidx ? '1' : '' );
		update_post_meta( $id, 'rank_math_title', $title );
		update_post_meta( $id, 'rank_math_description', $desc );
		update_post_meta( $id, 'rank_math_canonical_url', $canon );
		update_post_meta( $id, 'rank_math_robots', $noidx ? array( 'noindex' ) : array( 'index' ) );

		// Category and tags, as in PlugYourBlog (created in WordPress if new).
		$cat = isset( $p['category'] ) ? sanitize_text_field( (string) $p['category'] ) : '';
		if ( '' !== $cat ) {
			$term = term_exists( $cat, 'category' );
			if ( ! $term ) {
				$term = wp_insert_term( $cat, 'category' );
			}
			if ( ! is_wp_error( $term ) ) {
				wp_set_post_terms( $id, array( (int) $term['term_id'] ), 'category' );
			}
		} else {
			wp_set_post_terms( $id, array(), 'category' );
		}
		$tags = isset( $p['tags'] ) && is_array( $p['tags'] ) ? array_map( 'sanitize_text_field', array_map( 'strval', $p['tags'] ) ) : array();
		wp_set_post_terms( $id, $tags, 'post_tag' );

		self::featured_image( $id, isset( $p['image'] ) && is_array( $p['image'] ) ? $p['image'] : null );
		return true;
	}

	/** Removes a post that is no longer published (to the bin, so it can be restored). */
	public static function remove( $remote_id, $delete_for_good = false ) {
		$id = self::local_id( $remote_id );
		if ( ! $id ) {
			return;
		}
		if ( $delete_for_good ) {
			wp_delete_post( $id, true );
		} else {
			wp_trash_post( $id );
		}
	}

	/** Copy the featured image into the Media Library (only when it changed). */
	private static function featured_image( $id, $image ) {
		$url = $image && ! empty( $image['url'] ) ? esc_url_raw( (string) $image['url'] ) : '';
		if ( get_post_meta( $id, '_plugyourblog_image', true ) === $url ) {
			return;
		}
		if ( '' === $url ) {
			delete_post_thumbnail( $id );
			update_post_meta( $id, '_plugyourblog_image', '' );
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$alt    = isset( $image['alt'] ) ? (string) $image['alt'] : '';
		$att_id = media_sideload_image( $url, $id, $alt, 'id' );
		if ( is_wp_error( $att_id ) ) {
			return; // try again on the next change; the post itself is fine
		}
		update_post_meta( (int) $att_id, '_wp_attachment_image_alt', $alt );
		set_post_thumbnail( $id, (int) $att_id );
		update_post_meta( $id, '_plugyourblog_image', $url );
	}

	/** The article: summary, body, FAQ, sources and call to action, in plain, theme-friendly HTML. */
	public static function content( $p ) {
		$out  = '';
		$tldr = isset( $p['tldr'] ) && is_array( $p['tldr'] ) ? array_filter( array_map( 'strval', $p['tldr'] ) ) : array();
		if ( $tldr ) {
			$out .= '<div class="plugyourblog-tldr"><p class="plugyourblog-tldr-title"><strong>Key points</strong></p><ul>';
			foreach ( $tldr as $t ) {
				$out .= '<li>' . esc_html( $t ) . '</li>';
			}
			$out .= '</ul></div>' . "\n";
		}
		$out .= (string) $p['html'] . "\n";
		$faq  = isset( $p['faq'] ) && is_array( $p['faq'] ) ? $p['faq'] : array();
		if ( $faq ) {
			$out .= '<section class="plugyourblog-faq"><h2>Frequently asked questions</h2>';
			foreach ( $faq as $f ) {
				$out .= '<details><summary>' . esc_html( (string) $f['question'] ) . '</summary><p>' . esc_html( (string) $f['answer'] ) . '</p></details>';
			}
			$out .= '</section>' . "\n";
		}
		$src = isset( $p['sources'] ) && is_array( $p['sources'] ) ? $p['sources'] : array();
		if ( $src ) {
			$out .= '<section class="plugyourblog-sources"><h2>Sources</h2><ol>';
			foreach ( $src as $s ) {
				$label = '' !== (string) $s['label'] ? (string) $s['label'] : (string) $s['url'];
				$out  .= '<li><a href="' . esc_url( (string) $s['url'] ) . '" rel="nofollow noopener" target="_blank">' . esc_html( $label ) . '</a></li>';
			}
			$out .= '</ol></section>' . "\n";
		}
		if ( ! empty( $p['cta']['url'] ) && ! empty( $p['cta']['text'] ) ) {
			$out .= '<p class="plugyourblog-cta"><a class="plugyourblog-cta-button" href="' . esc_url( (string) $p['cta']['url'] ) . '">' . esc_html( (string) $p['cta']['text'] ) . '</a></p>';
		}
		return $out;
	}

	/** Compare everything with PlugYourBlog and fix differences. @return true|string */
	public static function full_sync() {
		if ( ! PlugYourBlog_Settings::connected() ) {
			return 'Not connected.';
		}
		$site = PlugYourBlog_Api::get( '/site' );
		if ( ! $site['ok'] ) {
			PlugYourBlog_Settings::update( array( 'last_error' => $site['error'], 'last_check' => time() ) );
			return $site['error'];
		}
		self::apply_site( $site['data'] );

		$remote = array();
		for ( $page = 1; $page <= 200; $page++ ) {
			$r = PlugYourBlog_Api::get( '/posts?limit=50&page=' . $page );
			if ( ! $r['ok'] ) {
				PlugYourBlog_Settings::update( array( 'last_error' => $r['error'], 'last_check' => time() ) );
				return $r['error'];
			}
			$list = isset( $r['data'] ) && is_array( $r['data'] ) ? $r['data'] : array();
			foreach ( $list as $s ) {
				$remote[ (string) $s['id'] ] = $s;
			}
			if ( empty( $r['data'] ) || count( $list ) < 50 ) {
				break;
			}
		}

		$fetched = 0;
		$errors  = array();
		foreach ( $remote as $rid => $s ) {
			$id = self::local_id( $rid );
			if ( $id && 'publish' === get_post_status( $id ) && get_post_meta( $id, '_plugyourblog_updated', true ) === (string) $s['updated_at'] ) {
				continue;
			}
			if ( $fetched >= self::BATCH ) {
				break; // the rest on the next run
			}
			$fetched++;
			$ok = self::pull( (string) $s['slug'] );
			if ( true !== $ok ) {
				$errors[] = $s['slug'] . ': ' . $ok;
			}
		}

		// Posts that are no longer published on PlugYourBlog.
		$local = get_posts( array( 'post_type' => PLUGYOURBLOG_POST_TYPE, 'post_status' => 'publish', 'fields' => 'ids', 'numberposts' => -1 ) );
		foreach ( $local as $id ) {
			$rid = (string) get_post_meta( $id, '_plugyourblog_id', true );
			if ( '' !== $rid && ! isset( $remote[ $rid ] ) ) {
				wp_trash_post( $id );
			}
		}

		PlugYourBlog_Settings::update(
			array(
				'last_sync'  => time(),
				'last_check' => time(),
				'last_error' => $errors ? implode( "\n", array_slice( $errors, 0, 3 ) ) : '',
			)
		);
		return true;
	}

	/** Keep the site details (and blog path) current; move the blog if its path changed. */
	public static function apply_site( $d ) {
		if ( ! is_array( $d ) ) {
			return;
		}
		$old = (string) PlugYourBlog_Settings::get( 'blog_path' );
		$new = isset( $d['blog_path'] ) && '' !== (string) $d['blog_path'] ? (string) $d['blog_path'] : $old;
		// A new blog address that this site already uses for its own content: keep the old one.
		if ( $new !== $old && '' !== $old ) {
			$clash = PlugYourBlog_Front::clash( $new );
			if ( '' !== $clash ) {
				PlugYourBlog_Settings::update( array( 'last_error' => sprintf( 'The new blog address %1$s is already used by %2$s, so your blog stays at %3$s. Choose another address in PlugYourBlog.', $new, $clash, $old ) ) );
				$new = $old;
			}
		}
		PlugYourBlog_Settings::update(
			array(
				'site_name' => isset( $d['name'] ) ? (string) $d['name'] : '',
				'blog_url'  => isset( $d['blog_url'] ) ? (string) $d['blog_url'] : '',
				'blog_path' => $new,
			)
		);
		if ( $new !== $old ) {
			PlugYourBlog_Settings::update( array( 'flush' => 1 ) );
		}
	}
}
