<?php
/**
 * The "New" badge for the newest add-on.
 *
 * An add-on released after an admin last looked at the Add-ons page is
 * easy to miss: nothing else on the screen changes. The page's sidebar
 * item and the add-on's card say "New" for as long as the add-on is
 * named here. It is named in code, so deciding fetches nothing; a later
 * release names the next add-on, or stops registering this class to
 * drop the badge.
 *
 * The badge is drawn on Loggedin's own screen only, never as a notice
 * elsewhere in wp-admin.
 *
 * @since 3.4.5
 * @package FoxeLabs\Loggedin\Addons
 */

declare( strict_types = 1 );

namespace FoxeLabs\Loggedin\Addons;

defined( 'WPINC' ) || die;

/**
 * Marks the newest add-on as new on the Add-ons page.
 *
 * @since 3.4.5
 */
final class NewAddon {

	/**
	 * The newest add-on: its Add-ons page id and name.
	 *
	 * @since 3.4.5
	 *
	 * @var array{id: string, title: string}
	 */
	public const LATEST = array(
		'id'    => 'login-history',
		'title' => 'Login History',
	);

	/**
	 * Add-ons catalogue.
	 *
	 * @since 3.4.5
	 *
	 * @var Catalog
	 */
	private Catalog $catalog;

	/**
	 * Set up the dependencies.
	 *
	 * @since 3.4.5
	 *
	 * @param Catalog $catalog Add-ons catalogue.
	 */
	public function __construct( Catalog $catalog ) {
		$this->catalog = $catalog;
	}

	/**
	 * Register hooks.
	 *
	 * @since 3.4.5
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'loggedin_admin_script_vars', array( $this, 'script_vars' ) );
	}

	/**
	 * Add `newAddon`, and the installed WordPress.org add-ons to `activeAddons`.
	 *
	 * `activeAddons` hides the one-line add-on hints. Add-ons sold
	 * through Freemius are in it once they register; a WordPress.org
	 * add-on doesn't register, so it is added here once its files are
	 * on the site, active or not.
	 *
	 * @since 3.4.5
	 *
	 * @param array<string, mixed> $vars Script vars for the admin app.
	 *
	 * @return array<string, mixed>
	 */
	public function script_vars( $vars ): array {
		$vars = (array) $vars;

		$vars['activeAddons'] = array_values(
			array_unique(
				array_merge(
					array_map( 'strval', (array) ( $vars['activeAddons'] ?? array() ) ),
					$this->catalog->installed_slugs()
				)
			)
		);

		$vars['newAddon'] = $this->is_new( get_current_user_id() )
			? self::LATEST['title']
			: '';

		return $vars;
	}

	/**
	 * Whether the user sees the sidebar's "New" badge.
	 *
	 * Only users who can install plugins can act on it. It stays until a
	 * release removes it, installed or not, like the card's badge.
	 *
	 * @since 3.4.5
	 *
	 * @param int $user_id User id.
	 *
	 * @return bool
	 */
	public function is_new( int $user_id ): bool {
		return $user_id > 0 && user_can( $user_id, 'install_plugins' );
	}
}
