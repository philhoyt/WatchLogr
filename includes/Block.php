<?php
/**
 * The watchlogr/watched block.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

namespace WatchLogr;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows what a post logs: poster, title, year and episode.
 *
 * A dynamic block for templates and Query Loops. It reads the post from
 * block context and prints nothing for a post that logs no title.
 */
class Block {

	/**
	 * Register hooks.
	 */
	public function register_hooks(): void {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register the block from the build output.
	 */
	public function register(): void {
		$directory = WATCHLOGR_PLUGIN_DIR . 'build/blocks/watched';

		if ( file_exists( $directory . '/block.json' ) ) {
			register_block_type( $directory );
		}
	}

	/**
	 * Render the block. Called from render.php.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param \WP_Block            $block      Block instance.
	 * @return string Escaped HTML, or '' when the post logs nothing.
	 */
	public static function render( array $attributes, \WP_Block $block ): string {
		$post_id = (int) ( $block->context['postId'] ?? 0 );
		$log     = $post_id > 0 ? Extension::log_of( $post_id ) : null;
		if ( null === $log ) {
			return '';
		}

		$term = $log['term'];
		$link = get_term_link( $term );

		$title = esc_html( $term->name );
		if ( ! is_wp_error( $link ) ) {
			$title = sprintf( '<a href="%s">%s</a>', esc_url( $link ), $title );
		}
		if ( $log['year'] > 0 ) {
			$title .= sprintf( ' <span class="wp-block-watchlogr-watched__year">(%d)</span>', $log['year'] );
		}

		$html = '';
		if ( ! empty( $attributes['showPoster'] ) ) {
			$html .= self::poster( $term->term_id, (string) ( $attributes['posterSize'] ?? 'medium' ) );
		}

		$html .= '<div class="wp-block-watchlogr-watched__body">';
		$html .= '<p class="wp-block-watchlogr-watched__title">' . $title . '</p>';

		$episode = self::episode_line( $log );
		if ( '' !== $episode ) {
			$html .= '<p class="wp-block-watchlogr-watched__episode">' . esc_html( $episode ) . '</p>';
		}

		if ( ! empty( $attributes['showCredit'] ) ) {
			$html .= '<p class="wp-block-watchlogr-watched__credit">' . esc_html( Settings::attribution_notice() ) . '</p>';
		}

		$html .= '</div>';

		return sprintf( '<div %s>%s</div>', get_block_wrapper_attributes(), $html );
	}

	/**
	 * The season and episode line: "S1 E3 · Good News About Hell".
	 *
	 * @param array{season: int|null, episode: int|null, episode_name: string} $log The post's log.
	 * @return string '' for a film or a whole show.
	 */
	public static function episode_line( array $log ): string {
		if ( null === $log['season'] ) {
			return '';
		}

		if ( null === $log['episode'] ) {
			return 0 === $log['season']
				? __( 'Specials', 'watchlogr' )
				/* translators: %d: season number. */
				: sprintf( __( 'Season %d', 'watchlogr' ), $log['season'] );
		}

		/* translators: 1: season number, 2: episode number. */
		$line = sprintf( __( 'S%1$d E%2$d', 'watchlogr' ), $log['season'], $log['episode'] );

		return '' === $log['episode_name'] ? $line : $line . ' · ' . $log['episode_name'];
	}

	/**
	 * The poster image, from the media library.
	 *
	 * @param int    $term_id Term ID.
	 * @param string $size    A registered image size, or 'full'.
	 * @return string Image markup, or '' when the title has no poster.
	 */
	private static function poster( int $term_id, string $size ): string {
		$attachment_id = Poster::attachment_of( $term_id );
		if ( 0 === $attachment_id ) {
			return '';
		}

		if ( 'full' !== $size && ! in_array( $size, get_intermediate_image_sizes(), true ) ) {
			$size = 'medium';
		}

		$image = wp_get_attachment_image( $attachment_id, $size, false, array( 'class' => 'wp-block-watchlogr-watched__image' ) );

		return '' === $image ? '' : '<div class="wp-block-watchlogr-watched__poster">' . $image . '</div>';
	}
}
