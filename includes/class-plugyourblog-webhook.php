<?php
/**
 * Receives PlugYourBlog's signed messages at /wp-json/plugyourblog/v1/webhook.
 * Signature: X-PlugYourBlog-Signature: t=<unix>,v1=<hex HMAC-SHA256 of "<t>.<raw body>" with the secret>.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PlugYourBlog_Webhook {

	const TOLERANCE = 300; // seconds

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function url() {
		return rest_url( 'plugyourblog/v1/webhook' );
	}

	public static function routes() {
		register_rest_route(
			'plugyourblog/v1',
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'receive' ),
				'permission_callback' => '__return_true', // checked by signature below
			)
		);
	}

	/** True when the message is genuine and recent. */
	public static function verify( $raw, $header, $secret, $now = null ) {
		if ( '' === (string) $secret || '' === (string) $header ) {
			return false;
		}
		$parts = array();
		foreach ( explode( ',', (string) $header ) as $kv ) {
			$pair = explode( '=', trim( $kv ), 2 );
			if ( 2 === count( $pair ) ) {
				$parts[ $pair[0] ] = $pair[1];
			}
		}
		$t   = isset( $parts['t'] ) ? (int) $parts['t'] : 0;
		$now = null === $now ? time() : (int) $now;
		if ( ! $t || abs( $now - $t ) > self::TOLERANCE || empty( $parts['v1'] ) ) {
			return false;
		}
		$expected = hash_hmac( 'sha256', $t . '.' . $raw, (string) $secret );
		return hash_equals( $expected, (string) $parts['v1'] );
	}

	public static function receive( WP_REST_Request $req ) {
		$raw = $req->get_body();
		if ( ! self::verify( $raw, (string) $req->get_header( 'x_plugyourblog_signature' ), (string) PlugYourBlog_Settings::get( 'secret' ) ) ) {
			return new WP_REST_Response( array( 'error' => 'bad signature' ), 401 );
		}
		$msg = json_decode( $raw, true );
		if ( ! is_array( $msg ) || (string) ( isset( $msg['site_id'] ) ? $msg['site_id'] : '' ) !== (string) PlugYourBlog_Settings::get( 'site_id' ) ) {
			return new WP_REST_Response( array( 'error' => 'wrong site' ), 400 );
		}
		$event = isset( $msg['event'] ) ? (string) $msg['event'] : '';
		$post  = isset( $msg['post'] ) && is_array( $msg['post'] ) ? $msg['post'] : array();
		$done  = true;

		if ( 'post.published' === $event || 'post.updated' === $event ) {
			$done = PlugYourBlog_Sync::pull( (string) $post['slug'] );
		} elseif ( 'post.unpublished' === $event && ! empty( $post['id'] ) ) {
			PlugYourBlog_Sync::remove( (string) $post['id'], isset( $post['status'] ) && 'deleted' === $post['status'] );
		}
		PlugYourBlog_Settings::update( array( 'last_webhook' => time(), 'last_event' => $event ) );

		if ( true !== $done ) {
			PlugYourBlog_Settings::update( array( 'last_error' => (string) $done ) );
			return new WP_REST_Response( array( 'ok' => false, 'error' => $done ), 502 );
		}
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}
}
