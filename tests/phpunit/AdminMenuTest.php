<?php
/**
 * Unit coverage for the beehiiv admin menu.
 *
 * Admin Menu Registration PRD AC-004 and AC-005: contributors and above reach the
 * Newsletters entry, and only administrators reach the Settings page.
 *
 * @package beehiiv
 */

use Beehiiv\Admin\Menu;
use Beehiiv\Config;

/**
 * @covers \Beehiiv\Admin\Menu
 */
class AdminMenuTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();

		$GLOBALS['menu']    = array();
		$GLOBALS['submenu'] = array();
	}

	public function tear_down(): void {
		unset( $GLOBALS['menu'], $GLOBALS['submenu'] );

		parent::tear_down();
	}

	/**
	 * Capability of the top-level beehiiv entry, or null when it is not registered.
	 */
	private function top_level_capability(): ?string {
		foreach ( $GLOBALS['menu'] as $item ) {
			if ( Config::PLUGIN_SLUG === $item[2] ) {
				return $item[1];
			}
		}

		return null;
	}

	/**
	 * The simulated submenu core builds for a user who cannot manage options:
	 * an automatic first item that points at the top-level slug, then Newsletters.
	 */
	private function core_submenu_for_non_administrator(): array {
		return array(
			array( 'beehiiv', 'edit_posts', Config::PLUGIN_SLUG, 'beehiiv' ),
			array( 'Newsletters', 'edit_posts', 'edit.php?post_type=beehiiv_newsletter' ),
		);
	}

	public function test_top_level_entry_needs_only_the_ability_to_write_posts(): void {
		Menu::register();

		$this->assertSame( 'edit_posts', $this->top_level_capability() );
	}

	public function test_settings_submenu_stays_administrator_only(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Menu::register();

		$settings = array_values(
			array_filter(
				$GLOBALS['submenu'][ Config::PLUGIN_SLUG ],
				static function ( $item ) {
					return Config::PLUGIN_SLUG === $item[2];
				}
			)
		);

		$this->assertCount( 1, $settings );
		$this->assertSame( 'manage_options', $settings[0][1] );
	}

	/**
	 * @dataProvider writers
	 */
	public function test_contributors_and_above_keep_newsletters_and_lose_the_settings_link( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		Menu::register();
		$GLOBALS['submenu'][ Config::PLUGIN_SLUG ] = $this->core_submenu_for_non_administrator();

		Menu::prune_for_non_administrators();

		$this->assertSame( 'edit_posts', $this->top_level_capability() );
		$slugs = array_column( $GLOBALS['submenu'][ Config::PLUGIN_SLUG ], 2 );
		$this->assertSame( array( 'edit.php?post_type=beehiiv_newsletter' ), array_values( $slugs ) );
	}

	public function writers(): array {
		return array(
			'contributor' => array( 'contributor' ),
			'author'      => array( 'author' ),
			'editor'      => array( 'editor' ),
		);
	}

	public function test_users_who_cannot_write_posts_get_no_beehiiv_menu(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		Menu::register();
		$GLOBALS['submenu'][ Config::PLUGIN_SLUG ] = $this->core_submenu_for_non_administrator();

		Menu::prune_for_non_administrators();

		$this->assertNull( $this->top_level_capability() );
	}

	public function test_administrators_keep_the_whole_menu(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Menu::register();
		$before = $GLOBALS['submenu'][ Config::PLUGIN_SLUG ];

		Menu::prune_for_non_administrators();

		$this->assertSame( 'edit_posts', $this->top_level_capability() );
		$this->assertSame( $before, $GLOBALS['submenu'][ Config::PLUGIN_SLUG ] );
	}
}
