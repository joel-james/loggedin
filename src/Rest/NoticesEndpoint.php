<?php
/**
 * Notices REST controller.
 *
 *   POST /loggedin/v1/notices/{id}/dismiss — the current user dismissed a notice.
 *
 * @since 3.4.5
 * @package FoxeLabs\Loggedin\Rest
 */

declare( strict_types = 1 );

namespace FoxeLabs\Loggedin\Rest;

use FoxeLabs\Loggedin\Admin\Notices;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'WPINC' ) || die;

/**
 * Dismisses notices on Loggedin's screen.
 *
 * @since 3.4.5
 */
final class NoticesEndpoint extends Endpoint {

	/**
	 * Dismissed notices store.
	 *
	 * @since 3.4.5
	 *
	 * @var Notices
	 */
	private Notices $notices;

	/**
	 * Set up the dependencies.
	 *
	 * @since 3.4.5
	 *
	 * @param Notices $notices Dismissed notices store.
	 */
	public function __construct( Notices $notices ) {
		$this->notices = $notices;
	}

	/**
	 * Register the notices route.
	 *
	 * @since 3.4.5
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/notices/(?P<id>[a-z0-9_-]+)/dismiss',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'dismiss' ),
					'permission_callback' => array( $this, 'permission_check' ),
				),
			)
		);
	}

	/**
	 * POST /notices/{id}/dismiss — hide a notice from the current user for good.
	 *
	 * @since 3.4.5
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response
	 */
	public function dismiss( WP_REST_Request $request ): WP_REST_Response {
		$this->notices->dismiss( get_current_user_id(), (string) $request['id'] );

		return new WP_REST_Response( array( 'dismissed' => true ), 200 );
	}
}
