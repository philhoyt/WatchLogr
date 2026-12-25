<?php
/**
 * TMDB API client.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

namespace WatchLogr;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Server-side requests to api.themoviedb.org.
 *
 * Every request goes to one fixed host with the site's token in an
 * Authorization header. Results are trimmed to the fields WatchLogr uses
 * before they are cached or returned, and errors carry a code, a message
 * and a status only: never the request, its headers or the token.
 */
class Tmdb {

	/**
	 * The only host this client talks to.
	 */
	private const HOST = 'https://api.themoviedb.org';

	/**
	 * Seconds to wait for TMDB.
	 */
	private const TIMEOUT = 8;

	/**
	 * Transient prefix, also used to clear the cache.
	 */
	public const CACHE_PREFIX = 'watchlogr_tmdb_';

	/**
	 * Most search results returned.
	 */
	public const MAX_RESULTS = 10;

	/**
	 * Media types WatchLogr logs. People and anything else are dropped.
	 */
	public const TYPES = array( 'movie', 'tv' );

	/**
	 * What a poster path from TMDB looks like.
	 */
	public const POSTER_PATH_PATTERN = '#^/[A-Za-z0-9_-]+\.(jpg|png)$#';

	/**
	 * Search films and shows by name.
	 *
	 * @param string $query Search text.
	 * @return array<int, array{id: int, type: string, title: string, year: int, poster_path: string}>|WP_Error
	 */
	public static function search( string $query ): array|WP_Error {
		$query = trim( $query );

		return self::cached(
			'search:' . strtolower( $query ),
			HOUR_IN_SECONDS,
			static function () use ( $query ): array|WP_Error {
				$body = self::request(
					'/3/search/multi',
					array(
						'query'         => $query,
						'include_adult' => 'false',
						'page'          => 1,
					)
				);
				if ( is_wp_error( $body ) ) {
					return $body;
				}

				$results = array();
				foreach ( (array) ( $body['results'] ?? array() ) as $item ) {
					$title = is_array( $item ) ? self::trim_title( $item, (string) ( $item['media_type'] ?? '' ) ) : null;
					if ( null !== $title ) {
						$results[] = $title;
					}
					if ( count( $results ) >= self::MAX_RESULTS ) {
						break;
					}
				}

				return $results;
			}
		);
	}

	/**
	 * Fetch one film or show by its TMDB ID.
	 *
	 * @param string $type 'movie' or 'tv'.
	 * @param int    $id   TMDB ID.
	 * @return array{id: int, type: string, title: string, year: int, poster_path: string, seasons?: array<int, array{season_number: int, name: string, episode_count: int}>}|WP_Error
	 */
	public static function title( string $type, int $id ): array|WP_Error {
		if ( ! in_array( $type, self::TYPES, true ) || $id < 1 ) {
			return new WP_Error( 'watchlogr_tmdb_not_found', __( 'TMDB does not know that title.', 'watchlogr' ), array( 'status' => 404 ) );
		}

		return self::cached(
			$type . ':' . $id,
			DAY_IN_SECONDS,
			static function () use ( $type, $id ): array|WP_Error {
				$body = self::request( '/3/' . $type . '/' . $id );
				if ( is_wp_error( $body ) ) {
					return $body;
				}

				$title = self::trim_title( $body, $type );
				if ( null === $title || $title['id'] !== $id ) {
					return new WP_Error( 'watchlogr_tmdb_error', __( 'TMDB sent a response WatchLogr could not read.', 'watchlogr' ), array( 'status' => 502 ) );
				}

				if ( 'tv' === $type ) {
					$title['seasons'] = self::trim_seasons( (array) ( $body['seasons'] ?? array() ) );
				}

				return $title;
			}
		);
	}

	/**
	 * Fetch the episodes of one season.
	 *
	 * @param int $id     TMDB series ID.
	 * @param int $season Season number; 0 is Specials.
	 * @return array<int, array{episode_number: int, name: string, air_date: string}>|WP_Error
	 */
	public static function episodes( int $id, int $season ): array|WP_Error {
		if ( $id < 1 || $season < 0 ) {
			return new WP_Error( 'watchlogr_tmdb_not_found', __( 'TMDB does not know that season.', 'watchlogr' ), array( 'status' => 404 ) );
		}

		return self::cached(
			'tv:' . $id . ':season:' . $season,
			DAY_IN_SECONDS,
			static function () use ( $id, $season ): array|WP_Error {
				$body = self::request( '/3/tv/' . $id . '/season/' . $season );
				if ( is_wp_error( $body ) ) {
					return $body;
				}

				$episodes = array();
				foreach ( (array) ( $body['episodes'] ?? array() ) as $episode ) {
					if ( ! is_array( $episode ) || ! isset( $episode['episode_number'] ) || ! is_numeric( $episode['episode_number'] ) ) {
						continue;
					}
					$episodes[] = array(
						'episode_number' => (int) $episode['episode_number'],
						'name'           => sanitize_text_field( (string) ( $episode['name'] ?? '' ) ),
						'air_date'       => self::date( $episode['air_date'] ?? '' ),
					);
				}

				return $episodes;
			}
		);
	}

	/**
	 * Check that the configured token is accepted. Never cached.
	 *
	 * @return true|WP_Error
	 */
	public static function authenticate(): bool|WP_Error {
		$body = self::request( '/3/authentication' );

		return is_wp_error( $body ) ? $body : true;
	}

	/**
	 * Delete every cached TMDB response.
	 */
	public static function flush_cache(): void {
		self::delete_transients( self::CACHE_PREFIX );
	}

	/**
	 * Delete every transient whose name starts with a prefix.
	 *
	 * Transients live in the options table unless a persistent object cache
	 * is in use; there they cannot be listed and expire by themselves, within
	 * a day at most. Each one found is removed with delete_transient() so the
	 * options cache is cleared with the row.
	 *
	 * @param string $prefix Transient name prefix.
	 */
	public static function delete_transients( string $prefix ): void {
		global $wpdb;

		$marker = '_transient_';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- There is no API to list transients by prefix.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $marker . $prefix ) . '%' ) );

		foreach ( $names as $name ) {
			delete_transient( substr( $name, strlen( $marker ) ) );
		}
	}

	/**
	 * The language TMDB should answer in, as a tag like en-US.
	 *
	 * @return string
	 */
	public static function language(): string {
		/**
		 * Filters the language sent to TMDB.
		 *
		 * @since 0.1.0
		 *
		 * @param string $language A tag such as en-US or de-DE. Defaults to the site locale.
		 */
		$language = (string) apply_filters( 'watchlogr_tmdb_language', str_replace( '_', '-', get_locale() ) );

		return 1 === preg_match( '/^[a-z]{2,3}(-[A-Z]{2})?$/', $language ) ? $language : 'en-US';
	}

	/**
	 * Return a cached value or build and cache it. Errors are not cached.
	 *
	 * @param string   $key     What is being fetched; hashed with the language.
	 * @param int      $ttl     Seconds to keep it.
	 * @param callable $builder Returns the value or a WP_Error.
	 * @return array<mixed>|WP_Error
	 */
	private static function cached( string $key, int $ttl, callable $builder ): array|WP_Error {
		// Checked first so a removed token stops cached answers too.
		if ( ! Settings::has_token() ) {
			return self::no_token();
		}

		$transient = self::CACHE_PREFIX . md5( self::language() . '|' . $key );
		$cached    = get_transient( $transient );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$value = $builder();
		if ( ! is_wp_error( $value ) ) {
			set_transient( $transient, $value, $ttl );
		}

		return $value;
	}

	/**
	 * GET a TMDB path and decode the JSON body.
	 *
	 * @param string               $path  Path starting with /3/.
	 * @param array<string, mixed> $query Query arguments.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function request( string $path, array $query = array() ): array|WP_Error {
		$token = Settings::token();
		if ( '' === $token ) {
			return self::no_token();
		}

		$query['language'] = self::language();

		$response = wp_remote_get(
			add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $query ) ), self::HOST . $path ),
			array(
				'timeout'     => self::TIMEOUT,
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			// The transport's own message can name the URL; ours does not.
			return new WP_Error( 'watchlogr_tmdb_unreachable', __( 'TMDB could not be reached.', 'watchlogr' ), array( 'status' => 502 ) );
		}

		$error = self::error_for_status( (int) wp_remote_retrieve_response_code( $response ) );
		if ( null !== $error ) {
			return $error;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'watchlogr_tmdb_error', __( 'TMDB sent a response WatchLogr could not read.', 'watchlogr' ), array( 'status' => 502 ) );
		}

		return $body;
	}

	/**
	 * Map a TMDB HTTP status to an error, or null for success.
	 *
	 * @param int $status HTTP status from TMDB.
	 * @return WP_Error|null
	 */
	private static function error_for_status( int $status ): ?WP_Error {
		if ( 200 === $status ) {
			return null;
		}

		switch ( $status ) {
			case 401:
				// 502, not 401: the visitor's own login is fine, the site's token is not.
				return new WP_Error( 'watchlogr_tmdb_unauthorized', __( 'TMDB rejected the API token.', 'watchlogr' ), array( 'status' => 502 ) );
			case 404:
				return new WP_Error( 'watchlogr_tmdb_not_found', __( 'TMDB does not know that title.', 'watchlogr' ), array( 'status' => 404 ) );
			case 429:
				return new WP_Error( 'watchlogr_tmdb_rate_limited', __( 'TMDB is receiving too many requests. Try again in a moment.', 'watchlogr' ), array( 'status' => 429 ) );
			default:
				return new WP_Error( 'watchlogr_tmdb_error', __( 'TMDB returned an error.', 'watchlogr' ), array( 'status' => 502 ) );
		}
	}

	/**
	 * The error for a site with no token.
	 *
	 * @return WP_Error
	 */
	private static function no_token(): WP_Error {
		return new WP_Error( 'watchlogr_no_token', __( 'No TMDB token is configured.', 'watchlogr' ), array( 'status' => 503 ) );
	}

	/**
	 * Reduce a TMDB film or show to the fields WatchLogr uses.
	 *
	 * @param array<string, mixed> $item A search result or a details response.
	 * @param string               $type 'movie' or 'tv'; anything else is dropped.
	 * @return array{id: int, type: string, title: string, year: int, poster_path: string}|null
	 */
	private static function trim_title( array $item, string $type ): ?array {
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return null;
		}

		// TMDB names the same things differently for films and shows.
		$fields = 'movie' === $type ? array( 'title', 'release_date' ) : array( 'name', 'first_air_date' );
		$id     = is_numeric( $item['id'] ?? null ) ? (int) $item['id'] : 0;
		$title  = sanitize_text_field( (string) ( $item[ $fields[0] ] ?? '' ) );
		if ( $id < 1 || '' === $title ) {
			return null;
		}

		$date = self::date( $item[ $fields[1] ] ?? '' );

		return array(
			'id'          => $id,
			'type'        => $type,
			'title'       => $title,
			'year'        => (int) substr( $date, 0, 4 ),
			'poster_path' => self::poster_path( $item['poster_path'] ?? '' ),
		);
	}

	/**
	 * A poster path from TMDB, or '' when it is missing or not one.
	 *
	 * @param mixed $value The `poster_path` field.
	 * @return string
	 */
	private static function poster_path( mixed $value ): string {
		return is_string( $value ) && 1 === preg_match( self::POSTER_PATH_PATTERN, $value ) ? $value : '';
	}

	/**
	 * Reduce a show's seasons to number, name and episode count.
	 *
	 * @param array<int, mixed> $seasons The `seasons` array from TMDB.
	 * @return array<int, array{season_number: int, name: string, episode_count: int}>
	 */
	private static function trim_seasons( array $seasons ): array {
		$trimmed = array();
		foreach ( $seasons as $season ) {
			if ( ! is_array( $season ) || ! isset( $season['season_number'] ) || ! is_numeric( $season['season_number'] ) ) {
				continue;
			}
			$trimmed[] = array(
				'season_number' => (int) $season['season_number'],
				'name'          => sanitize_text_field( (string) ( $season['name'] ?? '' ) ),
				'episode_count' => (int) ( $season['episode_count'] ?? 0 ),
			);
		}

		return $trimmed;
	}

	/**
	 * A YYYY-MM-DD date from TMDB, or '' when it is missing or malformed.
	 *
	 * @param mixed $value The date field.
	 * @return string
	 */
	private static function date( mixed $value ): string {
		return is_string( $value ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
	}
}
