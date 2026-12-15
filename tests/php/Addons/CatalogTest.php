<?php
/**
 * Tests for {@see \FoxeLabs\Loggedin\Addons\Catalog}.
 *
 * @package FoxeLabs\Loggedin\Tests\Addons
 */

declare( strict_types = 1 );

namespace FoxeLabs\Loggedin\Tests\Addons;

use FoxeLabs\Loggedin\Plugin;
use WP_UnitTestCase;

/**
 * @group addons
 */
class CatalogTest extends WP_UnitTestCase {

	private const FILE = 'loggedin-login-history/loggedin-login-history.php';

	public function tear_down(): void {
		remove_all_filters( 'pre_option_active_plugins' );

		$path = WP_PLUGIN_DIR . '/' . self::FILE;

		if ( file_exists( $path ) ) {
			unlink( $path );
			rmdir( dirname( $path ) );
		}

		parent::tear_down();
	}

	/**
	 * The Login History row, as the current user sees it.
	 *
	 * @return array<string, mixed>
	 */
	private function login_history(): array {
		foreach ( Plugin::instance()->catalog()->items() as $item ) {
			if ( 'login-history' === $item['id'] ) {
				return $item;
			}
		}

		$this->fail( 'Login History is not in the catalogue.' );
	}

	public function test_login_history_is_listed_as_a_free_wordpress_org_add_on(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$item = $this->login_history();

		$this->assertSame( 'wordpress.org', $item['source'] );
		$this->assertSame( 'Login History', $item['title'] );
		$this->assertFalse( $item['is_premium'] );
		$this->assertFalse( $item['is_active'] );
		$this->assertFalse( $item['is_installed'] );
		$this->assertSame( 'install', $item['action'] );
		$this->assertStringContainsString( 'update.php?action=install-plugin', $item['action_url'] );
		$this->assertStringContainsString( 'plugin=loggedin-login-history', $item['action_url'] );
		$this->assertStringContainsString( '_wpnonce=', $item['action_url'] );
	}

	public function test_the_icon_ships_with_the_plugin(): void {
		$item = $this->login_history();

		$this->assertStringStartsWith( Plugin::url(), $item['icon'] );
		$this->assertFileExists( Plugin::dir() . substr( $item['icon'], strlen( Plugin::url() ) ) );
	}

	public function test_someone_who_cant_install_plugins_gets_the_add_on_page(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$item = $this->login_history();

		$this->assertSame( 'get', $item['action'] );
		$this->assertSame( 'https://foxelabs.com/software/plugins/loggedin/login-history/', $item['action_url'] );
	}

	public function test_an_installed_add_on_offers_activation(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$path = WP_PLUGIN_DIR . '/' . self::FILE;
		wp_mkdir_p( dirname( $path ) );
		file_put_contents( $path, "<?php\n/* Plugin Name: Loggedin - Login History */\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.

		$item = $this->login_history();

		$this->assertTrue( $item['is_installed'] );
		$this->assertFalse( $item['is_active'] );
		$this->assertSame( 'activate', $item['action'] );
		$this->assertStringContainsString( 'action=activate', $item['action_url'] );
		$this->assertStringContainsString( '_wpnonce=', $item['action_url'] );
		$this->assertStringNotContainsString( '&amp;', $item['action_url'] );
	}

	public function test_an_active_add_on_opens_its_page(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$path = WP_PLUGIN_DIR . '/' . self::FILE;
		wp_mkdir_p( dirname( $path ) );
		file_put_contents( $path, "<?php\n/* Plugin Name: Loggedin - Login History */\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.

		add_filter(
			'pre_option_active_plugins',
			static function () {
				return array( self::FILE );
			}
		);

		$item = $this->login_history();

		$this->assertTrue( $item['is_active'] );
		$this->assertSame( 'open', $item['action'] );
		$this->assertSame( 'login-history', $item['page'] );
	}

	public function test_an_active_add_on_whose_files_are_gone_is_not_installed(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		add_filter(
			'pre_option_active_plugins',
			static function () {
				return array( self::FILE );
			}
		);

		$item = $this->login_history();

		$this->assertFalse( $item['is_active'] );
		$this->assertSame( 'install', $item['action'] );
	}

	public function test_a_license_lookup_never_matches_a_wordpress_org_add_on(): void {
		$this->assertSame( array(), Plugin::instance()->catalog()->find( 0 ) );
	}
}
