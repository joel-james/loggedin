<?php
/**
 * Tests for {@see \FoxeLabs\Loggedin\Modules\PasswordSignout\PasswordSignout}.
 *
 * @package FoxeLabs\Loggedin\Tests\Modules\PasswordSignout
 */

declare( strict_types = 1 );

namespace FoxeLabs\Loggedin\Tests\Modules\PasswordSignout;

use FoxeLabs\Loggedin\Plugin;
use WP_Session_Tokens;
use WP_UnitTestCase;


/**
 * @group password-signout
 */
class PasswordSignoutTest extends WP_UnitTestCase {

	private int $user_id;

	public function set_up(): void {
		parent::set_up();

		$this->user_id = self::factory()->user->create();

		// Seed sessions past the limit: new sessions are limited as they're
		// created, and these tests drive the limit by hand.
		remove_filter( 'attach_session_information', array( Plugin::instance()->session_guard(), 'enforce_on_create' ) );

		$manager = WP_Session_Tokens::get_instance( $this->user_id );
		$manager->create( time() + HOUR_IN_SECONDS );
		$manager->create( time() + HOUR_IN_SECONDS );
	}

	public function tear_down(): void {
		delete_option( Plugin::OPTION_KEY );
		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	private function sessions(): int {
		return count( WP_Session_Tokens::get_instance( $this->user_id )->get_all() );
	}

	/**
	 * Count how often the action fires while `$change` runs.
	 */
	private function signouts( callable $change ): int {
		$before = did_action( 'loggedin_password_signout' );
		$change();

		return did_action( 'loggedin_password_signout' ) - $before;
	}

	/**
	 * Sign the user in on one more device and make it this request's session.
	 */
	private function use_new_session(): void {
		$token = WP_Session_Tokens::get_instance( $this->user_id )->create( time() + HOUR_IN_SECONDS );

		wp_set_current_user( $this->user_id );
		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $this->user_id, time() + HOUR_IN_SECONDS, 'logged_in', $token );
	}

	public function test_a_password_reset_ends_every_session(): void {
		reset_password( get_user_by( 'id', $this->user_id ), 'new-password-1' );

		$this->assertSame( 0, $this->sessions() );
	}

	public function test_an_admin_changing_the_password_ends_every_session(): void {
		wp_update_user(
			array(
				'ID'        => $this->user_id,
				'user_pass' => 'new-password-2',
			)
		);

		$this->assertSame( 0, $this->sessions() );
	}

	public function test_a_profile_save_without_a_new_password_changes_nothing(): void {
		wp_update_user(
			array(
				'ID'           => $this->user_id,
				'display_name' => 'Renamed',
			)
		);

		$this->assertSame( 2, $this->sessions() );
	}

	public function test_a_password_copied_in_during_login_ends_nothing(): void {
		// What LDAP and SSO plugins do on every login.
		$sync = static function ( $user, $username, $password ) {
			$id = get_user_by( 'login', $username )->ID;
			wp_set_password( $password, $id );
			wp_update_user(
				array(
					'ID'        => $id,
					'user_pass' => $password,
				)
			);

			return $user;
		};
		add_filter( 'authenticate', $sync, 5, 3 );

		$user = wp_authenticate( get_user_by( 'id', $this->user_id )->user_login, 'directory-password' );

		remove_filter( 'authenticate', $sync, 5 );
		$this->assertInstanceOf( \WP_User::class, $user );
		$this->assertSame( 2, $this->sessions() );
	}

	public function test_nothing_happens_while_the_setting_is_off(): void {
		update_option( Plugin::OPTION_KEY, array( 'password_signout' => false ) );

		reset_password( get_user_by( 'id', $this->user_id ), 'new-password-3' );

		$this->assertSame( 2, $this->sessions() );
	}

	public function test_the_action_fires_when_sessions_ended(): void {
		$fired = $this->signouts(
			function () {
				reset_password( get_user_by( 'id', $this->user_id ), 'new-password-4' );
			}
		);

		$this->assertSame( 1, $fired );
	}

	public function test_nothing_fires_for_a_user_with_no_sessions(): void {
		WP_Session_Tokens::get_instance( $this->user_id )->destroy_all();

		$all   = did_action( 'loggedin_destroy_all_sessions' );
		$fired = $this->signouts(
			function () {
				reset_password( get_user_by( 'id', $this->user_id ), 'new-password-5' );
			}
		);

		$this->assertSame( 0, $fired );
		$this->assertSame( $all, did_action( 'loggedin_destroy_all_sessions' ) );
	}

	public function test_nothing_fires_when_only_the_current_session_is_left(): void {
		WP_Session_Tokens::get_instance( $this->user_id )->destroy_all();
		$this->use_new_session();

		$fired = $this->signouts(
			function () {
				wp_set_password( 'new-password-6', $this->user_id );
			}
		);

		$this->assertSame( 0, $fired );
		$this->assertSame( 1, $this->sessions() );
	}

	public function test_changing_your_own_password_keeps_your_session(): void {
		$this->use_new_session();

		$fired = $this->signouts(
			function () {
				wp_set_password( 'new-password-7', $this->user_id );
			}
		);

		$this->assertSame( 1, $fired );
		$this->assertSame( 1, $this->sessions() );
	}

	public function test_creating_a_user_fires_nothing(): void {
		$fired = $this->signouts(
			static function () {
				wp_create_user( 'brand-new', 'first-password', 'brand-new@example.org' );
			}
		);

		$this->assertSame( 0, $fired );
	}
}
