<?php
/**
 * Stored settings (one option). The API key and webhook secret never leave this site except to
 * PlugYourBlog itself.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PlugYourBlog_Settings {

	/** @return array<string,mixed> */
	public static function all() {
		$o = get_option( PLUGYOURBLOG_OPTION, array() );
		return is_array( $o ) ? $o : array();
	}

	/** @return mixed */
	public static function get( $key, $fallback = '' ) {
		$o = self::all();
		return array_key_exists( $key, $o ) ? $o[ $key ] : $fallback;
	}

	public static function update( array $values ) {
		update_option( PLUGYOURBLOG_OPTION, array_merge( self::all(), $values ), false );
	}

	public static function connected() {
		return '' !== self::get( 'api_key' ) && '' !== self::get( 'site_id' );
	}

	/** True once a connect succeeded: only then does the blog take its address on this site. */
	public static function has_address() {
		return '' !== trim( (string) self::get( 'blog_path' ), '/' );
	}

	/** "guides" or "resources/blog": the blog's path without slashes. */
	public static function blog_slug() {
		$p = trim( (string) self::get( 'blog_path', '/blog' ), '/' );
		return '' === $p ? 'blog' : $p;
	}

	/** PlugYourBlog's address. Override for testing: define( 'PLUGYOURBLOG_API', 'http://localhost:5174' ); */
	public static function api_base() {
		$base = defined( 'PLUGYOURBLOG_API' ) ? PLUGYOURBLOG_API : 'https://plugyourblog.com';
		return untrailingslashit( (string) apply_filters( 'plugyourblog_api_base', $base ) );
	}
}
