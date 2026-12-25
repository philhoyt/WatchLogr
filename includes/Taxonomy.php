<?php
/**
 * The watched-title taxonomy and its meta.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

namespace WatchLogr;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One term per film or show; season and episode on the post.
 *
 * A show logged twenty times is one term and one poster. What differs per
 * log (which season, which episode) is post meta.
 */
class Taxonomy {

	public const TAXONOMY = 'watchlogr_title';

	public const TERM_TMDB_ID    = 'watchlogr_tmdb_id';
	public const TERM_MEDIA_TYPE = 'watchlogr_media_type';
	public const TERM_YEAR       = 'watchlogr_year';
	public const TERM_POSTER_ID  = 'watchlogr_poster_id';
	public const TERM_FETCHED    = 'watchlogr_fetched';

	public const POST_SEASON       = 'watchlogr_season';
	public const POST_EPISODE      = 'watchlogr_episode';
	public const POST_EPISODE_NAME = 'watchlogr_episode_name';

	/**
	 * The post meta keys that describe one log.
	 */
	public const POST_META_KEYS = array( self::POST_SEASON, self::POST_EPISODE, self::POST_EPISODE_NAME );

	/**
	 * Register hooks.
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register' ) );
		add_action( 'set_object_terms', array( $this, 'on_terms_set' ), 10, 6 );
		add_action( 'deleted_term_relationships', array( $this, 'on_terms_removed' ), 10, 3 );
	}

	/**
	 * Register the taxonomy, the term meta and the post meta.
	 */
	public function register(): void {
		register_taxonomy(
			self::TAXONOMY,
			'post',
			array(
				'labels'            => array(
					'name'          => __( 'Watched titles', 'watchlogr' ),
					'singular_name' => __( 'Watched title', 'watchlogr' ),
					'search_items'  => __( 'Search watched titles', 'watchlogr' ),
					'all_items'     => __( 'All watched titles', 'watchlogr' ),
					'edit_item'     => __( 'Edit watched title', 'watchlogr' ),
					'update_item'   => __( 'Update watched title', 'watchlogr' ),
					'add_new_item'  => __( 'Add watched title', 'watchlogr' ),
					'new_item_name' => __( 'New watched title', 'watchlogr' ),
					'menu_name'     => __( 'Watched', 'watchlogr' ),
					'not_found'     => __( 'No watched titles found.', 'watchlogr' ),
				),
				'public'            => true,
				'hierarchical'      => false,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'show_tagcloud'     => false,
				'rewrite'           => array( 'slug' => 'watched' ),
				// Anyone who can write a post can log a title; managing the
				// terms keeps the default, manage_categories.
				'capabilities'      => array( 'assign_terms' => 'edit_posts' ),
			)
		);

		$this->register_term_meta();
		$this->register_post_meta();
	}

	/**
	 * Term meta: what TMDB said about the title. Written only by WatchLogr,
	 * so none of it is exposed for writing through REST.
	 */
	private function register_term_meta(): void {
		$integer_keys = array( self::TERM_TMDB_ID, self::TERM_YEAR, self::TERM_POSTER_ID, self::TERM_FETCHED );

		foreach ( $integer_keys as $key ) {
			register_term_meta(
				self::TAXONOMY,
				$key,
				array(
					'type'              => 'integer',
					'single'            => true,
					'sanitize_callback' => 'absint',
					'show_in_rest'      => false,
				)
			);
		}

		register_term_meta(
			self::TAXONOMY,
			self::TERM_MEDIA_TYPE,
			array(
				'type'              => 'string',
				'single'            => true,
				'sanitize_callback' => static fn( $value ): string => in_array( $value, Tmdb::TYPES, true ) ? $value : '',
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Post meta: which season and episode this post logs.
	 */
	private function register_post_meta(): void {
		$auth = static fn( $allowed, $meta_key, $post_id ): bool => current_user_can( 'edit_post', (int) $post_id );

		foreach ( array( self::POST_SEASON, self::POST_EPISODE ) as $key ) {
			register_post_meta(
				'post',
				$key,
				array(
					'type'              => 'integer',
					'single'            => true,
					'sanitize_callback' => 'absint',
					'auth_callback'     => $auth,
					'show_in_rest'      => true,
				)
			);
		}

		register_post_meta(
			'post',
			self::POST_EPISODE_NAME,
			array(
				'type'              => 'string',
				'single'            => true,
				'sanitize_callback' => 'sanitize_text_field',
				'auth_callback'     => $auth,
				'show_in_rest'      => true,
			)
		);
	}

	/**
	 * Clear the season and episode when a post's title changes or goes away.
	 *
	 * The episode belongs to the title it was logged against. A save through
	 * the composer sets the term first and writes the meta after, so that
	 * path is unaffected; an edit in the block editor's taxonomy panel
	 * leaves no stale "S1 E3" under a different show.
	 *
	 * @param int               $object_id  Post ID.
	 * @param array<int|string> $terms      Terms as passed in.
	 * @param int[]             $tt_ids     Term taxonomy IDs now set.
	 * @param string            $taxonomy   Taxonomy.
	 * @param bool              $append     Whether terms were appended.
	 * @param int[]             $old_tt_ids Term taxonomy IDs before.
	 */
	public function on_terms_set( int $object_id, array $terms, array $tt_ids, string $taxonomy, bool $append, array $old_tt_ids ): void {
		if ( self::TAXONOMY !== $taxonomy ) {
			return;
		}

		$new = array_map( 'intval', $tt_ids );
		$old = array_map( 'intval', $old_tt_ids );
		sort( $new );
		sort( $old );

		if ( $new !== $old ) {
			self::clear_log_meta( $object_id );
		}
	}

	/**
	 * Clear the season and episode when the last title is removed from a
	 * post, including when its term is deleted.
	 *
	 * @param int    $object_id Post ID.
	 * @param int[]  $tt_ids    Term taxonomy IDs removed.
	 * @param string $taxonomy  Taxonomy.
	 */
	public function on_terms_removed( int $object_id, array $tt_ids, string $taxonomy ): void {
		if ( self::TAXONOMY !== $taxonomy ) {
			return;
		}

		$remaining = wp_get_object_terms( $object_id, self::TAXONOMY, array( 'fields' => 'ids' ) );
		if ( is_wp_error( $remaining ) || empty( $remaining ) ) {
			self::clear_log_meta( $object_id );
		}
	}

	/**
	 * Delete the season, episode and episode name of a post.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function clear_log_meta( int $post_id ): void {
		foreach ( self::POST_META_KEYS as $key ) {
			delete_post_meta( $post_id, $key );
		}
	}

	/**
	 * The title logged on a post, or null.
	 *
	 * @param int $post_id Post ID.
	 * @return \WP_Term|null
	 */
	public static function title_of( int $post_id ): ?\WP_Term {
		$terms = get_the_terms( $post_id, self::TAXONOMY );

		return is_array( $terms ) && ! empty( $terms ) ? reset( $terms ) : null;
	}
}
