<?php
/**
 * REST route that previews a Post Roundup block in the editor.
 *
 * @package beehiiv
 */

namespace Beehiiv\REST;

use Beehiiv\Newsletter\PostRoundup;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Returns the cards for a roundup using the same resolver the send step uses.
 *
 * @since 1.3.0
 */
final class PostRoundupController {

	/**
	 * REST namespace.
	 *
	 * @since 1.3.0
	 */
	private const NAMESPACE = 'beehiiv/v1';

	/**
	 * Most manual picks a preview resolves.
	 *
	 * @since 1.3.0
	 */
	private const MAX_IDS = 50;

	/**
	 * Register REST routes.
	 *
	 * @return void
	 * @since 1.3.0
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/post-roundup',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ self::class, 'get_items' ],
				'permission_callback' => [ self::class, 'permissions_check' ],
				'args'                => [
					'post_id'    => [
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					],
					'mode'       => [
						'type'    => 'string',
						'enum'    => [ PostRoundup::MODE_AUTO, PostRoundup::MODE_MANUAL ],
						'default' => PostRoundup::MODE_AUTO,
					],
					'count'      => [
						'type'    => 'integer',
						'default' => PostRoundup::DEFAULT_COUNT,
					],
					'ids'        => [
						'type'     => 'array',
						'items'    => [ 'type' => 'integer' ],
						'maxItems' => self::MAX_IDS,
						'default'  => [],
					],
					'categories' => [
						'type'     => 'array',
						'items'    => [ 'type' => 'integer' ],
						'maxItems' => self::MAX_IDS,
						'default'  => [],
					],
					'tags'       => [
						'type'     => 'array',
						'items'    => [ 'type' => 'integer' ],
						'maxItems' => self::MAX_IDS,
						'default'  => [],
					],
					'uid'        => [
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					],
				],
			]
		);
	}

	/**
	 * Require edit access to the newsletter being written.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return true|WP_Error
	 * @since 1.3.0
	 */
	public static function permissions_check( WP_REST_Request $request ) {
		$post_id = absint( $request->get_param( 'post_id' ) );

		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to preview this Post Roundup.', 'beehiiv' ),
				[ 'status' => rest_authorization_required_code() ]
			);
		}

		return true;
	}

	/**
	 * Cards for the block's current settings.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 * @since 1.3.0
	 */
	public static function get_items( WP_REST_Request $request ): WP_REST_Response {
		$attrs = [
			'mode'       => $request->get_param( 'mode' ),
			'count'      => $request->get_param( 'count' ),
			'posts'      => array_map( 'absint', (array) $request->get_param( 'ids' ) ),
			'categories' => array_map( 'absint', (array) $request->get_param( 'categories' ) ),
			'tags'       => array_map( 'absint', (array) $request->get_param( 'tags' ) ),
		];

		// Scheduled picks are listed, flagged as scheduled, and are sent with the newsletter.
		// The preview shows only the scheduled posts the current user may read. The send step
		// expands the roundup without readable_ids(): a newsletter that goes out on a schedule
		// runs with no signed-in user, so a read check there would drop the picks the author
		// made in the editor.
		$ids = PostRoundup::readable_ids(
			PostRoundup::resolve_ids(
				$attrs,
				absint( $request->get_param( 'post_id' ) ),
				(string) $request->get_param( 'uid' )
			)
		);

		return new WP_REST_Response( PostRoundup::cards( $ids ), 200 );
	}
}
