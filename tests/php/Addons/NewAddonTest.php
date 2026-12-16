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
use FoxeLabs\Loggedin\Uninstaller;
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

	public function test_an_admin_who_has_not_opened_add_ons_sees_the_newest_add_on(): void {
		$this->admin();

		$this->assertSame( 'Login History', $this->vars()['newAddon'] );
	}

	public function test_opening_add_ons_clears_it(): void {
		$user_id = $this->admin();

		Plugin::instance()->new_addon()->mark_seen( $user_id );

		$this->assertSame( '', $this->vars()['newAddon'] );
	}

	public function test_it_shows_again_when_a_release_adds_another_add_on(): void {
		$user_id = $this->admin();

		// Seen an older newest add-on.
		update_user_meta( $user_id, NewAddon::META_KEY, 'an-older-add-on' );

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

	public function test_it_is_not_new_once_installed(): void {
		$this->admin();
		$this->install_login_history();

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
		$this->assertSame( '', $vars['newAddon'] );
	}

	public function test_it_survives_a_non_array_from_an_earlier_callback(): void {
		$this->admin();

		$vars = $this->vars( null );

		$this->assertSame( array(), $vars['activeAddons'] );
		$this->assertSame( 'Login History', $vars['newAddon'] );
	}

	public function test_the_seen_route_clears_it_for_the_current_user(): void {
		$user_id = $this->admin();
		$other   = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$response = rest_do_request( new WP_REST_Request( 'POST', '/loggedin/v1/addons/seen' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'login-history', get_user_meta( $user_id, NewAddon::META_KEY, true ) );
		$this->assertSame( '', get_user_meta( $other, NewAddon::META_KEY, true ) );
	}

	public function test_the_seen_route_needs_manage_options(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$response = rest_do_request( new WP_REST_Request( 'POST', '/loggedin/v1/addons/seen' ) );

		$this->assertSame( 403, $response->get_status() );
	}

	public function test_uninstall_removes_it(): void {
		$user_id = $this->admin();
		Plugin::instance()->new_addon()->mark_seen( $user_id );

		( new Uninstaller() )->run();

		$this->assertSame( '', get_user_meta( $user_id, NewAddon::META_KEY, true ) );
	}
}
