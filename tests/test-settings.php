<?php
/**
 * Settings tests.
 */

class Test_YTBI_Settings extends YTBI_TestCase {

	public function test_defaults_when_nothing_saved() {
		delete_option( 'ytbi_settings' );
		$this->assertSame( 24, YTBI_Settings::get( 'per_page' ) );
		$this->assertSame( 4, YTBI_Settings::get( 'max_tags' ) );
		$this->assertFalse( YTBI_Settings::get( 'import_tags' ) );
		$this->assertTrue( YTBI_Settings::get( 'import_description' ) );
		$this->assertTrue( YTBI_Settings::get( 'strip_hashtags' ) );
		$this->assertTrue( YTBI_Settings::get( 'strip_emojis' ) );
		$this->assertTrue( YTBI_Settings::get( 'strip_mentions' ) );
		$this->assertTrue( YTBI_Settings::get( 'featured_image' ) );
		$this->assertSame( 'auto', YTBI_Settings::get( 'content_format' ) );
	}

	public function test_per_page_is_clamped() {
		$this->assertSame( 1, YTBI_Settings::sanitize( array( 'per_page' => '0' ) )['per_page'] );
		$this->assertSame( 50, YTBI_Settings::sanitize( array( 'per_page' => '99' ) )['per_page'] );
	}

	public function test_empty_api_key_keeps_saved_key() {
		$this->set_settings( array( 'api_key' => 'OLDKEY' ) );
		$this->assertSame( 'OLDKEY', YTBI_Settings::sanitize( array( 'api_key' => '' ) )['api_key'] );
		$this->assertSame( 'NEWKEY', YTBI_Settings::sanitize( array( 'api_key' => ' NEWKEY ' ) )['api_key'] );
	}

	public function test_invalid_choices_fall_back_to_defaults() {
		$out = YTBI_Settings::sanitize(
			array(
				'post_status'       => 'trash',
				'content_format'    => 'markdown',
				'post_type'         => 'no_such_type',
				'category_taxonomy' => 'no_such_tax',
				'tag_taxonomy'      => 'category',
				'max_tags'          => '-3',
			)
		);
		$this->assertSame( 'draft', $out['post_status'] );
		$this->assertSame( 'auto', $out['content_format'] );
		$this->assertSame( 'post', $out['post_type'] );
		$this->assertSame( 'category', $out['category_taxonomy'] );
		$this->assertSame( 'category', $out['tag_taxonomy'] );
		$this->assertSame( 0, $out['max_tags'] );
	}

	public function test_unchecked_boxes_are_false() {
		$out = YTBI_Settings::sanitize( array() );
		$this->assertFalse( $out['import_tags'] );
		$this->assertFalse( $out['import_description'] );
		$this->assertFalse( $out['strip_hashtags'] );
		$this->assertFalse( $out['strip_emojis'] );
		$this->assertFalse( $out['strip_mentions'] );
		$this->assertFalse( $out['featured_image'] );
		$this->assertFalse( $out['store_duration'] );
		$this->assertTrue( YTBI_Settings::sanitize( array( 'import_tags' => '1' ) )['import_tags'] );
	}

	public function test_non_array_input_returns_defaults_shape() {
		$out = YTBI_Settings::sanitize( 'garbage' );
		$this->assertSame( array_keys( YTBI_Settings::defaults() ), array_keys( $out ) );
	}

	private function render_api_key_field() {
		ob_start();
		YTBI_Settings::render_field(
			array(
				'key'       => 'api_key',
				'type'      => 'api_key',
				'label_for' => 'ytbi_api_key',
			)
		);
		return ob_get_clean();
	}

	public function test_api_key_field_has_test_button_after_input() {
		$html = $this->render_api_key_field();

		$this->assertStringContainsString( '<button type="button" id="ytbi_test_key" class="button"', $html );
		$this->assertStringContainsString( 'aria-live="polite"', $html );
		$this->assertGreaterThan( strpos( $html, '<input' ), strpos( $html, '<button' ) );
	}

	public function test_settings_page_config_has_rest_root_and_no_key() {
		$this->set_settings( array( 'api_key' => 'SECRET123' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		ob_start();
		YTBI_Settings::render_page();
		$html = ob_get_clean();

		$this->assertMatchesRegularExpression( '#<script type="application/json" id="ytbi-settings-config">(.+?)</script>#s', $html );
		preg_match( '#id="ytbi-settings-config">(.+?)</script>#s', $html, $match );
		$config = json_decode( $match[1], true );
		$this->assertSame( rest_url( 'ytbi/v1/' ), $config['root'] );
		$this->assertNotEmpty( $config['nonce'] );
		$this->assertTrue( $config['hasKey'] );
		$this->assertStringNotContainsString( 'SECRET123', $html );
	}

	public function test_settings_script_loads_only_on_settings_page() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once YTBI_DIR . 'includes/class-ytbi-admin.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		YTBI_Settings::init();
		YTBI_Admin::init();
		do_action( 'admin_menu' );
		set_current_screen( 'dashboard' );

		do_action( 'admin_enqueue_scripts', 'index.php' );
		$this->assertFalse( wp_script_is( 'ytbi-settings', 'enqueued' ) );

		do_action( 'admin_enqueue_scripts', get_plugin_page_hookname( 'ytbi-settings', 'ytbi-import' ) );
		$this->assertTrue( wp_script_is( 'ytbi-settings', 'enqueued' ) );
		set_current_screen( 'front' );
	}
}
