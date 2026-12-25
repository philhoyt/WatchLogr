<?php
/**
 * Uninstall routine.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

namespace WatchLogr;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Removes what WatchLogr stored. Called from uninstall.php.
 *
 * The token and the cached TMDB responses always go. Logged titles, their
 * meta and the posters in the media library are the site's content and
 * stay, unless `WATCHLOGR_REMOVE_DATA` is defined as true in wp-config.php.
 * TMDB's API terms require purging TMDB content when you stop using the
 * API, which is what that constant is for.
 */
class Uninstall {

	/**
	 * Run the uninstall.
	 *
	 * @param bool $remove_data Also delete terms, post meta and posters.
	 */
	public static function run( bool $remove_data ): void {
		delete_option( Settings::OPTION );
		delete_option( Plugin::FLUSH_FLAG );
		// Cached TMDB responses and the per-user throttle counters.
		Tmdb::delete_transients( 'watchlogr_' );

		if ( $remove_data ) {
			self::remove_data();
		}
	}

	/**
	 * Delete the posters WatchLogr saved, the terms and the post meta.
	 *
	 * Only attachments recorded on a term are deleted, and each is first
	 * removed as featured image from the posts that use it.
	 */
	private static function remove_data(): void {
		// The plugin is not loaded during uninstall, so the taxonomy is not
		// registered; term functions need it.
		if ( ! taxonomy_exists( Taxonomy::TAXONOMY ) ) {
			register_taxonomy( Taxonomy::TAXONOMY, 'post', array( 'public' => false ) );
		}

		$term_ids = get_terms(
			array(
				'taxonomy'   => Taxonomy::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);

		foreach ( is_array( $term_ids ) ? $term_ids : array() as $term_id ) {
			$poster_id = (int) get_term_meta( (int) $term_id, Taxonomy::TERM_POSTER_ID, true );

			// Only a file WatchLogr itself saved for this term.
			if ( $poster_id > 0 && (int) get_post_meta( $poster_id, Poster::ATTACHMENT_FLAG, true ) === (int) $term_id ) {
				delete_metadata( 'post', 0, '_thumbnail_id', (string) $poster_id, true );
				wp_delete_attachment( $poster_id, true );
			}

			wp_delete_term( (int) $term_id, Taxonomy::TAXONOMY );
		}

		foreach ( Taxonomy::POST_META_KEYS as $key ) {
			delete_post_meta_by_key( $key );
		}
	}
}
