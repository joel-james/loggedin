<?php
/**
 * Tests for {@see \FoxeLabs\Loggedin\Addons\NewAddon}.
 *
 * @package FoxeLabs\Loggedin\Tests\Addons
 */

declare( strict_types = 1 );

namespace FoxeLabs\Loggedin\Tests\Addons;

use FoxeLabs\Loggedin\Addons\NewAddon;
use FoxeLabs\Loggedin\Plugin;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * @group addons
 */
class NewAddonTest extends WP_UnitTestCase {

	private const FILE = 'loggedin-login-history/loggedin-login-history.php';

	public function tear_down(): void {
		remove_all_filters( 'loggedin_register_addon' );
		$GLOBALS['wp_rest_server'] = null;

		$path = WP_PLUGIN_DIR . '/' . self::FILE;

		if ( file_exists( $path ) ) {
			unlink( $path );
			rmdir( dirname( $path ) );
		}

		parent::tear_down();
	}

	private function admin(): int {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		return $user_id;
	}

	/**
	 * Script vars as the admin app gets them from this class.
	 *
	 * @param mixed $vars Vars from earlier callbacks.
	 *
	 * @return array<string, mixed>
	 */
	private function vars( $vars = array() ): array {
		return Plugin::instance()->new_addon()->script_vars( $vars );
	}

	private function install_login_history(): void {
		$path = WP_PLUGIN_DIR . '/' . self::FILE;
		wp_mkdir_p( dirname( $path ) );
		file_put_contents( $path, "<?php\n/* Plugin Name: Loggedin - Login History */\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.
	}

	public function test_an_admin_sees_the_newest_add_on(): void {
		$this->admin();

		$this->assertSame( 'Login History', $this->vars()['newAddon'] );
	}

	public function test_it_stays_after_the_add_ons_page_is_opened(): void {
		$this->admin();

		rest_do_request( new WP_REST_Request( 'GET', '/loggedin/v1/addons' ) );

		$this->assertSame( 'Login History', $this->vars()['newAddon'] );
	}

	public function test_it_stays_once_installed(): void {
		$this->admin();
		$this->install_login_history();

		$this->assertSame( 'Login History', $this->vars()['newAddon'] );
	}

	public function test_users_who_cannot_install_plugins_never_see_it(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( '', $this->vars()['newAddon'] );
	}

	public function test_nobody_signed_in_never_sees_it(): void {
		wp_set_current_user( 0 );

		$this->assertSame( '', $this->vars()['newAddon'] );
	}

	public function test_an_installed_wordpress_org_add_on_hides_its_hints(): void {
		$this->admin();
		$this->install_login_history();

		$vars = $this->vars( array( 'activeAddons' => array( 'loggedin-active-sessions' ) ) );

		$this->assertSame( array( 'loggedin-active-sessions', 'loggedin-login-history' ), $vars['activeAddons'] );
	}

	public function test_registered_add_ons_count_as_installed_once(): void {
		$this->admin();
		add_filter(
			'loggedin_register_addon',
			static function ( $addons ) {
				$addons[1] = array( 'slug' => 'loggedin-login-history' );
				$addons[2] = array( 'slug' => 'loggedin-limit-per-role' );
				$addons[3] = 'not an array';

				return $addons;
			}
		);

		$vars = $this->vars( array( 'activeAddons' => array( 'loggedin-limit-per-role' ) ) );

		$this->assertSame( array( 'loggedin-limit-per-role', 'loggedin-login-history' ), $vars['activeAddons'] );
	}

	public function test_it_survives_a_non_array_from_an_earlier_callback(): void {
		$this->admin();

		$vars = $this->vars( null );

		$this->assertSame( array(), $vars['activeAddons'] );
		$this->assertSame( 'Login History', $vars['newAddon'] );
	}

	public function test_the_card_of_the_newest_add_on_says_new(): void {
		$this->admin();

		$items = Plugin::instance()->catalog()->items();
		$new   = array_column( array_filter( $items, static fn( $item ) => $item['is_new'] ), 'id' );

		$this->assertSame( array( NewAddon::LATEST['id'] ), $new );
	}

	/**
	 * Ids of the notices the screen gets, after dismissed ones are dropped.
	 *
	 * @return array<int, string>
	 */
	private function notice_ids(): array {
		$vars = Plugin::instance()->notices()->script_vars( $this->vars() );

		return array_column( $vars['notices'] ?? array(), 'id' );
	}

	public function test_a_notice_announces_the_newest_add_on(): void {
		$this->admin();

		$notice = $this->vars()['notices'][0];

		$this->assertSame( 'new-addon-login-history', $notice['id'] );
		$this->assertTrue( $notice['dismissible'] );
		$this->assertSame( 'New add-on: Login History', $notice['title'] );
		$this->assertStringContainsString( 'page=loggedin', $notice['actions'][0]['href'] );
		$this->assertStringContainsString( 'tab=addons', $notice['actions'][0]['href'] );
	}

	public function test_the_notice_goes_once_dismissed(): void {
		$user_id = $this->admin();

		Plugin::instance()->notices()->dismiss( $user_id, 'new-addon-login-history' );

		$this->assertSame( array(), $this->notice_ids() );
		$this->assertSame( 'Login History', $this->vars()['newAddon'] );
	}

	public function test_the_notice_goes_once_installed(): void {
		$this->admin();
		$this->install_login_history();

		$this->assertSame( array(), $this->notice_ids() );
	}

	public function test_users_who_cannot_install_plugins_get_no_notice(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( array(), $this->notice_ids() );
	}
}
