<?php
/**
 * Dismissible notices on Loggedin's screen.
 *
 * Notices reach the screen through the `notices` script var, added on
 * `loggedin_admin_script_vars`. One that sets `dismissible` gets a
 * Dismiss button; the app hides it at once and calls
 * `POST /loggedin/v1/notices/{id}/dismiss`, which stores the id for that
 * user. From then on this class drops the notice before it reaches the
 * screen. A new notice that should show again uses a new id.
 *
 * Nothing here knows what a notice says: callers add notices, this class
 * only remembers which ones each user dismissed.
 *
 * @since 3.4.5
 * @package FoxeLabs\Loggedin\Admin
 */

declare( strict_types = 1 );

namespace FoxeLabs\Loggedin\Admin;

defined( 'WPINC' ) || die;

/**
 * Remembers dismissed notices, per user.
 *
 * @since 3.4.5
 */
final class Notices {

	/**
	 * User meta: ids of the notices the user dismissed.
	 *
	 * @since 3.4.5
	 *
	 * @var string
	 */
	public const META_KEY = 'loggedin_dismissed_notices';

	/**
	 * Priority on `loggedin_admin_script_vars`. Notices added at a lower
	 * priority can be dismissed.
	 *
	 * @since 3.4.5
	 *
	 * @var int
	 */
	public const PRIORITY = 99;

	/**
	 * Most ids kept per user; the oldest go first. Notices are rare, so
	 * this only bounds a meta row that would otherwise grow forever.
	 *
	 * @since 3.4.5
	 *
	 * @var int
	 */
	private const MAX_IDS = 50;

	/**
	 * Register hooks.
	 *
	 * @since 3.4.5
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'loggedin_admin_script_vars', array( $this, 'script_vars' ), self::PRIORITY );
	}

	/**
	 * Drop the notices the current user dismissed.
	 *
	 * @since 3.4.5
	 *
	 * @param array<string, mixed> $vars Script vars for the admin app.
	 *
	 * @return array<string, mixed>
	 */
	public function script_vars( $vars ): array {
		$vars = (array) $vars;

		if ( empty( $vars['notices'] ) || ! is_array( $vars['notices'] ) ) {
			return $vars;
		}

		$dismissed = $this->dismissed( get_current_user_id() );

		$vars['notices'] = array_values(
			array_filter(
				$vars['notices'],
				static function ( $notice ) use ( $dismissed ): bool {
					return ! (
						is_array( $notice )
						&& ! empty( $notice['dismissible'] )
						&& in_array( (string) ( $notice['id'] ?? '' ), $dismissed, true )
					);
				}
			)
		);

		return $vars;
	}

	/**
	 * Remember that the user dismissed a notice.
	 *
	 * @since 3.4.5
	 *
	 * @param int    $user_id User id.
	 * @param string $id      Notice id.
	 *
	 * @return void
	 */
	public function dismiss( int $user_id, string $id ): void {
		$id = sanitize_key( $id );

		if ( ! $user_id || '' === $id ) {
			return;
		}

		$ids = $this->dismissed( $user_id );

		if ( in_array( $id, $ids, true ) ) {
			return;
		}

		$ids[] = $id;

		update_user_meta( $user_id, self::META_KEY, array_slice( $ids, -self::MAX_IDS ) );
	}

	/**
	 * Whether the user dismissed a notice.
	 *
	 * @since 3.4.5
	 *
	 * @param int    $user_id User id.
	 * @param string $id      Notice id.
	 *
	 * @return bool
	 */
	public function is_dismissed( int $user_id, string $id ): bool {
		return in_array( sanitize_key( $id ), $this->dismissed( $user_id ), true );
	}

	/**
	 * Ids of the notices the user dismissed.
	 *
	 * @since 3.4.5
	 *
	 * @param int $user_id User id.
	 *
	 * @return array<int, string>
	 */
	private function dismissed( int $user_id ): array {
		if ( ! $user_id ) {
			return array();
		}

		$ids = get_user_meta( $user_id, self::META_KEY, true );

		return is_array( $ids ) ? array_values( array_map( 'strval', $ids ) ) : array();
	}
}
