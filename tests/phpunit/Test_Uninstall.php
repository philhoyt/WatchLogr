<?php
/**
 * Uninstall, activation and privacy.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

use WatchLogr\Extension;
use WatchLogr\Plugin;
use WatchLogr\Poster;
use WatchLogr\Privacy;
use WatchLogr\Rest;
use WatchLogr\Settings;
use WatchLogr\Taxonomy;
use WatchLogr\Tmdb;
use WatchLogr\Uninstall;

class Test_Uninstall extends WatchLogr_TestCase {

	private WP_Post $post;
	private int $term_id;
	private int $poster_id;

	public function set_up(): void {
		parent::set_up();
		$this->log_in( 'author' );
		$this->post = $this->new_post();
		Extension::save( array( 'type' => 'tv', 'id' => 95396, 'season' => 1, 'episode' => 3 ), $this->post );
		Rest::throttle( get_current_user_id() );

		$this->term_id   = Taxonomy::title_of( $this->post->ID )->term_id;
		$this->poster_id = Poster::attachment_of( $this->term_id );
	}

	private function transients(): array {
		global $wpdb;
		return $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%transient%watchlogr%'" );
	}

	public function test_the_plugin_is_loaded(): void {
		// No literal version: the header check below is what a release must keep true.
		$this->assertMatchesRegularExpression( '/^\d+\.\d+\.\d+$/', WATCHLOGR_VERSION );
		$this->assertStringContainsString( 'Version:           ' . WATCHLOGR_VERSION, file_get_contents( WATCHLOGR_PLUGIN_FILE ) );
	}

	public function test_uninstall_removes_the_token_and_transients_and_keeps_content(): void {
		$this->assertNotSame( array(), $this->transients() );

		Uninstall::run( false );

		$this->assertFalse( get_option( Settings::OPTION ) );
		$this->assertSame( array(), $this->transients() );
		$this->assertSame( 'Severance', get_term( $this->term_id )->name );
		$this->assertSame( '3', get_post_meta( $this->post->ID, Taxonomy::POST_EPISODE, true ) );
		$this->assertSame( $this->poster_id, (int) get_post_thumbnail_id( $this->post->ID ) );
	}

	public function test_the_remove_data_path_deletes_posters_terms_and_meta(): void {
		$own_photo  = $this->photo();
		$photo_post = $this->new_post();
		$this->assertNotFalse( set_post_thumbnail( $photo_post->ID, $own_photo ) );
		$poster_file = get_attached_file( $this->poster_id );

		Uninstall::run( true );

		$this->assertNull( get_post( $this->poster_id ) );
		$this->assertFileDoesNotExist( $poster_file );
		$this->assertFalse( has_post_thumbnail( $this->post->ID ) );
		$this->assertSame( array(), $this->titles() );
		foreach ( Taxonomy::POST_META_KEYS as $key ) {
			$this->assertFalse( metadata_exists( 'post', $this->post->ID, $key ), $key );
		}

		// The post itself and other people's media are not WatchLogr's to delete.
		$this->assertSame( 'publish', get_post_status( $this->post->ID ) );
		$this->assertSame( $own_photo, (int) get_post_thumbnail_id( $photo_post->ID ) );
	}

	public function test_the_remove_data_path_deletes_only_attachments_watchlogr_saved(): void {
		// A poster ID pointed at someone else's file, for example by hand.
		$other = $this->photo();
		update_term_meta( $this->term_id, Taxonomy::TERM_POSTER_ID, $other );

		Uninstall::run( true );

		$this->assertInstanceOf( WP_Post::class, get_post( $other ) );
	}

	public function test_the_uninstall_file_refuses_to_run_directly(): void {
		$source = file_get_contents( dirname( __DIR__, 2 ) . '/uninstall.php' );

		$this->assertStringContainsString( "if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {\n\texit;", $source );
	}

	public function test_activation_flushes_rewrite_rules_once(): void {
		global $wp_rewrite;
		$this->set_permalink_structure( '/%postname%/' );
		delete_option( 'rewrite_rules' );
		update_option( Plugin::FLUSH_FLAG, 1 );
		// Registered again now that permalinks are on, as on a real site.
		( new Taxonomy() )->register();

		( new Plugin() )->maybe_flush_rewrite_rules();

		$this->assertFalse( get_option( Plugin::FLUSH_FLAG ) );
		$this->assertArrayHasKey( 'watched/([^/]+)/?$', $wp_rewrite->wp_rewrite_rules() );
		$this->assertStringContainsString( '/watched/severance-tv-95396', get_term_link( $this->term_id ) );
	}

	public function test_privacy_policy_text_is_suggested(): void {
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$this->log_in( 'administrator' );

		// Core accepts policy text only in the admin, during admin_init.
		set_current_screen( 'dashboard' );
		$GLOBALS['wp_current_filter'][] = 'admin_init';
		( new Privacy() )->add_policy_content();
		array_pop( $GLOBALS['wp_current_filter'] );
		set_current_screen( 'front' );

		$content = wp_json_encode( WP_Privacy_Policy_Content::get_suggested_policy_text() );
		$this->assertStringContainsString( 'WatchLogr', $content );
		$this->assertStringContainsString( 'TMDB', $content );
	}

	public function test_flushing_the_cache_forces_a_new_request(): void {
		$this->requests = array();
		Tmdb::title( 'tv', 95396 );
		$this->assertSame( array(), $this->requests );

		Tmdb::flush_cache();
		Tmdb::title( 'tv', 95396 );
		$this->assertCount( 1, $this->requests );
	}
}
