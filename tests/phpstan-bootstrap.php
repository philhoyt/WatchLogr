<?php
/**
 * PHPStan bootstrap: constants whose values are computed at runtime in watchlogr.php.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

define( 'WATCHLOGR_VERSION', '0.0.0' );
define( 'WATCHLOGR_PLUGIN_FILE', __DIR__ . '/../watchlogr.php' );
define( 'WATCHLOGR_PLUGIN_DIR', __DIR__ . '/../' );
define( 'WATCHLOGR_PLUGIN_URL', 'https://example.test/wp-content/plugins/watchlogr/' );

require_once __DIR__ . '/stubs/quickpostr-functions.php';
