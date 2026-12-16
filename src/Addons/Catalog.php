<?php
/**
 * Addon catalogue service.
 *
 * Owns everything about *assembling* the addon catalogue the React
 * Addons tab renders: pulls the raw addon list from the Freemius SDK,
 * decorates each row with local install / license state, and returns
 * a flat list of items in the shape the React layer consumes.
 *
 * This is the domain layer behind {@see \FoxeLabs\Loggedin\Rest\AddonsEndpoint}
 * — the REST controller stays a thin HTTP wrapper. Keeping the
 * catalogue here rather than in the controller means it can feed
 * WP-CLI or tests without going through a `WP_REST_Request`.
 *
 * @since 3.0.0
 * @package FoxeLabs\Loggedin\Addons
 */

declare( strict_types = 1 );

namespace FoxeLabs\Loggedin\Addons;

use FoxeLabs\Loggedin\Plugin;

defined( 'WPINC' ) || die;

/**
 * Catalogue of available add-ons: the Freemius API's, then the free ones
 * on WordPress.org.
 *
 * @since 3.0.0
 * @since 3.4.3 Lists the free WordPress.org add-ons too.
 */
final class Catalog {

	/**
	 * Free add-ons hosted on WordPress.org, which Freemius doesn't list.
	 *
	 * Keyed by the catalogue ID, a slug, so it never clashes with a
	 * Freemius ID and never reaches the license routes. The icon ships
	 * with the plugin: WordPress.org guidelines don't allow loading
	 * images from another server.
	 *
	 * @since 3.4.3
	 *
	 * @var array<string, array{title: string, slug: string, file: string, page: string, homepage: string, icon: string}>
	 */
	private const WPORG_ADDONS = array(
		'login-history' => array(
			'title'    => 'Login History',
			'slug'     => 'loggedin-login-history',
			'file'     => 'loggedin-login-history/loggedin-login-history.php',
			'page'     => 'login-history',
			'homepage' => 'https://foxelabs.com/software/plugins/loggedin/login-history/',
			'icon'     => 'assets/images/addons/login-history.png',
		),
	);

	/**
	 * Whether the last {@see self::items()} call got add-ons from Freemius.
	 *
	 * The free WordPress.org add-ons are listed either way, so an empty
	 * list no longer shows that Freemius couldn't be reached.
	 *
	 * @since 3.4.4
	 *
	 * @var bool
	 */
	private bool $premium_loaded = true;

	/**
	 * Add-ons registry.
	 *
	 * @since 3.4.0
	 *
	 * @var Addons
	 */
	private Addons $addons;

	/**
	 * Set up the dependencies.
	 *
	 * @since 3.4.0
	 *
	 * @param Addons $addons Add-ons registry.
	 */
	public function __construct( Addons $addons ) {
		$this->addons = $addons;
	}

	/**
	 * Build the decorated catalogue for the React UI.
	 *
	 * The SDK returns rows in a slightly noisy shape; this method
	 * extracts just what the React side consumes and decorates each
	 * row with:
	 *
	 *   - `is_active`         — whether the addon plugin has
	 *                           registered itself locally (i.e. it's
	 *                           installed and active).
	 *   - `is_license_active` — whether the stored license is
	 *                           currently activated on Freemius.
	 *   - `license_key`       — raw key value, so the input can
	 *                           pre-fill and go read-only when active.
	 *   - `source`            — `freemius` or `wordpress.org`.
	 *   - `is_new`            — whether it is the newest add-on,
	 *                           {@see NewAddon::LATEST}; the card
	 *                           says "New".
	 *
	 * Free WordPress.org add-ons follow, from {@see Catalog::wporg_items()},
	 * whether or not Freemius answered.
	 *
	 * Uses the SDK's day-long cache unless `$force` is set.
	 *
	 * @since 3.0.0
	 * @since 3.4.3 Adds `source`, and the free WordPress.org add-ons.
	 * @since 3.4.5 Adds `is_new`.
	 *
	 * @param bool $force Force a Freemius API refresh.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function items( bool $force = false ): array {
		$addons     = $this->addons;
		$catalogue  = $addons->get_addons( $force );
		$registered = $addons->get_registered_addons();
		$licenses   = $addons->get_license_items();

		$items = array();

		foreach ( (array) $catalogue as $addon ) {
			$id      = (int) ( $addon['id'] ?? 0 );
			$license = $licenses[ $id ] ?? array();

			$items[] = array(
				'id'                => $id,
				'title'             => (string) ( $addon['title'] ?? '' ),
				'icon'              => (string) ( $addon['icon'] ?? '' ),
				'link'              => (string) ( $addon['link'] ?? '' ),
				'description'       => (string) ( $addon['info']['description'] ?? '' ),
				'homepage'          => (string) ( $addon['info']['url'] ?? '' ),
				'is_premium'        => (bool) ( $addon['is_premium'] ?? false ),
				'is_active'         => isset( $registered[ $id ] ),
				'is_license_active' => $this->license_is_active( $license ),
				'license_key'       => (string) ( $license['key'] ?? '' ),
				'banner'            => (string) ( $addon['info']['card_banner_url'] ?? '' ),
				'banner_large'      => (string) ( $addon['info']['banner_url'] ?? '' ),
				'source'            => 'freemius',
			);
		}

		$this->premium_loaded = ! empty( $catalogue );

		$items = array_merge( $items, $this->wporg_items() );

		foreach ( $items as $index => $item ) {
			// String compare: Freemius ids are numbers, WordPress.org ids slugs.
			$items[ $index ]['is_new'] = NewAddon::LATEST['id'] === (string) $item['id'];
		}

		/**
		 * Filter the shaped addon catalogue before it goes over REST.
		 *
		 * Useful for self-hosted / white-label builds that want to
		 * splice in extra rows without standing up a separate
		 * Freemius project.
		 *
		 * @since 3.0.0
		 *
		 * @param array $items     Shaped catalogue rows.
		 * @param array $catalogue Raw SDK catalogue rows.
		 */
		return (array) apply_filters( 'loggedin_addons_catalog', $items, $catalogue );
	}

	/**
	 * Whether the last {@see self::items()} call got add-ons from Freemius.
	 *
	 * @since 3.4.4
	 *
	 * @return bool
	 */
	public function premium_loaded(): bool {
		return $this->premium_loaded;
	}

	/**
	 * Slugs of the add-ons on this site.
	 *
	 * A WordPress.org add-on counts once its files are there, active or
	 * not. An add-on sold through Freemius counts once it registers with
	 * Loggedin, which it does while active. Nothing is fetched.
	 *
	 * @since 3.4.5
	 *
	 * @return array<int, string>
	 */
	public function installed_slugs(): array {
		$slugs = array();

		foreach ( self::WPORG_ADDONS as $addon ) {
			if ( file_exists( WP_PLUGIN_DIR . '/' . $addon['file'] ) ) {
				$slugs[] = $addon['slug'];
			}
		}

		foreach ( $this->addons->get_registered_addons() as $args ) {
			if ( is_array( $args ) && ! empty( $args['slug'] ) ) {
				$slugs[] = (string) $args['slug'];
			}
		}

		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Return the shaped row for a single addon id.
	 *
	 * Used by the activate / deactivate handlers so the response can
	 * carry the fresh row back to the React layer in one round-trip.
	 *
	 * @since 3.0.0
	 * @since 3.4.4 Matches a numeric id given as a string again.
	 *
	 * @param int $id Addon Freemius id.
	 *
	 * @return array<string, mixed> Empty array when the id isn't in the catalogue.
	 */
	public function find( int $id ): array {
		foreach ( $this->items( false ) as $addon ) {
			// Numeric ids only: a filtered row may carry its id as a
			// string, and slug ids must never match.
			if ( isset( $addon['id'] ) && is_numeric( $addon['id'] ) && (int) $addon['id'] === $id ) {
				return $addon;
			}
		}

		return array();
	}

	/**
	 * The free WordPress.org add-ons, in the catalogue's shape.
	 *
	 * Their state is read on this site, with no remote call. `action` is
	 * what the card offers the current user:
	 *
	 *   - `open`     — active: `page` is its page on the Loggedin screen.
	 *   - `activate` — installed but not active: `action_url` activates it.
	 *   - `install`  — not installed: `action_url` installs it from
	 *                  WordPress.org, then offers to activate it.
	 *   - `get`      — the user can't do either: `action_url` is its
	 *                  page on foxelabs.com.
	 *   - ``         — installed, and the user can't activate it.
	 *
	 * @since 3.4.3
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function wporg_items(): array {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$descriptions = array(
			'login-history' => __( 'Keep a log of every sign-in, sign-out and forced logout, with the device, IP address and why each session ended. Free on WordPress.org.', 'loggedin' ),
		);

		$items = array();

		foreach ( self::WPORG_ADDONS as $id => $addon ) {
			// The active list can name a plugin whose files were deleted.
			$installed = file_exists( WP_PLUGIN_DIR . '/' . $addon['file'] );
			$active    = $installed && is_plugin_active( $addon['file'] );

			if ( $active ) {
				$action     = 'open';
				$action_url = '';
			} elseif ( $installed ) {
				$action     = current_user_can( 'activate_plugin', $addon['file'] ) ? 'activate' : '';
				$action_url = 'activate' === $action
					// Not wp_nonce_url(): it escapes `&` for HTML, and this goes over REST.
					? add_query_arg(
						array(
							'action'   => 'activate',
							'plugin'   => rawurlencode( $addon['file'] ),
							'_wpnonce' => wp_create_nonce( 'activate-plugin_' . $addon['file'] ),
						),
						self_admin_url( 'plugins.php' )
					)
					: '';
			} elseif ( current_user_can( 'install_plugins' ) ) {
				$action = 'install';
				// Installs this exact plugin; a search ranks others above a new one.
				$action_url = add_query_arg(
					array(
						'action'   => 'install-plugin',
						'plugin'   => $addon['slug'],
						'_wpnonce' => wp_create_nonce( 'install-plugin_' . $addon['slug'] ),
					),
					self_admin_url( 'update.php' )
				);
			} else {
				$action     = 'get';
				$action_url = $addon['homepage'];
			}

			$items[] = array(
				'id'                => $id,
				'title'             => $addon['title'],
				'icon'              => Plugin::url() . $addon['icon'],
				'link'              => $addon['homepage'],
				'description'       => $descriptions[ $id ] ?? '',
				'homepage'          => $addon['homepage'],
				'is_premium'        => false,
				'is_active'         => $active,
				'is_license_active' => false,
				'license_key'       => '',
				'banner'            => '',
				'banner_large'      => '',
				'source'            => 'wordpress.org',
				'is_installed'      => $installed,
				'action'            => $action,
				'action_url'        => $action_url,
				'page'              => $addon['page'],
			);
		}

		return $items;
	}

	/**
	 * Translate a license row's status into a boolean for the UI.
	 *
	 * The SDK uses an `Activation::STATUS_*` constant string for the
	 * status field. `activated` is the only "live" state — anything
	 * else (expired, deactivated, empty) renders as inactive.
	 *
	 * @since 3.0.0
	 *
	 * @param array<string, mixed> $license License row from {@see Addons::get_license_items()}.
	 *
	 * @return bool
	 */
	private function license_is_active( array $license ): bool {
		return isset( $license['status'] ) && 'activated' === $license['status'];
	}
}
