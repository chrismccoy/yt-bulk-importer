<?php
/**
 * YouTube client tests.
 */

class Test_YTBI_YouTube extends YTBI_TestCase {

	private function client() {
		return new YTBI_YouTube( 'KEY' );
	}

	public function test_parse_duration() {
		$cases = array(
			'PT1H2M3S' => 3723,
			'PT45S'    => 45,
			'PT10M'    => 600,
			'P1DT1S'   => 86401,
			'P0D'      => 0,
			'bogus'    => 0,
			''         => 0,
		);
		foreach ( $cases as $iso => $seconds ) {
			$this->assertSame( $seconds, YTBI_YouTube::parse_duration( $iso ), $iso );
		}
	}

	public function test_keyword_search_normalizes() {
		$this->route( 'v3/search?', $this->fixture( 'search-keyword' ) );
		$this->route( 'v3/videos?', $this->fixture( 'videos' ) );

		$result = $this->client()->search( array( 'q' => 'cats', 'per_page' => 24 ) );

		$this->assertSame( array( 'dQw4w9WgXcQ', 'abcdefghijk' ), wp_list_pluck( $result['videos'], 'id' ) );

		$first = $result['videos'][0];
		$this->assertSame( 'First video', $first['title'] );
		$this->assertSame( "Line one\nline two\n\nSecond para with back\\slash", $first['description'] );
		$this->assertSame( 'https://i.ytimg.com/vi/dQw4w9WgXcQ/maxresdefault.jpg', $first['thumb_url'] );
		$this->assertCount( 6, $first['tags'] );
		$this->assertSame( 3723, $first['duration_s'] );
		$this->assertSame( '2024-01-02T03:04:05Z', $first['published'] );
		$this->assertSame( 1234567, $first['views'] );
		$this->assertSame( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', $first['url'] );

		$second = $result['videos'][1];
		$this->assertSame( 'https://i.ytimg.com/vi/abcdefghijk/hqdefault.jpg', $second['thumb_url'] );
		$this->assertSame( array(), $second['tags'] );
		$this->assertSame( '', $second['description'] );
		$this->assertNull( $second['views'] );

		$this->assertSame( 'NEXT1', $result['next_page_token'] );
		$this->assertNull( $result['prev_page_token'] );

		$this->assertCount( 2, $this->requests );
		$this->assertStringContainsString( 'key=KEY', $this->requests[0] );
		$this->assertStringContainsString( 'q=cats', $this->requests[0] );
		$this->assertStringContainsString( 'maxResults=24', $this->requests[0] );
		$this->assertStringContainsString( 'id=dQw4w9WgXcQ%2Cabcdefghijk', $this->requests[1] );
		$this->assertStringContainsString( 'part=snippet%2CcontentDetails%2Cstatistics', $this->requests[1] );
	}

	public function test_keyword_search_sends_filters() {
		$this->route( 'v3/search?', array( 'items' => array() ) );

		$this->client()->search(
			array(
				'q'          => 'cats',
				'order'      => 'date',
				'published'  => 'week',
				'definition' => 'high',
				'dimension'  => '3d',
				'license'    => 'creativeCommon',
				'page_token' => 'NEXT1',
			)
		);

		$url = $this->requests[0];
		$this->assertStringContainsString( 'order=date', $url );
		$this->assertStringContainsString( 'publishedAfter=', $url );
		$this->assertStringNotContainsString( 'videoDefinition', $url );
		$this->assertStringNotContainsString( 'videoDimension', $url );
		$this->assertStringNotContainsString( 'videoLicense', $url );
		$this->assertStringContainsString( 'pageToken=NEXT1', $url );
		$this->assertStringContainsString( 'type=video', $url );
	}

	public function test_empty_search_skips_videos_call() {
		$this->route( 'v3/search?', array( 'items' => array() ) );

		$result = $this->client()->search( array( 'q' => 'nothing' ) );

		$this->assertSame( array(), $result['videos'] );
		$this->assertCount( 1, $this->requests );
	}

	public function test_channel_search_uses_channel_id() {
		$this->route( 'v3/search?', array( 'items' => array() ) );

		$this->client()->search( array( 'q' => 'UCBR8-60-B28hp2BmDPdntcQ', 'type' => 'channel' ) );

		$this->assertStringContainsString( 'channelId=UCBR8-60-B28hp2BmDPdntcQ', $this->requests[0] );
		$this->assertStringNotContainsString( '&q=', $this->requests[0] );
	}

	public function test_playlist_search_skips_missing_videos() {
		$this->route( 'v3/playlistItems?', $this->fixture( 'playlist-items' ) );
		$this->route( 'v3/videos?', $this->fixture( 'videos' ) );

		$result = $this->client()->search( array( 'q' => 'PL123', 'type' => 'playlist', 'order' => 'date' ) );

		$this->assertStringContainsString( 'playlistItems?', $this->requests[0] );
		$this->assertStringContainsString( 'playlistId=PL123', $this->requests[0] );
		$this->assertStringNotContainsString( 'order=', $this->requests[0] );
		$this->assertSame( array( 'abcdefghijk' ), wp_list_pluck( $result['videos'], 'id' ) );
		$this->assertSame( 'PREV1', $result['prev_page_token'] );
	}

	public function test_quota_error_is_mapped() {
		$this->route( 'v3/search?', $this->fixture( 'error-quota' ), 403 );

		$error = $this->client()->search( array( 'q' => 'cats' ) );

		$this->assertWPError( $error );
		$this->assertSame( 'ytbi_quota', $error->get_error_code() );
		$this->assertSame( 502, $error->get_error_data()['status'] );
	}

	public function test_invalid_key_is_mapped_from_details() {
		$this->route( 'v3/search?', $this->fixture( 'error-key' ), 400 );

		$error = $this->client()->search( array( 'q' => 'cats' ) );

		$this->assertSame( 'ytbi_bad_key', $error->get_error_code() );
	}

	public function test_referrer_restricted_key_is_mapped() {
		$this->route( 'v3/search?', $this->fixture( 'error-referrer' ), 403 );

		$error = $this->client()->search( array( 'q' => 'cats' ) );

		$this->assertSame( 'ytbi_key_restricted', $error->get_error_code() );
		$this->assertSame( 502, $error->get_error_data()['status'] );
	}

	public function test_disabled_api_is_mapped() {
		$this->route( 'v3/search?', $this->fixture( 'error-disabled' ), 403 );

		$error = $this->client()->search( array( 'q' => 'cats' ) );

		$this->assertSame( 'ytbi_api_disabled', $error->get_error_code() );
		$this->assertSame( 502, $error->get_error_data()['status'] );
	}

	public function test_test_key_makes_one_cheap_videos_call() {
		$this->route( 'v3/videos?', array( 'items' => array() ) );

		$this->assertTrue( $this->client()->test_key() );
		$this->assertCount( 1, $this->requests );
		$this->assertStringContainsString( 'v3/videos?part=id&', $this->requests[0] );
	}

	public function test_test_key_returns_api_error() {
		$this->route( 'v3/videos?', $this->fixture( 'error-key' ), 400 );

		$this->assertSame( 'ytbi_bad_key', $this->client()->test_key()->get_error_code() );
	}

	public function test_unknown_api_error_passes_message() {
		$this->route( 'v3/search?', array( 'error' => array( 'message' => 'Something odd', 'errors' => array( array( 'reason' => 'weird' ) ) ) ), 500 );

		$error = $this->client()->search( array( 'q' => 'cats' ) );

		$this->assertSame( 'ytbi_api', $error->get_error_code() );
		$this->assertSame( 'Something odd', $error->get_error_message() );
	}

	public function test_malformed_playlist_id_gets_readable_error() {
		$this->route( 'v3/playlistItems?', array( 'error' => array( 'message' => 'Invalid Value', 'errors' => array( array( 'reason' => 'invalid' ) ) ) ), 400 );

		$error = $this->client()->search( array( 'q' => 'not-a-playlist', 'type' => 'playlist' ) );

		$this->assertSame( 'ytbi_bad_id', $error->get_error_code() );
		$this->assertSame( 400, $error->get_error_data()['status'] );
		$this->assertStringContainsString( 'does not look like a playlist', $error->get_error_message() );
	}

	public function test_malformed_channel_id_gets_readable_error() {
		$this->route( 'v3/channels?', array( 'error' => array( 'message' => 'Request contains an invalid argument.', 'errors' => array( array( 'reason' => 'badRequest' ) ) ) ), 400 );

		$error = $this->client()->search( array( 'q' => 'not a channel !!', 'type' => 'channel' ) );

		$this->assertSame( 'ytbi_bad_id', $error->get_error_code() );
		$this->assertStringContainsString( 'does not look like a channel', $error->get_error_message() );
	}

	public function test_bad_request_on_keyword_search_keeps_api_message() {
		$this->route( 'v3/search?', array( 'error' => array( 'message' => 'Request contains an invalid argument.', 'errors' => array( array( 'reason' => 'badRequest' ) ) ) ), 400 );

		$error = $this->client()->search( array( 'q' => 'cats' ) );

		$this->assertSame( 'ytbi_api', $error->get_error_code() );
		$this->assertSame( 'Request contains an invalid argument.', $error->get_error_message() );
	}

	private function channel_route( $id = 'UCBR8-60-B28hp2BmDPdntcQ' ) {
		$this->route( 'v3/channels?', array( 'items' => $id ? array( array( 'id' => $id ) ) : array() ) );
		$this->route( 'v3/search?', array( 'items' => array() ) );
	}

	public function test_handle_is_resolved_to_channel_id() {
		$this->channel_route();

		$this->client()->search( array( 'q' => '@YouTube', 'type' => 'channel' ) );

		$this->assertStringContainsString( 'v3/channels?', $this->requests[0] );
		$this->assertStringContainsString( 'forHandle=%40YouTube', $this->requests[0] );
		$this->assertStringContainsString( 'channelId=UCBR8-60-B28hp2BmDPdntcQ', $this->requests[1] );
	}

	public function test_bare_handle_without_at_is_resolved() {
		$this->channel_route();

		$this->client()->search( array( 'q' => 'YouTube', 'type' => 'channel' ) );

		$this->assertStringContainsString( 'forHandle=YouTube', $this->requests[0] );
	}

	public function test_channel_urls_are_understood() {
		$cases = array(
			'https://www.youtube.com/@YouTube/videos'                  => 'forHandle=%40YouTube',
			'youtube.com/user/google'                                  => 'forUsername=google',
			'https://www.youtube.com/channel/UCBR8-60-B28hp2BmDPdntcQ' => 'channelId=UCBR8-60-B28hp2BmDPdntcQ',
		);
		foreach ( $cases as $input => $expected ) {
			$this->requests = array();
			delete_transient( 'ytbi_channels' );
			$this->clear_search_cache();
			$this->channel_route();

			$this->client()->search( array( 'q' => $input, 'type' => 'channel' ) );

			$this->assertStringContainsString( $expected, implode( ' ', $this->requests ), $input );
		}
	}

	public function test_channel_id_skips_lookup() {
		$this->channel_route();

		$this->client()->search( array( 'q' => 'UCBR8-60-B28hp2BmDPdntcQ', 'type' => 'channel' ) );

		$this->assertCount( 1, $this->requests );
		$this->assertStringContainsString( 'v3/search?', $this->requests[0] );
	}

	public function test_unknown_handle_is_not_found() {
		$this->channel_route( null );

		$error = $this->client()->search( array( 'q' => '@nobody-here-xyz', 'type' => 'channel' ) );

		$this->assertSame( 'ytbi_not_found', $error->get_error_code() );
		$this->assertSame( 404, $error->get_error_data()['status'] );
		$this->assertStringContainsString( 'Channel not found', $error->get_error_message() );
	}

	public function test_resolved_handle_is_cached() {
		$this->channel_route();

		$this->client()->search( array( 'q' => '@CacheMe', 'type' => 'channel' ) );
		$this->client()->search( array( 'q' => '@cacheme', 'type' => 'channel', 'page_token' => 'NEXT1' ) );

		$lookups = array_filter( $this->requests, function ( $url ) { return false !== strpos( $url, 'v3/channels?' ); } );
		$this->assertCount( 1, $lookups );
	}

	public function test_playlist_url_is_understood() {
		$this->route( 'v3/playlistItems?', array( 'items' => array() ) );

		$this->client()->search( array( 'q' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&list=PLabc_123-x&index=2', 'type' => 'playlist' ) );

		$this->assertStringContainsString( 'playlistId=PLabc_123-x&', $this->requests[0] );
	}

	public function test_repeat_search_is_served_from_cache() {
		$this->route( 'v3/search?', $this->fixture( 'search-keyword' ) );
		$this->route( 'v3/videos?', $this->fixture( 'videos' ) );

		$first  = $this->client()->search( array( 'q' => 'cats' ) );
		$second = $this->client()->search( array( 'q' => 'cats' ) );

		$this->assertSame( $first, $second );
		$this->assertSame( 1, $this->count_requests( 'v3/search?' ) );
		$this->assertSame( 1, $this->count_requests( 'v3/videos?' ) );
	}

	public function test_different_page_or_query_is_not_cached_together() {
		$this->route( 'v3/search?', $this->fixture( 'search-keyword' ) );
		$this->route( 'v3/videos?', $this->fixture( 'videos' ) );

		$this->client()->search( array( 'q' => 'cats' ) );
		$this->client()->search( array( 'q' => 'cats', 'page_token' => 'NEXT1' ) );
		$this->client()->search( array( 'q' => 'dogs' ) );

		$this->assertSame( 3, $this->count_requests( 'v3/search?' ) );
	}

	public function test_errors_are_not_cached() {
		$this->route( 'v3/search?', $this->fixture( 'error-quota' ), 403 );
		$this->client()->search( array( 'q' => 'cats' ) );
		$this->route( 'v3/search?', $this->fixture( 'search-keyword' ) );
		$this->route( 'v3/videos?', $this->fixture( 'videos' ) );

		$result = $this->client()->search( array( 'q' => 'cats' ) );

		$this->assertCount( 2, $result['videos'] );
	}

	public function test_cache_key_ignores_api_key() {
		$this->route( 'v3/search?', $this->fixture( 'search-keyword' ) );
		$this->route( 'v3/videos?', $this->fixture( 'videos' ) );

		( new YTBI_YouTube( 'KEY_A' ) )->search( array( 'q' => 'cats' ) );
		( new YTBI_YouTube( 'KEY_B' ) )->search( array( 'q' => 'cats' ) );

		$this->assertSame( 1, $this->count_requests( 'v3/search?' ) );
		global $wpdb;
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_value LIKE '%KEY_A%'" ) );
	}

	public function test_channel_lookups_share_one_option_row() {
		$this->channel_route();

		$this->client()->search( array( 'q' => '@One', 'type' => 'channel' ) );
		$this->client()->search( array( 'q' => '@Two', 'type' => 'channel' ) );

		global $wpdb;
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%ytbi\\_ch\\_%'" ) );
		$map = get_transient( 'ytbi_channels' );
		$this->assertCount( 2, $map );
	}

	public function test_transport_error_is_mapped() {
		$error = $this->client()->search( array( 'q' => 'cats' ) );

		$this->assertSame( 'ytbi_http', $error->get_error_code() );
		$this->assertSame( 502, $error->get_error_data()['status'] );
	}

	public function test_get_video_returns_requested_video_only() {
		$this->route( 'v3/videos?', $this->fixture( 'videos' ) );

		$video = $this->client()->get_video( 'abcdefghijk' );

		$this->assertSame( 'abcdefghijk', $video['id'] );
	}

	public function test_get_video_missing() {
		$this->route( 'v3/videos?', array( 'items' => array() ) );

		$error = $this->client()->get_video( 'dQw4w9WgXcQ' );

		$this->assertSame( 'ytbi_video_missing', $error->get_error_code() );
		$this->assertSame( 404, $error->get_error_data()['status'] );
	}
}
