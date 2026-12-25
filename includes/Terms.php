<?php
/**
 * Finds or creates the term for a TMDB title.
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
 * Term service.
 *
 * A term is identified by its TMDB ID and media type, not by its name: a
 * film and a show can share a name, and TMDB numbers them separately.
 */
class Terms {

	/**
	 * How long stored TMDB data is used before it is fetched again.
	 * TMDB's API terms forbid caching it for longer than six months.
	 */
	public const MAX_AGE = 6 * MONTH_IN_SECONDS;

	/**
	 * Find the term for a title, or create it, and record what TMDB said.
	 *
	 * @param array{id: int, type: string, title: string, year: int} $title A title from Tmdb::title().
	 * @return array{term_id: int, stale: bool}|WP_Error `stale` is true when the term existed with data older than MAX_AGE.
	 */
	public static function ensure( array $title ): array|WP_Error {
		$term_id = self::find( $title['id'], $title['type'] );
		$stale   = false;

		if ( 0 === $term_id ) {
			$term_id = self::create( $title );
			if ( is_wp_error( $term_id ) ) {
				return $term_id;
			}
		} else {
			$stale = time() - (int) get_term_meta( $term_id, Taxonomy::TERM_FETCHED, true ) > self::MAX_AGE;
			if ( $stale ) {
				// The slug stays: it is the archive URL.
				wp_update_term( $term_id, Taxonomy::TAXONOMY, array( 'name' => $title['title'] ) );
			}
		}

		update_term_meta( $term_id, Taxonomy::TERM_TMDB_ID, $title['id'] );
		update_term_meta( $term_id, Taxonomy::TERM_MEDIA_TYPE, $title['type'] );
		update_term_meta( $term_id, Taxonomy::TERM_FETCHED, time() );
		if ( $title['year'] > 0 ) {
			update_term_meta( $term_id, Taxonomy::TERM_YEAR, $title['year'] );
		} else {
			delete_term_meta( $term_id, Taxonomy::TERM_YEAR );
		}

		return array(
			'term_id' => $term_id,
			'stale'   => $stale,
		);
	}

	/**
	 * The term for a TMDB ID and media type.
	 *
	 * @param int    $tmdb_id TMDB ID.
	 * @param string $type    'movie' or 'tv'.
	 * @return int Term ID, or 0 when there is none.
	 */
	public static function find( int $tmdb_id, string $type ): int {
		$ids = get_terms(
			array(
				'taxonomy'   => Taxonomy::TAXONOMY,
				'hide_empty' => false,
				'number'     => 1,
				'fields'     => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One lookup per log, on the term meta table, bounded by the taxonomy.
				'meta_query' => array(
					array(
						'key'   => Taxonomy::TERM_TMDB_ID,
						'value' => $tmdb_id,
						'type'  => 'NUMERIC',
					),
					array(
						'key'   => Taxonomy::TERM_MEDIA_TYPE,
						'value' => $type,
					),
				),
			)
		);

		return is_array( $ids ) && ! empty( $ids ) ? (int) $ids[0] : 0;
	}

	/**
	 * The slug for a title: {title}-{type}-{tmdb id}, e.g. severance-tv-95396.
	 *
	 * @param array{id: int, type: string, title: string} $title Title.
	 * @return string
	 */
	public static function slug( array $title ): string {
		// Cut long titles so the type and ID always fit in the 200-character
		// slug column; a cut inside a percent-escape drops the fragment.
		$base = substr( sanitize_title( $title['title'] ), 0, 150 );
		$base = rtrim( (string) preg_replace( '/%[0-9a-f]?$/i', '', $base ), '-' );

		return ( '' === $base ? 'title' : $base ) . '-' . $title['type'] . '-' . $title['id'];
	}

	/**
	 * Create the term for a title.
	 *
	 * Two saves can race to create the same title, and a term can be left
	 * without its meta if an earlier save stopped half way. Both end in
	 * `term_exists`; the existing term is then looked up by its slug, which
	 * carries the type and the TMDB ID, and used.
	 *
	 * @param array{id: int, type: string, title: string, year: int} $title Title.
	 * @return int|WP_Error Term ID.
	 */
	private static function create( array $title ): int|WP_Error {
		$slug   = self::slug( $title );
		$result = wp_insert_term( $title['title'], Taxonomy::TAXONOMY, array( 'slug' => $slug ) );

		if ( ! is_wp_error( $result ) ) {
			return (int) $result['term_id'];
		}

		if ( 'term_exists' === $result->get_error_code() ) {
			$existing = get_term_by( 'slug', $slug, Taxonomy::TAXONOMY );
			if ( $existing instanceof \WP_Term ) {
				return $existing->term_id;
			}
		}

		return $result;
	}
}
