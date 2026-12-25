<?php
/**
 * QuickPostr composer integration.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

namespace WatchLogr;

use WP_Error;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the "Watched" chip with QuickPostr's extension API.
 *
 * The value the composer sends is only `{ type, id, season?, episode? }`.
 * Everything stored (the name, the year, the poster, the episode name) is
 * fetched again from TMDB by ID on the server, so nothing a browser sends
 * is written into a term name or the media library.
 */
class Extension {

	/**
	 * Extension name, the key under `quickpostr_ext` in the post request.
	 */
	public const NAME = 'watched';

	/**
	 * Script handle QuickPostr enqueues alongside the composer.
	 */
	public const SCRIPT_HANDLE = 'watchlogr-quickpostr';

	/**
	 * QuickPostr's registry script, which the chip registers into.
	 */
	private const REGISTRY_HANDLE = 'quickpostr-extensions';

	/**
	 * Thumbnail size the composer shows next to a search result.
	 */
	private const THUMBNAIL_SIZE = 'w92';

	/**
	 * Register hooks.
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register_assets' ) );
		add_action( 'quickpostr_register_extensions', array( $this, 'register_extension' ) );
		add_filter( 'quickpostr_generated_title', array( self::class, 'generated_title' ), 10, 2 );
	}

	/**
	 * Register the chip script and the shared stylesheet. Registered only:
	 * QuickPostr enqueues them where the composer renders.
	 */
	public function register_assets(): void {
		if ( ! function_exists( 'quickpostr_register_extension' ) ) {
			return;
		}

		Assets::register_script( self::SCRIPT_HANDLE, 'quickpostr', array( self::REGISTRY_HANDLE ) );
		Assets::register_style();
	}

	/**
	 * Register the `watched` extension. Runs on `quickpostr_register_extensions`.
	 *
	 * `standalone` lets a status be posted with a picked title and no text.
	 * QuickPostr before 0.23.0 ignores the flag and keeps requiring text.
	 */
	public function register_extension(): void {
		if ( ! function_exists( 'quickpostr_register_extension' ) ) {
			return;
		}

		quickpostr_register_extension(
			self::NAME,
			array(
				'script'        => self::SCRIPT_HANDLE,
				'style'         => Assets::STYLE_HANDLE,
				'schema'        => self::schema(),
				'save_callback' => array( self::class, 'save' ),
				'config'        => array( self::class, 'config' ),
				'standalone'    => true,
				// The row name under Settings > QuickPostr > Chip Order
				// (QuickPostr 0.24.0+; older versions ignore it).
				'label'         => __( 'Watched', 'watchlogr' ),
			)
		);
	}

	/**
	 * JSON Schema for the extension value.
	 *
	 * @return array<string, mixed>
	 */
	public static function schema(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'type', 'id' ),
			'properties'           => array(
				'type'    => array(
					'type' => 'string',
					'enum' => Tmdb::TYPES,
				),
				'id'      => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				// 0 is the Specials season.
				'season'  => array(
					'type'    => 'integer',
					'minimum' => 0,
				),
				'episode' => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
			),
		);
	}

	/**
	 * What the chip needs to know. Never the token.
	 *
	 * @return array{hasToken: bool, canManage: bool, settingsUrl: string, posterBase: string}
	 */
	public static function config(): array {
		$can_manage = current_user_can( 'manage_options' );

		return array(
			'hasToken'    => Settings::has_token(),
			'canManage'   => $can_manage,
			'settingsUrl' => $can_manage ? Settings::url() : '',
			'posterBase'  => 'https://image.tmdb.org/t/p/' . self::THUMBNAIL_SIZE,
		);
	}

	/**
	 * Save a logged title to the post.
	 *
	 * Every check runs before anything is written, so a value that fails
	 * (an unknown ID, an episode that is not in the season, TMDB being
	 * down) leaves the post without a term, meta or poster.
	 *
	 * @param mixed   $value The submitted `quickpostr_ext.watched` object.
	 * @param WP_Post $post  The post being created or updated.
	 * @return WP_Error|null Error when nothing was saved.
	 */
	public static function save( mixed $value, WP_Post $post ): ?WP_Error {
		$log = self::parse( $value, $post );
		if ( is_wp_error( $log ) ) {
			return $log;
		}

		$title = Tmdb::title( $log['type'], $log['id'] );
		if ( is_wp_error( $title ) ) {
			return $title;
		}

		$episode_name = self::check_episode( $log, $title );
		if ( is_wp_error( $episode_name ) ) {
			return $episode_name;
		}

		$term = Terms::ensure( $title );
		if ( is_wp_error( $term ) ) {
			return $term;
		}

		// Replaces any title already on the post. The taxonomy's own listener
		// clears old season and episode meta when the title changes.
		$set = wp_set_object_terms( $post->ID, array( $term['term_id'] ), Taxonomy::TAXONOMY );
		if ( is_wp_error( $set ) ) {
			return $set;
		}

		self::write_meta( $post->ID, $log, $episode_name );
		Poster::ensure( $term['term_id'], $title, $post->ID, $term['stale'] );

		return null;
	}

	/**
	 * Check the caller and the shape of the value.
	 *
	 * Core has validated the value against schema() when it came through
	 * QuickPostr; the checks are repeated because this method is public.
	 *
	 * @param mixed   $value Submitted value.
	 * @param WP_Post $post  The post.
	 * @return array{type: string, id: int, season: int|null, episode: int|null}|WP_Error
	 */
	private static function parse( mixed $value, WP_Post $post ): array|WP_Error {
		$taxonomy = get_taxonomy( Taxonomy::TAXONOMY );
		if ( ! $taxonomy || 'post' !== $post->post_type || ! current_user_can( $taxonomy->cap->assign_terms ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return new WP_Error( 'watchlogr_forbidden', __( 'You are not allowed to log a title on this post.', 'watchlogr' ) );
		}

		$invalid = new WP_Error( 'watchlogr_invalid', __( 'That is not a title WatchLogr can log.', 'watchlogr' ) );

		if ( ! is_array( $value ) || ! in_array( $value['type'] ?? null, Tmdb::TYPES, true ) ) {
			return $invalid;
		}

		$log = array(
			'type'    => $value['type'],
			'id'      => self::whole_number( $value['id'] ?? null ),
			'season'  => self::whole_number( $value['season'] ?? null ),
			'episode' => self::whole_number( $value['episode'] ?? null ),
		);

		$has_season  = array_key_exists( 'season', $value );
		$has_episode = array_key_exists( 'episode', $value );

		$bad_id      = null === $log['id'] || $log['id'] < 1;
		$bad_season  = $has_season && null === $log['season'];
		$bad_episode = $has_episode && ( null === $log['episode'] || $log['episode'] < 1 );
		// A film has no seasons, and an episode means nothing without one.
		$misplaced = ( 'movie' === $log['type'] && ( $has_season || $has_episode ) ) || ( $has_episode && ! $has_season );

		return $bad_id || $bad_season || $bad_episode || $misplaced ? $invalid : $log;
	}

	/**
	 * Confirm the season and episode exist for the show.
	 *
	 * @param array{type: string, id: int, season: int|null, episode: int|null} $log   The parsed value.
	 * @param array<string, mixed>                                              $title The title from TMDB.
	 * @return string|WP_Error The episode name ('' when no episode was logged), or an error.
	 */
	private static function check_episode( array $log, array $title ): string|WP_Error {
		if ( null === $log['season'] ) {
			return '';
		}

		$not_found = new WP_Error( 'watchlogr_tmdb_not_found', __( 'TMDB does not list that season or episode for the show.', 'watchlogr' ) );

		$seasons = array_column( (array) ( $title['seasons'] ?? array() ), 'season_number' );
		if ( ! in_array( $log['season'], $seasons, true ) ) {
			return $not_found;
		}

		if ( null === $log['episode'] ) {
			return '';
		}

		$episodes = Tmdb::episodes( $log['id'], $log['season'] );
		if ( is_wp_error( $episodes ) ) {
			return $episodes;
		}

		foreach ( $episodes as $episode ) {
			if ( $episode['episode_number'] === $log['episode'] ) {
				return $episode['name'];
			}
		}

		return $not_found;
	}

	/**
	 * Write the season, episode and episode name; remove the ones not logged.
	 *
	 * @param int                                        $post_id      Post ID.
	 * @param array{season: int|null, episode: int|null} $log          The parsed value.
	 * @param string                                     $episode_name Episode name from TMDB.
	 */
	private static function write_meta( int $post_id, array $log, string $episode_name ): void {
		$meta = array(
			Taxonomy::POST_SEASON       => $log['season'],
			Taxonomy::POST_EPISODE      => $log['episode'],
			Taxonomy::POST_EPISODE_NAME => '' === $episode_name ? null : $episode_name,
		);

		foreach ( $meta as $key => $meta_value ) {
			if ( null === $meta_value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $meta_value );
			}
		}
	}

	/**
	 * A non-negative whole number, or null for anything else.
	 *
	 * @param mixed $value Submitted value.
	 * @return int|null
	 */
	private static function whole_number( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : null;
		}

		return is_string( $value ) && ctype_digit( $value ) ? (int) $value : null;
	}

	/**
	 * What a post logs, read from its saved term and meta.
	 *
	 * @param int $post_id Post ID.
	 * @return array{term: \WP_Term, type: string, year: int, season: int|null, episode: int|null, episode_name: string}|null Null when the post logs nothing.
	 */
	public static function log_of( int $post_id ): ?array {
		$term = Taxonomy::title_of( $post_id );
		if ( null === $term ) {
			return null;
		}

		$has_season  = metadata_exists( 'post', $post_id, Taxonomy::POST_SEASON );
		$has_episode = $has_season && metadata_exists( 'post', $post_id, Taxonomy::POST_EPISODE );

		return array(
			'term'         => $term,
			'type'         => (string) get_term_meta( $term->term_id, Taxonomy::TERM_MEDIA_TYPE, true ),
			'year'         => (int) get_term_meta( $term->term_id, Taxonomy::TERM_YEAR, true ),
			'season'       => $has_season ? (int) get_post_meta( $post_id, Taxonomy::POST_SEASON, true ) : null,
			'episode'      => $has_episode ? (int) get_post_meta( $post_id, Taxonomy::POST_EPISODE, true ) : null,
			'episode_name' => $has_episode ? (string) get_post_meta( $post_id, Taxonomy::POST_EPISODE_NAME, true ) : '',
		);
	}

	/**
	 * Title a composer post after what it logs.
	 *
	 * Built only from the term and meta save() stored; QuickPostr runs save
	 * callbacks before it generates the title. No request goes to TMDB here.
	 *
	 * @param mixed $title The title QuickPostr generated.
	 * @param mixed $post  The post.
	 * @return mixed The title to use.
	 */
	public static function generated_title( mixed $title, mixed $post ): mixed {
		if ( ! $post instanceof WP_Post ) {
			return $title;
		}

		$log = self::log_of( $post->ID );
		if ( null === $log ) {
			return $title;
		}

		$name = $log['term']->name;

		if ( null !== $log['episode'] ) {
			/* translators: 1: show name, 2: season number, 3: episode number. */
			return sprintf( __( 'Watched %1$s S%2$dE%3$d', 'watchlogr' ), $name, $log['season'], $log['episode'] );
		}

		if ( 0 === $log['season'] ) {
			/* translators: %s: show name. */
			return sprintf( __( 'Watched %s Specials', 'watchlogr' ), $name );
		}

		if ( null !== $log['season'] ) {
			/* translators: 1: show name, 2: season number. */
			return sprintf( __( 'Watched %1$s Season %2$d', 'watchlogr' ), $name, $log['season'] );
		}

		if ( $log['year'] > 0 ) {
			/* translators: 1: film or show name, 2: year. */
			return sprintf( __( 'Watched %1$s (%2$d)', 'watchlogr' ), $name, $log['year'] );
		}

		/* translators: %s: film or show name. */
		return sprintf( __( 'Watched %s', 'watchlogr' ), $name );
	}
}
