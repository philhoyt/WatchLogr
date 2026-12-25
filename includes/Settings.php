<?php
/**
 * The TMDB token setting and its admin page.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

namespace WatchLogr;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings → WatchLogr.
 *
 * The token is a secret. It is never registered for REST or the Abilities
 * API, never printed into the page, and never returned by any route; the
 * only reader is Settings::token(), used by the TMDB client on the server.
 */
class Settings {

	/**
	 * Option holding the TMDB API Read Access Token.
	 */
	public const OPTION = 'watchlogr_tmdb_token';

	/**
	 * Settings group and page slug.
	 */
	public const PAGE = 'watchlogr';

	/**
	 * The admin-post action that clears the stored token.
	 */
	public const REMOVE_ACTION = 'watchlogr_remove_token';

	/**
	 * Script handle for the connection test.
	 */
	private const SCRIPT_HANDLE = 'watchlogr-settings';

	/**
	 * Longest token accepted. TMDB read tokens are JWTs of about 210 characters.
	 */
	private const MAX_TOKEN_LENGTH = 1024;

	/**
	 * Register hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_post_' . self::REMOVE_ACTION, array( $this, 'handle_remove' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WATCHLOGR_PLUGIN_FILE ), array( $this, 'add_action_link' ) );
	}

	/**
	 * The token to send to TMDB: the constant when defined, else the option.
	 *
	 * @return string Empty when no token is configured.
	 */
	public static function token(): string {
		if ( self::has_constant() ) {
			return trim( (string) constant( 'WATCHLOGR_TMDB_TOKEN' ) );
		}

		$stored = get_option( self::OPTION, '' );

		return is_string( $stored ) ? $stored : '';
	}

	/**
	 * Whether a token is configured, from either source.
	 *
	 * @return bool
	 */
	public static function has_token(): bool {
		return '' !== self::token();
	}

	/**
	 * Whether the WATCHLOGR_TMDB_TOKEN constant supplies the token.
	 *
	 * @return bool
	 */
	public static function has_constant(): bool {
		return defined( 'WATCHLOGR_TMDB_TOKEN' ) && is_string( constant( 'WATCHLOGR_TMDB_TOKEN' ) ) && '' !== trim( constant( 'WATCHLOGR_TMDB_TOKEN' ) );
	}

	/**
	 * The attribution notice TMDB's API terms of use require.
	 *
	 * @return string
	 */
	public static function attribution_notice(): string {
		return __( 'This website uses TMDB and the TMDB APIs but is not endorsed, certified, or otherwise approved by TMDB.', 'watchlogr' );
	}

	/**
	 * Register the setting. Deliberately without show_in_rest: a secret must
	 * not appear in /wp/v2/settings or its schema.
	 */
	public function register(): void {
		// Created up front so the row is stored with autoload off; the
		// Settings API would otherwise add it with the default.
		add_option( self::OPTION, '', '', false );

		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_token' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Sanitize a submitted token.
	 *
	 * A blank submission keeps the stored token, because the field never
	 * shows it and an untouched form must not wipe it. Removing the token
	 * is a separate action. An invalid value also keeps the stored one.
	 *
	 * @param mixed $value Submitted value.
	 * @return string The token to store.
	 */
	public static function sanitize_token( mixed $value ): string {
		$stored = get_option( self::OPTION, '' );
		$stored = is_string( $stored ) ? $stored : '';

		if ( self::has_constant() || ! is_string( $value ) ) {
			return $stored;
		}

		$value = trim( $value );
		if ( '' === $value || $value === $stored ) {
			return $stored;
		}

		if ( strlen( $value ) > self::MAX_TOKEN_LENGTH || 1 !== preg_match( '/^[A-Za-z0-9._-]+$/', $value ) ) {
			add_settings_error(
				self::OPTION,
				'watchlogr_invalid_token',
				__( 'That does not look like a TMDB API Read Access Token. The stored token was not changed.', 'watchlogr' )
			);

			return $stored;
		}

		return $value;
	}

	/**
	 * Add the page under Settings.
	 */
	public function add_page(): void {
		add_options_page(
			__( 'WatchLogr', 'watchlogr' ),
			__( 'WatchLogr', 'watchlogr' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * The URL of the settings page.
	 *
	 * @return string
	 */
	public static function url(): string {
		return admin_url( 'options-general.php?page=' . self::PAGE );
	}

	/**
	 * Add a Settings link to the plugin's row on the Plugins screen.
	 *
	 * @param array<int|string, string> $links The row's action links.
	 * @return array<int|string, string>
	 */
	public function add_action_link( array $links ): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $links;
		}

		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Settings', 'watchlogr' ) )
		);

		return $links;
	}

	/**
	 * Clear the stored token. Posted from the "Remove token" form.
	 */
	public function handle_remove(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change this setting.', 'watchlogr' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::REMOVE_ACTION );

		delete_option( self::OPTION );
		Tmdb::flush_cache();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => self::PAGE,
					'removed' => 1,
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Load the connection-test script on the settings page only.
	 *
	 * @param string $hook_suffix The current admin page.
	 */
	public function enqueue( string $hook_suffix ): void {
		if ( 'settings_page_' . self::PAGE !== $hook_suffix ) {
			return;
		}

		if ( Assets::register_script( self::SCRIPT_HANDLE, 'settings' ) ) {
			wp_enqueue_script( self::SCRIPT_HANDLE );
		}
	}

	/**
	 * Render the page.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display flag set by our own redirect; changes nothing. ?>
			<?php if ( isset( $_GET['removed'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'The TMDB token was removed.', 'watchlogr' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="watchlogr-tmdb-token"><?php esc_html_e( 'TMDB API Read Access Token', 'watchlogr' ); ?></label>
						</th>
						<td><?php $this->render_token_field(); ?></td>
					</tr>
				</table>
				<?php
				if ( ! self::has_constant() ) {
					submit_button( __( 'Save token', 'watchlogr' ) );
				}
				?>
			</form>

			<h2><?php esc_html_e( 'Connection', 'watchlogr' ); ?></h2>
			<p>
				<button type="button" class="button" id="watchlogr-test-connection" <?php disabled( ! self::has_token() ); ?>>
					<?php esc_html_e( 'Test connection', 'watchlogr' ); ?>
				</button>
				<span id="watchlogr-test-result" role="status" aria-live="polite"></span>
			</p>

			<?php $this->render_remove_form(); ?>
			<?php $this->render_attribution(); ?>
		</div>
		<?php
	}

	/**
	 * The token input. The stored value is never echoed.
	 */
	private function render_token_field(): void {
		if ( self::has_constant() ) {
			?>
			<input type="password" id="watchlogr-tmdb-token" class="regular-text" value="" readonly aria-describedby="watchlogr-tmdb-token-help" />
			<p class="description" id="watchlogr-tmdb-token-help">
				<?php esc_html_e( 'The token is set by the WATCHLOGR_TMDB_TOKEN constant and cannot be changed here.', 'watchlogr' ); ?>
			</p>
			<?php
			return;
		}

		$stored = self::has_token();
		?>
		<input
			type="password"
			id="watchlogr-tmdb-token"
			name="<?php echo esc_attr( self::OPTION ); ?>"
			class="regular-text"
			value=""
			autocomplete="off"
			spellcheck="false"
			aria-describedby="watchlogr-tmdb-token-help"
		/>
		<p class="description" id="watchlogr-tmdb-token-help">
			<?php
			if ( $stored ) {
				esc_html_e( 'A token is saved. It is not shown here. Leave the field blank to keep it, or enter a new token to replace it.', 'watchlogr' );
			} else {
				esc_html_e( 'No token is saved. Paste the API Read Access Token from your TMDB account settings, under API. This is the long token, not the shorter API key.', 'watchlogr' );
			}
			?>
		</p>
		<?php
	}

	/**
	 * The "Remove token" form, shown only for a token stored in the database.
	 */
	private function render_remove_form(): void {
		if ( self::has_constant() || ! self::has_token() ) {
			return;
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::REMOVE_ACTION ); ?>" />
			<?php wp_nonce_field( self::REMOVE_ACTION ); ?>
			<?php submit_button( __( 'Remove token', 'watchlogr' ), 'delete', 'submit', true ); ?>
		</form>
		<?php
	}

	/**
	 * TMDB attribution: the logo, when the file has been added, and the notice.
	 */
	private function render_attribution(): void {
		?>
		<h2><?php esc_html_e( 'Data source', 'watchlogr' ); ?></h2>
		<?php if ( file_exists( WATCHLOGR_PLUGIN_DIR . 'assets/tmdb-logo.svg' ) ) : ?>
			<p>
				<a href="https://www.themoviedb.org/">
					<img src="<?php echo esc_url( WATCHLOGR_PLUGIN_URL . 'assets/tmdb-logo.svg' ); ?>" alt="<?php esc_attr_e( 'TMDB', 'watchlogr' ); ?>" width="120" />
				</a>
			</p>
		<?php endif; ?>
		<p><?php echo esc_html( self::attribution_notice() ); ?></p>
		<p>
			<?php esc_html_e( 'Film and TV data and poster images come from TMDB. The TMDB API is free for non-commercial use; a commercial site needs an agreement with TMDB. A public site that shows this data must credit TMDB, for example with the credit line of the Watched block or on a credits page.', 'watchlogr' ); ?>
		</p>
		<?php
	}
}
