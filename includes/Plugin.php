<?php
/**
 * Plugin bootstrap.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

namespace WatchLogr;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires every part of the plugin to its hooks.
 */
class Plugin {

	/**
	 * Option set on activation: flush rewrite rules on the next load.
	 */
	public const FLUSH_FLAG = 'watchlogr_flush_rewrite';

	/**
	 * Register all hooks. Called once, on `plugins_loaded`.
	 */
	public function run(): void {
		add_action( 'init', array( $this, 'load_textdomain' ) );

		( new Taxonomy() )->register_hooks();
		( new Settings() )->register_hooks();
		( new Rest() )->register_hooks();
		( new Block() )->register_hooks();
		( new Extension() )->register_hooks();
		( new Privacy() )->register_hooks();

		// After the taxonomy is registered at the default priority.
		add_action( 'init', array( $this, 'maybe_flush_rewrite_rules' ), 99 );
	}

	/**
	 * Load translations. Needed because the plugin is not hosted on WordPress.org.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'watchlogr', false, dirname( plugin_basename( WATCHLOGR_PLUGIN_FILE ) ) . '/languages' );
	}

	/**
	 * Flush rewrite rules once after activation, when the taxonomy exists.
	 */
	public function maybe_flush_rewrite_rules(): void {
		if ( ! get_option( self::FLUSH_FLAG ) ) {
			return;
		}

		delete_option( self::FLUSH_FLAG );
		flush_rewrite_rules();
	}
}
