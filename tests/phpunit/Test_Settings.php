<?php
/**
 * The token setting.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

use WatchLogr\Extension;
use WatchLogr\Settings;

class Test_Settings extends WatchLogr_TestCase {

	public function set_up(): void {
		parent::set_up();
		( new Settings() )->register();
	}

	public function tear_down(): void {
		unregister_setting( Settings::PAGE, Settings::OPTION );
		parent::tear_down();
	}

	public function test_the_stored_token_is_what_the_client_uses(): void {
		$this->assertSame( self::TOKEN, Settings::token() );
		$this->assertTrue( Settings::has_token() );
		$this->assertFalse( Settings::has_constant() );
	}

	public function test_a_blank_submission_keeps_the_stored_token(): void {
		update_option( Settings::OPTION, '' );
		$this->assertSame( self::TOKEN, get_option( Settings::OPTION ) );

		update_option( Settings::OPTION, '   ' );
		$this->assertSame( self::TOKEN, get_option( Settings::OPTION ) );
	}

	public function test_a_new_token_replaces_the_stored_one(): void {
		update_option( Settings::OPTION, '  new.token-123  ' );
		$this->assertSame( 'new.token-123', get_option( Settings::OPTION ) );
	}

	public function test_an_invalid_token_is_refused_and_reported(): void {
		update_option( Settings::OPTION, 'has spaces <script>' );

		$this->assertSame( self::TOKEN, get_option( Settings::OPTION ) );
		$this->assertSame( 'watchlogr_invalid_token', get_settings_errors( Settings::OPTION )[0]['code'] );
	}

	public function test_the_option_is_stored_with_autoload_off(): void {
		global $wpdb;

		delete_option( Settings::OPTION );
		( new Settings() )->register();
		update_option( Settings::OPTION, 'fresh.token' );

		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Settings::OPTION ) );
		$this->assertContains( $autoload, array( 'off', 'no' ) );
		$this->assertSame( 'fresh.token', Settings::token() );
	}

	public function test_the_token_is_not_in_the_rest_settings_or_their_schema(): void {
		$this->log_in( 'administrator' );

		$settings = $this->get( '/wp/v2/settings' );
		$this->assertSame( 200, $settings->get_status() );
		$this->assertArrayNotHasKey( Settings::OPTION, $settings->get_data() );

		$schema = rest_get_server()->dispatch( new WP_REST_Request( 'OPTIONS', '/wp/v2/settings' ) );
		$json   = wp_json_encode( array( $settings->get_data(), $schema->get_data() ) );
		$this->assertStringNotContainsString( Settings::OPTION, $json );
		$this->assertStringNotContainsString( self::TOKEN, $json );
	}

	public function test_the_token_is_not_in_the_settings_page_source(): void {
		$this->log_in( 'administrator' );
		set_current_screen( 'settings_page_watchlogr' );

		ob_start();
		( new Settings() )->render_page();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'type="password"', $html );
		$this->assertStringContainsString( 'A token is saved', $html );
		$this->assertStringContainsString( 'Remove token', $html );
		$this->assertStringContainsString( Settings::attribution_notice(), $html );
		$this->assertStringNotContainsString( self::TOKEN, $html );
	}

	public function test_the_token_is_not_in_the_composer_config(): void {
		$this->log_in( 'administrator' );

		$config = Extension::config();

		$this->assertTrue( $config['hasToken'] );
		$this->assertStringNotContainsString( self::TOKEN, wp_json_encode( $config ) );
	}

	public function test_the_plugin_row_links_to_the_settings_for_administrators(): void {
		$settings = new Settings();
		$settings->register_hooks();
		$filter = 'plugin_action_links_' . plugin_basename( WATCHLOGR_PLUGIN_FILE );
		$this->assertNotFalse( has_filter( $filter ) );

		$this->log_in( 'administrator' );
		$links = $settings->add_action_link( array( 'deactivate' => '<a>Deactivate</a>' ) );
		$this->assertStringContainsString( 'options-general.php?page=watchlogr', $links[0] );
		$this->assertStringContainsString( '>Settings</a>', $links[0] );
		$this->assertCount( 2, $links );

		$this->log_in( 'editor' );
		$this->assertCount( 1, $settings->add_action_link( array( 'deactivate' => '<a>Deactivate</a>' ) ) );
	}

	public function test_the_settings_page_is_for_administrators(): void {
		$this->log_in( 'editor' );

		ob_start();
		( new Settings() )->render_page();
		$this->assertSame( '', ob_get_clean() );
	}
}
