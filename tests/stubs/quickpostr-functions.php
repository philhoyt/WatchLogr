<?php
/**
 * Stand-ins for QuickPostr's public functions, for static analysis only.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

if ( ! function_exists( 'quickpostr_register_extension' ) ) {
	/**
	 * Register a composer extension.
	 *
	 * @param string               $name Extension name.
	 * @param array<string, mixed> $args Arguments.
	 * @return bool
	 */
	function quickpostr_register_extension( string $name, array $args ): bool {
		return '' !== $name && array() !== $args;
	}
}
