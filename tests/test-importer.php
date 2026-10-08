<?php
/**
 * Importer tests.
 */

class Test_YTBI_Importer extends YTBI_TestCase {

	/**
	 * Importer under test.
	 */
	private $importer;

	/**
	 * Admin user ID.
	 */
	private $admin;

	public function set_up() {
		parent::set_up();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
		$this->set_settings( array( 'api_key' => 'KEY' ) );
		$this->route( 'v3/videos?', $this->fixture( 'videos' ) );
		$this->route( 'i.ytimg.com', $this->tiny_jpeg() );
		$this->importer = new YTBI_Importer( new YTBI_YouTube( 'KEY' ) );
	}

	private function use_block_editor( $on ) {
		add_filter( 'use_block_editor_for_post_type', $on ? '__return_true' : '__return_false', 100 );
	}

	private function named_blocks( $content ) {
		return array_values(
			array_filter(
				parse_blocks( $content ),
				function ( $block ) {
					return null !== $block['blockName'];
				}
			)
		);
	}

	private function tag_names( $post_id, $taxonomy = 'post_tag' ) {
		$names = wp_get_post_terms( $post_id, $taxonomy, array( 'fields' => 'names' ) );
		sort( $names );
		return $names;
	}

	public function test_block_format_when_block_editor_active() {
		$this->use_block_editor( true );

		$result = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertIsArray( $result );
		$content = get_post( $result['post_id'] )->post_content;
		$blocks  = $this->named_blocks( $content );
		$this->assertCount( 3, $blocks );
		$this->assertSame( 'core/embed', $blocks[0]['blockName'] );
		$this->assertSame( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', $blocks[0]['attrs']['url'] );
		$this->assertSame( 'youtube', $blocks[0]['attrs']['providerNameSlug'] );
		$this->assertSame( 'core/paragraph', $blocks[1]['blockName'] );
		$this->assertStringContainsString( '<p>Line one<br>line two</p>', $content );
	}

	public function test_classic_format_when_block_editor_off() {
		$this->use_block_editor( false );

		$result = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertSame(
			"https://www.youtube.com/watch?v=dQw4w9WgXcQ\n\nLine one\nline two\n\nSecond para with back\\slash",
			get_post( $result['post_id'] )->post_content
		);
	}

	public function test_block_override_wins_over_detection() {
		$this->use_block_editor( false );
		$this->set_settings( array( 'content_format' => 'block' ) );

		$result = $this->importer->import( 'dQw4w9WgXcQ' );

		$blocks = $this->named_blocks( get_post( $result['post_id'] )->post_content );
		$this->assertSame( 'core/embed', $blocks[0]['blockName'] );
	}

	public function test_classic_override_wins_over_detection() {
		$this->use_block_editor( true );
		$this->set_settings( array( 'content_format' => 'classic' ) );

		$result = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertStringStartsWith( "https://www.youtube.com/watch?v=dQw4w9WgXcQ\n\n", get_post( $result['post_id'] )->post_content );
	}

	public function test_empty_description_writes_embed_only() {
		$this->use_block_editor( true );

		$result = $this->importer->import( 'abcdefghijk' );

		$this->assertCount( 1, $this->named_blocks( get_post( $result['post_id'] )->post_content ) );
	}

	public function test_description_off_writes_embed_block_only() {
		$this->use_block_editor( true );
		$this->set_settings( array( 'import_description' => false ) );

		$result  = $this->importer->import( 'dQw4w9WgXcQ', array( 'description' => 'Edited text' ) );
		$content = get_post( $result['post_id'] )->post_content;

		$this->assertCount( 1, $this->named_blocks( $content ) );
		$this->assertStringNotContainsString( 'Edited text', $content );
		$this->assertStringNotContainsString( 'Line one', $content );
	}

	public function test_description_off_classic_is_url_only() {
		$this->use_block_editor( false );
		$this->set_settings( array( 'import_description' => false ) );

		$result = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertSame( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', get_post( $result['post_id'] )->post_content );
	}

	public function test_backslash_in_description_survives() {
		$this->use_block_editor( true );

		$result = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertStringContainsString( 'back\\slash', get_post( $result['post_id'] )->post_content );
	}

	public function test_tags_off_adds_no_tags() {
		$result = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertSame( array(), $this->tag_names( $result['post_id'] ) );
	}

	public function test_tags_on_are_deduplicated_and_capped_at_four() {
		$this->set_settings( array( 'import_tags' => true ) );

		$result = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertSame( array( 'Alpha', 'beta', 'delta', 'gamma' ), $this->tag_names( $result['post_id'] ) );
	}

	public function test_max_tags_zero_keeps_all_unique_tags() {
		$this->set_settings(
			array(
				'import_tags' => true,
				'max_tags'    => 0,
			)
		);

		$result = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertSame( array( 'Alpha', 'beta', 'delta', 'epsilon', 'gamma' ), $this->tag_names( $result['post_id'] ) );
	}

	public function test_user_edits_override_api_values() {
		$this->set_settings( array( 'import_tags' => true ) );
		$this->use_block_editor( false );

		$result = $this->importer->import(
			'dQw4w9WgXcQ',
			array(
				'title'       => 'My title',
				'description' => 'My description',
				'tags'        => array( 'one', 'two' ),
				'status'      => 'publish',
			)
		);

		$post = get_post( $result['post_id'] );
		$this->assertSame( 'My title', $post->post_title );
		$this->assertSame( "https://www.youtube.com/watch?v=dQw4w9WgXcQ\n\nMy description", $post->post_content );
		$this->assertSame( 'publish', $post->post_status );
		$this->assertSame( array( 'one', 'two' ), $this->tag_names( $post->ID ) );
	}

	public function test_empty_title_edit_falls_back_to_api_title() {
		$result = $this->importer->import( 'dQw4w9WgXcQ', array( 'title' => '   ' ) );

		$this->assertSame( 'First video', get_post( $result['post_id'] )->post_title );
	}

	public function test_invalid_status_edit_uses_setting() {
		$result = $this->importer->import( 'dQw4w9WgXcQ', array( 'status' => 'trash' ) );

		$this->assertSame( 'draft', get_post( $result['post_id'] )->post_status );
	}

	public function test_html_is_neutralized() {
		$this->use_block_editor( true );

		$result = $this->importer->import(
			'dQw4w9WgXcQ',
			array(
				'title'       => 'Hi <script>alert(1)</script>there',
				'description' => 'Tom & <b>Jerry</b> <img src=x onerror=alert(1)>',
			)
		);

		$post = get_post( $result['post_id'] );
		$this->assertStringNotContainsString( '<script', $post->post_title );
		$this->assertStringNotContainsString( '<b>', $post->post_content );
		$this->assertStringNotContainsString( '<img', $post->post_content );
		$this->assertStringContainsString( 'Tom &amp; &lt;b&gt;Jerry&lt;/b&gt;', $post->post_content );
		$this->assertStringContainsString( '&lt;script&gt;', $post->post_title );
	}

	public function test_category_is_assigned() {
		$cat = self::factory()->category->create( array( 'name' => 'Music' ) );

		$result = $this->importer->import( 'dQw4w9WgXcQ', array( 'category' => $cat ) );

		$this->assertSame( array( $cat ), wp_get_post_categories( $result['post_id'] ) );
	}

	public function test_duplicate_returns_409() {
		$first  = $this->importer->import( 'dQw4w9WgXcQ' );
		$second = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertWPError( $second );
		$this->assertSame( 'ytbi_duplicate', $second->get_error_code() );
		$this->assertSame( 409, $second->get_error_data()['status'] );
		$this->assertSame( $first['post_id'], $second->get_error_data()['post_id'] );
	}

	public function test_trashed_post_does_not_block_reimport() {
		$first = $this->importer->import( 'dQw4w9WgXcQ' );
		wp_trash_post( $first['post_id'] );

		$this->assertIsArray( $this->importer->import( 'dQw4w9WgXcQ' ) );
	}

	public function test_duplicate_detected_for_post_type_excluded_from_search() {
		register_post_type(
			'ytbi_hidden',
			array(
				'public'              => true,
				'exclude_from_search' => true,
			)
		);
		$this->set_settings( array( 'post_type' => 'ytbi_hidden' ) );

		$this->importer->import( 'dQw4w9WgXcQ' );
		$second = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertSame( 'ytbi_duplicate', $second->get_error_code() );
		_unregister_post_type( 'ytbi_hidden' );
	}

	public function test_find_existing_maps_video_ids() {
		$result = $this->importer->import( 'abcdefghijk' );

		$this->assertSame(
			array( 'abcdefghijk' => $result['post_id'] ),
			YTBI_Importer::find_existing( array( 'abcdefghijk', 'dQw4w9WgXcQ' ) )
		);
		$this->assertSame( array(), YTBI_Importer::find_existing( array() ) );
	}

	public function test_featured_image_is_set() {
		$result = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertTrue( has_post_thumbnail( $result['post_id'] ) );
		$this->assertSame( array(), $result['warnings'] );
		$this->assertContains( 'https://i.ytimg.com/vi/dQw4w9WgXcQ/maxresdefault.jpg', $this->requests );
	}

	public function test_featured_image_failure_keeps_post_with_warning() {
		$this->route( 'i.ytimg.com', '', 404 );

		$result = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertIsArray( $result );
		$this->assertNotNull( get_post( $result['post_id'] ) );
		$this->assertFalse( has_post_thumbnail( $result['post_id'] ) );
		$this->assertCount( 1, $result['warnings'] );
	}

	public function test_featured_image_off_downloads_nothing() {
		$this->set_settings( array( 'featured_image' => false ) );

		$this->importer->import( 'dQw4w9WgXcQ' );

		foreach ( $this->requests as $url ) {
			$this->assertStringNotContainsString( 'i.ytimg.com', $url );
		}
	}

	public function test_post_format_author_and_meta() {
		$result  = $this->importer->import( 'dQw4w9WgXcQ' );
		$post_id = $result['post_id'];

		$this->assertSame( 'video', get_post_format( $post_id ) );
		$this->assertSame( $this->admin, (int) get_post( $post_id )->post_author );
		$this->assertSame( 'dQw4w9WgXcQ', get_post_meta( $post_id, '_ytbi_video_id', true ) );
		$this->assertSame( '', get_post_meta( $post_id, '_ytbi_duration', true ) );
		$this->assertNotEmpty( $result['edit_url'] );
		$this->assertNotEmpty( $result['view_url'] );
	}

	public function test_store_duration() {
		$this->set_settings( array( 'store_duration' => true ) );

		$result = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertSame( '3723', get_post_meta( $result['post_id'], '_ytbi_duration', true ) );
	}

	public function test_missing_video_creates_no_post() {
		$this->route( 'v3/videos?', array( 'items' => array() ) );
		$before = wp_count_posts()->draft;

		$error = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertSame( 'ytbi_video_missing', $error->get_error_code() );
		$this->assertSame( $before, wp_count_posts()->draft );
	}

	public function test_description_url_lines_do_not_become_embeds_classic() {
		$this->use_block_editor( false );

		$result  = $this->importer->import( 'dQw4w9WgXcQ', array( 'description' => "Watch more\n\nhttps://youtu.be/abcdefghijk\n\nhttps://twitter.com/someone" ) );
		$content = get_post( $result['post_id'] )->post_content;

		preg_match_all( '|^\s*https?://[^\s<>"]+\s*$|m', $content, $bare );
		$this->assertSame( array( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' ), array_map( 'trim', $bare[0] ) );
		$this->assertStringContainsString( '<a href="https://youtu.be/abcdefghijk"', $content );
	}

	public function test_description_url_lines_do_not_become_embeds_block() {
		$this->use_block_editor( true );

		$result  = $this->importer->import( 'dQw4w9WgXcQ', array( 'description' => "https://youtu.be/abcdefghijk" ) );
		$content = get_post( $result['post_id'] )->post_content;

		$this->assertStringNotContainsString( '<p>https://', $content );
		$this->assertStringContainsString( '<a href="https://youtu.be/abcdefghijk"', $content );
	}

	public function test_angle_bracket_text_is_kept_as_text() {
		$this->use_block_editor( false );

		$result = $this->importer->import(
			'dQw4w9WgXcQ',
			array(
				'title'       => 'Song <Remix>',
				'description' => 'Full song <Official Audio>',
			)
		);
		$post = get_post( $result['post_id'] );

		$this->assertStringContainsString( 'Remix', $post->post_title );
		$this->assertStringNotContainsString( '<Remix>', $post->post_title );
		$this->assertStringContainsString( '&lt;Official Audio&gt;', $post->post_content );
	}

	public function test_concurrent_import_is_rejected_by_lock() {
		add_option( 'ytbi_lock_dQw4w9WgXcQ', time(), '', false );

		$error = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertSame( 'ytbi_duplicate', $error->get_error_code() );
		$this->assertSame( 409, $error->get_error_data()['status'] );
	}

	public function test_stale_lock_is_ignored_and_lock_released_after_import() {
		add_option( 'ytbi_lock_dQw4w9WgXcQ', time() - 600, '', false );

		$result = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertIsArray( $result );
		$this->assertFalse( get_option( 'ytbi_lock_dQw4w9WgXcQ' ) );
	}

	public function test_lock_released_when_api_fails() {
		$this->route( 'v3/videos?', array( 'items' => array() ) );

		$this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertFalse( get_option( 'ytbi_lock_dQw4w9WgXcQ' ) );
	}

	public function test_publish_hooks_see_meta_terms_and_thumbnail() {
		$this->set_settings( array( 'import_tags' => true ) );
		$seen = array();
		add_action(
			'transition_post_status',
			function ( $new, $old, $post ) use ( &$seen ) {
				if ( 'publish' === $new && 'publish' !== $old ) {
					$seen = array(
						'video_id'  => get_post_meta( $post->ID, '_ytbi_video_id', true ),
						'thumbnail' => has_post_thumbnail( $post->ID ),
						'tags'      => count( wp_get_post_terms( $post->ID, 'post_tag' ) ),
					);
				}
			},
			10,
			3
		);

		$this->importer->import( 'dQw4w9WgXcQ', array( 'status' => 'publish' ) );

		$this->assertSame( 'dQw4w9WgXcQ', $seen['video_id'] );
		$this->assertTrue( $seen['thumbnail'] );
		$this->assertSame( 4, $seen['tags'] );
	}

	private function clean( $title, $hashtags = true, $emojis = true, $mentions = true ) {
		return YTBI_Importer::clean_title(
			$title,
			array(
				'strip_hashtags' => $hashtags,
				'strip_emojis'   => $emojis,
				'strip_mentions' => $mentions,
			)
		);
	}

	public function test_clean_title_strips_hashtags_emojis_and_mentions() {
		$cases = array(
			'these chocolate muffins by @yoon_noong deserve 😍 #baking #shorts' => 'these chocolate muffins by yoon_noong deserve',
			'cat looking right at us 😻 @thefunkycakeart'                     => 'cat looking right at us',
			'From #Adele to #CalvinHarris, @thefutureutopia has helped'       => 'From Adele to CalvinHarris, thefutureutopia has helped',
			'and so it begins watch @NBCBrooklyn99 on @peacock with YouTube'  => 'and so it begins watch NBCBrooklyn99 on peacock with YouTube',
			'search in your own words 🔎 @gremlita #MadeOnYouTube'              => 'search in your own words',
			'Family 👨‍👩‍👧‍👦 trip 🇯🇵 | Vlog'                                         => 'Family trip | Vlog',
			'Thumbs 👍🏽 up ❤️ | '                                               => 'Thumbs up',
			'Big news! #shorts'                                               => 'Big news!',
			'collab ft. @someone and x @other'                                => 'collab ft. someone and',
		);
		foreach ( $cases as $in => $out ) {
			$this->assertSame( $out, $this->clean( $in ), $in );
		}
	}

	public function test_clean_title_keeps_numbers_symbols_and_emails() {
		$this->assertSame( '#1 Hit Song™ © 2026', $this->clean( '#1 Hit Song™ © 2026' ) );
		$this->assertSame( 'Mail me at me@example.com', $this->clean( 'Mail me at me@example.com' ) );
		$this->assertSame( 'C# tutorial', $this->clean( 'C# tutorial' ) );
	}

	public function test_clean_title_falls_back_when_nothing_left() {
		$this->assertSame( 'shorts viral', $this->clean( '#shorts #viral' ) );
		$this->assertSame( '😂😂', $this->clean( '😂😂' ) );
	}

	public function test_clean_title_options_are_independent() {
		$title = 'hi 😍 #tag @me';
		$this->assertSame( $title, $this->clean( $title, false, false, false ) );
		$this->assertSame( 'hi 😍 tag @me', $this->clean( $title, true, false, false ) );
		$this->assertSame( 'hi #tag @me', $this->clean( $title, false, true, false ) );
		$this->assertSame( 'hi 😍 #tag', $this->clean( $title, false, false, true ) );
	}

	public function test_import_cleans_api_and_edited_titles() {
		$result = $this->importer->import( 'dQw4w9WgXcQ', array( 'title' => 'My edit 🎉 #fun' ) );
		$this->assertSame( 'My edit', get_post( $result['post_id'] )->post_title );

		$this->set_settings( array( 'strip_emojis' => false ) );
		$result = $this->importer->import( 'abcdefghijk', array( 'title' => 'Keep 🎉 #fun' ) );
		$this->assertSame( 'Keep 🎉', get_post( $result['post_id'] )->post_title );
	}

	public function test_thumbnail_download_times_out_after_20_seconds() {
		$this->importer->import( 'dQw4w9WgXcQ' );

		$args = $this->request_args['https://i.ytimg.com/vi/dQw4w9WgXcQ/maxresdefault.jpg'];
		$this->assertSame( 20, (int) $args['timeout'] );
	}

	public function test_lock_younger_than_five_minutes_still_blocks() {
		add_option( 'ytbi_lock_dQw4w9WgXcQ', time() - 200, '', false );

		$error = $this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertSame( 'ytbi_duplicate', $error->get_error_code() );
	}

	public function test_find_existing_uses_at_most_two_queries() {
		$first  = $this->importer->import( 'dQw4w9WgXcQ' );
		$second = $this->importer->import( 'abcdefghijk' );
		wp_cache_flush();
		global $wpdb;
		$before = $wpdb->num_queries;

		$found = YTBI_Importer::find_existing( array( 'dQw4w9WgXcQ', 'abcdefghijk', 'zzzzzzzzzzz' ) );
		ksort( $found );

		$this->assertSame(
			array(
				'abcdefghijk' => $second['post_id'],
				'dQw4w9WgXcQ' => $first['post_id'],
			),
			$found
		);
		$this->assertLessThanOrEqual( 2, $wpdb->num_queries - $before );
	}

	public function test_import_reuses_video_seen_in_search() {
		$this->route( 'v3/search?', $this->fixture( 'search-keyword' ) );
		$youtube = new YTBI_YouTube( 'KEY' );
		$youtube->search( array( 'q' => 'cats' ) );
		$this->assertSame( 1, $this->count_requests( 'v3/videos?' ) );

		$result = ( new YTBI_Importer( $youtube ) )->import( 'dQw4w9WgXcQ', array( 'description' => 'From the card' ) );

		$this->assertIsArray( $result );
		$this->assertSame( 1, $this->count_requests( 'v3/videos?' ) );
		$this->assertStringContainsString( 'From the card', get_post( $result['post_id'] )->post_content );
	}

	public function test_import_without_description_edit_fetches_full_video() {
		$this->route( 'v3/search?', $this->fixture( 'search-keyword' ) );
		$youtube = new YTBI_YouTube( 'KEY' );
		$youtube->search( array( 'q' => 'cats' ) );

		$result = ( new YTBI_Importer( $youtube ) )->import( 'dQw4w9WgXcQ' );

		$this->assertSame( 2, $this->count_requests( 'v3/videos?' ) );
		$this->assertStringContainsString( 'Line one', get_post( $result['post_id'] )->post_content );
	}

	public function test_standard_featured_image_size_uses_high_thumbnail() {
		$this->set_settings( array( 'featured_image_size' => 'standard' ) );

		$this->importer->import( 'dQw4w9WgXcQ' );

		$this->assertContains( 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', $this->requests );
		$this->assertNotContains( 'https://i.ytimg.com/vi/dQw4w9WgXcQ/maxresdefault.jpg', $this->requests );
	}

	public function test_clean_tags() {
		$this->assertSame( array( 'a', 'B' ), YTBI_Importer::clean_tags( array( ' a ', '', 'A', 'B' ), 0 ) );
		$this->assertSame( array( 'a' ), YTBI_Importer::clean_tags( array( 'a', 'b', 'c' ), 1 ) );
	}
}
