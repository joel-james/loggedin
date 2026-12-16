<?php
/**
 * The "New" badge on the Add-ons page.
 *
 * An add-on released after an admin last opened the Add-ons page is easy
 * to miss: nothing else on the screen changes. The page's sidebar item
 * shows "New" until each admin opens the page once. The add-on is named
 * here in code, so deciding fetches nothing; a release that adds an
 * add-on changes {@see self::LATEST}, and the badge shows again.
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
 * Tells each admin once about the newest add-on.
 *
 * @since 3.4.5
 */
final class NewAddon {

	/**
	 * User meta: id of the newest add-on the user has seen on the Add-ons page.
	 *
	 * @since 3.4.5
	 *
	 * @var string
	 */
	public const META_KEY = 'loggedin_addons_seen';

	/**
	 * The newest add-on: its Add-ons page id, plugin slug and name.
	 *
	 * @since 3.4.5
	 *
	 * @var array{id: string, slug: string, title: string}
	 */
	private const LATEST = array(
		'id'    => 'login-history',
		'slug'  => 'loggedin-login-history',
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
		$vars      = (array) $vars;
		$installed = $this->catalog->installed_slugs();

		$vars['activeAddons'] = array_values(
			array_unique(
				array_merge(
					array_map( 'strval', (array) ( $vars['activeAddons'] ?? array() ) ),
					$installed
				)
			)
		);

		$vars['newAddon'] = $this->is_new( get_current_user_id(), $installed )
			? self::LATEST['title']
			: '';

		return $vars;
	}

	/**
	 * Whether the user should see the newest add-on marked as new.
	 *
	 * Only for users who can install it, until they open the Add-ons
	 * page, and never once it is installed.
	 *
	 * @since 3.4.5
	 *
	 * @param int                $user_id   User id.
	 * @param array<int, string> $installed Slugs of the add-ons on the site.
	 *
	 * @return bool
	 */
	public function is_new( int $user_id, array $installed ): bool {
		if ( ! $user_id || ! user_can( $user_id, 'install_plugins' ) ) {
			return false;
		}

		if ( in_array( self::LATEST['slug'], $installed, true ) ) {
			return false;
		}

		return get_user_meta( $user_id, self::META_KEY, true ) !== self::LATEST['id'];
	}

	/**
	 * Record that the user opened the Add-ons page.
	 *
	 * @since 3.4.5
	 *
	 * @param int $user_id User id.
	 *
	 * @return void
	 */
	public function mark_seen( int $user_id ): void {
		if ( $user_id ) {
			update_user_meta( $user_id, self::META_KEY, self::LATEST['id'] );
		}
	}
}
