<?php
/**
 * The QuickPostr extension: save callback, title filter, and the full
 * request through QuickPostr when it is available.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

use WatchLogr\Extension;
use WatchLogr\Poster;
use WatchLogr\Taxonomy;

class Test_Extension extends WatchLogr_TestCase {

	private WP_Post $post;

	public function set_up(): void {
		parent::set_up();
		$this->log_in( 'author' );
		$this->post = $this->new_post();
	}

	private function title_for( WP_Post $post ): string {
		return apply_filters( 'quickpostr_generated_title', 'Status — today', $post, new WP_REST_Request(), 'status' );
	}

	private function assert_nothing_written( int $post_id ): void {
		$this->assertSame( array(), $this->titles() );
		$this->assertSame( array(), wp_get_object_terms( $post_id, Taxonomy::TAXONOMY ) );
		foreach ( Taxonomy::POST_META_KEYS as $key ) {
			$this->assertFalse( metadata_exists( 'post', $post_id, $key ), $key );
		}
		$this->assertFalse( has_post_thumbnail( $post_id ) );
		$this->assertSame( array(), $this->requests_to( 'image.tmdb.org' ) );
		$this->assertSame( 'Status — today', $this->title_for( get_post( $post_id ) ) );
	}

	public function test_a_film_is_logged(): void {
		$this->assertNull( Extension::save( array( 'type' => 'movie', 'id' => 11 ), $this->post ) );

		$term = Taxonomy::title_of( $this->post->ID );
		$this->assertSame( 'Star Wars', $term->name );
		$this->assertSame( 'star-wars-movie-11', $term->slug );
		$this->assertSame( Poster::attachment_of( $term->term_id ), (int) get_post_thumbnail_id( $this->post->ID ) );
		$this->assertFalse( metadata_exists( 'post', $this->post->ID, Taxonomy::POST_SEASON ) );
		$this->assertSame( 'Watched Star Wars (1977)', $this->title_for( $this->post ) );
	}

	public function test_a_whole_show_is_logged(): void {
		$this->assertNull( Extension::save( array( 'type' => 'tv', 'id' => 95396 ), $this->post ) );

		$this->assertSame( 'severance-tv-95396', Taxonomy::title_of( $this->post->ID )->slug );
		$this->assertFalse( metadata_exists( 'post', $this->post->ID, Taxonomy::POST_SEASON ) );
		$this->assertSame( 'Watched Severance (2022)', $this->title_for( $this->post ) );
	}

	public function test_a_season_is_logged(): void {
		$this->assertNull( Extension::save( array( 'type' => 'tv', 'id' => 95396, 'season' => 2 ), $this->post ) );

		$this->assertSame( '2', get_post_meta( $this->post->ID, Taxonomy::POST_SEASON, true ) );
		$this->assertFalse( metadata_exists( 'post', $this->post->ID, Taxonomy::POST_EPISODE ) );
		$this->assertSame( 'Watched Severance Season 2', $this->title_for( $this->post ) );
		$this->assertCount( 1, $this->requests_to( 'api.themoviedb.org' ), 'A season is checked against the show; no second request.' );
	}

	public function test_the_specials_season_is_logged_as_season_zero(): void {
		$this->assertNull( Extension::save( array( 'type' => 'tv', 'id' => 95396, 'season' => 0 ), $this->post ) );

		$this->assertSame( '0', get_post_meta( $this->post->ID, Taxonomy::POST_SEASON, true ) );
		$this->assertSame( 'Watched Severance Specials', $this->title_for( $this->post ) );

		$this->assertNull( Extension::save( array( 'type' => 'tv', 'id' => 95396, 'season' => 0, 'episode' => 1 ), $this->post ) );
		$this->assertSame( 'Watched Severance S0E1', $this->title_for( $this->post ) );
	}

	public function test_an_episode_is_logged_with_the_name_tmdb_gives(): void {
		$value = array( 'type' => 'tv', 'id' => 95396, 'season' => 1, 'episode' => 3, 'episodeName' => 'Sent by the browser' );
		$this->assertNull( Extension::save( $value, $this->post ) );

		$this->assertSame( '1', get_post_meta( $this->post->ID, Taxonomy::POST_SEASON, true ) );
		$this->assertSame( '3', get_post_meta( $this->post->ID, Taxonomy::POST_EPISODE, true ) );
		$this->assertSame( 'In Perpetuity', get_post_meta( $this->post->ID, Taxonomy::POST_EPISODE_NAME, true ) );
		$this->assertSame( 'Watched Severance S1E3', $this->title_for( $this->post ) );
	}

	public function test_a_second_episode_reuses_the_term_and_the_poster(): void {
		$second = $this->new_post();

		Extension::save( array( 'type' => 'tv', 'id' => 95396, 'season' => 1, 'episode' => 1 ), $this->post );
		Extension::save( array( 'type' => 'tv', 'id' => 95396, 'season' => 1, 'episode' => 2 ), $second );

		$this->assertCount( 1, $this->titles() );
		$this->assertCount( 1, $this->requests_to( 'image.tmdb.org' ) );
		$this->assertSame( get_post_thumbnail_id( $this->post->ID ), get_post_thumbnail_id( $second->ID ) );
		$this->assertSame( 'Half Loop', get_post_meta( $second->ID, Taxonomy::POST_EPISODE_NAME, true ) );
		$this->assertCount( 2, $this->requests_to( 'api.themoviedb.org' ), 'Show and season are cached after the first log.' );
	}

	public function test_logging_again_on_the_same_post_replaces_the_log(): void {
		Extension::save( array( 'type' => 'tv', 'id' => 95396, 'season' => 1, 'episode' => 3 ), $this->post );
		Extension::save( array( 'type' => 'movie', 'id' => 11 ), $this->post );

		$this->assertSame( array( 'Star Wars' ), wp_get_object_terms( $this->post->ID, Taxonomy::TAXONOMY, array( 'fields' => 'names' ) ) );
		foreach ( Taxonomy::POST_META_KEYS as $key ) {
			$this->assertFalse( metadata_exists( 'post', $this->post->ID, $key ), $key );
		}
		$this->assertSame( 'Watched Star Wars (1977)', $this->title_for( $this->post ) );
	}

	/**
	 * @dataProvider rejected_values
	 */
	public function test_a_value_that_fails_a_check_writes_nothing( $value, string $code ): void {
		$error = Extension::save( $value, $this->post );

		$this->assertWPError( $error );
		$this->assertSame( $code, $error->get_error_code() );
		$this->assert_nothing_written( $this->post->ID );
	}

	public function rejected_values(): array {
		return array(
			'unknown id'              => array( array( 'type' => 'movie', 'id' => 999 ), 'watchlogr_tmdb_not_found' ),
			'episode without season'  => array( array( 'type' => 'tv', 'id' => 95396, 'episode' => 3 ), 'watchlogr_invalid' ),
			'season on a film'        => array( array( 'type' => 'movie', 'id' => 11, 'season' => 1 ), 'watchlogr_invalid' ),
			'episode on a film'       => array( array( 'type' => 'movie', 'id' => 11, 'season' => 1, 'episode' => 1 ), 'watchlogr_invalid' ),
			'season not in the show'  => array( array( 'type' => 'tv', 'id' => 95396, 'season' => 9 ), 'watchlogr_tmdb_not_found' ),
			'episode not in season'   => array( array( 'type' => 'tv', 'id' => 95396, 'season' => 1, 'episode' => 40 ), 'watchlogr_tmdb_not_found' ),
			'season tmdb cannot load' => array( array( 'type' => 'tv', 'id' => 95396, 'season' => 2, 'episode' => 1 ), 'watchlogr_tmdb_not_found' ),
			'unknown type'            => array( array( 'type' => 'person', 'id' => 11 ), 'watchlogr_invalid' ),
			'zero id'                 => array( array( 'type' => 'movie', 'id' => 0 ), 'watchlogr_invalid' ),
			'negative season'         => array( array( 'type' => 'tv', 'id' => 95396, 'season' => -1 ), 'watchlogr_invalid' ),
			'zero episode'            => array( array( 'type' => 'tv', 'id' => 95396, 'season' => 1, 'episode' => 0 ), 'watchlogr_invalid' ),
			'not an object'           => array( 'movie:11', 'watchlogr_invalid' ),
		);
	}

	public function test_tmdb_going_down_after_the_pick_writes_nothing(): void {
		$this->api['/3/tv/95396'] = new WP_Error( 'http_request_failed', 'timed out' );

		$error = Extension::save( array( 'type' => 'tv', 'id' => 95396, 'season' => 1, 'episode' => 3 ), $this->post );

		$this->assertSame( 'watchlogr_tmdb_unreachable', $error->get_error_code() );
		$this->assert_nothing_written( $this->post->ID );
	}

	public function test_tmdb_going_down_between_show_and_season_writes_nothing(): void {
		$this->api['/3/tv/95396/season/1'] = array( 500, array() );

		$error = Extension::save( array( 'type' => 'tv', 'id' => 95396, 'season' => 1, 'episode' => 3 ), $this->post );

		$this->assertSame( 'watchlogr_tmdb_error', $error->get_error_code() );
		$this->assert_nothing_written( $this->post->ID );
	}

	public function test_a_missing_token_writes_nothing(): void {
		delete_option( \WatchLogr\Settings::OPTION );

		$error = Extension::save( array( 'type' => 'movie', 'id' => 11 ), $this->post );

		$this->assertSame( 'watchlogr_no_token', $error->get_error_code() );
		$this->assert_nothing_written( $this->post->ID );
	}

	public function test_a_user_who_cannot_edit_the_post_writes_nothing(): void {
		$this->log_in( 'subscriber' );
		$this->assertSame( 'watchlogr_forbidden', Extension::save( array( 'type' => 'movie', 'id' => 11 ), $this->post )->get_error_code() );

		// Another author: can assign terms, cannot edit this post.
		$this->log_in( 'author' );
		$this->assertSame( 'watchlogr_forbidden', Extension::save( array( 'type' => 'movie', 'id' => 11 ), $this->post )->get_error_code() );

		$this->assertSame( array(), $this->requests );
		$this->assert_nothing_written( $this->post->ID );
	}

	public function test_only_posts_can_log_a_title(): void {
		$this->log_in( 'editor' );
		$page = $this->new_post( array( 'post_type' => 'page' ) );

		$this->assertSame( 'watchlogr_forbidden', Extension::save( array( 'type' => 'movie', 'id' => 11 ), $page )->get_error_code() );
	}

	public function test_a_poster_failure_does_not_undo_the_log(): void {
		unset( $this->images['/t/p/w500/sev.jpg'] );

		$this->assertNull( Extension::save( array( 'type' => 'tv', 'id' => 95396, 'season' => 1, 'episode' => 3 ), $this->post ) );

		$this->assertSame( 'Severance', Taxonomy::title_of( $this->post->ID )->name );
		$this->assertSame( '3', get_post_meta( $this->post->ID, Taxonomy::POST_EPISODE, true ) );
		$this->assertFalse( has_post_thumbnail( $this->post->ID ) );
	}

	public function test_the_title_filter_makes_no_request_and_leaves_other_posts_alone(): void {
		Extension::save( array( 'type' => 'movie', 'id' => 11 ), $this->post );
		$this->requests = array();

		$this->assertSame( 'Watched Star Wars (1977)', $this->title_for( $this->post ) );
		$this->assertSame( 'Status — today', $this->title_for( $this->new_post() ) );
		$this->assertSame( array(), $this->requests );
	}

	public function test_a_title_without_a_year_is_titled_without_one(): void {
		$this->api['/3/movie/12'] = array( 200, array( 'id' => 12, 'title' => 'Untitled Project' ) );

		Extension::save( array( 'type' => 'movie', 'id' => 12 ), $this->post );

		$this->assertSame( 'Watched Untitled Project', $this->title_for( $this->post ) );
	}

	public function test_the_schema_allows_only_the_four_identifiers(): void {
		$schema = Extension::schema();

		$this->assertFalse( $schema['additionalProperties'] );
		$this->assertSame( array( 'type', 'id', 'season', 'episode' ), array_keys( $schema['properties'] ) );
		$this->assertTrue( rest_validate_value_from_schema( array( 'type' => 'tv', 'id' => 1, 'season' => 0 ), $schema ) );
		$this->assertWPError( rest_validate_value_from_schema( array( 'type' => 'tv', 'id' => 1, 'title' => 'x' ), $schema ) );
		$this->assertWPError( rest_validate_value_from_schema( array( 'type' => 'tv' ), $schema ) );
		$this->assertWPError( rest_validate_value_from_schema( array( 'type' => 'person', 'id' => 1 ), $schema ) );
		$this->assertWPError( rest_validate_value_from_schema( array( 'type' => 'tv', 'id' => 1, 'episode' => 0 ), $schema ) );
	}

	/*
	 * Through QuickPostr. Skipped when QuickPostr is not in the environment.
	 */

	private function compose( array $ext, string $content = '' ): WP_REST_Response {
		if ( ! function_exists( 'quickpostr_get_extensions' ) ) {
			$this->markTestSkipped( 'QuickPostr is not loaded.' );
		}

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'title'          => '',
					'content'        => $content,
					'status'         => 'publish',
					'meta'           => array( '_quickpostr_post' => '1' ),
					'quickpostr_ext' => array( 'watched' => $ext ),
				)
			)
		);

		return rest_get_server()->dispatch( $request );
	}

	public function test_quickpostr_registers_the_extension_as_standalone(): void {
		if ( ! function_exists( 'quickpostr_get_extensions' ) ) {
			$this->markTestSkipped( 'QuickPostr is not loaded.' );
		}

		$extension = quickpostr_get_extensions()['watched'];

		$this->assertSame( Extension::SCRIPT_HANDLE, $extension['script'] );
		$this->assertTrue( $extension['standalone'] );
	}

	public function test_quickpostr_is_given_the_chip_label(): void {
		if ( ! function_exists( 'quickpostr_get_extensions' ) ) {
			$this->markTestSkipped( 'QuickPostr is not loaded.' );
		}

		$extension = quickpostr_get_extensions()['watched'];
		if ( ! array_key_exists( 'label', $extension ) ) {
			$this->markTestSkipped( 'This QuickPostr is older than 0.24.0 and keeps no label.' );
		}

		$this->assertSame( 'Watched', $extension['label'] );
	}

	public function test_a_film_posts_with_no_text_through_quickpostr(): void {
		$response = $this->compose( array( 'type' => 'movie', 'id' => 11 ) );

		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$post = get_post( $response->get_data()['id'] );
		$this->assertSame( '', $post->post_content );
		$this->assertSame( 'Watched Star Wars (1977)', $post->post_title );
		$this->assertSame( 'Star Wars', Taxonomy::title_of( $post->ID )->name );
		$this->assertTrue( has_post_thumbnail( $post->ID ) );
		$this->assertStringNotContainsString( self::TOKEN, wp_json_encode( $response->get_data() ) );
	}

	public function test_an_episode_posts_with_text_through_quickpostr(): void {
		$response = $this->compose( array( 'type' => 'tv', 'id' => 95396, 'season' => 1, 'episode' => 3 ), 'What a cliffhanger.' );

		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$post = get_post( $response->get_data()['id'] );
		$this->assertSame( 'Watched Severance S1E3', $post->post_title );
		$this->assertSame( 'In Perpetuity', get_post_meta( $post->ID, Taxonomy::POST_EPISODE_NAME, true ) );
		$this->assertSame( 3, $response->get_data()['meta'][ Taxonomy::POST_EPISODE ] );
	}

	public function test_an_unknown_id_still_posts_with_the_fallback_title(): void {
		$response = $this->compose( array( 'type' => 'movie', 'id' => 999 ) );

		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$post = get_post( $response->get_data()['id'] );
		$this->assertStringStartsWith( 'Status', $post->post_title );
		$this->assertSame( array(), $this->titles() );
		$this->assertFalse( has_post_thumbnail( $post->ID ) );
	}

	public function test_a_value_with_extra_keys_is_rejected_before_any_post_exists(): void {
		$before   = wp_count_posts()->publish;
		$response = $this->compose( array( 'type' => 'movie', 'id' => 11, 'title' => 'Injected', 'poster_path' => '/evil.jpg' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( $before, wp_count_posts()->publish );
		$this->assertSame( array(), $this->requests );
	}
}
