<?php
/**
 * Talks to the PlugYourBlog Read API (https://plugyourblog.com/developers).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PlugYourBlog_Api {

	/**
	 * @return array{ok:bool,status:int,data:mixed,error:string}
	 */
	public static function request( $method, $path, $key = null, $body = null ) {
		$key  = null === $key ? (string) PlugYourBlog_Settings::get( 'api_key' ) : $key;
		$args = array(
			'method'  => $method,
			'timeout' => 15,
			'headers' => array(
				'Authorization' => 'Bearer ' . $key,
				'Accept'        => 'application/json',
				'User-Agent'    => 'PlugYourBlog-WordPress/' . PLUGYOURBLOG_VERSION . '; ' . home_url( '/' ),
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		}
		$res = wp_remote_request( PlugYourBlog_Settings::api_base() . '/api/v1' . $path, $args );
		if ( is_wp_error( $res ) ) {
			return array( 'ok' => false, 'status' => 0, 'data' => null, 'error' => 'Could not reach PlugYourBlog: ' . $res->get_error_message() );
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		$json   = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( $status >= 200 && $status < 300 && is_array( $json ) ) {
			return array( 'ok' => true, 'status' => $status, 'data' => isset( $json['data'] ) ? $json['data'] : $json, 'error' => '' );
		}
		$msg = is_array( $json ) && isset( $json['error']['message'] ) ? (string) $json['error']['message'] : 'PlugYourBlog answered with status ' . $status . '.';
		return array( 'ok' => false, 'status' => $status, 'data' => $json, 'error' => $msg );
	}

	public static function get( $path ) {
		return self::request( 'GET', $path );
	}
}
