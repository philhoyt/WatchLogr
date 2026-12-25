<?php
/**
 * Privacy policy text.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

namespace WatchLogr;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Suggests privacy policy wording for the site owner.
 *
 * WatchLogr stores no personal data: titles are terms, episodes are post
 * meta, and requests to TMDB are made by the server. So there is text for
 * the policy and no exporter or eraser.
 */
class Privacy {

	/**
	 * Register hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'add_policy_content' ) );
	}

	/**
	 * Add the suggested text to Settings → Privacy → policy guide.
	 */
	public function add_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<p class="privacy-policy-tutorial">' . esc_html__( 'WatchLogr looks up films and TV shows at TMDB (The Movie Database) when an author logs something they watched. Visitors to your site do not contact TMDB: poster images are saved to your media library and served from your site.', 'watchlogr' ) . '</p>';
		$content .= '<strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'watchlogr' ) . '</strong> ';
		$content .= '<p>' . esc_html__( 'When an author of this site searches for a film or TV show to log, this site sends the search text from its server to TMDB (The Movie Database, themoviedb.org) and receives title information and poster images in return. The request comes from this site\'s server, so TMDB receives the server\'s IP address, not the author\'s. While choosing a title, the author\'s browser loads small poster previews directly from TMDB\'s image servers, which shows TMDB the author\'s IP address. No information about visitors is sent to TMDB.', 'watchlogr' ) . '</p>';

		wp_add_privacy_policy_content( 'WatchLogr', wp_kses_post( $content ) );
	}
}
