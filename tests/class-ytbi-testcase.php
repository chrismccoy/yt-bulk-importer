<?php
/**
 * Base test case with a fake HTTP layer.
 */

/**
 * Intercepts every outgoing HTTP request and answers from registered routes.
 */
abstract class YTBI_TestCase extends WP_UnitTestCase {

	/**
	 * URLs requested during the test, in order.
	 */
	protected $requests = array();

	/**
	 * Request args by URL (last request wins).
	 */
	protected $request_args = array();

	/**
	 * Needle => array( code, body ).
	 */
	protected $routes = array();

	public function set_up() {
		parent::set_up();
		YTBI_Settings::flush();
		$this->requests     = array();
		$this->request_args = array();
		$this->routes       = array();
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );
	}

	public function tear_down() {
		remove_filter( 'pre_http_request', array( $this, 'fake_http' ), 10 );
		parent::tear_down();
	}

	/**
	 * Register a fake response. The first needle found in the URL wins.
	 */
	protected function route( $needle, $body, $code = 200 ) {
		$this->routes[ $needle ] = array( $code, $body );
	}

	/**
	 * `pre_http_request` callback.
	 */
	public function fake_http( $pre, $args, $url ) {
		$this->requests[]           = $url;
		$this->request_args[ $url ] = $args;

		foreach ( $this->routes as $needle => $route ) {
			if ( false === strpos( $url, $needle ) ) {
				continue;
			}
			$body = is_string( $route[1] ) ? $route[1] : wp_json_encode( $route[1] );
			if ( ! empty( $args['stream'] ) && ! empty( $args['filename'] ) ) {
				file_put_contents( $args['filename'], $body );
			}
			return array(
				'headers'  => array(),
				'body'     => $body,
				'response' => array(
					'code'    => $route[0],
					'message' => '',
				),
				'cookies'  => array(),
				'filename' => isset( $args['filename'] ) ? $args['filename'] : null,
			);
		}

		return new WP_Error( 'http_request_failed', 'Unmocked URL: ' . $url );
	}

	/**
	 * Load a JSON fixture.
	 */
	protected function fixture( $name ) {
		return json_decode( file_get_contents( __DIR__ . '/fixtures/' . $name . '.json' ), true );
	}

	/**
	 * Store plugin settings merged over defaults.
	 */
	protected function set_settings( array $values ) {
		update_option( 'ytbi_settings', array_merge( YTBI_Settings::defaults(), $values ) );
	}

	/**
	 * Drop cached search pages (15-minute transients).
	 */
	protected function clear_search_cache() {
		global $wpdb;
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%ytbi\\_s\\_%'" );
		wp_cache_flush();
	}

	/**
	 * How many requested URLs contain a substring.
	 */
	protected function count_requests( $needle ) {
		return count(
			array_filter(
				$this->requests,
				function ( $url ) use ( $needle ) {
					return false !== strpos( $url, $needle );
				}
			)
		);
	}

	/**
	 * Bytes of a valid 2x2 JPEG.
	 */
	protected function tiny_jpeg() {
		$image = imagecreatetruecolor( 2, 2 );
		ob_start();
		imagejpeg( $image );
		return ob_get_clean();
	}
}
