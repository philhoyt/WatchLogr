<?php
/**
 * Plugin Name:       WatchLogr
 * Plugin URI:        https://github.com/philhoyt/WatchLogr
 * Description:       Log films and TV episodes from the QuickPostr composer with data from TMDB.
 * Version:           0.1.0
 * Requires at least: 6.7
 * Requires PHP:      8.1
 * Author:            Phil Hoyt
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       watchlogr
 * Domain Path:       /languages
 *
 * @package WatchLogr
 */

declare(strict_types=1);

use YahnisElsts\PluginUpdateChecker\v5\PucFactory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WATCHLOGR_VERSION', '0.1.0' );
define( 'WATCHLOGR_PLUGIN_FILE', __FILE__ );
define( 'WATCHLOGR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WATCHLOGR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// WatchLogr\Foo\Bar lives in includes/Foo/Bar.php. vendor/ is not shipped, so
// Composer's autoloader is never loaded at run time.
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'WatchLogr\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$file = WATCHLOGR_PLUGIN_DIR . 'includes/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

if ( is_readable( WATCHLOGR_PLUGIN_DIR . 'lib/plugin-update-checker/plugin-update-checker.php' ) ) {
	require_once WATCHLOGR_PLUGIN_DIR . 'lib/plugin-update-checker/plugin-update-checker.php';

	$watchlogr_update_checker = PucFactory::buildUpdateChecker(
		'https://github.com/philhoyt/WatchLogr/',
		__FILE__,
		'watchlogr'
	);
	$watchlogr_vcs_api        = $watchlogr_update_checker->getVcsApi();
	if ( method_exists( $watchlogr_vcs_api, 'enableReleaseAssets' ) ) {
		// Only a .zip asset counts, and a release without one is skipped. The
		// default falls back to GitHub's source archive, which installs as
		// <Repo>-<tag>/ and breaks the plugin directory.
		$watchlogr_vcs_api->enableReleaseAssets( '/\.zip$/i', $watchlogr_vcs_api::REQUIRE_RELEASE_ASSETS );
	}
}

register_activation_hook(
	__FILE__,
	static function (): void {
		// The taxonomy's rewrite rules exist from the next load; flush then.
		update_option( \WatchLogr\Plugin::FLUSH_FLAG, 1, false );
	}
);

register_deactivation_hook(
	__FILE__,
	static function (): void {
		// Drop the taxonomy first so its rules are not written back.
		unregister_taxonomy( \WatchLogr\Taxonomy::TAXONOMY );
		flush_rewrite_rules();
		delete_option( \WatchLogr\Plugin::FLUSH_FLAG );
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		( new \WatchLogr\Plugin() )->run();
	}
);
