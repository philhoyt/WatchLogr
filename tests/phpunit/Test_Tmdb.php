<?php
/**
 * The TMDB client.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

use WatchLogr\Settings;
use WatchLogr\Tmdb;

class Test_Tmdb extends WatchLogr_TestCase {

	public function test_requests_go_to_the_fixed_host_with_a_bearer_token(): void {
		Tmdb::title( 'movie', 11 );

		$request = $this->requests[0];
		$this->assertStringStartsWith( 'https://api.themoviedb.org/3/movie/11?', $request['url'] );
		$this->assertSame( 'Bearer ' . self::TOKEN, $request['args']['headers']['Authorization'] );
		$this->assertSame( 8, $request['args']['timeout'] );
		$this->assertSame( 0, $request['args']['redirection'] );
		$this->assertStringNotContainsString( self::TOKEN, $request['url'] );
		$this->assertStringContainsString( 'language=en-US', $request['url'] );
	}

	public function test_a_film_is_trimmed_to_the_fields_in_use(): void {
		$this->assertSame(
			array(
				'id'          => 11,
				'type'        => 'movie',
				'title'       => 'Star Wars',
				'year'        => 1977,
				'poster_path' => '/star.jpg',
			),
			Tmdb::title( 'movie', 11 )
		);
	}

	public function test_a_show_carries_its_trimmed_seasons(): void {
		$show = Tmdb::title( 'tv', 95396 );

		$this->assertSame( 'Severance', $show['title'] );
		$this->assertSame( 2022, $show['year'] );
		$this->assertSame(
			array(
				'season_number' => 0,
				'name'          => 'Specials',
				'episode_count' => 2,
			),
			$show['seasons'][0]
		);
		$this->assertCount( 3, $show['seasons'] );
	}

	public function test_episodes_are_trimmed(): void {
		$this->assertSame(
			array(
				'episode_number' => 3,
				'name'           => 'In Perpetuity',
				'air_date'       => '2022-02-25',
			),
			Tmdb::episodes( 95396, 1 )[2]
		);
	}

	public function test_search_keeps_films_and_shows_only_and_at_most_ten(): void {
		$results = array(
			array( 'id' => 1, 'media_type' => 'person', 'name' => 'Adam Scott' ),
			array( 'id' => 95396, 'media_type' => 'tv', 'name' => 'Severance', 'first_air_date' => '2022-02-18', 'poster_path' => '/sev.jpg' ),
			array( 'id' => 7, 'media_type' => 'movie', 'title' => 'No date', 'poster_path' => 'https://evil.example/x.jpg' ),
			array( 'id' => 8, 'media_type' => 'movie', 'title' => '' ),
		);
		for ( $i = 100; $i < 115; $i++ ) {
			$results[] = array( 'id' => $i, 'media_type' => 'movie', 'title' => 'Film ' . $i, 'release_date' => '2001-01-01' );
		}
		$this->api['/3/search/multi'] = array( 200, array( 'results' => $results ) );

		$found = Tmdb::search( 'severance' );

		$this->assertCount( Tmdb::MAX_RESULTS, $found );
		$this->assertSame(
			array(
				'id'          => 95396,
				'type'        => 'tv',
				'title'       => 'Severance',
				'year'        => 2022,
				'poster_path' => '/sev.jpg',
			),
			$found[0]
		);
		$this->assertSame( 0, $found[1]['year'] );
		$this->assertSame( '', $found[1]['poster_path'], 'A poster path that is not a TMDB path is dropped.' );
		$this->assertSame( 100, $found[2]['id'], 'The person and the untitled film are dropped.' );

		$url = $this->requests[0]['url'];
		$this->assertStringContainsString( 'query=severance', $url );
		$this->assertStringContainsString( 'include_adult=false', $url );
		$this->assertStringContainsString( 'page=1', $url );
	}

	public function test_the_search_text_is_url_encoded(): void {
		$this->api['/3/search/multi'] = array( 200, array( 'results' => array() ) );

		Tmdb::search( 'tom & jerry?x=1' );

		$this->assertStringContainsString( 'query=tom%20%26%20jerry%3Fx%3D1', $this->requests[0]['url'] );
	}

	public function test_a_successful_response_is_cached(): void {
		Tmdb::title( 'movie', 11 );
		Tmdb::title( 'movie', 11 );
		Tmdb::episodes( 95396, 1 );
		Tmdb::episodes( 95396, 1 );

		$this->assertCount( 2, $this->requests );
	}

	/**
	 * @dataProvider statuses
	 */
	public function test_tmdb_statuses_become_errors( int $tmdb_status, string $code, int $status ): void {
		$this->api['/3/movie/11'] = array( $tmdb_status, array( 'success' => false, 'status_message' => 'secret detail' ) );

		$error = Tmdb::title( 'movie', 11 );

		$this->assertWPError( $error );
		$this->assertSame( $code, $error->get_error_code() );
		$this->assertSame( array( 'status' => $status ), $error->get_error_data() );
		$this->assertStringNotContainsString( self::TOKEN, wp_json_encode( array( $error->get_error_messages(), $error->get_all_error_data() ) ) );
	}

	public function statuses(): array {
		return array(
			'invalid token' => array( 401, 'watchlogr_tmdb_unauthorized', 502 ),
			'not found'     => array( 404, 'watchlogr_tmdb_not_found', 404 ),
			'rate limited'  => array( 429, 'watchlogr_tmdb_rate_limited', 429 ),
			'server error'  => array( 500, 'watchlogr_tmdb_error', 502 ),
		);
	}

	public function test_a_transport_failure_becomes_an_error_without_request_details(): void {
		$this->api['/3/movie/11'] = new WP_Error( 'http_request_failed', 'cURL error 28: timed out for https://api.themoviedb.org Bearer ' . self::TOKEN );

		$error = Tmdb::title( 'movie', 11 );

		$this->assertSame( 'watchlogr_tmdb_unreachable', $error->get_error_code() );
		$this->assertSame( 'TMDB could not be reached.', $error->get_error_message() );
	}

	public function test_errors_are_not_cached(): void {
		$fixture                  = $this->api['/3/movie/11'];
		$this->api['/3/movie/11'] = array( 500, array() );
		$this->assertWPError( Tmdb::title( 'movie', 11 ) );

		$this->api['/3/movie/11'] = $fixture;
		$this->assertSame( 'Star Wars', Tmdb::title( 'movie', 11 )['title'] );
	}

	public function test_an_unreadable_body_is_an_error(): void {
		$this->api['/3/movie/11'] = array( 200, 'not an object' );

		$this->assertSame( 'watchlogr_tmdb_error', Tmdb::title( 'movie', 11 )->get_error_code() );
	}

	public function test_without_a_token_nothing_is_requested_or_served_from_cache(): void {
		Tmdb::title( 'movie', 11 );
		delete_option( Settings::OPTION );
		$this->requests = array();

		$this->assertSame( 'watchlogr_no_token', Tmdb::title( 'movie', 11 )->get_error_code() );
		$this->assertSame( 'watchlogr_no_token', Tmdb::search( 'star' )->get_error_code() );
		$this->assertSame( 'watchlogr_no_token', Tmdb::authenticate()->get_error_code() );
		$this->assertSame( array(), $this->requests );
	}

	public function test_an_unknown_type_or_id_is_not_requested(): void {
		$this->assertWPError( Tmdb::title( 'person', 11 ) );
		$this->assertWPError( Tmdb::title( 'movie', 0 ) );
		$this->assertWPError( Tmdb::episodes( 95396, -1 ) );
		$this->assertSame( array(), $this->requests );
	}

	public function test_authenticate_reports_the_token_state_and_is_not_cached(): void {
		$this->assertTrue( Tmdb::authenticate() );

		$this->api['/3/authentication'] = array( 401, array( 'success' => false ) );
		$this->assertSame( 'watchlogr_tmdb_unauthorized', Tmdb::authenticate()->get_error_code() );
	}

	public function test_the_language_follows_the_filter_and_falls_back(): void {
		add_filter( 'watchlogr_tmdb_language', static fn() => 'de-DE' );
		$this->assertSame( 'de-DE', Tmdb::language() );
		remove_all_filters( 'watchlogr_tmdb_language' );

		add_filter( 'watchlogr_tmdb_language', static fn() => 'x&y=1' );
		$this->assertSame( 'en-US', Tmdb::language() );
		remove_all_filters( 'watchlogr_tmdb_language' );
	}
}
