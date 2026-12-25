<?php
/**
 * Server render for watchlogr/watched.
 *
 * @package WatchLogr
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var string               $content    Inner content (unused).
 * @var WP_Block             $block      Block instance.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block::render() escapes every value it prints.
echo \WatchLogr\Block::render( $attributes, $block );
