<?php
/**
 * Tests for {@see \FoxeLabs\Loggedin\Admin\Notices}.
 *
 * @package FoxeLabs\Loggedin\Tests\Admin
 */

declare( strict_types = 1 );

namespace FoxeLabs\Loggedin\Tests\Admin;

use FoxeLabs\Loggedin\Admin\Notices;
use FoxeLabs\Loggedin\Plugin;
use FoxeLabs\Loggedin\Uninstaller;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * @group admin
 */
class NoticesTest extends WP_UnitTestCase {

	public function tear_down(): void {
		$GLOBALS['wp_rest_server'] = null;

		parent::tear_down();
	}

	private function admin(): int {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		return $user_id;
	}

	private function notices(): Notices {
		return Plugin::instance()->notices();
	}

	/**
	 * Ids of the notices left after filtering.
	 *
	 * @param array<int, mixed> $notices Notices from earlier callbacks.
	 *
	 * @return array<int, string>
	 */
	private function shown( array $notices ): array {
		return array_column( $this->notices()->script_vars( array( 'notices' => $notices ) )['notices'], 'id' );
	}

	public function test_a_dismissed_notice_is_hidden_from_that_user_only(): void {
		$user_id = $this->admin();
		$other   = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$notices = array(
			array(
				'id'          => 'hello',
				'dismissible' => true,
			),
			array( 'id' => 'other' ),
		);

		$this->notices()->dismiss( $user_id, 'hello' );

		$this->assertSame( array( 'other' ), $this->shown( $notices ) );

		wp_set_current_user( $other );

		$this->assertSame( array( 'hello', 'other' ), $this->shown( $notices ) );
	}

	public function test_a_notice_that_is_not_dismissible_stays(): void {
		$user_id = $this->admin();

		$this->notices()->dismiss( $user_id, 'exempt-admins' );

		$this->assertSame( array( 'exempt-admins' ), $this->shown( array( array( 'id' => 'exempt-admins' ) ) ) );
	}

	public function test_it_survives_odd_input(): void {
		$this->admin();

		$this->assertSame( array(), $this->notices()->script_vars( null ) );
		$this->assertSame( array( 'notices' => 'nope' ), $this->notices()->script_vars( array( 'notices' => 'nope' ) ) );
		$this->assertSame( array( 'not an array' ), $this->notices()->script_vars( array( 'notices' => array( 'not an array' ) ) )['notices'] );
	}

	public function test_dismissing_twice_stores_one_id_and_old_ids_drop_off(): void {
		$user_id = $this->admin();

		$this->notices()->dismiss( $user_id, 'first' );
		$this->notices()->dismiss( $user_id, 'first' );

		$this->assertSame( array( 'first' ), get_user_meta( $user_id, Notices::META_KEY, true ) );

		for ( $i = 0; $i < 50; $i++ ) {
			$this->notices()->dismiss( $user_id, 'notice-' . $i );
		}

		$this->assertCount( 50, get_user_meta( $user_id, Notices::META_KEY, true ) );
		$this->assertFalse( $this->notices()->is_dismissed( $user_id, 'first' ) );
		$this->assertTrue( $this->notices()->is_dismissed( $user_id, 'notice-49' ) );
	}

	public function test_the_route_dismisses_for_the_current_user(): void {
		$user_id = $this->admin();

		$response = rest_do_request( new WP_REST_Request( 'POST', '/loggedin/v1/notices/new-addon-login-history/dismiss' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $this->notices()->is_dismissed( $user_id, 'new-addon-login-history' ) );
	}

	public function test_the_route_needs_manage_options(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );

		$response = rest_do_request( new WP_REST_Request( 'POST', '/loggedin/v1/notices/hello/dismiss' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertFalse( $this->notices()->is_dismissed( $user_id, 'hello' ) );
	}

	public function test_the_route_refuses_an_id_with_other_characters(): void {
		$this->admin();

		$response = rest_do_request( new WP_REST_Request( 'POST', '/loggedin/v1/notices/Hello%20there/dismiss' ) );

		$this->assertSame( 404, $response->get_status() );
	}

	public function test_uninstall_removes_the_dismissed_ids(): void {
		$user_id = $this->admin();
		$this->notices()->dismiss( $user_id, 'hello' );

		( new Uninstaller() )->run();

		$this->assertSame( '', get_user_meta( $user_id, Notices::META_KEY, true ) );
	}
}
