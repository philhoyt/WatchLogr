<?php
/**
 * Base test case: a stored token and a mocked TMDB.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

use WatchLogr\Settings;
use WatchLogr\Tmdb;

/**
 * Every outbound HTTP request is answered here. Nothing reaches TMDB: a URL
 * with no fixture gets a 404 from the mock, and any other host an error.
 */
abstract class WatchLogr_TestCase extends WP_UnitTestCase {

	protected const TOKEN = 'test-token.abc_DEF-123';

	/**
	 * API fixtures: TMDB path => array( status, body ) or WP_Error.
	 *
	 * @var array<string, mixed>
	 */
	protected array $api = array();

	/**
	 * Image fixtures: image path => bytes, or WP_Error.
	 *
	 * @var array<string, mixed>
	 */
	protected array $images = array();

	/**
	 * Every request the code under test made.
	 *
	 * @var array<int, array{url: string, args: array}>
	 */
	protected array $requests = array();

	public function set_up(): void {
		parent::set_up();

		add_option( Settings::OPTION, self::TOKEN, '', false );
		Tmdb::flush_cache();

		$this->requests = array();
		$this->images   = array(
			'/t/p/w500/star.jpg' => self::jpeg(),
			'/t/p/w500/sev.jpg'  => self::jpeg(),
		);
		$this->api      = array(
			'/3/movie/11'              => array(
				200,
				array(
					'id'           => 11,
					'title'        => 'Star Wars',
					'release_date' => '1977-05-25',
					'poster_path'  => '/star.jpg',
					'overview'     => 'Not kept.',
				),
			),
			'/3/tv/95396'              => array(
				200,
				array(
					'id'             => 95396,
					'name'           => 'Severance',
					'first_air_date' => '2022-02-18',
					'poster_path'    => '/sev.jpg',
					'seasons'        => array(
						array( 'season_number' => 0, 'name' => 'Specials', 'episode_count' => 2, 'overview' => 'Not kept.' ),
						array( 'season_number' => 1, 'name' => 'Season 1', 'episode_count' => 3 ),
						array( 'season_number' => 2, 'name' => 'Season 2', 'episode_count' => 10 ),
					),
				),
			),
			'/3/tv/95396/season/1'     => array(
				200,
				array(
					'season_number' => 1,
					'episodes'      => array(
						array( 'episode_number' => 1, 'name' => 'Good News About Hell', 'air_date' => '2022-02-18', 'crew' => array( 'Not kept.' ) ),
						array( 'episode_number' => 2, 'name' => 'Half Loop', 'air_date' => '2022-02-18' ),
						array( 'episode_number' => 3, 'name' => 'In Perpetuity', 'air_date' => '2022-02-25' ),
					),
				),
			),
			'/3/tv/95396/season/0'     => array(
				200,
				array(
					'season_number' => 0,
					'episodes'      => array(
						array( 'episode_number' => 1, 'name' => 'Behind the Scenes', 'air_date' => '2022-03-01' ),
					),
				),
			),
			'/3/authentication'        => array( 200, array( 'success' => true ) ),
		);

		add_filter( 'pre_http_request', array( $this, 'mock_http' ), 10, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'mock_http' ), 10 );
		$this->remove_added_uploads();
		parent::tear_down();
	}

	/**
	 * Answer a request from the fixtures.
	 *
	 * @param mixed  $pre  Unused.
	 * @param array  $args Request arguments.
	 * @param string $url  Request URL.
	 * @return array|WP_Error
	 */
	public function mock_http( $pre, array $args, string $url ) {
		$this->requests[] = array(
			'url'  => $url,
			'args' => $args,
		);

		$host = wp_parse_url( $url, PHP_URL_HOST );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		if ( 'image.tmdb.org' === $host ) {
			return $this->image_response( $path, $args );
		}

		if ( 'api.themoviedb.org' !== $host ) {
			return new WP_Error( 'unexpected_request', 'Unexpected request to ' . $host );
		}

		$fixture = $this->api[ $path ] ?? array( 404, array( 'success' => false, 'status_code' => 34 ) );
		if ( is_wp_error( $fixture ) ) {
			return $fixture;
		}

		return self::response( $fixture[0], (string) wp_json_encode( $fixture[1] ) );
	}

	private function image_response( string $path, array $args ) {
		$fixture = $this->images[ $path ] ?? null;
		if ( is_wp_error( $fixture ) ) {
			return $fixture;
		}
		if ( null === $fixture ) {
			return self::response( 404, '' );
		}

		// What the HTTP API does for a streamed download.
		if ( ! empty( $args['limit_response_size'] ) ) {
			$fixture = substr( $fixture, 0, (int) $args['limit_response_size'] );
		}
		file_put_contents( $args['filename'], $fixture );

		return array( 'filename' => $args['filename'] ) + self::response( 200, '' );
	}

	private static function response( int $status, string $body ): array {
		return array(
			'headers'  => array(),
			'body'     => $body,
			'response' => array(
				'code'    => $status,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * A small real JPEG.
	 */
	protected static function jpeg(): string {
		ob_start();
		imagejpeg( imagecreatetruecolor( 20, 30 ) );
		return (string) ob_get_clean();
	}

	/**
	 * An attachment with a real image file, as an author's own photo.
	 */
	protected function photo(): int {
		$file = get_temp_dir() . 'watchlogr-photo-' . wp_generate_password( 8, false ) . '.jpg';
		file_put_contents( $file, self::jpeg() );

		return self::factory()->attachment->create_upload_object( $file );
	}

	/**
	 * Requests made to one host.
	 *
	 * @return array<int, array{url: string, args: array}>
	 */
	protected function requests_to( string $host ): array {
		return array_values(
			array_filter(
				$this->requests,
				static fn( array $request ): bool => wp_parse_url( $request['url'], PHP_URL_HOST ) === $host
			)
		);
	}

	/**
	 * Log in a new user with a role and return the ID.
	 */
	protected function log_in( string $role ): int {
		$user_id = self::factory()->user->create( array( 'role' => $role ) );
		wp_set_current_user( $user_id );
		return $user_id;
	}

	/**
	 * A published post by the current user.
	 */
	protected function new_post( array $args = array() ): WP_Post {
		return get_post(
			self::factory()->post->create(
				$args + array(
					'post_status' => 'publish',
					'post_author' => get_current_user_id(),
				)
			)
		);
	}

	/**
	 * Dispatch a GET request to a route.
	 */
	protected function get( string $route, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params( $params );
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Every term in the watched-title taxonomy.
	 *
	 * @return WP_Term[]
	 */
	protected function titles(): array {
		return get_terms(
			array(
				'taxonomy'   => \WatchLogr\Taxonomy::TAXONOMY,
				'hide_empty' => false,
			)
		);
	}
}
