<?php
/**
 * The watchlogr/watched block.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

use WatchLogr\Extension;
use WatchLogr\Settings;
use WatchLogr\Taxonomy;

class Test_Block extends WatchLogr_TestCase {

	private WP_Post $post;

	public function set_up(): void {
		parent::set_up();
		$this->log_in( 'author' );
		$this->post = $this->new_post();
	}

	private function render( int $post_id, array $attributes = array() ): string {
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'watchlogr/watched' ), 'Run `npm run build` first.' );

		$block = new WP_Block(
			array(
				'blockName' => 'watchlogr/watched',
				'attrs'     => $attributes,
			),
			array( 'postId' => $post_id )
		);

		return $block->render();
	}

	public function test_the_block_is_dynamic_and_reads_the_post_from_context(): void {
		$type = WP_Block_Type_Registry::get_instance()->get_registered( 'watchlogr/watched' );

		$this->assertSame( 3, $type->api_version );
		$this->assertSame( array( 'postId', 'postType' ), $type->uses_context );
		$this->assertTrue( $type->attributes['showPoster']['default'] );
		$this->assertFalse( $type->attributes['showCredit']['default'] );
		$this->assertTrue( $type->is_dynamic() );
	}

	public function test_a_film_renders_poster_linked_title_and_year(): void {
		Extension::save( array( 'type' => 'movie', 'id' => 11 ), $this->post );

		$html = $this->render( $this->post->ID );

		$this->assertStringContainsString( 'class="wp-block-watchlogr-watched"', $html );
		$this->assertStringContainsString( '<img', $html );
		$this->assertStringContainsString( 'alt="Poster for Star Wars"', $html );
		$this->assertStringContainsString( esc_url( get_term_link( Taxonomy::title_of( $this->post->ID ) ) ), $html );
		$this->assertStringContainsString( '>Star Wars</a>', $html );
		$this->assertStringContainsString( '(1977)', $html );
		$this->assertStringNotContainsString( '__episode', $html );
		$this->assertStringNotContainsString( '__credit', $html );
		$this->assertStringNotContainsString( 'image.tmdb.org', $html, 'The poster is served from the media library.' );
	}

	public function test_an_episode_renders_its_code_and_name(): void {
		Extension::save( array( 'type' => 'tv', 'id' => 95396, 'season' => 1, 'episode' => 3 ), $this->post );

		$this->assertStringContainsString( 'S1 E3 · In Perpetuity', $this->render( $this->post->ID ) );
	}

	public function test_a_season_and_specials_render_their_own_line(): void {
		Extension::save( array( 'type' => 'tv', 'id' => 95396, 'season' => 2 ), $this->post );
		$this->assertStringContainsString( '>Season 2<', $this->render( $this->post->ID ) );

		Extension::save( array( 'type' => 'tv', 'id' => 95396, 'season' => 0 ), $this->post );
		$this->assertStringContainsString( '>Specials<', $this->render( $this->post->ID ) );
	}

	public function test_the_poster_and_the_credit_follow_the_attributes(): void {
		Extension::save( array( 'type' => 'movie', 'id' => 11 ), $this->post );

		$html = $this->render(
			$this->post->ID,
			array(
				'showPoster' => false,
				'showCredit' => true,
			)
		);

		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringContainsString( esc_html( Settings::attribution_notice() ), $html );
	}

	public function test_an_unknown_poster_size_falls_back(): void {
		Extension::save( array( 'type' => 'movie', 'id' => 11 ), $this->post );

		$this->assertStringContainsString( '<img', $this->render( $this->post->ID, array( 'posterSize' => 'no-such-size' ) ) );
	}

	public function test_names_are_escaped(): void {
		$this->api['/3/movie/13'] = array( 200, array( 'id' => 13, 'title' => 'Tom & Jerry <b>', 'release_date' => '1992-10-01' ) );
		Extension::save( array( 'type' => 'movie', 'id' => 13 ), $this->post );

		$html = $this->render( $this->post->ID );

		$this->assertStringContainsString( 'Tom &amp; Jerry', $html );
		$this->assertStringNotContainsString( '<b>', $html );
	}

	public function test_a_post_that_logs_nothing_renders_nothing(): void {
		$this->assertSame( '', $this->render( $this->post->ID ) );
		$this->assertSame( '', $this->render( 0 ) );
	}
}
