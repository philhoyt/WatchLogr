<?php
/**
 * The REST proxy.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

use WatchLogr\Rest;
use WatchLogr\Settings;

class Test_Rest extends WatchLogr_TestCase {

	public function set_up(): void {
		parent::set_up();

		$this->api['/3/search/multi'] = array(
			200,
			array(
				'results' => array(
					array( 'id' => 95396, 'media_type' => 'tv', 'name' => 'Severance', 'first_air_date' => '2022-02-18', 'poster_path' => '/sev.jpg', 'overview' => 'Not kept.' ),
				),
			),
		);
	}

	public function tear_down(): void {
		remove_all_filters( 'watchlogr_rate_limit' );
		parent::tear_down();
	}

	public function routes(): array {
		return array(
			array( '/watchlogr/v1/search', array( 'query' => 'severance' ) ),
			array( '/watchlogr/v1/tv/95396', array() ),
			array( '/watchlogr/v1/tv/95396/season/1', array() ),
			array( '/watchlogr/v1/connection', array() ),
		);
	}

	/**
	 * @dataProvider routes
	 */
	public function test_a_logged_out_visitor_gets_401( string $route, array $params ): void {
		wp_set_current_user( 0 );

		$this->assertSame( 401, $this->get( $route, $params )->get_status() );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * @dataProvider routes
	 */
	public function test_a_subscriber_gets_403( string $route, array $params ): void {
		$this->log_in( 'subscriber' );

		$this->assertSame( 403, $this->get( $route, $params )->get_status() );
		$this->assertSame( array(), $this->requests );
	}

	public function test_the_connection_test_is_for_administrators(): void {
		$this->log_in( 'author' );
		$this->assertSame( 403, $this->get( '/watchlogr/v1/connection' )->get_status() );

		$this->log_in( 'administrator' );
		$response = $this->get( '/watchlogr/v1/connection' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'ok' => true ), $response->get_data() );
	}

	public function test_search_returns_trimmed_results(): void {
		$this->log_in( 'author' );

		$response = $this->get( '/watchlogr/v1/search', array( 'query' => 'severance' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'id'          => 95396,
					'type'        => 'tv',
					'title'       => 'Severance',
					'year'        => 2022,
					'poster_path' => '/sev.jpg',
				),
			),
			$response->get_data()
		);
	}

	public function test_seasons_and_episodes_are_trimmed(): void {
		$this->log_in( 'contributor' );

		$seasons = $this->get( '/watchlogr/v1/tv/95396' )->get_data();
		$this->assertSame( array( 'season_number', 'name', 'episode_count' ), array_keys( $seasons[0] ) );
		$this->assertCount( 3, $seasons );

		$episodes = $this->get( '/watchlogr/v1/tv/95396/season/1' )->get_data();
		$this->assertSame( array( 'episode_number', 'name', 'air_date' ), array_keys( $episodes[0] ) );
		$this->assertCount( 3, $episodes );
	}

	public function test_an_empty_or_over_long_query_is_a_400(): void {
		$this->log_in( 'author' );

		$this->assertSame( 400, $this->get( '/watchlogr/v1/search' )->get_status() );
		$this->assertSame( 400, $this->get( '/watchlogr/v1/search', array( 'query' => '   ' ) )->get_status() );
		$this->assertSame( 400, $this->get( '/watchlogr/v1/search', array( 'query' => str_repeat( 'a', Rest::MAX_QUERY_LENGTH + 1 ) ) )->get_status() );
		$this->assertSame( 200, $this->get( '/watchlogr/v1/search', array( 'query' => str_repeat( 'a', Rest::MAX_QUERY_LENGTH ) ) )->get_status() );
		$this->assertCount( 1, $this->requests );
	}

	public function test_out_of_range_ids_and_seasons_are_a_400(): void {
		$this->log_in( 'author' );

		$this->assertSame( 400, $this->get( '/watchlogr/v1/tv/0' )->get_status() );
		$this->assertSame( 400, $this->get( '/watchlogr/v1/tv/99999999999999999999' )->get_status() );
		$this->assertSame( 400, $this->get( '/watchlogr/v1/tv/95396/season/10000' )->get_status() );
		$this->assertSame( array(), $this->requests );
	}

	public function test_a_user_over_the_limit_gets_429_and_others_do_not(): void {
		add_filter( 'watchlogr_rate_limit', static fn() => 2 );
		$this->log_in( 'author' );

		$this->assertSame( 200, $this->get( '/watchlogr/v1/tv/95396' )->get_status() );
		$this->assertSame( 200, $this->get( '/watchlogr/v1/tv/95396' )->get_status() );

		$throttled = $this->get( '/watchlogr/v1/tv/95396' );
		$this->assertSame( 429, $throttled->get_status() );
		$this->assertSame( 'watchlogr_throttled', $throttled->get_data()['code'] );

		$this->log_in( 'author' );
		$this->assertSame( 200, $this->get( '/watchlogr/v1/tv/95396' )->get_status() );
	}

	public function test_the_default_limit_is_sixty_a_minute(): void {
		for ( $i = 0; $i < Rest::RATE_LIMIT; $i++ ) {
			$this->assertTrue( Rest::throttle( 7 ) );
		}
		$this->assertWPError( Rest::throttle( 7 ) );
	}

	/**
	 * @dataProvider upstream_failures
	 */
	public function test_upstream_failures_pass_a_status_and_never_the_token( $fixture, int $status, string $code ): void {
		$this->log_in( 'author' );
		$this->api['/3/tv/95396'] = $fixture;

		$response = $this->get( '/watchlogr/v1/tv/95396' );

		$this->assertSame( $status, $response->get_status() );
		$this->assertSame( $code, $response->get_data()['code'] );
		$this->assertStringNotContainsString( self::TOKEN, wp_json_encode( array( $response->get_data(), $response->get_headers() ) ) );
	}

	public function upstream_failures(): array {
		return array(
			'rate limited'  => array( array( 429, array() ), 429, 'watchlogr_tmdb_rate_limited' ),
			'invalid token' => array( array( 401, array() ), 502, 'watchlogr_tmdb_unauthorized' ),
			'unknown show'  => array( array( 404, array() ), 404, 'watchlogr_tmdb_not_found' ),
			'unreachable'   => array( new WP_Error( 'http_request_failed', 'timed out, Bearer ' . self::TOKEN ), 502, 'watchlogr_tmdb_unreachable' ),
		);
	}

	public function test_without_a_token_the_proxy_answers_503(): void {
		$this->log_in( 'author' );
		delete_option( Settings::OPTION );

		$response = $this->get( '/watchlogr/v1/search', array( 'query' => 'severance' ) );

		$this->assertSame( 503, $response->get_status() );
		$this->assertSame( 'watchlogr_no_token', $response->get_data()['code'] );
	}

	public function test_the_route_index_does_not_mention_the_token(): void {
		$this->log_in( 'administrator' );

		$index = $this->get( '/watchlogr/v1' );

		$this->assertSame( 200, $index->get_status() );
		$json = wp_json_encode( $index->get_data() );
		$this->assertStringNotContainsString( self::TOKEN, $json );
		$this->assertStringNotContainsString( 'token', strtolower( $json ) );
	}
}
