<?php
/**
 * The "New" badge for the newest add-on.
 *
 * An add-on released after an admin last looked at the Add-ons page is
 * easy to miss: nothing else on the screen changes. The page's sidebar
 * item and the add-on's card say "New" for as long as the add-on is
 * named here, and a dismissible notice above every page announces it
 * until it is installed or dismissed. It is named in code, so deciding
 * fetches nothing; a later release names the next add-on, or stops
 * registering this class to drop both.
 *
 * Both are drawn on Loggedin's own screen only, never elsewhere in
 * wp-admin.
 *
 * @since 3.4.5
 * @package FoxeLabs\Loggedin\Addons
 */

declare( strict_types = 1 );

namespace FoxeLabs\Loggedin\Addons;

use FoxeLabs\Loggedin\Plugin;

defined( 'WPINC' ) || die;

/**
 * Marks the newest add-on as new on the Add-ons page.
 *
 * @since 3.4.5
 */
final class NewAddon {

	/**
	 * The newest add-on: its Add-ons page id, plugin slug and name.
	 *
	 * @since 3.4.5
	 *
	 * @var array{id: string, slug: string, title: string}
	 */
	public const LATEST = array(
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
	 * Add `newAddon`, its notice, and the installed WordPress.org add-ons to `activeAddons`.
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
		$is_new    = $this->is_new( get_current_user_id() );

		$vars['activeAddons'] = array_values(
			array_unique(
				array_merge(
					array_map( 'strval', (array) ( $vars['activeAddons'] ?? array() ) ),
					$installed
				)
			)
		);

		$vars['newAddon'] = $is_new ? self::LATEST['title'] : '';

		if ( $is_new && ! in_array( self::LATEST['slug'], $installed, true ) ) {
			$vars['notices']   = (array) ( $vars['notices'] ?? array() );
			$vars['notices'][] = $this->notice();
		}

		return $vars;
	}

	/**
	 * The notice announcing the newest add-on.
	 *
	 * Its id names the add-on, so dismissing it never hides the next
	 * add-on's notice.
	 *
	 * @since 3.4.5
	 *
	 * @return array<string, mixed>
	 */
	private function notice(): array {
		return array(
			'id'          => 'new-addon-' . self::LATEST['id'],
			'tone'        => 'info',
			'dismissible' => true,
			'title'       => sprintf(
				/* translators: %s: Add-on name. */
				__( 'New add-on: %s', 'loggedin' ),
				self::LATEST['title']
			),
			'text'        => __( 'Keep a log of every sign-in, sign-out and forced logout, with the device, IP address and why each session ended. Free on WordPress.org.', 'loggedin' ),
			'actions'     => array(
				array(
					'label'   => __( 'See add-ons', 'loggedin' ),
					'href'    => esc_url_raw(
						add_query_arg(
							array(
								'page' => Plugin::SLUG,
								'tab'  => 'addons',
							),
							admin_url( 'users.php' )
						)
					),
					'primary' => true,
				),
			),
		);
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
