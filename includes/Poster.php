<?php
/**
 * Saves a title's poster to the media library.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

namespace WatchLogr;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Poster service.
 *
 * One attachment per title, downloaded the first time the title is logged
 * and reused after that. Nothing here can fail a log: every problem ends
 * with the term simply having no poster, and the next log tries again.
 */
class Poster {

	/**
	 * Host posters are downloaded from. Fixed; never taken from input.
	 */
	private const IMAGE_BASE = 'https://image.tmdb.org/t/p/';

	/**
	 * Poster sizes TMDB serves, from /3/configuration (checked 2026-12-25).
	 */
	public const SIZES = array( 'w92', 'w154', 'w185', 'w342', 'w500', 'w780', 'original' );

	/**
	 * Size downloaded unless the watchlogr_poster_size filter says otherwise.
	 */
	private const DEFAULT_SIZE = 'w500';

	/**
	 * Largest poster kept, in bytes.
	 */
	public const MAX_BYTES = 5 * MB_IN_BYTES;

	/**
	 * Seconds to wait for the image download.
	 */
	private const TIMEOUT = 15;

	/**
	 * Blocks that mean the post carries the author's own media.
	 */
	private const OWN_MEDIA_BLOCKS = array( 'core/image', 'core/gallery', 'core/video' );

	/**
	 * Attachment meta marking a poster WatchLogr saved, holding the term ID.
	 */
	public const ATTACHMENT_FLAG = '_watchlogr_poster';

	/**
	 * Make sure the title has a poster and the post a featured image.
	 *
	 * @param int                                       $term_id The title's term.
	 * @param array{title: string, poster_path: string} $title   The title from Tmdb::title().
	 * @param int                                       $post_id The post being logged.
	 * @param bool                                      $refresh Download again even if a poster is stored (stale data).
	 */
	public static function ensure( int $term_id, array $title, int $post_id, bool $refresh = false ): void {
		$existing = self::attachment_of( $term_id );

		if ( 0 === $existing || $refresh ) {
			$fresh = self::download( $term_id, $title );
			if ( $fresh > 0 ) {
				if ( $existing > 0 ) {
					self::replace( $existing, $fresh );
				}
				$existing = $fresh;
			}
		}

		if ( $existing > 0 && self::wants_featured_image( $post_id, $existing ) ) {
			set_post_thumbnail( $post_id, $existing );
		}
	}

	/**
	 * Whether the poster should become the post's featured image.
	 *
	 * The author's own media always wins. That is a featured image already
	 * set, and also an image, gallery or video in the content: QuickPostr
	 * puts a photo post's photos there and sets no featured image, so a
	 * poster added on top would be shown ahead of the author's own picture.
	 *
	 * @param int $post_id   The post being logged.
	 * @param int $poster_id The poster attachment.
	 * @return bool
	 */
	private static function wants_featured_image( int $post_id, int $poster_id ): bool {
		$wanted = ! has_post_thumbnail( $post_id );

		foreach ( self::OWN_MEDIA_BLOCKS as $block ) {
			$wanted = $wanted && ! has_block( $block, $post_id );
		}

		/**
		 * Filters whether a title's poster becomes the featured image of a post that logs it.
		 *
		 * @since 0.1.0
		 *
		 * @param bool $wanted    False when the post has a featured image or its own image, gallery or video.
		 * @param int  $post_id   The post being logged.
		 * @param int  $poster_id The poster attachment.
		 */
		return (bool) apply_filters( 'watchlogr_set_featured_image', $wanted, $post_id, $poster_id );
	}

	/**
	 * The poster attachment stored for a term, if it still exists.
	 *
	 * @param int $term_id Term ID.
	 * @return int Attachment ID or 0.
	 */
	public static function attachment_of( int $term_id ): int {
		$attachment_id = (int) get_term_meta( $term_id, Taxonomy::TERM_POSTER_ID, true );

		return $attachment_id > 0 && 'attachment' === get_post_type( $attachment_id ) ? $attachment_id : 0;
	}

	/**
	 * The download URL for a poster path, or '' when the path is not one.
	 *
	 * @param string $poster_path A `poster_path` from TMDB, e.g. /abc123.jpg.
	 * @return string
	 */
	public static function url( string $poster_path ): string {
		if ( 1 !== preg_match( Tmdb::POSTER_PATH_PATTERN, $poster_path ) ) {
			return '';
		}

		/**
		 * Filters the TMDB poster size saved to the media library.
		 *
		 * @since 0.1.0
		 *
		 * @param string $size One of Poster::SIZES. Default w500.
		 */
		$size = (string) apply_filters( 'watchlogr_poster_size', self::DEFAULT_SIZE );
		if ( ! in_array( $size, self::SIZES, true ) ) {
			$size = self::DEFAULT_SIZE;
		}

		return self::IMAGE_BASE . $size . $poster_path;
	}

	/**
	 * Download a title's poster into the media library.
	 *
	 * @param int                                       $term_id The title's term.
	 * @param array{title: string, poster_path: string} $title   The title.
	 * @return int Attachment ID, or 0 when nothing was saved.
	 */
	private static function download( int $term_id, array $title ): int {
		$url = self::url( $title['poster_path'] );
		if ( '' === $url || ! current_user_can( 'upload_files' ) ) {
			return 0;
		}

		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$temp_file = self::fetch( $url );
		if ( '' === $temp_file ) {
			return 0;
		}

		$attachment_id = media_handle_sideload(
			array(
				'name'     => sanitize_file_name( sanitize_title( $title['title'] ) . '-poster.' . pathinfo( $title['poster_path'], PATHINFO_EXTENSION ) ),
				'tmp_name' => $temp_file,
			),
			0,
			/* translators: %s: film or show title. */
			sprintf( __( '%s poster', 'watchlogr' ), $title['title'] )
		);

		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $temp_file );
			return 0;
		}

		/* translators: %s: film or show title. */
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', sprintf( __( 'Poster for %s', 'watchlogr' ), $title['title'] ) );
		update_post_meta( $attachment_id, self::ATTACHMENT_FLAG, $term_id );
		update_term_meta( $term_id, Taxonomy::TERM_POSTER_ID, $attachment_id );

		return $attachment_id;
	}

	/**
	 * Download an image to a temporary file and check it before it is kept.
	 *
	 * @param string $url Image URL on the TMDB image host.
	 * @return string Path of the temporary file, or '' when the download
	 *                failed, was too large, or is not a JPEG or PNG.
	 */
	private static function fetch( string $url ): string {
		/**
		 * Filters the largest poster file kept, in bytes.
		 *
		 * @since 0.1.0
		 *
		 * @param int $bytes Default 5 MB.
		 */
		$max_bytes = max( 1, (int) apply_filters( 'watchlogr_poster_max_bytes', self::MAX_BYTES ) );

		// Stop reading one byte past the limit, and follow no redirect away
		// from the image host.
		$limit = static function ( array $args, string $request_url ) use ( $url, $max_bytes ): array {
			if ( $request_url === $url ) {
				$args['limit_response_size'] = $max_bytes + 1;
				$args['redirection']         = 0;
			}
			return $args;
		};

		add_filter( 'http_request_args', $limit, 10, 2 );
		$temp_file = download_url( $url, self::TIMEOUT );
		remove_filter( 'http_request_args', $limit, 10 );

		if ( is_wp_error( $temp_file ) ) {
			return '';
		}

		$mime = wp_get_image_mime( $temp_file );
		if ( (int) filesize( $temp_file ) > $max_bytes || ! in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
			wp_delete_file( $temp_file );
			return '';
		}

		return $temp_file;
	}

	/**
	 * Swap a refreshed poster in for the old one and delete the old file.
	 *
	 * Posts that used the old poster as featured image get the new one.
	 *
	 * @param int $old_id Attachment being replaced.
	 * @param int $new_id Its replacement.
	 */
	private static function replace( int $old_id, int $new_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reverse lookup of posts by featured image; core has no API for it.
		$post_ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %s", (string) $old_id ) );

		foreach ( $post_ids as $post_id ) {
			set_post_thumbnail( (int) $post_id, $new_id );
		}

		wp_delete_attachment( $old_id, true );
	}
}
