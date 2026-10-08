<?php
/**
 * Admin menu tests.
 */

class Test_YTBI_Admin extends YTBI_TestCase {

	public function test_top_level_menu_holds_import_then_settings() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once YTBI_DIR . 'includes/class-ytbi-admin.php';
		global $menu, $submenu;
		$menu    = array();
		$submenu = array();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		YTBI_Settings::init();
		YTBI_Admin::init();
		do_action( 'admin_menu' );

		$this->assertContains( 'ytbi-import', wp_list_pluck( $menu, 2 ) );
		$this->assertSame( array( 'ytbi-import', 'edit.php?post_type=post&ytbi_imported=1', 'ytbi-settings' ), wp_list_pluck( $submenu['ytbi-import'], 2 ) );
		$this->assertArrayNotHasKey( 'tools.php', $submenu );
		$this->assertArrayNotHasKey( 'options-general.php', $submenu );
	}

	private function admin_list_query() {
		require_once YTBI_DIR . 'includes/class-ytbi-admin.php';
		set_current_screen( 'edit-post' );
		$_GET['ytbi_imported'] = '1';
		$query = new WP_Query();
		$query->query_vars = array( 'post_type' => 'post', 'post_status' => 'any', 'fields' => 'ids' );
		$GLOBALS['wp_the_query'] = $query;
		return $query;
	}

	public function tear_down() {
		unset( $_GET['ytbi_imported'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	public function test_imported_list_shows_only_imported_posts() {
		$imported = self::factory()->post->create();
		update_post_meta( $imported, '_ytbi_video_id', 'dQw4w9WgXcQ' );
		self::factory()->post->create();

		$query = $this->admin_list_query();
		YTBI_Admin::filter_imported( $query );

		$this->assertSame( array( $imported ), array_map( 'intval', $query->get_posts() ) );
	}

	public function test_list_filter_ignores_normal_posts_screen() {
		$query = $this->admin_list_query();
		unset( $_GET['ytbi_imported'] );

		YTBI_Admin::filter_imported( $query );

		$this->assertEmpty( $query->get( 'meta_query' ) );
	}

	public function test_youtube_column_links_to_video() {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, '_ytbi_video_id', 'dQw4w9WgXcQ' );
		$this->admin_list_query();

		$columns = YTBI_Admin::add_column( array( 'title' => 'Title' ) );
		ob_start();
		YTBI_Admin::render_column( 'ytbi_video', $post_id );
		$html = ob_get_clean();

		$this->assertArrayHasKey( 'ytbi_video', $columns );
		$this->assertStringContainsString( 'href="https://www.youtube.com/watch?v=dQw4w9WgXcQ"', $html );
	}
}
