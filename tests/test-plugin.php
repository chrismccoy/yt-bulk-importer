<?php
/**
 * Plugin level tests.
 */

class Test_YTBI_Plugin extends YTBI_TestCase {

	public function test_plugin_is_loaded() {
		$this->assertSame( '1.0.0', YTBI_VERSION );
		$this->assertTrue( function_exists( 'ytbi_log' ) );
	}

	public function test_no_front_end_hooks() {
		global $wp_filter;

		foreach ( array( 'the_content', 'wp_head', 'wp_footer', 'wp_enqueue_scripts', 'template_redirect' ) as $hook ) {
			if ( empty( $wp_filter[ $hook ] ) ) {
				continue;
			}
			foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$fn   = $callback['function'];
					$name = '';
					if ( is_string( $fn ) ) {
						$name = $fn;
					} elseif ( is_array( $fn ) ) {
						$name = is_object( $fn[0] ) ? get_class( $fn[0] ) : (string) $fn[0];
					}
					$this->assertStringNotContainsStringIgnoringCase( 'ytbi', $name, "{$hook} has a plugin callback" );
				}
			}
		}
	}
}
