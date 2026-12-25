<?php
/**
 * REST proxy for TMDB.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

namespace WatchLogr;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Routes under watchlogr/v1.
 *
 * The composer asks these routes instead of TMDB, so the token stays on the
 * server. They are read-only, limited to people who can write posts, capped
 * per user, and return only the fields the composer shows.
 */
class Rest {

	/**
	 * Route namespace.
	 */
	public const ROUTE_NAMESPACE = 'watchlogr/v1';

	/**
	 * Longest search text accepted.
	 */
	public const MAX_QUERY_LENGTH = 100;

	/**
	 * Requests one user may make per window.
	 */
	public const RATE_LIMIT = 60;

	/**
	 * Length of the throttle window in seconds.
	 */
	private const RATE_WINDOW = MINUTE_IN_SECONDS;

	/**
	 * Upper bound for a TMDB ID. IDs are far below it today.
	 */
	private const MAX_ID = 999999999;

	/**
	 * Upper bound for a season number. Long-running daily shows use years.
	 */
	private const MAX_SEASON = 9999;

	/**
	 * Register hooks.
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public function register_routes(): void {
		$id_arg = array(
			'type'     => 'integer',
			'required' => true,
			'minimum'  => 1,
			'maximum'  => self::MAX_ID,
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/search',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'search' ),
				'permission_callback' => array( $this, 'can_log' ),
				'args'                => array(
					'query' => array(
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => array( self::class, 'validate_query' ),
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/tv/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'seasons' ),
				'permission_callback' => array( $this, 'can_log' ),
				'args'                => array( 'id' => $id_arg ),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/tv/(?P<id>\d+)/season/(?P<season>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'episodes' ),
				'permission_callback' => array( $this, 'can_log' ),
				'args'                => array(
					'id'     => $id_arg,
					'season' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 0,
						'maximum'  => self::MAX_SEASON,
					),
				),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/connection',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'connection' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);
	}

	/**
	 * Whether the current user may use the proxy: anyone who can write posts.
	 *
	 * @return true|WP_Error
	 */
	public function can_log(): bool|WP_Error {
		return current_user_can( 'edit_posts' ) ? true : self::forbidden();
	}

	/**
	 * Whether the current user may run the connection test.
	 *
	 * @return true|WP_Error
	 */
	public function can_manage(): bool|WP_Error {
		return current_user_can( 'manage_options' ) ? true : self::forbidden();
	}

	/**
	 * Validate the search text: 1 to 100 characters once sanitized.
	 *
	 * @param mixed $value Submitted value.
	 * @return true|WP_Error
	 */
	public static function validate_query( mixed $value ): bool|WP_Error {
		$length = is_string( $value ) ? mb_strlen( sanitize_text_field( $value ) ) : 0;

		if ( $length < 1 || $length > self::MAX_QUERY_LENGTH ) {
			return new WP_Error(
				'rest_invalid_param',
				sprintf(
					/* translators: %d: maximum number of characters. */
					__( 'The search text must be between 1 and %d characters.', 'watchlogr' ),
					self::MAX_QUERY_LENGTH
				),
				array( 'status' => 400 )
			);
		}

		return true;
	}

	/**
	 * GET /search.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function search( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->respond( static fn() => Tmdb::search( (string) $request['query'] ) );
	}

	/**
	 * GET /tv/<id>: the show's seasons.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function seasons( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->respond(
			static function () use ( $request ): array|WP_Error {
				$show = Tmdb::title( 'tv', (int) $request['id'] );

				return is_wp_error( $show ) ? $show : ( $show['seasons'] ?? array() );
			}
		);
	}

	/**
	 * GET /tv/<id>/season/<n>: the season's episodes.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function episodes( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		return $this->respond( static fn() => Tmdb::episodes( (int) $request['id'], (int) $request['season'] ) );
	}

	/**
	 * GET /connection: whether TMDB accepts the configured token.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function connection(): WP_REST_Response|WP_Error {
		$result = Tmdb::authenticate();

		return is_wp_error( $result ) ? $result : new WP_REST_Response( array( 'ok' => true ) );
	}

	/**
	 * Apply the throttle, run a TMDB lookup and wrap the result.
	 *
	 * @param callable $lookup Returns an array or a WP_Error.
	 * @return WP_REST_Response|WP_Error
	 */
	private function respond( callable $lookup ): WP_REST_Response|WP_Error {
		$throttled = self::throttle( get_current_user_id() );
		if ( is_wp_error( $throttled ) ) {
			return $throttled;
		}

		$result = $lookup();

		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result );
	}

	/**
	 * Count a request against the user's window.
	 *
	 * A fixed window kept in a transient: accurate enough to stop a runaway
	 * client, and it needs no table.
	 *
	 * @param int $user_id User making the request.
	 * @return true|WP_Error Error when the user is over the limit.
	 */
	public static function throttle( int $user_id ): bool|WP_Error {
		/**
		 * Filters how many proxy requests one user may make per minute.
		 *
		 * @since 0.1.0
		 *
		 * @param int $limit   Default 60.
		 * @param int $user_id The user making the request.
		 */
		$limit  = max( 1, (int) apply_filters( 'watchlogr_rate_limit', self::RATE_LIMIT, $user_id ) );
		$key    = 'watchlogr_rate_' . $user_id;
		$now    = time();
		$window = get_transient( $key );

		if ( ! is_array( $window ) || ! isset( $window['start'], $window['count'] ) || $now - (int) $window['start'] >= self::RATE_WINDOW ) {
			$window = array(
				'start' => $now,
				'count' => 0,
			);
		}

		if ( (int) $window['count'] >= $limit ) {
			return new WP_Error( 'watchlogr_throttled', __( 'Too many requests. Wait a minute and try again.', 'watchlogr' ), array( 'status' => 429 ) );
		}

		++$window['count'];
		set_transient( $key, $window, max( 1, self::RATE_WINDOW - ( $now - (int) $window['start'] ) ) );

		return true;
	}

	/**
	 * The error for a request without the needed capability.
	 *
	 * @return WP_Error
	 */
	private static function forbidden(): WP_Error {
		return new WP_Error( 'rest_forbidden', __( 'You are not allowed to do that.', 'watchlogr' ), array( 'status' => rest_authorization_required_code() ) );
	}
}
