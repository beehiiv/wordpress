<?php
/**
 * Block registration.
 *
 * @package beehiiv
 */

namespace Beehiiv\Blocks;

use Beehiiv\Admin\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Registers every block whose metadata lives under `build/blocks/`.
 *
 * @since 1.0.0
 */
final class Registry {

	/**
	 * Block inserter category slug (must match `category` in each block's block.json).
	 */
	public const CATEGORY_SLUG = 'beehiiv-blocks';

	/**
	 * Register the beehiiv block category for the block editor.
	 *
	 * @since 1.0.0
	 */
	public static function register_category(): void {
		add_filter( 'block_categories_all', [ self::class, 'add_block_category' ] );
	}

	/**
	 * Prepend the beehiiv category to the block inserter.
	 *
	 * @param array<int, array<string, mixed>> $categories Registered block categories.
	 * @return array<int, array<string, mixed>>
	 * @since 1.0.0
	 */
	public static function add_block_category( array $categories ): array {
		array_unshift(
			$categories,
			[
				'slug'  => self::CATEGORY_SLUG,
				'title' => __( 'beehiiv', 'beehiiv' ),
			]
		);

		return $categories;
	}

	/**
	 * Discover and register every compiled block.
	 *
	 * @since 1.0.0
	 */
	public static function register_blocks(): void {
		$blocks_dir = BEEHIIV_BUILD_DIR . 'blocks';

		if ( ! is_dir( $blocks_dir ) ) {
			return;
		}

		$entries = glob( $blocks_dir . '/*', GLOB_ONLYDIR );
		if ( false === $entries ) {
			return;
		}

		foreach ( $entries as $block_dir ) {
			if ( file_exists( $block_dir . '/block.json' ) ) {
				register_block_type( $block_dir );
			}
		}

		self::add_gated_content_editor_data();
	}

	/**
	 * Give the gated content block's editor script the default form ID.
	 *
	 * The shared editor config is printed on post edit screens only, but the
	 * gated block works on any post type. This data travels with the block's own
	 * script, so it reaches every screen that loads the block.
	 *
	 * @return void
	 * @since 1.2.0
	 */
	private static function add_gated_content_editor_data(): void {
		$handle = generate_block_asset_handle( 'beehiiv/gated-content', 'editorScript' );

		wp_add_inline_script(
			$handle,
			'window.beehiivGatedContent = ' . wp_json_encode(
				[ 'gateFormId' => Options::get_gate_settings()['form_id'] ],
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}
}
