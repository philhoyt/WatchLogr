<?php
/**
 * The term service and the taxonomy's meta rules.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

use WatchLogr\Taxonomy;
use WatchLogr\Terms;

class Test_Terms extends WatchLogr_TestCase {

	private const FILM = array(
		'id'    => 11,
		'type'  => 'movie',
		'title' => 'Star Wars',
		'year'  => 1977,
	);

	public function test_the_taxonomy_and_meta_are_registered(): void {
		$taxonomy = get_taxonomy( Taxonomy::TAXONOMY );

		$this->assertSame( array( 'post' ), $taxonomy->object_type );
		$this->assertSame( 'watched', $taxonomy->rewrite['slug'] );
		$this->assertTrue( $taxonomy->show_in_rest );
		$this->assertTrue( $taxonomy->show_admin_column );
		$this->assertFalse( $taxonomy->hierarchical );
		$this->assertSame( 'edit_posts', $taxonomy->cap->assign_terms );
		$this->assertSame( 'manage_categories', $taxonomy->cap->manage_terms );

		$term_meta = get_registered_meta_keys( 'term', Taxonomy::TAXONOMY );
		foreach ( array( Taxonomy::TERM_TMDB_ID, Taxonomy::TERM_MEDIA_TYPE, Taxonomy::TERM_YEAR, Taxonomy::TERM_POSTER_ID, Taxonomy::TERM_FETCHED ) as $key ) {
			$this->assertArrayHasKey( $key, $term_meta );
			$this->assertFalse( $term_meta[ $key ]['show_in_rest'] );
		}

		$post_meta = get_registered_meta_keys( 'post', 'post' );
		foreach ( Taxonomy::POST_META_KEYS as $key ) {
			$this->assertArrayHasKey( $key, $post_meta );
			$this->assertTrue( $post_meta[ $key ]['show_in_rest'] );
		}
	}

	public function test_a_new_title_gets_a_term_with_its_slug_and_meta(): void {
		$result = Terms::ensure( self::FILM );
		$term   = get_term( $result['term_id'], Taxonomy::TAXONOMY );

		$this->assertFalse( $result['stale'] );
		$this->assertSame( 'Star Wars', $term->name );
		$this->assertSame( 'star-wars-movie-11', $term->slug );
		$this->assertSame( 11, (int) get_term_meta( $term->term_id, Taxonomy::TERM_TMDB_ID, true ) );
		$this->assertSame( 'movie', get_term_meta( $term->term_id, Taxonomy::TERM_MEDIA_TYPE, true ) );
		$this->assertSame( 1977, (int) get_term_meta( $term->term_id, Taxonomy::TERM_YEAR, true ) );
		$this->assertEqualsWithDelta( time(), (int) get_term_meta( $term->term_id, Taxonomy::TERM_FETCHED, true ), 5 );
	}

	public function test_the_same_title_reuses_its_term(): void {
		$first  = Terms::ensure( self::FILM );
		$second = Terms::ensure( array( 'title' => 'Star Wars: A New Hope' ) + self::FILM );

		$this->assertSame( $first['term_id'], $second['term_id'] );
		$this->assertCount( 1, $this->titles() );
		$this->assertSame( 'Star Wars', get_term( $first['term_id'] )->name, 'A fresh term keeps its name.' );
	}

	public function test_a_film_and_a_show_with_the_same_name_are_two_terms(): void {
		$film = Terms::ensure( self::FILM );
		$show = Terms::ensure(
			array(
				'id'    => 11,
				'type'  => 'tv',
				'title' => 'Star Wars',
				'year'  => 2008,
			)
		);

		$this->assertNotSame( $film['term_id'], $show['term_id'] );
		$this->assertSame( 'star-wars-tv-11', get_term( $show['term_id'] )->slug );
		$this->assertSame( $film['term_id'], Terms::find( 11, 'movie' ) );
		$this->assertSame( $show['term_id'], Terms::find( 11, 'tv' ) );
	}

	public function test_a_term_left_without_meta_is_recovered_through_term_exists(): void {
		// What a save that stopped half way, or a racing save, leaves behind.
		$orphan = wp_insert_term( 'Star Wars', Taxonomy::TAXONOMY, array( 'slug' => 'star-wars-movie-11' ) );
		$this->assertSame( 0, Terms::find( 11, 'movie' ) );

		$result = Terms::ensure( self::FILM );

		$this->assertSame( $orphan['term_id'], $result['term_id'] );
		$this->assertCount( 1, $this->titles() );
		$this->assertSame( $orphan['term_id'], Terms::find( 11, 'movie' ) );
	}

	public function test_a_title_without_a_year_stores_none(): void {
		$result = Terms::ensure( array( 'year' => 0 ) + self::FILM );

		$this->assertFalse( metadata_exists( 'term', $result['term_id'], Taxonomy::TERM_YEAR ) );
	}

	public function test_data_older_than_six_months_is_refreshed(): void {
		$first = Terms::ensure( self::FILM );
		update_term_meta( $first['term_id'], Taxonomy::TERM_FETCHED, time() - Terms::MAX_AGE - DAY_IN_SECONDS );

		$second = Terms::ensure( array( 'title' => 'Star Wars: A New Hope' ) + self::FILM );

		$this->assertTrue( $second['stale'] );
		$term = get_term( $first['term_id'] );
		$this->assertSame( 'Star Wars: A New Hope', $term->name );
		$this->assertSame( 'star-wars-movie-11', $term->slug, 'The archive URL does not move.' );
		$this->assertEqualsWithDelta( time(), (int) get_term_meta( $term->term_id, Taxonomy::TERM_FETCHED, true ), 5 );
	}

	public function test_slugs_stay_unique_for_long_and_non_latin_titles(): void {
		$long = Terms::slug( array( 'id' => 5, 'type' => 'movie', 'title' => str_repeat( 'very long title ', 30 ) ) );
		$this->assertLessThanOrEqual( 200, strlen( $long ) );
		$this->assertStringEndsWith( '-movie-5', $long );

		$this->assertSame( 'title-tv-9', Terms::slug( array( 'id' => 9, 'type' => 'tv', 'title' => '!!!' ) ) );
	}

	public function test_episode_meta_is_cleared_when_the_title_leaves_the_post(): void {
		$this->log_in( 'author' );
		$post    = $this->new_post();
		$term_id = Terms::ensure( self::FILM )['term_id'];

		wp_set_object_terms( $post->ID, array( $term_id ), Taxonomy::TAXONOMY );
		$this->set_log_meta( $post->ID );

		// Setting the same title again changes nothing.
		wp_set_object_terms( $post->ID, array( $term_id ), Taxonomy::TAXONOMY );
		$this->assertSame( '3', get_post_meta( $post->ID, Taxonomy::POST_EPISODE, true ) );

		wp_set_object_terms( $post->ID, array(), Taxonomy::TAXONOMY );
		$this->assert_no_log_meta( $post->ID );
	}

	public function test_episode_meta_is_cleared_when_the_title_changes_or_is_deleted(): void {
		$this->log_in( 'author' );
		$post  = $this->new_post();
		$film  = Terms::ensure( self::FILM )['term_id'];
		$other = Terms::ensure( array( 'id' => 12 ) + self::FILM )['term_id'];

		wp_set_object_terms( $post->ID, array( $film ), Taxonomy::TAXONOMY );
		$this->set_log_meta( $post->ID );
		wp_set_object_terms( $post->ID, array( $other ), Taxonomy::TAXONOMY );
		$this->assert_no_log_meta( $post->ID );

		$this->set_log_meta( $post->ID );
		wp_remove_object_terms( $post->ID, array( $other ), Taxonomy::TAXONOMY );
		$this->assert_no_log_meta( $post->ID );

		wp_set_object_terms( $post->ID, array( $film ), Taxonomy::TAXONOMY );
		$this->set_log_meta( $post->ID );
		wp_delete_term( $film, Taxonomy::TAXONOMY );
		$this->assert_no_log_meta( $post->ID );
	}

	public function test_other_taxonomies_do_not_touch_the_meta(): void {
		$this->log_in( 'author' );
		$post = $this->new_post();
		$this->set_log_meta( $post->ID );

		wp_set_object_terms( $post->ID, array( 'a tag' ), 'post_tag' );
		wp_set_object_terms( $post->ID, array(), 'post_tag' );

		$this->assertSame( '3', get_post_meta( $post->ID, Taxonomy::POST_EPISODE, true ) );
	}

	private function set_log_meta( int $post_id ): void {
		update_post_meta( $post_id, Taxonomy::POST_SEASON, 1 );
		update_post_meta( $post_id, Taxonomy::POST_EPISODE, 3 );
		update_post_meta( $post_id, Taxonomy::POST_EPISODE_NAME, 'In Perpetuity' );
	}

	private function assert_no_log_meta( int $post_id ): void {
		foreach ( Taxonomy::POST_META_KEYS as $key ) {
			$this->assertFalse( metadata_exists( 'post', $post_id, $key ), $key );
		}
	}
}
