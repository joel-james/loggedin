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
		remove_all_filters( 'loggedin_addons_catalog' );

		// A REST request builds the server once, and the settings route
		// caches its schema there; later tests need a fresh one.
		$GLOBALS['wp_rest_server'] = null;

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

	public function test_find_matches_a_numeric_id_given_as_a_string(): void {
		add_filter(
			'loggedin_addons_catalog',
			static function ( $items ) {
				$items[] = array(
					'id'    => '999001',
					'title' => 'White label',
				);
				$items[] = array( 'title' => 'No id' );

				return $items;
			}
		);

		$this->assertSame( 'White label', Plugin::instance()->catalog()->find( 999001 )['title'] ?? '' );
	}

	public function test_find_never_matches_a_slug_id(): void {
		$this->assertSame( array(), Plugin::instance()->catalog()->find( 0 ) );
	}

	public function test_free_add_ons_are_listed_when_freemius_cant_be_reached(): void {
		// No cached list and no answer: a new site that is offline.
		delete_transient( 'foxelabs_freemius_' . Plugin::FREEMIUS_ID . '_addons' );
		add_filter( 'pre_http_request', array( $this, 'block_http' ) );

		$catalog = Plugin::instance()->catalog();
		$items   = $catalog->items( true );

		remove_filter( 'pre_http_request', array( $this, 'block_http' ) );

		$this->assertFalse( $catalog->premium_loaded() );
		$this->assertSame( array( 'login-history' ), array_column( $items, 'id' ) );
	}

	/**
	 * Stand in for a site that can't reach the licensing backend.
	 *
	 * @return \WP_Error
	 */
	public function block_http(): \WP_Error {
		return new \WP_Error( 'http_request_failed', 'Blocked in tests.' );
	}

	public function test_the_list_route_says_whether_the_paid_add_ons_loaded(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$data    = rest_do_request( new \WP_REST_Request( 'GET', '/loggedin/v1/addons' ) )->get_data();
		$premium = array_filter( $data['items'], static fn( $item ) => 'freemius' === ( $item['source'] ?? '' ) );

		$this->assertArrayHasKey( 'premium_loaded', $data );
		$this->assertSame( ! empty( $premium ), $data['premium_loaded'] );
	}
}
