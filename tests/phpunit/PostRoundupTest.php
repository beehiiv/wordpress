<?php
/**
 * Unit coverage for the Post Roundup block.
 *
 * Post Roundup Block PRD AC-001 to AC-006. beehiiv HTTP is faked via `pre_http_request`;
 * the live API is never called.
 *
 * @package beehiiv
 */

use Beehiiv\API\Cache;
use Beehiiv\Config;
use Beehiiv\Editor\Meta;
use Beehiiv\Editor\PostSettings;
use Beehiiv\Newsletter\BlockConverter;
use Beehiiv\Newsletter\ContentTypes;
use Beehiiv\Newsletter\NewsletterPostType;
use Beehiiv\Newsletter\PostRoundup;
use Beehiiv\Newsletter\PostRoundupSnapshot;
use Beehiiv\Newsletter\PostSettingsBuilder;
use Beehiiv\Newsletter\Sender;
use Beehiiv\Newsletter\SupportedBlocks;
use Beehiiv\Newsletter\TestSender;
use Beehiiv\OAuth\TokenStore;
use Beehiiv\REST\PostRoundupController;

/**
 * @covers \Beehiiv\Newsletter\PostRoundup
 * @covers \Beehiiv\Newsletter\PostRoundupSnapshot
 * @covers \Beehiiv\REST\PostRoundupController
 * @covers \Beehiiv\Newsletter\BlockConverter::convert_supported_blocks
 */
class PostRoundupTest extends WP_UnitTestCase {

	/**
	 * Requests recorded by the HTTP fake.
	 *
	 * @var array<int, array{method: string, url: string, body: array}>
	 */
	private $requests = array();

	public function set_up(): void {
		parent::set_up();

		$this->requests = array();
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );

		NewsletterPostType::register();
		PostSettings::register_meta();
		PostRoundup::init();

		TokenStore::save_tokens(
			'client_test',
			array(
				'access_token'  => 'access_test',
				'refresh_token' => 'refresh_test',
				'expires_in'    => DAY_IN_SECONDS,
			)
		);
		update_option(
			Config::OPTION_NAME,
			array(
				'publication_id'   => 'pub_default',
				'post_template_id' => 'tpl_default',
			)
		);
		Cache::set_publications(
			array(
				array(
					'id'   => 'pub_default',
					'name' => 'Default',
				),
			)
		);
		Cache::set_post_templates(
			'pub_default',
			array(
				array(
					'id'   => 'tpl_default',
					'name' => 'Default',
				),
			)
		);
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'fake_http' ), 10 );
		remove_filter( 'allowed_block_types_all', array( PostRoundup::class, 'filter_allowed_blocks' ), 10 );
		Cache::flush_all();
		parent::tear_down();
	}

	/**
	 * Record requests and answer like beehiiv.
	 *
	 * @param false|array $preempt Short-circuit value.
	 * @param array       $args    Request args.
	 * @param string      $url     Request URL.
	 * @return array
	 */
	public function fake_http( $preempt, $args, $url ) {
		$method = isset( $args['method'] ) ? strtoupper( $args['method'] ) : 'GET';
		$body   = isset( $args['body'] ) && is_string( $args['body'] ) ? json_decode( $args['body'], true ) : array();

		$this->requests[] = array(
			'method' => $method,
			'url'    => $url,
			'body'   => is_array( $body ) ? $body : array(),
		);

		$code = 'DELETE' === $method ? 204 : 200;
		$data = 'POST' === $method ? array( 'data' => array( 'id' => 'post_new' ) ) : array( 'data' => array() );

		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $data ),
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Create a published regular post, dated so the order is predictable.
	 *
	 * @param string $title Title.
	 * @param int    $age   Hours old.
	 * @param array  $args  Extra args.
	 * @return int
	 */
	private function create_article( string $title, int $age = 1, array $args = array() ): int {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_title'   => $title,
					'post_excerpt' => 'Excerpt of ' . $title,
					'post_status'  => 'publish',
					'post_date'    => gmdate( 'Y-m-d H:i:s', time() - $age * HOUR_IN_SECONDS ),
				),
				$args
			)
		);
	}

	/**
	 * Create a newsletter whose content is the given blocks.
	 *
	 * @param string $content Block markup.
	 * @param array  $args    Extra args.
	 * @return int
	 */
	private function create_newsletter( string $content, array $args = array() ): int {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_type'    => ContentTypes::NEWSLETTER,
					'post_status'  => 'publish',
					'post_title'   => 'Campaign',
					'post_content' => $content,
				),
				$args
			)
		);
	}

	/**
	 * Block markup for a roundup.
	 *
	 * @param array $attrs Block attributes.
	 * @return string
	 */
	private function roundup( array $attrs = array() ): string {
		return '<!-- wp:beehiiv/post-roundup ' . wp_json_encode( (object) $attrs ) . ' /-->';
	}

	/**
	 * Block markup for a paragraph.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function paragraph( string $text ): string {
		return "<!-- wp:paragraph -->\n<p>" . $text . "</p>\n<!-- /wp:paragraph -->";
	}

	/**
	 * Converted blocks of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	private function convert( int $post_id ): array {
		return BlockConverter::convert_supported_blocks( get_post( $post_id ) );
	}

	/**
	 * Titles of a list of posts, in the order given.
	 *
	 * @param int[] $ids Post IDs.
	 * @return string[]
	 */
	private function titles( array $ids ): array {
		return array_map(
			static function ( $id ) {
				return get_the_title( $id );
			},
			$ids
		);
	}

	/**
	 * Types of a list of beehiiv blocks.
	 *
	 * @param array $blocks Blocks.
	 * @return string[]
	 */
	private function types( array $blocks ): array {
		return array_column( $blocks, 'type' );
	}

	/**
	 * Blocks of the last request that carried a `blocks` payload.
	 *
	 * @return array
	 */
	private function last_sent_blocks(): array {
		foreach ( array_reverse( $this->requests ) as $request ) {
			if ( isset( $request['body']['blocks'] ) ) {
				return $request['body']['blocks'];
			}
		}

		return array();
	}

	/**
	 * Position of each needle in the JSON of the blocks (false when missing).
	 *
	 * @param array    $blocks  Blocks.
	 * @param string[] $needles Needles.
	 * @return array
	 */
	private function positions( array $blocks, array $needles ): array {
		$json = wp_json_encode( $blocks );

		return array_map(
			static function ( $needle ) use ( $json ) {
				return strpos( $json, $needle );
			},
			$needles
		);
	}

	/**
	 * Attach a featured image to a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $file    File name.
	 */
	private function add_featured_image( int $post_id, string $file ): void {
		$attachment_id = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_parent'    => $post_id,
				'file'           => $file,
			)
		);
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', 'Alt of ' . $file );
		set_post_thumbnail( $post_id, $attachment_id );
	}

	/* ---------------------------------------------------------------- AC-002 resolver. */

	/**
	 * BR-001: latest published regular posts, newest first, any category.
	 */
	public function test_latest_posts_are_newest_first_from_any_category_and_limited_by_count(): void {
		$category = self::factory()->category->create();
		$old      = $this->create_article( 'Old', 30 );
		$new      = $this->create_article( 'New', 2, array( 'post_category' => array( $category ) ) );
		$mid      = $this->create_article( 'Mid', 10 );

		$this->assertSame( array( $new, $mid, $old ), PostRoundup::latest_ids( 3, 0 ) );
		$this->assertSame( array( $new, $mid ), PostRoundup::latest_ids( 2, 0 ) );
	}

	/**
	 * BR-001: drafts, private, scheduled, password-protected posts, pages and newsletters never appear.
	 */
	public function test_latest_posts_exclude_unpublished_protected_and_other_types(): void {
		$visible = $this->create_article( 'Visible', 5 );
		$this->create_article( 'Draft', 1, array( 'post_status' => 'draft' ) );
		$this->create_article( 'Private', 1, array( 'post_status' => 'private' ) );
		$this->create_article( 'Protected', 1, array( 'post_password' => 'secret' ) );
		$this->create_article( 'Page', 1, array( 'post_type' => 'page' ) );
		$this->create_newsletter( '', array( 'post_title' => 'Other newsletter' ) );

		$this->assertSame( array( $visible ), PostRoundup::latest_ids( 10, 0 ) );
	}

	/**
	 * BR-001: never lists the newsletter itself.
	 */
	public function test_latest_posts_exclude_the_post_being_sent(): void {
		$article = $this->create_article( 'Article', 5 );
		$self    = $this->create_article( 'Self', 1 );

		$this->assertSame( array( $article ), PostRoundup::latest_ids( 5, $self ) );
	}

	/**
	 * The count control accepts 1 to 10 and falls back to 3.
	 */
	public function test_count_is_clamped_to_one_to_ten_with_default_three(): void {
		$this->assertSame( 1, PostRoundup::clamp_count( 0 ) );
		$this->assertSame( 1, PostRoundup::clamp_count( -4 ) );
		$this->assertSame( 7, PostRoundup::clamp_count( '7' ) );
		$this->assertSame( 10, PostRoundup::clamp_count( 99 ) );
		$this->assertSame( 3, PostRoundup::clamp_count( 'many' ) );
		$this->assertSame( 3, PostRoundup::clamp_count( null ) );

		for ( $i = 0; $i < 12; $i++ ) {
			$this->create_article( 'A' . $i, $i + 1 );
		}

		$this->assertCount( 10, PostRoundup::latest_ids( 99, 0 ) );
	}

	/**
	 * BR-002 and the silent-skip choice: picks keep their order and unavailable ones drop out.
	 */
	public function test_manual_picks_keep_order_and_skip_unavailable_posts(): void {
		$first   = $this->create_article( 'First', 9 );
		$second  = $this->create_article( 'Second', 8 );
		$draft   = $this->create_article( 'Draft', 7, array( 'post_status' => 'draft' ) );
		$trashed = $this->create_article( 'Trashed', 6 );
		wp_trash_post( $trashed );
		$deleted = $this->create_article( 'Deleted', 5 );
		wp_delete_post( $deleted, true );
		$locked = $this->create_article( 'Locked', 4, array( 'post_password' => 'pw' ) );
		$page   = $this->create_article( 'Page', 3, array( 'post_type' => 'page' ) );
		$self   = $this->create_article( 'Self', 2 );

		$attrs = array(
			'mode'  => 'manual',
			'posts' => array(
				array( 'id' => $second ),
				array( 'id' => $draft ),
				array( 'id' => $trashed ),
				array( 'id' => $deleted ),
				array( 'id' => $locked ),
				array( 'id' => $page ),
				array( 'id' => $self ),
				array( 'id' => $first ),
				array( 'id' => $second ),
				array( 'id' => 'junk' ),
			),
		);

		$this->assertSame(
			array( $second, $first ),
			PostRoundup::resolve_ids( $attrs, $self, 'k' )
		);
	}

	/**
	 * Mode defaults to automatic; only "manual" switches it.
	 */
	public function test_mode_defaults_to_automatic(): void {
		$this->assertSame( 'auto', PostRoundup::mode( array() ) );
		$this->assertSame( 'auto', PostRoundup::mode( array( 'mode' => 'nonsense' ) ) );
		$this->assertSame( 'manual', PostRoundup::mode( array( 'mode' => 'manual' ) ) );
	}

	/* ------------------------------------------------------- AC-004 editor preview REST. */

	/**
	 * The preview route returns cards from the shared resolver and needs edit access.
	 */
	public function test_preview_route_uses_the_shared_resolver_and_requires_edit_capability(): void {
		do_action( 'rest_api_init' );
		PostRoundupController::register_routes();

		$newest   = $this->create_article( 'Newest', 1 );
		$older    = $this->create_article( 'Older', 3 );
		$post_id  = $this->create_newsletter( $this->roundup() );
		$author   = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$admin    = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$expected = PostRoundup::cards( array( $newest, $older ) );

		$request = new WP_REST_Request( 'GET', '/beehiiv/v1/post-roundup' );
		$request->set_query_params(
			array(
				'post_id' => $post_id,
				'mode'    => 'auto',
				'count'   => 2,
			)
		);

		wp_set_current_user( $author );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );

		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( $request )->get_status() );

		wp_set_current_user( $admin );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $expected, $response->get_data() );
		$this->assertSame( 'Newest', $response->get_data()[0]['title'] );
		$this->assertSame( get_permalink( $newest ), $response->get_data()[0]['url'] );
		$this->assertSame( 'Excerpt of Newest', $response->get_data()[0]['excerpt'] );

		$manual = new WP_REST_Request( 'GET', '/beehiiv/v1/post-roundup' );
		$manual->set_query_params(
			array(
				'post_id' => $post_id,
				'mode'    => 'manual',
				'ids'     => array( $older, $newest ),
			)
		);
		$this->assertSame( array( $older, $newest ), array_column( rest_do_request( $manual )->get_data(), 'id' ) );

		// Out-of-range counts are clamped, not rejected.
		$request->set_query_params(
			array(
				'post_id' => $post_id,
				'count'   => 500,
			)
		);
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
	}

	/* ---------------------------------------------------------- AC-001 newsletter-only. */

	/**
	 * The block is offered in newsletters and removed everywhere else.
	 */
	public function test_block_is_allowed_only_when_writing_a_newsletter(): void {
		$newsletter = get_post( $this->create_newsletter( '' ) );
		$article    = get_post( self::factory()->post->create() );
		$all        = array( 'core/paragraph', PostRoundup::BLOCK );

		$this->assertSame( $all, PostRoundup::filter_allowed_blocks( $all, new WP_Block_Editor_Context( array( 'post' => $newsletter ) ) ) );
		$this->assertTrue( PostRoundup::filter_allowed_blocks( true, new WP_Block_Editor_Context( array( 'post' => $newsletter ) ) ) );

		$in_post = PostRoundup::filter_allowed_blocks( $all, new WP_Block_Editor_Context( array( 'post' => $article ) ) );
		$this->assertSame( array( 'core/paragraph' ), $in_post );

		$everything = PostRoundup::filter_allowed_blocks( true, new WP_Block_Editor_Context( array( 'post' => $article ) ) );
		$this->assertIsArray( $everything );
		$this->assertNotContains( PostRoundup::BLOCK, $everything );

		$no_post = PostRoundup::filter_allowed_blocks( $all, new WP_Block_Editor_Context( array( 'name' => 'core/edit-widgets' ) ) );
		$this->assertNotContains( PostRoundup::BLOCK, $no_post );

		// Wired through the real filter.
		$filtered = apply_filters( 'allowed_block_types_all', $all, new WP_Block_Editor_Context( array( 'post' => $article ) ) );
		$this->assertNotContains( PostRoundup::BLOCK, $filtered );
	}

	/**
	 * A roundup left in a regular post is ignored by the converter.
	 */
	public function test_roundup_in_a_regular_post_is_ignored(): void {
		$this->create_article( 'Listed', 3 );
		$post_id = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => $this->paragraph( 'Intro' ) . $this->roundup() . $this->paragraph( 'Outro' ),
			)
		);

		$blocks = $this->convert( $post_id );

		$this->assertSame( array( 'paragraph', 'paragraph' ), $this->types( $blocks ) );
		$this->assertStringNotContainsString( 'Listed', wp_json_encode( $blocks ) );
	}

	/**
	 * The editor warning and the converter agree: the block is on the supported list.
	 */
	public function test_block_is_in_the_supported_blocks_list(): void {
		$this->assertContains( PostRoundup::BLOCK, SupportedBlocks::BLOCKS );
		$this->assertContains( PostRoundup::BLOCK, SupportedBlocks::get_editor_config()['supported'] );
		$this->assertTrue( SupportedBlocks::is_supported( PostRoundup::BLOCK, false ) );
	}

	/* ------------------------------------------------------------ AC-005 expansion. */

	/**
	 * Per post: image, bold linked title, excerpt, Read more; no divider between cards; order kept.
	 */
	public function test_roundup_expands_into_cards_in_order(): void {
		$one = $this->create_article( 'Alpha story', 1 );
		$two = $this->create_article( 'Beta story', 2 );
		$this->add_featured_image( $one, 'alpha.jpg' );

		$newsletter = $this->create_newsletter( $this->roundup( array( 'count' => 2 ) ) );
		$blocks     = $this->convert( $newsletter );

		$this->assertSame(
			array( 'image', 'paragraph', 'paragraph', 'button', 'paragraph', 'paragraph', 'button' ),
			$this->types( $blocks )
		);

		// Image with the featured image and a link to the post.
		$this->assertStringContainsString( 'alpha.jpg', $blocks[0]['imageUrl'] );
		$this->assertSame( 'Alt of alpha.jpg', $blocks[0]['alt_text'] );
		$this->assertSame( get_permalink( $one ), $blocks[0]['url'] );

		// Title is a bold paragraph carrying the link.
		$title = wp_json_encode( $blocks[1] );
		$this->assertStringContainsString( 'Alpha story', $title );
		$this->assertSame( array( 'bold' ), $blocks[1]['formattedText'][0]['styling'] );
		$this->assertSame( get_permalink( $one ), $blocks[1]['formattedText'][0]['link']['href'] );
		$this->assertArrayNotHasKey( 'level', $blocks[1] );

		// Excerpt and Read more.
		$this->assertSame( 'Excerpt of Alpha story', $blocks[2]['plaintext'] );
		$this->assertSame( 'button', $blocks[3]['type'] );
		$this->assertSame( 'Read more', $blocks[3]['text'] );
		$this->assertSame( get_permalink( $one ), $blocks[3]['href'] );

		// Second card follows, with no image of its own.
		$this->assertSame( 'Excerpt of Beta story', $blocks[5]['plaintext'] );
		$this->assertSame( get_permalink( $two ), $blocks[6]['href'] );
	}

	/**
	 * Manual picks are sent in the order the author chose.
	 */
	public function test_manual_roundup_is_sent_in_the_picked_order(): void {
		$a = $this->create_article( 'Story A', 1 );
		$b = $this->create_article( 'Story B', 2 );
		$c = $this->create_article( 'Story C', 3 );

		$newsletter = $this->create_newsletter(
			$this->roundup(
				array(
					'mode'  => 'manual',
					'posts' => array(
						array( 'id' => $c ),
						array( 'id' => $a ),
						array( 'id' => $b ),
					),
				)
			)
		);

		$positions = $this->positions( $this->convert( $newsletter ), array( 'Story C', 'Story A', 'Story B' ) );

		$this->assertNotContains( false, $positions );
		$sorted = $positions;
		sort( $sorted );
		$this->assertSame( $sorted, $positions );
	}

	/**
	 * A post without a featured image still shows its text.
	 */
	public function test_post_without_featured_image_has_no_image_block(): void {
		$this->create_article( 'Plain', 1 );
		$blocks = $this->convert( $this->create_newsletter( $this->roundup( array( 'count' => 1 ) ) ) );

		$this->assertSame( array( 'paragraph', 'paragraph', 'button' ), $this->types( $blocks ) );
	}

	/**
	 * The card image uses an existing registered image size.
	 */
	public function test_card_image_size_is_a_registered_size(): void {
		$this->assertContains( PostRoundup::IMAGE_SIZE, get_intermediate_image_sizes() );
	}

	/**
	 * A roundup keeps its place between other blocks.
	 */
	public function test_roundup_keeps_its_position_between_other_content(): void {
		$this->create_article( 'Middle story', 1 );
		$blocks = $this->convert(
			$this->create_newsletter(
				$this->paragraph( 'Intro text' ) . $this->roundup( array( 'count' => 1 ) ) . $this->paragraph( 'Outro text' )
			)
		);

		$this->assertSame( array( 'paragraph', 'paragraph', 'paragraph', 'button', 'paragraph' ), $this->types( $blocks ) );
		$positions = $this->positions( $blocks, array( 'Intro text', 'Middle story', 'Outro text' ) );
		$this->assertSame( $positions, array_values( array_unique( $positions ) ) );
		$sorted = $positions;
		sort( $sorted );
		$this->assertSame( $sorted, $positions );
	}

	/**
	 * Two roundups in one newsletter both expand.
	 */
	public function test_more_than_one_roundup_is_allowed(): void {
		$this->create_article( 'Only story', 1 );
		$blocks = $this->convert(
			$this->create_newsletter( $this->roundup( array( 'count' => 1 ) ) . $this->roundup( array( 'count' => 1 ) ) )
		);

		$this->assertSame( 2, count( array_filter( $this->types( $blocks ), static fn( $t ) => 'button' === $t ) ) );
	}

	/**
	 * Unavailable picks are skipped and the rest are sent.
	 */
	public function test_unavailable_manual_pick_is_skipped_at_send(): void {
		$kept  = $this->create_article( 'Kept', 1 );
		$draft = $this->create_article( 'Gone', 2, array( 'post_status' => 'draft' ) );

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'mode'  => 'manual',
						'posts' => array( array( 'id' => $draft ), array( 'id' => $kept ) ),
					)
				)
			)
		);

		$this->assertSame( array( 'paragraph', 'paragraph', 'button' ), $this->types( $blocks ) );
		$this->assertStringNotContainsString( 'Gone', wp_json_encode( $blocks ) );
	}

	/**
	 * A roundup with no posts alone in a newsletter gives the existing "no content" error.
	 */
	public function test_empty_roundup_alone_triggers_the_no_content_error(): void {
		$newsletter = $this->create_newsletter( $this->roundup() );

		$result = PostSettingsBuilder::get_post_settings( $newsletter, false, 'pub_default' );

		$this->assertWPError( $result );
		$this->assertSame( 'beehiiv_blocks_empty', $result->get_error_code() );
	}

	/**
	 * A roundup with no posts between other content is skipped.
	 */
	public function test_empty_roundup_between_content_is_skipped(): void {
		$newsletter = $this->create_newsletter(
			$this->paragraph( 'Intro text' ) . $this->roundup( array( 'mode' => 'manual' ) ) . $this->paragraph( 'Outro text' )
		);

		$this->assertSame( array( 'paragraph', 'paragraph' ), $this->types( $this->convert( $newsletter ) ) );

		$settings = PostSettingsBuilder::get_post_settings( $newsletter, false, 'pub_default' );
		$this->assertIsArray( $settings );
		$this->assertCount( 2, $settings['blocks'] );
	}

	/**
	 * In snippet mode a roundup after the first More block is left out; newsletters never use snippet mode.
	 */
	public function test_roundup_after_more_block_is_left_out_in_snippet_mode(): void {
		$this->create_article( 'Listed', 1 );
		$content = $this->paragraph( 'Intro' ) . "<!-- wp:more -->\n<!--more-->\n<!-- /wp:more -->" . $this->roundup( array( 'count' => 1 ) );

		// A newsletter ignores snippet mode, so the roundup after More is still sent.
		$newsletter = $this->create_newsletter( $content );
		update_post_meta( $newsletter, Meta::SEND_TO_NEWSLETTER_SNIPPET, true );
		$this->assertStringContainsString( 'Listed', wp_json_encode( $this->convert( $newsletter ) ) );

		// Existing snippet behavior on a regular post stops at More.
		$post_id = self::factory()->post->create(
			array(
				'post_status'  => 'publish',
				'post_content' => $content,
			)
		);
		update_post_meta( $post_id, Meta::SEND_TO_NEWSLETTER_SNIPPET, true );
		$this->assertStringNotContainsString( 'Listed', wp_json_encode( $this->convert( $post_id ) ) );
	}

	/* ------------------------------------------------------------ AC-006 freeze. */

	/**
	 * Sending freezes the list, and every later sync reads it instead of re-querying.
	 */
	public function test_send_freezes_the_list_for_every_later_sync(): void {
		$old = $this->create_article( 'Frozen one', 3 );
		$mid = $this->create_article( 'Frozen two', 2 );
		$new = $this->create_article( 'Frozen three', 1 );

		$newsletter = $this->create_newsletter(
			$this->roundup(
				array(
					'uid'   => 'abc',
					'count' => 2,
				)
			)
		);

		// Before sending: live, nothing stored.
		$this->assertSame( '', get_post_meta( $newsletter, Meta::ROUNDUP_SNAPSHOT, true ) );

		Sender::send( $newsletter );

		$this->assertSame( 'post_new', get_post_meta( $newsletter, Meta::BEEHIIV_POST_ID, true ) );
		$sent = $this->last_sent_blocks();
		$this->assertStringContainsString( 'Frozen three', wp_json_encode( $sent ) );
		$this->assertStringContainsString( 'Frozen two', wp_json_encode( $sent ) );
		$this->assertStringNotContainsString( 'Frozen one', wp_json_encode( $sent ) );
		$this->assertSame( array( $new, $mid ), get_post_meta( $newsletter, Meta::ROUNDUP_SNAPSHOT, true )['abc']['ids'] );

		// A newer post is published afterwards.
		$newest = $this->create_article( 'Frozen newest', 0 );
		$this->assertSame( array( $newest, $new ), PostRoundup::latest_ids( 2, $newsletter ) );

		// Save / update path.
		$this->requests = array();
		Sender::maybe_update_post_newsletter( get_post( $newsletter ) );
		$blocks = $this->last_sent_blocks();
		$this->assertNotEmpty( $blocks );
		$this->assertStringContainsString( 'Frozen two', wp_json_encode( $blocks ) );
		$this->assertStringNotContainsString( 'Frozen newest', wp_json_encode( $blocks ) );

		// Scheduled release.
		update_post_meta( $newsletter, Meta::BEEHIIV_SCHEDULED_AT, gmdate( 'Y-m-d\TH:i:s\Z', time() + DAY_IN_SECONDS ) );
		$this->requests = array();
		Sender::on_future_to_publish( get_post( $newsletter ) );
		$released = wp_json_encode( $this->last_sent_blocks() );
		$this->assertStringContainsString( 'Frozen two', $released );
		$this->assertStringNotContainsString( 'Frozen newest', $released );

		// Update payload and test email draft build.
		$update = PostSettingsBuilder::build_update( $newsletter );
		$this->assertStringNotContainsString( 'Frozen newest', wp_json_encode( $update['payload']['blocks'] ) );
		$draft = TestSender::build_temporary_draft_payload( $newsletter, 'pub_default' );
		$this->assertStringNotContainsString( 'Frozen newest', wp_json_encode( $draft['blocks'] ) );
		$this->assertStringContainsString( 'Frozen three', wp_json_encode( $draft['blocks'] ) );

		// The editor preview shows the frozen list too.
		$this->assertSame(
			array( $new, $mid ),
			PostRoundup::resolve_ids( array( 'count' => 2 ), $newsletter, 'abc' )
		);
		$this->assertNotContains( $old, get_post_meta( $newsletter, Meta::ROUNDUP_SNAPSHOT, true )['abc']['ids'] );
	}

	/**
	 * Before sending, saves and test emails show live results.
	 */
	public function test_before_send_the_list_is_live(): void {
		$this->create_article( 'First', 2 );
		$newsletter = $this->create_newsletter(
			$this->roundup(
				array(
					'uid'   => 'abc',
					'count' => 1,
				)
			),
			array( 'post_status' => 'draft' )
		);

		$this->assertStringContainsString( 'First', wp_json_encode( $this->convert( $newsletter ) ) );

		$this->create_article( 'Fresher', 0 );
		$draft = TestSender::build_temporary_draft_payload( $newsletter, 'pub_default' );
		$this->assertStringContainsString( 'Fresher', wp_json_encode( $draft['blocks'] ) );
		$this->assertSame( '', get_post_meta( $newsletter, Meta::ROUNDUP_SNAPSHOT, true ) );
	}

	/**
	 * Changing the count after sending freezes that roundup again; unchanged ones stay frozen.
	 */
	public function test_changed_count_refreezes_while_unchanged_roundups_stay_frozen(): void {
		$this->create_article( 'Story 1', 1 );
		$this->create_article( 'Story 2', 2 );

		$newsletter = $this->create_newsletter(
			$this->roundup(
				array(
					'uid'   => 'one',
					'count' => 1,
				)
			) . $this->roundup(
				array(
					'uid'   => 'two',
					'count' => 2,
				)
			)
		);
		PostRoundupSnapshot::freeze( get_post( $newsletter ) );
		$stored = get_post_meta( $newsletter, Meta::ROUNDUP_SNAPSHOT, true );

		$this->create_article( 'Story 0', 0 );

		wp_update_post(
			array(
				'ID'           => $newsletter,
				'post_content' => $this->roundup(
					array(
						'uid'   => 'one',
						'count' => 1,
					)
				) . $this->roundup(
					array(
						'uid'   => 'two',
						'count' => 3,
					)
				),
			)
		);
		PostRoundupSnapshot::freeze( get_post( $newsletter ) );
		$after = get_post_meta( $newsletter, Meta::ROUNDUP_SNAPSHOT, true );

		$this->assertSame( $stored['one'], $after['one'], 'Unchanged roundup keeps its frozen list.' );
		$this->assertCount( 3, $after['two']['ids'], 'Changed count freezes again.' );
	}

	/**
	 * Manual roundups are not frozen; they are fixed by the author's picks. No roundup clears the snapshot.
	 */
	public function test_snapshot_skips_manual_roundups_and_clears_when_none_remain(): void {
		$article = $this->create_article( 'Story', 1 );
		$content = $this->roundup(
			array(
				'mode'  => 'manual',
				'posts' => array( array( 'id' => $article ) ),
			)
		);

		$newsletter = $this->create_newsletter( $content );
		PostRoundupSnapshot::freeze( get_post( $newsletter ) );
		$this->assertSame( '', get_post_meta( $newsletter, Meta::ROUNDUP_SNAPSHOT, true ) );

		update_post_meta(
			$newsletter,
			Meta::ROUNDUP_SNAPSHOT,
			array(
				'x' => array(
					'count' => 1,
					'ids'   => array( 1 ),
				),
			)
		);
		PostRoundupSnapshot::freeze( get_post( $newsletter ) );
		$this->assertSame( '', get_post_meta( $newsletter, Meta::ROUNDUP_SNAPSHOT, true ) );
	}

	/**
	 * A frozen post that later becomes unavailable is skipped silently.
	 */
	public function test_frozen_post_that_becomes_unavailable_is_skipped(): void {
		$keep = $this->create_article( 'Stays', 1 );
		$gone = $this->create_article( 'Leaves', 2 );

		$newsletter = $this->create_newsletter(
			$this->roundup(
				array(
					'uid'   => 'abc',
					'count' => 2,
				)
			)
		);
		PostRoundupSnapshot::freeze( get_post( $newsletter ) );
		wp_trash_post( $gone );

		$this->assertSame( array( $keep ), PostRoundup::resolve_ids( array( 'count' => 2 ), $newsletter, 'abc' ) );
	}

	/**
	 * A failed first send forgets the freeze, so the retry freezes the current list.
	 */
	public function test_failed_send_does_not_keep_the_freeze(): void {
		$this->create_article( 'Story', 1 );
		$newsletter = $this->create_newsletter(
			$this->roundup(
				array(
					'uid'   => 'abc',
					'count' => 1,
				)
			)
		);

		add_filter(
			'pre_http_request',
			static function ( $preempt, $args ) {
				if ( 'POST' === ( $args['method'] ?? '' ) ) {
					return array(
						'headers'  => array(),
						'body'     => wp_json_encode( array( 'message' => 'nope' ) ),
						'response' => array(
							'code'    => 500,
							'message' => '',
						),
						'cookies'  => array(),
						'filename' => null,
					);
				}

				return $preempt;
			},
			20,
			2
		);

		Sender::send( $newsletter );

		$this->assertSame( '', get_post_meta( $newsletter, Meta::BEEHIIV_POST_ID, true ) );
		$this->assertSame( '', get_post_meta( $newsletter, Meta::ROUNDUP_SNAPSHOT, true ) );
	}

	/**
	 * Cancelling a scheduled newsletter forgets the freeze so it freezes again when re-sent.
	 */
	public function test_cancelling_a_scheduled_newsletter_clears_the_freeze(): void {
		$this->create_article( 'Story', 1 );
		$newsletter = $this->create_newsletter(
			$this->roundup(
				array(
					'uid'   => 'abc',
					'count' => 1,
				)
			)
		);

		Sender::send( $newsletter );
		$this->assertNotEmpty( get_post_meta( $newsletter, Meta::ROUNDUP_SNAPSHOT, true ) );

		Sender::cancel_scheduled_newsletter( $newsletter );
		$this->assertSame( '', get_post_meta( $newsletter, Meta::ROUNDUP_SNAPSHOT, true ) );
	}

	/**
	 * Roundups without a stored id are keyed by their position.
	 */
	public function test_block_key_uses_the_stored_id_or_the_position(): void {
		$this->assertSame( 'abc12', PostRoundup::block_key( array( 'uid' => 'abc12' ), 4 ) );
		$this->assertSame( 'n4', PostRoundup::block_key( array(), 4 ) );
		$this->assertSame( 'n0', PostRoundup::block_key( array( 'uid' => '' ), 0 ) );
	}

	/* ----------------------------------------------- AC-008 and AC-009 display and edits. */

	/**
	 * Every card item is shown when the block stores no display choice.
	 */
	public function test_card_items_default_to_shown_except_author_and_date(): void {
		$this->assertSame(
			array(
				'image'   => true,
				'title'   => true,
				'author'  => false,
				'date'    => false,
				'excerpt' => true,
				'button'  => true,
			),
			PostRoundup::display( array() )
		);
		$this->assertFalse( PostRoundup::display( array( 'display' => array( 'excerpt' => false ) ) )['excerpt'] );
		$this->assertTrue( PostRoundup::display( array( 'display' => array( 'excerpt' => false ) ) )['title'] );
	}

	/**
	 * Turned-off items are not sent, and the others still are, in order.
	 */
	public function test_turned_off_items_are_left_out_of_the_send(): void {
		$one = $this->create_article( 'Alpha story', 1 );
		$this->add_featured_image( $one, 'alpha.jpg' );

		$attrs = array( 'count' => 1 );

		$cases = array(
			'image'   => array( 'paragraph', 'paragraph', 'button' ),
			'title'   => array( 'image', 'paragraph', 'button' ),
			'excerpt' => array( 'image', 'paragraph', 'button' ),
			'button'  => array( 'image', 'paragraph', 'paragraph' ),
		);

		foreach ( $cases as $item => $expected ) {
			$blocks = $this->convert(
				$this->create_newsletter(
					$this->roundup( array_merge( $attrs, array( 'display' => array( $item => false ) ) ) )
				)
			);

			$this->assertSame( $expected, $this->types( $blocks ), 'Turning off ' . $item );
		}

		$titleless = $this->convert(
			$this->create_newsletter(
				$this->roundup( array_merge( $attrs, array( 'display' => array( 'title' => false ) ) ) )
			)
		);
		$this->assertSame( 'Excerpt of Alpha story', $titleless[1]['plaintext'] );
		$this->assertArrayNotHasKey( 'formattedText', $titleless[1] );
	}

	/**
	 * A roundup with every item off sends nothing, and no stray separators.
	 */
	public function test_every_item_off_sends_nothing_for_the_roundup(): void {
		$this->create_article( 'Alpha story', 1 );
		$this->create_article( 'Beta story', 2 );

		$display = array(
			'image'   => false,
			'title'   => false,
			'excerpt' => false,
			'button'  => false,
		);

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->paragraph( 'Intro' ) . $this->roundup(
					array(
						'count'   => 2,
						'display' => $display,
					)
				)
			)
		);

		$this->assertSame( array( 'paragraph' ), $this->types( $blocks ) );
	}

	/**
	 * Edited title, excerpt and button label reach beehiiv, the link stays the post's own,
	 * and the source post is untouched.
	 */
	public function test_card_edits_replace_the_posts_text_and_never_change_the_post(): void {
		$one = $this->create_article( 'Alpha story', 1 );
		$two = $this->create_article( 'Beta story', 2 );

		$overrides = array(
			(string) $one => array(
				'title'       => 'A better headline',
				'excerpt'     => 'A shorter summary.',
				'buttonLabel' => 'Keep reading',
			),
		);

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'     => 2,
						'overrides' => $overrides,
					)
				)
			)
		);

		$this->assertSame( 'A better headline', $blocks[0]['formattedText'][0]['text'] ?? wp_json_encode( $blocks[0] ) );
		$this->assertStringContainsString( 'A better headline', wp_json_encode( $blocks[0] ) );
		$this->assertSame( get_permalink( $one ), $blocks[0]['formattedText'][0]['link']['href'] );
		$this->assertSame( 'A shorter summary.', $blocks[1]['plaintext'] );
		$this->assertSame( 'Keep reading', $blocks[2]['text'] );
		$this->assertSame( get_permalink( $one ), $blocks[2]['href'] );

		// The second post keeps its own values.
		$this->assertStringContainsString( 'Beta story', wp_json_encode( $blocks[3] ) );
		$this->assertSame( 'Read more', $blocks[5]['text'] );

		// The source post is unchanged.
		$this->assertSame( 'Alpha story', get_the_title( $one ) );
		$this->assertSame( 'Excerpt of Alpha story', get_post( $one )->post_excerpt );
		$this->assertSame( 'Beta story', get_the_title( $two ) );
	}

	/**
	 * A cleared edit falls back to the post's own value.
	 */
	public function test_empty_edits_fall_back_to_the_post(): void {
		$one = $this->create_article( 'Alpha story', 1 );

		$overrides = array(
			(string) $one => array(
				'title'       => '   ',
				'excerpt'     => '',
				'buttonLabel' => ' ',
			),
		);

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'     => 1,
						'overrides' => $overrides,
					)
				)
			)
		);

		$this->assertStringContainsString( 'Alpha story', wp_json_encode( $blocks[0] ) );
		$this->assertSame( 'Excerpt of Alpha story', $blocks[1]['plaintext'] );
		$this->assertSame( 'Read more', $blocks[2]['text'] );
	}

	/**
	 * Edits are plain text: markup is stripped and entities are decoded.
	 */
	public function test_edits_are_sanitized_to_plain_text(): void {
		$one = $this->create_article( 'Alpha story', 1 );

		$overrides = PostRoundup::overrides(
			array(
				'overrides' => array(
					(string) $one => array(
						'title'       => '<script>alert(1)</script>Fish &amp; <em>Chips</em>',
						'excerpt'     => '<p onclick="x()">Tidy</p>',
						'buttonLabel' => 'Go <br>now',
						'imageId'     => 'abc',
					),
					'0'           => array( 'title' => 'Ignored' ),
					'bad'         => array( 'title' => 'Ignored' ),
				),
			)
		);

		$this->assertSame( array( $one ), array_keys( $overrides ) );
		$this->assertSame( 'Fish & Chips', $overrides[ $one ]['title'] );
		$this->assertSame( 'Tidy', $overrides[ $one ]['excerpt'] );
		$this->assertSame( 'Go now', $overrides[ $one ]['button_label'] );
		$this->assertSame( 0, $overrides[ $one ]['image_id'] );
	}

	/**
	 * An edited image replaces the featured image; an invalid or deleted one falls back to it.
	 */
	public function test_edited_image_replaces_the_featured_image_and_invalid_ids_fall_back(): void {
		$one = $this->create_article( 'Alpha story', 1 );
		$this->add_featured_image( $one, 'alpha.jpg' );

		$chosen = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/jpeg',
				'file'           => 'chosen.jpg',
			)
		);
		update_post_meta( $chosen, '_wp_attachment_image_alt', 'Alt of chosen' );

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'     => 1,
						'overrides' => array( (string) $one => array( 'imageId' => $chosen ) ),
					)
				)
			)
		);
		$this->assertStringContainsString( 'chosen.jpg', $blocks[0]['imageUrl'] );
		$this->assertSame( 'Alt of chosen', $blocks[0]['alt_text'] );
		$this->assertSame( get_permalink( $one ), $blocks[0]['url'] );

		// A post ID is not an image attachment, so the featured image stays.
		$not_image = $this->create_article( 'Not an image', 5 );
		$blocks    = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'     => 1,
						'overrides' => array( (string) $one => array( 'imageId' => $not_image ) ),
					)
				)
			)
		);
		$this->assertStringContainsString( 'alpha.jpg', $blocks[0]['imageUrl'] );

		// A deleted attachment also falls back.
		wp_delete_attachment( $chosen, true );
		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'     => 1,
						'overrides' => array( (string) $one => array( 'imageId' => $chosen ) ),
					)
				)
			)
		);
		$this->assertStringContainsString( 'alpha.jpg', $blocks[0]['imageUrl'] );
	}

	/**
	 * A card with no featured image can still get an edited image.
	 */
	public function test_edited_image_is_added_to_a_post_without_a_featured_image(): void {
		$one    = $this->create_article( 'Alpha story', 1 );
		$chosen = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/jpeg',
				'file'           => 'chosen.jpg',
			)
		);

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'     => 1,
						'overrides' => array( (string) $one => array( 'imageId' => $chosen ) ),
					)
				)
			)
		);

		$this->assertSame( 'image', $blocks[0]['type'] );
		$this->assertStringContainsString( 'chosen.jpg', $blocks[0]['imageUrl'] );
	}

	/**
	 * Edits follow the post, not its position, and work in manual mode.
	 */
	public function test_edits_follow_the_post_in_manual_mode(): void {
		$one = $this->create_article( 'Alpha story', 1 );
		$two = $this->create_article( 'Beta story', 2 );

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'mode'      => 'manual',
						'posts'     => array( array( 'id' => $two ), array( 'id' => $one ) ),
						'overrides' => array( (string) $one => array( 'buttonLabel' => 'Open it' ) ),
					)
				)
			)
		);

		// Order is Beta then Alpha; only Alpha's button changed.
		$this->assertSame( 'Read more', $blocks[2]['text'] );
		$this->assertSame( 'Open it', $blocks[5]['text'] );
	}

	/**
	 * The preview data carries the default button label for the editor to show.
	 */
	public function test_cards_carry_the_default_button_label(): void {
		$one = $this->create_article( 'Alpha story', 1 );

		$this->assertSame( 'Read more', PostRoundup::cards( array( $one ) )[0]['button_label'] );
	}

	/* ------------------------------------------------------------ AC-010 card layout. */

	/**
	 * Layout defaults to full width and image placement to the left.
	 */
	public function test_layout_defaults_to_full_and_placement_to_left(): void {
		$this->assertSame( 'full', PostRoundup::layout( array() ) );
		$this->assertSame( 'full', PostRoundup::layout( array( 'layout' => '40-60' ) ) );
		$this->assertSame( '30-70', PostRoundup::layout( array( 'layout' => '30-70' ) ) );
		$this->assertSame( 'left', PostRoundup::image_placement( array() ) );
		$this->assertSame( 'left', PostRoundup::image_placement( array( 'imagePlacement' => 'up' ) ) );
		$this->assertSame( 'right', PostRoundup::image_placement( array( 'imagePlacement' => 'right' ) ) );
	}

	/**
	 * Full keeps the image above the text, as before.
	 */
	public function test_full_layout_keeps_the_image_above_the_text(): void {
		$one = $this->create_article( 'Alpha story', 1 );
		$this->add_featured_image( $one, 'alpha.jpg' );

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'          => 1,
						'layout'         => 'full',
						'imagePlacement' => 'right',
					)
				)
			)
		);

		$this->assertSame( array( 'image', 'paragraph', 'paragraph', 'button' ), $this->types( $blocks ) );
	}

	/**
	 * A split layout sends the image and the text as two columns with the ratio as widths.
	 */
	public function test_split_layouts_send_two_columns_at_the_ratio(): void {
		$one = $this->create_article( 'Alpha story', 1 );
		$this->add_featured_image( $one, 'alpha.jpg' );

		$cases = array(
			'50-50' => array( 50, 50 ),
			'30-70' => array( 30, 70 ),
			'70-30' => array( 70, 30 ),
		);

		foreach ( $cases as $layout => $widths ) {
			foreach ( array( 'left', 'right' ) as $placement ) {
				$blocks = $this->convert(
					$this->create_newsletter(
						$this->roundup(
							array(
								'count'          => 1,
								'layout'         => $layout,
								'imagePlacement' => $placement,
							)
						)
					)
				);

				$this->assertSame( array( 'columns' ), $this->types( $blocks ), "$layout $placement" );
				$this->assertTrue( $blocks[0]['stackOnMobile'] );
				$this->assertSame( array( 'top', 'top' ), array_column( $blocks[0]['columns'], 'verticalAlign' ) );

				$columns = $blocks[0]['columns'];
				$this->assertCount( 2, $columns );

				$image_at = 'left' === $placement ? 0 : 1;
				$text_at  = 1 - $image_at;

				$this->assertSame( array( 'image' ), array_column( $columns[ $image_at ]['blocks'], 'type' ) );
				$this->assertSame( $widths[0], $columns[ $image_at ]['width'], "$layout $placement image width" );
				$this->assertSame(
					array( 'paragraph', 'paragraph', 'button' ),
					array_column( $columns[ $text_at ]['blocks'], 'type' )
				);
				$this->assertSame( $widths[1], $columns[ $text_at ]['width'], "$layout $placement text width" );
				$this->assertStringContainsString( 'alpha.jpg', $columns[ $image_at ]['blocks'][0]['imageUrl'] );
				$this->assertArrayNotHasKey( 'imageAlignment', $columns[ $image_at ]['blocks'][0] );
			}
		}
	}

	/**
	 * A card with no image stays full width, and cards are separated as before.
	 */
	public function test_split_layout_falls_back_for_cards_without_an_image(): void {
		$one = $this->create_article( 'Alpha story', 1 );
		$two = $this->create_article( 'Beta story', 2 );
		$this->add_featured_image( $one, 'alpha.jpg' );

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'  => 2,
						'layout' => '30-70',
					)
				)
			)
		);

		$this->assertSame(
			array( 'columns', 'paragraph', 'paragraph', 'button' ),
			$this->types( $blocks )
		);
		$this->assertSame( get_permalink( $two ), $blocks[3]['href'] );
	}

	/**
	 * Hidden items and a hidden image leave the card full width.
	 */
	public function test_split_layout_respects_the_display_choices(): void {
		$one = $this->create_article( 'Alpha story', 1 );
		$this->add_featured_image( $one, 'alpha.jpg' );

		$without_image = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'   => 1,
						'layout'  => '50-50',
						'display' => array( 'image' => false ),
					)
				)
			)
		);
		$this->assertSame( array( 'paragraph', 'paragraph', 'button' ), $this->types( $without_image ) );

		$image_only = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'   => 1,
						'layout'  => '50-50',
						'display' => array(
							'title'   => false,
							'excerpt' => false,
							'button'  => false,
						),
					)
				)
			)
		);
		$this->assertSame( array( 'image' ), $this->types( $image_only ) );

		$no_button = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'   => 1,
						'layout'  => '70-30',
						'display' => array( 'button' => false ),
					)
				)
			)
		);
		$this->assertSame( array( 'columns' ), $this->types( $no_button ) );
		$this->assertSame(
			array( 'paragraph', 'paragraph' ),
			array_column( $no_button[0]['columns'][1]['blocks'], 'type' )
		);
	}

	/**
	 * A roundup inside a column is expanded in place, full width even for a split layout.
	 */
	public function test_roundup_inside_a_column_is_expanded_full_width(): void {
		$one = $this->create_article( 'Alpha story', 1 );
		$this->add_featured_image( $one, 'alpha.jpg' );

		$columns = '<!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column">'
			. $this->roundup(
				array(
					'count'  => 1,
					'layout' => '30-70',
					'uid'    => 'inside',
				)
			)
			. '</div><!-- /wp:column --><!-- wp:column --><div class="wp-block-column">'
			. $this->paragraph( 'Beside' ) . '</div><!-- /wp:column --></div><!-- /wp:columns -->';

		$blocks = $this->convert( $this->create_newsletter( $columns ) );

		$this->assertSame( array( 'columns' ), $this->types( $blocks ) );
		$this->assertSame(
			array( 'image', 'paragraph', 'paragraph', 'button' ),
			array_column( $blocks[0]['columns'][0]['blocks'], 'type' )
		);
		$this->assertStringContainsString( 'Alpha story', wp_json_encode( $blocks[0]['columns'][0] ) );
		$this->assertStringContainsString( 'Beside', wp_json_encode( $blocks[0]['columns'][1] ) );
	}

	/**
	 * Cards inside a column follow each other with no divider between them.
	 */
	public function test_roundup_inside_a_column_has_no_dividers_between_cards(): void {
		$this->create_article( 'Alpha story', 1 );
		$this->create_article( 'Beta story', 2 );

		$columns = '<!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column">'
			. $this->roundup(
				array(
					'count' => 2,
					'uid'   => 'twocards',
				)
			)
			. '</div><!-- /wp:column --></div><!-- /wp:columns -->';

		$blocks = $this->convert( $this->create_newsletter( $columns ) );

		$this->assertSame(
			array( 'paragraph', 'paragraph', 'button', 'paragraph', 'paragraph', 'button' ),
			array_column( $blocks[0]['columns'][0]['blocks'], 'type' )
		);

		// The same at the top level: the template spaces the cards.
		$top = $this->convert( $this->create_newsletter( $this->roundup( array( 'count' => 2 ) ) ) );
		$this->assertNotContains( 'content_break', $this->types( $top ) );
	}

	/**
	 * The roundup adds no divider of its own, but a Separator block the author adds is still sent.
	 */
	public function test_only_the_authors_own_separator_blocks_become_dividers(): void {
		$this->create_article( 'Alpha story', 1 );
		$this->create_article( 'Beta story', 2 );

		$content = $this->paragraph( 'Intro' )
			. $this->roundup( array( 'count' => 2 ) )
			. "<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->"
			. $this->paragraph( 'Outro' );

		$types = $this->types( $this->convert( $this->create_newsletter( $content ) ) );

		$this->assertSame(
			array( 'paragraph', 'paragraph', 'paragraph', 'button', 'paragraph', 'paragraph', 'button', 'content_break', 'paragraph' ),
			$types
		);
	}

	/**
	 * A roundup inside a group is expanded inside the section and keeps its layout.
	 */
	public function test_roundup_inside_a_group_is_expanded_inside_the_section(): void {
		$one = $this->create_article( 'Alpha story', 1 );
		$this->add_featured_image( $one, 'alpha.jpg' );

		$group = '<!-- wp:group --><div class="wp-block-group">'
			. $this->roundup(
				array(
					'count' => 1,
					'uid'   => 'ingroup',
				)
			)
			. '</div><!-- /wp:group -->';

		$blocks = BlockConverter::convert_supported_blocks( get_post( $this->create_newsletter( $group ) ), true );

		$this->assertSame( array( 'section' ), $this->types( $blocks ) );
		$this->assertSame(
			array( 'image', 'paragraph', 'paragraph', 'button' ),
			array_column( $blocks[0]['blocks'], 'type' )
		);
	}

	/**
	 * An automatic roundup in a column is frozen at send like a top-level one.
	 */
	public function test_nested_automatic_roundup_is_frozen_at_send(): void {
		$old = $this->create_article( 'Old story', 2 );

		$columns = '<!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column">'
			. $this->roundup(
				array(
					'count' => 1,
					'uid'   => 'frozen1',
				)
			)
			. '</div><!-- /wp:column --></div><!-- /wp:columns -->';
		$post    = get_post( $this->create_newsletter( $columns ) );

		PostRoundupSnapshot::freeze( $post );
		$this->create_article( 'Newer story', 0 );

		$json = wp_json_encode( $this->convert( $post->ID ) );
		$this->assertStringContainsString( 'Old story', $json );
		$this->assertStringNotContainsString( 'Newer story', $json );
		$this->assertSame( array( $old ), PostRoundupSnapshot::ids_for( $post->ID, 'frozen1', 1 ) );
	}

	/**
	 * Without a stored id a nested roundup is keyed by its settings, a top-level one by position.
	 */
	public function test_block_key_for_nested_roundups_without_an_id_is_stable(): void {
		$attrs = array( 'count' => 2 );

		$this->assertSame( PostRoundup::block_key( $attrs, null ), PostRoundup::block_key( $attrs, null ) );
		$this->assertNotSame( PostRoundup::block_key( $attrs, null ), PostRoundup::block_key( array( 'count' => 3 ), null ) );
		$this->assertSame( 'n1', PostRoundup::block_key( $attrs, 1 ) );
	}

	/* ----------- AC-008, AC-009, AC-011, AC-013 columns, author, date and caption. */

	/**
	 * Columns default to 1 and stay between 1 and 3.
	 */
	public function test_columns_default_to_one_and_stay_between_one_and_three(): void {
		$this->assertSame( 1, PostRoundup::columns( array() ) );
		$this->assertSame( 1, PostRoundup::columns( array( 'columns' => 'many' ) ) );
		$this->assertSame( 1, PostRoundup::columns( array( 'columns' => 0 ) ) );
		$this->assertSame( 2, PostRoundup::columns( array( 'columns' => 2 ) ) );
		$this->assertSame( 3, PostRoundup::columns( array( 'columns' => 9 ) ) );
	}

	/**
	 * Cards side by side become one beehiiv columns block per row, with no divider between rows.
	 */
	public function test_columns_send_rows_of_cards_side_by_side(): void {
		foreach ( range( 1, 5 ) as $i ) {
			$id = $this->create_article( 'Story ' . $i, $i );
			$this->add_featured_image( $id, "story$i.jpg" );
		}

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'   => 5,
						'columns' => 2,
						'uid'     => 'cols2',
					)
				)
			)
		);

		// Rows of 2, 2 and a last row with one card at full width.
		$this->assertSame(
			array( 'columns', 'columns', 'image', 'paragraph', 'paragraph', 'button' ),
			$this->types( $blocks )
		);
		$this->assertTrue( $blocks[0]['stackOnMobile'] );
		$this->assertSame( array( 50, 50 ), array_column( $blocks[0]['columns'], 'width' ) );
		$this->assertSame( array( 'top', 'top' ), array_column( $blocks[0]['columns'], 'verticalAlign' ) );

		// Each card keeps its image above its text.
		$this->assertSame(
			array( 'image', 'paragraph', 'paragraph', 'button' ),
			array_column( $blocks[0]['columns'][0]['blocks'], 'type' )
		);
		$this->assertStringContainsString( 'Story 1', wp_json_encode( $blocks[0]['columns'][0] ) );
		$this->assertStringContainsString( 'Story 2', wp_json_encode( $blocks[0]['columns'][1] ) );
		$this->assertStringContainsString( 'Story 5', wp_json_encode( array_slice( $blocks, 2 ) ) );
	}

	/**
	 * Three columns split the width 33, 33 and 34, and a short last row shares the full width.
	 */
	public function test_three_columns_and_a_short_last_row(): void {
		foreach ( range( 1, 5 ) as $i ) {
			$this->create_article( 'Story ' . $i, $i );
		}

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'   => 5,
						'columns' => 3,
						'uid'     => 'cols3',
					)
				)
			)
		);

		$this->assertSame( array( 'columns', 'columns' ), $this->types( $blocks ) );
		$this->assertSame( array( 33, 33, 34 ), array_column( $blocks[0]['columns'], 'width' ) );
		$this->assertSame( array( 50, 50 ), array_column( $blocks[1]['columns'], 'width' ) );
	}

	/**
	 * Cards with the image beside the text sit alone in their row, whatever the columns setting.
	 */
	public function test_split_layout_cards_sit_alone_in_their_row(): void {
		$one = $this->create_article( 'Alpha story', 1 );
		$two = $this->create_article( 'Beta story', 2 );
		$this->add_featured_image( $one, 'alpha.jpg' );
		$this->add_featured_image( $two, 'beta.jpg' );

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'          => 2,
						'columns'        => 2,
						'layout'         => '30-70',
						'imagePlacement' => 'right',
					)
				)
			)
		);

		// Two split cards, one per row, with no divider between the rows.
		$this->assertSame( array( 'columns', 'columns' ), $this->types( $blocks ) );
		foreach ( array( 0, 1 ) as $at ) {
			$this->assertCount( 2, $blocks[ $at ]['columns'] );
			$this->assertSame( array( 'paragraph', 'paragraph', 'button' ), array_column( $blocks[ $at ]['columns'][0]['blocks'], 'type' ) );
			$this->assertSame( array( 'image' ), array_column( $blocks[ $at ]['columns'][1]['blocks'], 'type' ) );
			$this->assertSame( array( 70, 30 ), array_column( $blocks[ $at ]['columns'], 'width' ) );
		}
		$this->assertStringContainsString( 'Alpha story', wp_json_encode( $blocks[0] ) );
		$this->assertStringContainsString( 'Beta story', wp_json_encode( $blocks[1] ) );
	}

	/**
	 * A roundup inside a column always stacks its cards, whatever columns it asks for.
	 */
	public function test_roundup_inside_a_column_ignores_the_columns_setting(): void {
		$this->create_article( 'Alpha story', 1 );
		$this->create_article( 'Beta story', 2 );

		$columns = '<!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column">'
			. $this->roundup(
				array(
					'count'   => 2,
					'columns' => 3,
					'uid'     => 'insidecol',
				)
			)
			. '</div><!-- /wp:column --></div><!-- /wp:columns -->';

		$blocks = $this->convert( $this->create_newsletter( $columns ) );

		$this->assertSame(
			array( 'paragraph', 'paragraph', 'button', 'paragraph', 'paragraph', 'button' ),
			array_column( $blocks[0]['columns'][0]['blocks'], 'type' )
		);
	}

	/**
	 * Author and date are off by default and send nothing.
	 */
	public function test_author_and_date_are_not_sent_by_default(): void {
		$user = self::factory()->user->create( array( 'display_name' => 'Jane Writer' ) );
		$this->create_article( 'Alpha story', 1, array( 'post_author' => $user ) );

		$json = wp_json_encode(
			$this->convert( $this->create_newsletter( $this->roundup( array( 'count' => 1 ) ) ) )
		);

		$this->assertStringNotContainsString( 'Jane Writer', $json );
		$this->assertStringNotContainsString( 'By ', $json );
	}

	/**
	 * Author and date go out as one line under the title, in the site's date format.
	 */
	public function test_author_and_date_are_sent_as_one_line_under_the_title(): void {
		$user = self::factory()->user->create( array( 'display_name' => 'Jane Writer' ) );
		$one  = $this->create_article( 'Alpha story', 1, array( 'post_author' => $user ) );
		$date = get_the_date( '', $one );

		$cases = array(
			array(
				array(
					'author' => true,
					'date'   => true,
				),
				'By Jane Writer · ' . $date,

			),
			array(
				array(
					'author' => true,
					'date'   => false,
				),
				'By Jane Writer',

			),
			array(
				array(
					'author' => false,
					'date'   => true,
				),
				$date,

			),
		);

		foreach ( $cases as list( $flags, $expected ) ) {
			$blocks = $this->convert(
				$this->create_newsletter(
					$this->roundup(
						array(
							'count'   => 1,
							'display' => $flags,
						)
					)
				)
			);

			$this->assertSame( array( 'paragraph', 'paragraph', 'paragraph', 'button' ), $this->types( $blocks ) );
			$this->assertSame( $expected, $blocks[1]['plaintext'] );
			$this->assertStringContainsString( 'Alpha story', wp_json_encode( $blocks[0] ) );
			$this->assertSame( 'Excerpt of Alpha story', $blocks[2]['plaintext'] );
		}
	}

	/**
	 * The author can edit the author name and the date for this newsletter only.
	 */
	public function test_author_and_date_can_be_edited_without_changing_the_post(): void {
		$user = self::factory()->user->create( array( 'display_name' => 'Jane Writer' ) );
		$one  = $this->create_article( 'Alpha story', 1, array( 'post_author' => $user ) );

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'     => 1,
						'display'   => array(
							'author' => true,
							'date'   => true,
						),
						'overrides' => array(
							(string) $one => array(
								'author' => 'The Editors',
								'date'   => 'This week',
							),
						),
					)
				)
			)
		);

		$this->assertSame( 'By The Editors · This week', $blocks[1]['plaintext'] );
		$this->assertSame( 'Jane Writer', get_the_author_meta( 'display_name', $user ) );
	}

	/**
	 * A caption is added to the image, only when the author writes one.
	 */
	public function test_image_caption_is_sent_with_the_image(): void {
		$one = $this->create_article( 'Alpha story', 1 );
		$this->add_featured_image( $one, 'alpha.jpg' );
		$library_caption = wp_get_attachment_caption( (int) get_post_thumbnail_id( $one ) );

		$plain = $this->convert( $this->create_newsletter( $this->roundup( array( 'count' => 1 ) ) ) );
		$this->assertArrayNotHasKey( 'caption', $plain[0] );

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'     => 1,
						'overrides' => array( (string) $one => array( 'caption' => 'Photo: the trailhead' ) ),
					)
				)
			)
		);
		$this->assertSame( 'image', $blocks[0]['type'] );
		$this->assertSame( 'Photo: the trailhead', $blocks[0]['caption'] );
		$this->assertSame( get_permalink( $one ), $blocks[0]['url'] );

		// A hidden image takes its caption with it, and the post is unchanged.
		$hidden = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'     => 1,
						'display'   => array( 'image' => false ),
						'overrides' => array( (string) $one => array( 'caption' => 'Photo: the trailhead' ) ),
					)
				)
			)
		);
		$this->assertStringNotContainsString( 'trailhead', wp_json_encode( $hidden ) );
		$this->assertSame( $library_caption, wp_get_attachment_caption( (int) get_post_thumbnail_id( $one ) ) );
	}

	/**
	 * A caption on a card in a column goes with that card's image.
	 */
	public function test_caption_works_in_a_columns_row(): void {
		$one = $this->create_article( 'Alpha story', 1 );
		$two = $this->create_article( 'Beta story', 2 );
		$this->add_featured_image( $one, 'alpha.jpg' );
		$this->add_featured_image( $two, 'beta.jpg' );

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'     => 2,
						'columns'   => 2,
						'overrides' => array( (string) $two => array( 'caption' => 'Second caption' ) ),
					)
				)
			)
		);

		$this->assertArrayNotHasKey( 'caption', $blocks[0]['columns'][0]['blocks'][0] );
		$this->assertSame( 'Second caption', $blocks[0]['columns'][1]['blocks'][0]['caption'] );
	}

	/* -------------------------------------------------- AC-012 Read more button or link. */

	/**
	 * The call to action is a button unless the author chooses a link.
	 */
	public function test_cta_style_defaults_to_a_button(): void {
		$this->assertSame( 'button', PostRoundup::cta_style( array() ) );
		$this->assertSame( 'button', PostRoundup::cta_style( array( 'ctaStyle' => 'pill' ) ) );
		$this->assertSame( 'link', PostRoundup::cta_style( array( 'ctaStyle' => 'link' ) ) );
	}

	/**
	 * A link style sends the label as a linked line of text, not a button, and keeps the edited label.
	 */
	public function test_link_style_sends_a_text_link_instead_of_a_button(): void {
		$one = $this->create_article( 'Alpha story', 1 );

		$blocks = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'     => 1,
						'ctaStyle'  => 'link',
						'overrides' => array( (string) $one => array( 'buttonLabel' => 'Read here' ) ),
					)
				)
			)
		);

		$this->assertSame( array( 'paragraph', 'paragraph', 'paragraph' ), $this->types( $blocks ) );
		$this->assertSame( 'Read here', $blocks[2]['formattedText'][0]['text'] );
		$this->assertSame( get_permalink( $one ), $blocks[2]['formattedText'][0]['link']['href'] );
		$this->assertArrayNotHasKey( 'styling', $blocks[2]['formattedText'][0] );
	}

	/**
	 * The link style honours the Read more toggle and works in a columns row.
	 */
	public function test_link_style_respects_the_toggle_and_columns(): void {
		$this->create_article( 'Alpha story', 1 );
		$this->create_article( 'Beta story', 2 );

		$hidden = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'    => 1,
						'ctaStyle' => 'link',
						'display'  => array( 'button' => false ),
					)
				)
			)
		);
		$this->assertSame( array( 'paragraph', 'paragraph' ), $this->types( $hidden ) );

		$row = $this->convert(
			$this->create_newsletter(
				$this->roundup(
					array(
						'count'    => 2,
						'columns'  => 2,
						'ctaStyle' => 'link',
					)
				)
			)
		);
		$this->assertSame( array( 'columns' ), $this->types( $row ) );
		foreach ( $row[0]['columns'] as $column ) {
			$this->assertSame( array( 'paragraph', 'paragraph', 'paragraph' ), array_column( $column['blocks'], 'type' ) );
		}
	}

	/* ------------------------------------------ AC-014, AC-015 and AC-003 round 2 changes. */

	/**
	 * A scheduled post that has not published yet.
	 *
	 * @param string $title Title.
	 * @return int
	 */
	private function create_scheduled( string $title ): int {
		return $this->create_article(
			$title,
			1,
			array(
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS ),
			)
		);
	}

	/**
	 * Category and tag IDs are cleaned: whole positive numbers, unique, sorted.
	 */
	public function test_terms_are_cleaned_to_unique_positive_ids(): void {
		$this->assertSame( array(), PostRoundup::terms( array(), 'categories' ) );
		$this->assertSame( array( 2, 5, 9 ), PostRoundup::terms( array( 'categories' => array( '9', 5, 5, 0, -3, 'x', 2 ) ), 'categories' ) );
		$this->assertSame( array(), PostRoundup::terms( array( 'tags' => 'many' ), 'tags' ) );
	}

	/**
	 * AC-014: a chosen category limits the latest posts; with none chosen every category shows.
	 */
	public function test_latest_posts_can_be_limited_to_a_category(): void {
		$news   = self::factory()->category->create( array( 'name' => 'News' ) );
		$travel = self::factory()->category->create( array( 'name' => 'Travel' ) );
		$a      = $this->create_article( 'News one', 1, array( 'post_category' => array( $news ) ) );
		$b      = $this->create_article( 'Travel one', 2, array( 'post_category' => array( $travel ) ) );
		$c      = $this->create_article( 'News two', 3, array( 'post_category' => array( $news ) ) );

		$this->assertSame( array( $a, $c ), PostRoundup::latest_ids( 10, 0, array( $news ) ) );
		$this->assertSame( array( $b ), PostRoundup::latest_ids( 10, 0, array( $travel ) ) );
		$this->assertSame( array( $a, $b, $c ), PostRoundup::latest_ids( 10, 0 ) );
		$this->assertSame( array( $a ), PostRoundup::latest_ids( 1, 0, array( $news ) ), 'The post count still applies.' );
		$this->assertSame( array(), PostRoundup::latest_ids( 10, 0, array( 999999 ) ), 'An unknown category lists nothing.' );
	}

	/**
	 * AC-014: a chosen tag limits the latest posts. Choosing both lists posts in either.
	 */
	public function test_latest_posts_can_be_limited_to_a_tag_and_both_filters_match_either(): void {
		$news = self::factory()->category->create( array( 'name' => 'News' ) );
		$tag  = self::factory()->tag->create( array( 'name' => 'Deals' ) );
		$a    = $this->create_article( 'In News', 1, array( 'post_category' => array( $news ) ) );
		$b    = $this->create_article( 'Tagged', 2, array( 'tags_input' => array( $tag ) ) );
		$c    = $this->create_article( 'Neither', 3 );

		$this->assertSame( array( $b ), PostRoundup::latest_ids( 10, 0, array(), array( $tag ) ) );
		$this->assertSame( array( $a, $b ), PostRoundup::latest_ids( 10, 0, array( $news ), array( $tag ) ) );
		$this->assertNotContains( $c, PostRoundup::latest_ids( 10, 0, array( $news ), array( $tag ) ) );
	}

	/**
	 * AC-014: drafts and the newsletter itself stay out of a filtered list.
	 */
	public function test_filtered_latest_posts_still_skip_unpublished_posts(): void {
		$news = self::factory()->category->create( array( 'name' => 'News' ) );
		$live = $this->create_article( 'Live', 1, array( 'post_category' => array( $news ) ) );
		$this->create_article(
			'Draft',
			2,
			array(
				'post_category' => array( $news ),
				'post_status'   => 'draft',
			)
		);
		$this->create_scheduled( 'Scheduled' );

		$this->assertSame( array( $live ), PostRoundup::latest_ids( 10, 0, array( $news ) ) );
	}

	/**
	 * AC-014: the block's own settings reach the send, with the filter applied.
	 */
	public function test_send_uses_the_category_and_tag_filter(): void {
		$news = self::factory()->category->create( array( 'name' => 'News' ) );
		$this->create_article( 'News story', 1, array( 'post_category' => array( $news ) ) );
		$this->create_article( 'Other story', 2 );

		$json = wp_json_encode(
			$this->convert(
				$this->create_newsletter(
					$this->roundup(
						array(
							'count'      => 5,
							'categories' => array( $news ),
						)
					)
				)
			)
		);

		$this->assertStringContainsString( 'News story', $json );
		$this->assertStringNotContainsString( 'Other story', $json );
	}

	/**
	 * AC-006 with AC-014: a list frozen for one filter is not reused for another.
	 */
	public function test_frozen_list_is_refrozen_when_the_filter_changes(): void {
		$news   = self::factory()->category->create( array( 'name' => 'News' ) );
		$travel = self::factory()->category->create( array( 'name' => 'Travel' ) );
		$a      = $this->create_article( 'News one', 2, array( 'post_category' => array( $news ) ) );
		$b      = $this->create_article( 'Travel one', 1, array( 'post_category' => array( $travel ) ) );

		$id   = $this->create_newsletter(
			$this->roundup(
				array(
					'count'      => 5,
					'uid'        => 'filt',
					'categories' => array( $news ),
				)
			)
		);
		$post = get_post( $id );
		PostRoundupSnapshot::freeze( $post );

		$this->assertSame( array( $a ), PostRoundupSnapshot::ids_for( $id, 'filt', 5, array( $news ) ) );
		$this->assertNull( PostRoundupSnapshot::ids_for( $id, 'filt', 5, array( $travel ) ), 'A different category is stale.' );
		$this->assertNull( PostRoundupSnapshot::ids_for( $id, 'filt', 5 ), 'No filter is stale too.' );

		// A newer post in the same category does not change the frozen list.
		$this->create_article( 'News two', 0, array( 'post_category' => array( $news ) ) );
		$this->assertSame(
			array( $a ),
			PostRoundup::resolve_ids(
				array(
					'count'      => 5,
					'categories' => array( $news ),
				),
				$id,
				'filt'
			)
		);

		// Freezing again with the new filter takes the new list.
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => $this->roundup(
					array(
						'count'      => 5,
						'uid'        => 'filt',
						'categories' => array( $travel ),
					)
				),
			)
		);
		PostRoundupSnapshot::freeze( get_post( $id ) );
		$this->assertSame( array( $b ), PostRoundupSnapshot::ids_for( $id, 'filt', 5, array( $travel ) ) );
	}

	/**
	 * A list frozen before the filter existed still matches a block with no filter.
	 */
	public function test_frozen_lists_from_before_the_filter_still_match_an_unfiltered_block(): void {
		$a  = $this->create_article( 'One', 1 );
		$id = $this->create_newsletter(
			$this->roundup(
				array(
					'count' => 3,
					'uid'   => 'legacy',
				)
			)
		);
		update_post_meta(
			$id,
			Meta::ROUNDUP_SNAPSHOT,
			array(
				'legacy' => array(
					'count' => 3,
					'ids'   => array( $a ),
				),
			)
		);

		$this->assertSame( array( $a ), PostRoundupSnapshot::ids_for( $id, 'legacy', 3 ) );
	}

	/**
	 * AC-014: the preview endpoint applies the filter.
	 */
	public function test_preview_route_applies_the_category_filter(): void {
		do_action( 'rest_api_init' );
		PostRoundupController::register_routes();
		$news = self::factory()->category->create( array( 'name' => 'News' ) );
		$a    = $this->create_article( 'News one', 1, array( 'post_category' => array( $news ) ) );
		$this->create_article( 'Other', 2 );
		$post_id = $this->create_newsletter( $this->roundup() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new WP_REST_Request( 'GET', '/beehiiv/v1/post-roundup' );
		$request->set_query_params(
			array(
				'post_id'    => $post_id,
				'mode'       => 'auto',
				'count'      => 5,
				'categories' => array( $news ),
			)
		);

		$this->assertSame( array( $a ), array_column( rest_do_request( $request )->get_data(), 'id' ) );
	}

	/**
	 * AC-015: a scheduled pick is listed in the preview, flagged, and is sent with the newsletter in the picked order.
	 */
	public function test_scheduled_picks_show_in_the_preview_and_are_sent_with_the_newsletter(): void {
		do_action( 'rest_api_init' );
		PostRoundupController::register_routes();
		$live      = $this->create_article( 'Live story', 1 );
		$scheduled = $this->create_scheduled( 'Scheduled story' );
		$attrs     = array(
			'mode'  => 'manual',
			'posts' => array( array( 'id' => $scheduled ), array( 'id' => $live ) ),
		);
		$post_id   = $this->create_newsletter( $this->roundup( $attrs ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'GET', '/beehiiv/v1/post-roundup' );
		$request->set_query_params(
			array(
				'post_id' => $post_id,
				'mode'    => 'manual',
				'ids'     => array( $scheduled, $live ),
			)
		);
		$cards = rest_do_request( $request )->get_data();
		$this->assertSame( array( $scheduled, $live ), array_column( $cards, 'id' ) );
		$this->assertSame( array( true, false ), array_column( $cards, 'scheduled' ) );

		// The send lists the same posts, scheduled one first, as the author picked them.
		$json = wp_json_encode( $this->convert( $post_id ) );
		$this->assertStringContainsString( 'Live story', $json );
		$this->assertStringContainsString( 'Scheduled story', $json );
		$this->assertLessThan( strpos( $json, 'Live story' ), strpos( $json, 'Scheduled story' ) );

		// Publishing it later changes nothing in what is sent.
		wp_update_post(
			array(
				'ID'          => $scheduled,
				'post_status' => 'publish',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() - 60 ),
			)
		);
		$this->assertSame( $json, wp_json_encode( $this->convert( $post_id ) ) );
	}

	/**
	 * AC-015: a draft, a trashed or a password-protected pick is still left out, scheduled posts or not.
	 */
	public function test_manual_picks_still_skip_drafts_and_protected_posts(): void {
		$scheduled = $this->create_scheduled( 'Scheduled story' );
		$draft     = $this->create_article( 'Draft story', 1, array( 'post_status' => 'draft' ) );
		$locked    = $this->create_article( 'Locked story', 2, array( 'post_password' => 'secret' ) );
		$live      = $this->create_article( 'Live story', 3 );
		$post_id   = $this->create_newsletter( '' );

		$this->assertSame(
			array( $scheduled, $live ),
			PostRoundup::resolve_ids(
				array(
					'mode'  => 'manual',
					'posts' => array(
						array( 'id' => $scheduled ),
						array( 'id' => $draft ),
						array( 'id' => $locked ),
						array( 'id' => $live ),
					),
				),
				$post_id,
				'k'
			)
		);
	}

	/**
	 * AC-015: a scheduled pick links to the address it will have once published.
	 */
	public function test_scheduled_pick_links_to_its_future_public_address(): void {
		$this->set_permalink_structure( '/%postname%/' );
		$scheduled = $this->create_scheduled( 'Coming soon story' );
		$card      = PostRoundup::cards( array( $scheduled ) )[0];

		$this->assertStringContainsString( 'coming-soon-story', $card['url'] );
		$this->assertStringNotContainsString( 'p=', $card['url'] );
		$this->assertSame( 'future', get_post_status( $scheduled ), 'Building the card does not change the post.' );
	}

	/**
	 * Automatic mode never lists a scheduled post: the latest posts are published ones.
	 */
	public function test_automatic_mode_never_lists_scheduled_posts(): void {
		$live = $this->create_article( 'Live story', 1 );
		$this->create_scheduled( 'Scheduled story' );

		$this->assertSame( array( $live ), PostRoundup::latest_ids( 10, 0 ) );
	}

	/**
	 * AC-015: the picker's search finds scheduled posts only when it asks for them.
	 */
	public function test_post_search_lists_scheduled_posts_only_when_asked(): void {
		$scheduled = $this->create_scheduled( 'Zebra scheduled story' );
		$live      = $this->create_article( 'Zebra live story', 1 );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		do_action( 'rest_api_init' );

		$ids = function ( array $extra ) {
			$request = new WP_REST_Request( 'GET', '/wp/v2/search' );
			$request->set_query_params(
				array_merge(
					array(
						'search'  => 'Zebra',
						'type'    => 'post',
						'subtype' => 'post',
					),
					$extra
				)
			);
			return array_column( rest_do_request( $request )->get_data(), 'id' );
		};

		$this->assertSame( array( $live ), $ids( array() ) );
		$this->assertEqualsCanonicalizing( array( $live, $scheduled ), $ids( array( 'beehiiv_scheduled' => 1 ) ) );
	}

	/**
	 * Search the picker's post search as the current user and return the IDs it lists.
	 *
	 * @param string $term   Search term.
	 * @param bool   $asking Whether the request asks for scheduled posts too.
	 * @return int[]
	 */
	private function picker_search_ids( string $term, bool $asking = true ): array {
		do_action( 'rest_api_init' );
		$request = new WP_REST_Request( 'GET', '/wp/v2/search' );
		$params  = array(
			'search'  => $term,
			'type'    => 'post',
			'subtype' => 'post',
		);

		if ( $asking ) {
			$params['beehiiv_scheduled'] = 1;
		}

		$request->set_query_params( $params );

		return array_map( 'intval', array_column( rest_do_request( $request )->get_data(), 'id' ) );
	}

	/**
	 * AC-015: an author finds their own scheduled posts in the picker, and published posts of anyone.
	 */
	public function test_an_author_finds_their_own_scheduled_posts_but_not_other_peoples(): void {
		$author   = self::factory()->user->create( array( 'role' => 'author' ) );
		$editor   = self::factory()->user->create( array( 'role' => 'editor' ) );
		$mine     = $this->create_article(
			'Quokka mine scheduled',
			1,
			array(
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS ),
				'post_author' => $author,
			)
		);
		$theirs   = $this->create_article(
			'Quokka theirs scheduled',
			1,
			array(
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS ),
				'post_author' => $editor,
			)
		);
		$live     = $this->create_article( 'Quokka live story', 2, array( 'post_author' => $editor ) );
		$mine_pub = $this->create_article( 'Quokka mine published', 3, array( 'post_author' => $author ) );

		wp_set_current_user( $author );
		$found = $this->picker_search_ids( 'Quokka' );

		$this->assertEqualsCanonicalizing( array( $mine, $live, $mine_pub ), $found );
		$this->assertNotContains( $theirs, $found, 'Another author\'s scheduled post stays hidden.' );

		// Without asking for scheduled posts, only published ones are listed.
		$this->assertEqualsCanonicalizing( array( $live, $mine_pub ), $this->picker_search_ids( 'Quokka', false ) );
	}

	/**
	 * AC-015: editors and administrators find every scheduled post.
	 */
	public function test_editors_and_administrators_find_every_scheduled_post(): void {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$mine   = $this->create_article(
			'Wombat author scheduled',
			1,
			array(
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS ),
				'post_author' => $author,
			)
		);

		foreach ( array( 'editor', 'administrator' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$this->assertContains( $mine, $this->picker_search_ids( 'Wombat' ), "A {$role} finds it." );
		}
	}

	/**
	 * AC-015: the author limit never applies to editors and administrators, even if the query carries the marker.
	 */
	public function test_the_author_limit_never_applies_to_editors_and_administrators(): void {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$where  = ' AND 1=1';

		foreach ( array( 'editor', 'administrator' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$query = new WP_Query( array( 'beehiiv_scheduled_author' => $author ) );
			$this->assertSame( $where, PostRoundup::limit_scheduled_to_author( $where, $query ), "A {$role} is not limited." );
		}

		wp_set_current_user( $author );
		$query = new WP_Query( array( 'beehiiv_scheduled_author' => $author ) );
		$this->assertStringContainsString( 'post_author', PostRoundup::limit_scheduled_to_author( $where, $query ), 'An author is limited to their own.' );

		$this->assertSame( $where, PostRoundup::limit_scheduled_to_author( $where, new WP_Query() ), 'A query without the marker is untouched.' );
	}

	/**
	 * AC-015: users who cannot write posts, and contributors, get no scheduled posts from the search.
	 */
	public function test_contributors_and_subscribers_get_no_scheduled_posts_from_the_search(): void {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$sched  = $this->create_article(
			'Numbat scheduled',
			1,
			array(
				'post_status' => 'future',
				'post_date'   => gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS ),
				'post_author' => $author,
			)
		);
		$live   = $this->create_article( 'Numbat live', 2 );

		foreach ( array( 'contributor', 'subscriber' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$found = $this->picker_search_ids( 'Numbat' );
			$this->assertNotContains( $sched, $found, "A {$role} does not find a scheduled post." );
			$this->assertContains( $live, $found, "A {$role} still finds published posts." );
		}
	}

	/**
	 * AC-015: the preview hides a scheduled post the current user may not read, even when asked for by ID.
	 */
	public function test_the_preview_hides_other_peoples_scheduled_posts(): void {
		do_action( 'rest_api_init' );
		PostRoundupController::register_routes();
		$author  = self::factory()->user->create( array( 'role' => 'author' ) );
		$editor  = self::factory()->user->create( array( 'role' => 'editor' ) );
		$when    = gmdate( 'Y-m-d H:i:s', time() + 3 * DAY_IN_SECONDS );
		$mine    = $this->create_article(
			'Mine scheduled',
			1,
			array(
				'post_status' => 'future',
				'post_date'   => $when,
				'post_author' => $author,
			)
		);
		$theirs  = $this->create_article(
			'Theirs scheduled',
			1,
			array(
				'post_status' => 'future',
				'post_date'   => $when,
				'post_author' => $editor,
			)
		);
		$live    = $this->create_article( 'Live story', 2 );
		$post_id = $this->create_newsletter( '', array( 'post_author' => $author ) );

		$ask = function ( int $user ) use ( $post_id, $mine, $theirs, $live ) {
			wp_set_current_user( $user );
			$request = new WP_REST_Request( 'GET', '/beehiiv/v1/post-roundup' );
			$request->set_query_params(
				array(
					'post_id' => $post_id,
					'mode'    => 'manual',
					'ids'     => array( $mine, $theirs, $live ),
				)
			);
			return array_column( rest_do_request( $request )->get_data(), 'id' );
		};

		$this->assertSame( array( $mine, $live ), $ask( $author ), 'An author sees their own scheduled post, not the editor\'s.' );
		$this->assertSame( array( $mine, $theirs, $live ), $ask( $editor ), 'An editor sees all of them.' );
	}
}
