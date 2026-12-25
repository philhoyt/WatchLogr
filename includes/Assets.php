<?php
/**
 * Script registration for the wp-scripts build output.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

namespace WatchLogr;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers compiled files from build/ with their generated dependencies.
 */
class Assets {

	/**
	 * Stylesheet shared by the composer tray and the block.
	 */
	public const STYLE_HANDLE = 'watchlogr-style';

	/**
	 * Register build/{entry}.js under a handle, with translations.
	 *
	 * @param string   $handle     Script handle.
	 * @param string   $entry      Webpack entry name, e.g. 'quickpostr' for build/quickpostr.js.
	 * @param string[] $extra_deps Handles to load before the generated dependencies.
	 * @return bool False when the build is missing and nothing was registered.
	 */
	public static function register_script( string $handle, string $entry, array $extra_deps = array() ): bool {
		$asset_file = WATCHLOGR_PLUGIN_DIR . 'build/' . $entry . '.asset.php';

		if ( ! file_exists( $asset_file ) ) {
			return false;
		}

		$asset = require $asset_file;

		wp_register_script(
			$handle,
			WATCHLOGR_PLUGIN_URL . 'build/' . $entry . '.js',
			array_merge( $extra_deps, $asset['dependencies'] ),
			$asset['version'],
			array( 'in_footer' => true )
		);
		wp_set_script_translations( $handle, 'watchlogr', WATCHLOGR_PLUGIN_DIR . 'languages' );

		return true;
	}

	/**
	 * Register the shared stylesheet, which the block build emits.
	 *
	 * @return bool False when the build is missing.
	 */
	public static function register_style(): bool {
		$relative = 'build/blocks/watched/style-index.css';

		if ( ! file_exists( WATCHLOGR_PLUGIN_DIR . $relative ) ) {
			return false;
		}

		wp_register_style( self::STYLE_HANDLE, WATCHLOGR_PLUGIN_URL . $relative, array(), WATCHLOGR_VERSION );
		wp_style_add_data( self::STYLE_HANDLE, 'rtl', 'replace' );

		return true;
	}
}
