<?php
/**
 * REST route tests.
 */

class Test_YTBI_REST extends YTBI_TestCase {

	/**
	 * REST server.
	 */
	private $server;

	public function set_up() {
		parent::set_up();
		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init', $wp_rest_server );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->set_settings(
			array(
				'api_key'        => 'SECRET123',
				'featured_image' => false,
			)
		);
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;
		parent::tear_down();
	}

	private function call( $method, $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/ytbi/v1/' . $route );
		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_body_params( $params );
		}
		return $this->server->dispatch( $request );
	}

	public function test_routes_are_registered() {
		$routes = $this->server->get_routes();
		$this->assertArrayHasKey( '/ytbi/v1/bootstrap', $routes );
		$this->assertArrayHasKey( '/ytbi/v1/search', $routes );
		$this->assertArrayHasKey( '/ytbi/v1/import', $routes );
		$this->assertArrayHasKey( '/ytbi/v1/test-key', $routes );
	}

	public function test_editor_is_forbidden() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( 403, $this->call( 'GET', 'bootstrap' )->get_status() );
		$this->assertSame( 403, $this->call( 'GET', 'search', array( 'q' => 'cats' ) )->get_status() );
		$this->assertSame( 403, $this->call( 'POST', 'import', array( 'video_id' => 'dQw4w9WgXcQ' ) )->get_status() );
		$this->assertSame( 403, $this->call( 'POST', 'test-key', array( 'api_key' => 'TYPED' ) )->get_status() );
		$this->assertCount( 0, $this->requests );
	}

	public function test_logged_out_is_unauthorized() {
		wp_set_current_user( 0 );

		$this->assertSame( 401, $this->call( 'GET', 'bootstrap' )->get_status() );
	}

	public function test_bootstrap_lists_categories_and_hides_key() {
		self::factory()->category->create( array( 'name' => 'Music' ) );

		$response = $this->call( 'GET', 'bootstrap' );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertContains( 'Music', wp_list_pluck( $data['categories'], 'name' ) );
		$this->assertTrue( $data['has_api_key'] );
		$this->assertFalse( $data['import_tags'] );
		$this->assertTrue( $data['import_description'] );
		$this->assertSame( 4, $data['max_tags'] );
		$this->assertSame( 'draft', $data['post_status'] );
		$this->assertSame( array( 'draft', 'publish', 'pending', 'private' ), wp_list_pluck( $data['statuses'], 'value' ) );
		$this->assertStringNotContainsString( 'SECRET123', wp_json_encode( $data ) );
	}

	public function test_bootstrap_category_list_is_capped() {
		self::factory()->category->create_many( 3 );
		add_filter(
			'ytbi_category_limit',
			function () {
				return 2;
			}
		);

		$data = $this->call( 'GET', 'bootstrap' )->get_data();

		$this->assertCount( 2, $data['categories'] );
	}

	public function test_textdomain_loads_only_for_plugin_routes() {
		global $wp_textdomain_registry;
		$paths = new ReflectionProperty( $wp_textdomain_registry, 'custom_paths' );
		$paths->setAccessible( true );
		$current = $paths->getValue( $wp_textdomain_registry );
		unset( $current['ytbi'] );
		$paths->setValue( $wp_textdomain_registry, $current );

		do_action( 'rest_api_init', $this->server );
		$this->server->dispatch( new WP_REST_Request( 'GET', '/' ) );
		$this->assertArrayNotHasKey( 'ytbi', $paths->getValue( $wp_textdomain_registry ) );

		$this->call( 'GET', 'bootstrap' );
		$this->assertArrayHasKey( 'ytbi', $paths->getValue( $wp_textdomain_registry ) );
	}

	public function test_search_without_key_is_400() {
		$this->set_settings( array( 'api_key' => '' ) );

		$response = $this->call( 'GET', 'search', array( 'q' => 'cats' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'ytbi_no_key', $response->get_data()['code'] );
		$this->assertStringContainsString( 'YT Importer', $response->get_data()['message'] );
	}

	public function test_search_requires_q() {
		$this->assertSame( 400, $this->call( 'GET', 'search' )->get_status() );
	}

	public function test_search_rejects_unknown_type() {
		$this->assertSame( 400, $this->call( 'GET', 'search', array( 'q' => 'cats', 'type' => 'user' ) )->get_status() );
	}

	public function test_search_marks_imported_videos() {
		$this->route( 'v3/search?', $this->fixture( 'search-keyword' ) );
		$this->route( 'v3/videos?', $this->fixture( 'videos' ) );
		$imported = ( new YTBI_Importer( new YTBI_YouTube( 'SECRET123' ) ) )->import( 'abcdefghijk' );

		$response = $this->call( 'GET', 'search', array( 'q' => 'cats' ) );
		$videos   = $response->get_data()['videos'];

		$this->assertSame( 200, $response->get_status() );
		$this->assertFalse( $videos[0]['imported'] );
		$this->assertNull( $videos[0]['post_id'] );
		$this->assertTrue( $videos[1]['imported'] );
		$this->assertSame( $imported['post_id'], $videos[1]['post_id'] );
		$this->assertNotEmpty( $videos[1]['edit_url'] );
		$this->assertSame( 'NEXT1', $response->get_data()['next_page_token'] );
	}

	public function test_search_returns_cleaned_titles() {
		$videos = $this->fixture( 'videos' );
		$videos['items'][0]['snippet']['title'] = 'Muffins 😍 by @baker #shorts';
		$this->route( 'v3/search?', $this->fixture( 'search-keyword' ) );
		$this->route( 'v3/videos?', $videos );

		$data = $this->call( 'GET', 'search', array( 'q' => 'cats' ) )->get_data();

		$this->assertSame( 'Muffins', $data['videos'][0]['title'] );
	}

	public function test_search_route_has_no_dimension_or_license_args() {
		$args = $this->server->get_routes()['/ytbi/v1/search'][0]['args'];

		$this->assertArrayNotHasKey( 'dimension', $args );
		$this->assertArrayNotHasKey( 'license', $args );
		$this->assertArrayNotHasKey( 'definition', $args );
	}

	public function test_search_passes_upstream_error_status() {
		$this->route( 'v3/search?', $this->fixture( 'error-quota' ), 403 );

		$response = $this->call( 'GET', 'search', array( 'q' => 'cats' ) );

		$this->assertSame( 502, $response->get_status() );
		$this->assertSame( 'ytbi_quota', $response->get_data()['code'] );
	}

	public function test_import_rejects_invalid_video_id() {
		$this->assertSame( 400, $this->call( 'POST', 'import', array( 'video_id' => 'bad' ) )->get_status() );
		$this->assertSame( 400, $this->call( 'POST', 'import', array( 'video_id' => 'dQw4w9WgXc"' ) )->get_status() );
	}

	public function test_import_rejects_unknown_category() {
		$response = $this->call(
			'POST',
			'import',
			array(
				'video_id' => 'dQw4w9WgXcQ',
				'category' => 999999,
			)
		);

		$this->assertSame( 400, $response->get_status() );
	}

	public function test_import_rejects_unknown_status() {
		$response = $this->call(
			'POST',
			'import',
			array(
				'video_id' => 'dQw4w9WgXcQ',
				'status'   => 'trash',
			)
		);

		$this->assertSame( 400, $response->get_status() );
	}

	public function test_import_success() {
		$this->route( 'v3/videos?', $this->fixture( 'videos' ) );
		$cat = self::factory()->category->create( array( 'name' => 'Music' ) );

		$response = $this->call(
			'POST',
			'import',
			array(
				'video_id' => 'dQw4w9WgXcQ',
				'title'    => 'Edited',
				'category' => $cat,
				'status'   => 'publish',
			)
		);
		$data = $response->get_data();

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( 'Edited', get_post( $data['post_id'] )->post_title );
		$this->assertSame( array( $cat ), wp_get_post_categories( $data['post_id'] ) );
		$this->assertSame( array(), $data['warnings'] );
	}

	public function test_import_duplicate_returns_409_with_edit_url() {
		$this->route( 'v3/videos?', $this->fixture( 'videos' ) );
		$first = $this->call( 'POST', 'import', array( 'video_id' => 'dQw4w9WgXcQ' ) )->get_data();

		$response = $this->call( 'POST', 'import', array( 'video_id' => 'dQw4w9WgXcQ' ) );
		$data     = $response->get_data();

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( $first['post_id'], $data['data']['post_id'] );
		$this->assertNotEmpty( $data['data']['edit_url'] );
	}

	public function test_test_key_uses_typed_key() {
		$this->route( 'v3/videos?', array( 'items' => array() ) );

		$response = $this->call( 'POST', 'test-key', array( 'api_key' => ' TYPED456 ' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'valid' => true, 'source' => 'typed' ), $response->get_data() );
		$this->assertStringContainsString( 'key=TYPED456', $this->requests[0] );
	}

	public function test_test_key_falls_back_to_saved_key() {
		$this->route( 'v3/videos?', array( 'items' => array() ) );

		$response = $this->call( 'POST', 'test-key', array( 'api_key' => '' ) );

		$this->assertSame( 'saved', $response->get_data()['source'] );
		$this->assertStringContainsString( 'key=SECRET123', $this->requests[0] );
	}

	public function test_test_key_without_any_key_is_400() {
		$this->set_settings( array( 'api_key' => '' ) );

		$response = $this->call( 'POST', 'test-key' );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'ytbi_no_key', $response->get_data()['code'] );
		$this->assertCount( 0, $this->requests );
	}

	public function test_test_key_reports_rejected_key() {
		$this->route( 'v3/videos?', $this->fixture( 'error-key' ), 400 );

		$response = $this->call( 'POST', 'test-key', array( 'api_key' => 'BADKEY' ) );

		$this->assertSame( 502, $response->get_status() );
		$this->assertSame( 'ytbi_bad_key', $response->get_data()['code'] );
		$this->assertStringNotContainsString( 'BADKEY', wp_json_encode( $response->get_data() ) );
	}

	public function test_test_key_treats_quota_error_as_valid_with_warning() {
		$this->route( 'v3/videos?', $this->fixture( 'error-quota' ), 403 );

		$data = $this->call( 'POST', 'test-key', array( 'api_key' => 'TYPED456' ) )->get_data();

		$this->assertTrue( $data['valid'] );
		$this->assertSame( 'typed', $data['source'] );
		$this->assertStringContainsString( 'quota', $data['warning'] );
	}

	public function test_test_key_does_not_save_typed_key() {
		$this->route( 'v3/videos?', array( 'items' => array() ) );

		$this->call( 'POST', 'test-key', array( 'api_key' => 'TYPED456' ) );

		$this->assertSame( 'SECRET123', YTBI_Settings::get( 'api_key' ) );
	}
}
