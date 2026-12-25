<?php
/**
 * Uninstall WatchLogr.
 *
 * Deletes the TMDB token and cached TMDB responses. Logged titles, their
 * meta and saved posters stay unless wp-config.php defines
 * WATCHLOGR_REMOVE_DATA as true.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The plugin, and with it the autoloader, is not loaded during uninstall.
foreach ( array( 'Plugin', 'Settings', 'Tmdb', 'Taxonomy', 'Poster', 'Uninstall' ) as $watchlogr_class ) {
	require_once __DIR__ . '/includes/' . $watchlogr_class . '.php';
}

\WatchLogr\Uninstall::run( defined( 'WATCHLOGR_REMOVE_DATA' ) && true === constant( 'WATCHLOGR_REMOVE_DATA' ) );
