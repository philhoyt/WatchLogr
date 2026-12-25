<?php
/**
 * The poster service.
 *
 * @package WatchLogr
 */

declare(strict_types=1);

use WatchLogr\Poster;
use WatchLogr\Taxonomy;
use WatchLogr\Terms;

class Test_Poster extends WatchLogr_TestCase {

	private const FILM = array(
		'id'          => 11,
		'type'        => 'movie',
		'title'       => 'Star Wars',
		'year'        => 1977,
		'poster_path' => '/star.jpg',
	);

	private int $term_id;

	public function set_up(): void {
		parent::set_up();
		$this->log_in( 'author' );
		$this->term_id = Terms::ensure( self::FILM )['term_id'];
	}

	public function tear_down(): void {
		remove_all_filters( 'watchlogr_poster_max_bytes' );
		remove_all_filters( 'watchlogr_poster_size' );
		parent::tear_down();
	}

	public function test_the_poster_is_saved_and_becomes_the_featured_image(): void {
		$post = $this->new_post();

		Poster::ensure( $this->term_id, self::FILM, $post->ID );

		$attachment_id = Poster::attachment_of( $this->term_id );
		$this->assertGreaterThan( 0, $attachment_id );
		$this->assertSame( $attachment_id, (int) get_post_thumbnail_id( $post->ID ) );
		$this->assertSame( 'image/jpeg', get_post_mime_type( $attachment_id ) );
		$this->assertSame( 'Star Wars poster', get_the_title( $attachment_id ) );
		$this->assertSame( 'Poster for Star Wars', get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) );
		$this->assertSame( $this->term_id, (int) get_post_meta( $attachment_id, Poster::ATTACHMENT_FLAG, true ) );
		$this->assertFileExists( get_attached_file( $attachment_id ) );

		$request = $this->requests_to( 'image.tmdb.org' )[0];
		$this->assertSame( 'https://image.tmdb.org/t/p/w500/star.jpg', $request['url'] );
		$this->assertSame( 0, $request['args']['redirection'] );
		$this->assertSame( Poster::MAX_BYTES + 1, $request['args']['limit_response_size'] );
		$this->assertArrayNotHasKey( 'Authorization', (array) ( $request['args']['headers'] ?? array() ) );
	}

	public function test_a_second_log_reuses_the_poster(): void {
		$first  = $this->new_post();
		$second = $this->new_post();

		Poster::ensure( $this->term_id, self::FILM, $first->ID );
		Poster::ensure( $this->term_id, self::FILM, $second->ID );

		$this->assertCount( 1, $this->requests_to( 'image.tmdb.org' ) );
		$this->assertSame( get_post_thumbnail_id( $first->ID ), get_post_thumbnail_id( $second->ID ) );
		$this->assertCount( 1, get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit' ) ) );
	}

	public function test_a_post_with_its_own_photo_keeps_it(): void {
		$post  = $this->new_post();
		$photo = $this->photo();
		$this->assertNotFalse( set_post_thumbnail( $post->ID, $photo ) );

		Poster::ensure( $this->term_id, self::FILM, $post->ID );

		$this->assertSame( $photo, (int) get_post_thumbnail_id( $post->ID ) );
		$this->assertGreaterThan( 0, Poster::attachment_of( $this->term_id ), 'The poster is still saved for the title.' );
	}

	/**
	 * @dataProvider own_media
	 */
	public function test_a_post_with_its_own_media_in_the_content_gets_no_featured_poster( string $content ): void {
		// How QuickPostr builds a photo post: blocks in the content, no featured image.
		$post = $this->new_post( array( 'post_content' => $content ) );

		Poster::ensure( $this->term_id, self::FILM, $post->ID );

		$this->assertFalse( has_post_thumbnail( $post->ID ) );
		$this->assertGreaterThan( 0, Poster::attachment_of( $this->term_id ), 'The poster is still saved for the title.' );
	}

	public function own_media(): array {
		return array(
			'one photo' => array( '<!-- wp:image {"id":30} --><figure class="wp-block-image"><img src="x.jpg" alt=""/></figure><!-- /wp:image -->' ),
			'gallery'   => array( '<!-- wp:gallery --><figure class="wp-block-gallery"><!-- wp:image --><figure class="wp-block-image"><img src="x.jpg" alt=""/></figure><!-- /wp:image --></figure><!-- /wp:gallery -->' ),
			'video'     => array( '<!-- wp:video --><figure class="wp-block-video"><video src="x.mp4"></video></figure><!-- /wp:video -->' ),
		);
	}

	public function test_text_alone_still_gets_the_poster_and_the_filter_can_overrule(): void {
		$text = $this->new_post( array( 'post_content' => '<!-- wp:paragraph --><p>Loved it.</p><!-- /wp:paragraph -->' ) );
		Poster::ensure( $this->term_id, self::FILM, $text->ID );
		$this->assertTrue( has_post_thumbnail( $text->ID ) );

		add_filter( 'watchlogr_set_featured_image', '__return_false' );
		$none = $this->new_post();
		Poster::ensure( $this->term_id, self::FILM, $none->ID );
		remove_all_filters( 'watchlogr_set_featured_image' );
		$this->assertFalse( has_post_thumbnail( $none->ID ) );
	}

	public function test_a_failed_download_leaves_no_poster_and_the_next_log_retries(): void {
		$post                               = $this->new_post();
		$image                              = $this->images['/t/p/w500/star.jpg'];
		$this->images['/t/p/w500/star.jpg'] = new WP_Error( 'http_request_failed', 'timed out' );

		Poster::ensure( $this->term_id, self::FILM, $post->ID );
		$this->assert_nothing_saved( $post->ID );

		unset( $this->images['/t/p/w500/star.jpg'] );
		Poster::ensure( $this->term_id, self::FILM, $post->ID );
		$this->assert_nothing_saved( $post->ID );

		$this->images['/t/p/w500/star.jpg'] = $image;
		Poster::ensure( $this->term_id, self::FILM, $post->ID );
		$this->assertTrue( has_post_thumbnail( $post->ID ) );
	}

	public function test_an_oversize_file_is_deleted_and_not_attached(): void {
		add_filter( 'watchlogr_poster_max_bytes', static fn() => 100 );
		$post = $this->new_post();
		$this->assertGreaterThan( 100, strlen( $this->images['/t/p/w500/star.jpg'] ) );

		Poster::ensure( $this->term_id, self::FILM, $post->ID );

		$this->assert_nothing_saved( $post->ID );
		$this->assertSame( 101, $this->requests_to( 'image.tmdb.org' )[0]['args']['limit_response_size'] );
	}

	public function test_a_file_that_is_not_a_jpeg_or_png_is_deleted_and_not_attached(): void {
		$post                               = $this->new_post();
		$this->images['/t/p/w500/star.jpg'] = '<?php echo "not an image";';

		Poster::ensure( $this->term_id, self::FILM, $post->ID );
		$this->assert_nothing_saved( $post->ID );

		// A real image of a type that is not allowed.
		ob_start();
		imagegif( imagecreatetruecolor( 4, 4 ) );
		$this->images['/t/p/w500/star.jpg'] = (string) ob_get_clean();

		Poster::ensure( $this->term_id, self::FILM, $post->ID );
		$this->assert_nothing_saved( $post->ID );
	}

	public function test_an_author_without_upload_files_downloads_nothing(): void {
		$this->log_in( 'contributor' );
		$post = $this->new_post();

		Poster::ensure( $this->term_id, self::FILM, $post->ID );

		$this->assertSame( array(), $this->requests_to( 'image.tmdb.org' ) );
		$this->assert_nothing_saved( $post->ID );
	}

	public function test_a_contributor_still_gets_a_poster_someone_else_saved(): void {
		Poster::ensure( $this->term_id, self::FILM, $this->new_post()->ID );

		$this->log_in( 'contributor' );
		$post = $this->new_post();
		Poster::ensure( $this->term_id, self::FILM, $post->ID );

		$this->assertSame( Poster::attachment_of( $this->term_id ), (int) get_post_thumbnail_id( $post->ID ) );
	}

	/**
	 * @dataProvider bad_paths
	 */
	public function test_a_path_that_is_not_a_poster_path_is_never_requested( string $path ): void {
		$post = $this->new_post();

		Poster::ensure( $this->term_id, array( 'poster_path' => $path ) + self::FILM, $post->ID );

		$this->assertSame( '', Poster::url( $path ) );
		$this->assertSame( array(), $this->requests );
	}

	public function bad_paths(): array {
		return array(
			'empty'        => array( '' ),
			'other host'   => array( '//evil.example/x.jpg' ),
			'traversal'    => array( '/../../x.jpg' ),
			'query string' => array( '/x.jpg?y=1' ),
			'other type'   => array( '/x.svg' ),
			'no slash'     => array( 'x.jpg' ),
		);
	}

	public function test_the_size_filter_accepts_only_tmdb_sizes(): void {
		add_filter( 'watchlogr_poster_size', static fn() => 'w780' );
		$this->assertSame( 'https://image.tmdb.org/t/p/w780/star.jpg', Poster::url( '/star.jpg' ) );
		remove_all_filters( 'watchlogr_poster_size' );

		add_filter( 'watchlogr_poster_size', static fn() => '../../x' );
		$this->assertSame( 'https://image.tmdb.org/t/p/w500/star.jpg', Poster::url( '/star.jpg' ) );
	}

	public function test_a_refresh_replaces_the_poster_on_posts_that_use_it(): void {
		$post = $this->new_post();
		Poster::ensure( $this->term_id, self::FILM, $post->ID );
		$old      = Poster::attachment_of( $this->term_id );
		$old_file = get_attached_file( $old );

		Poster::ensure( $this->term_id, self::FILM, $this->new_post()->ID, true );

		$new = Poster::attachment_of( $this->term_id );
		$this->assertNotSame( $old, $new );
		$this->assertSame( $new, (int) get_post_thumbnail_id( $post->ID ) );
		$this->assertNull( get_post( $old ) );
		$this->assertFileDoesNotExist( $old_file );
	}

	public function test_a_failed_refresh_keeps_the_old_poster(): void {
		$post = $this->new_post();
		Poster::ensure( $this->term_id, self::FILM, $post->ID );
		$old = Poster::attachment_of( $this->term_id );
		unset( $this->images['/t/p/w500/star.jpg'] );

		Poster::ensure( $this->term_id, self::FILM, $post->ID, true );

		$this->assertSame( $old, Poster::attachment_of( $this->term_id ) );
		$this->assertSame( $old, (int) get_post_thumbnail_id( $post->ID ) );
	}

	private function assert_nothing_saved( int $post_id ): void {
		$this->assertSame( 0, Poster::attachment_of( $this->term_id ) );
		$this->assertFalse( metadata_exists( 'term', $this->term_id, Taxonomy::TERM_POSTER_ID ) );
		$this->assertFalse( has_post_thumbnail( $post_id ) );
		$this->assertSame( array(), get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit' ) ) );
		$this->assertSame( array(), glob( get_temp_dir() . '*star*' ) ?: array(), 'No temporary file is left behind.' );
	}
}
