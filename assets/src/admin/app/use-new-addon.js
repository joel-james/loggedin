/**
 * The "New" badge on the Add-ons page.
 *
 * PHP names the newest add-on in `boot.newAddon` while the admin hasn't
 * opened the Add-ons page since it was released. Opening the page clears
 * the badge here at once, and on the server for later visits.
 */

/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Badges by page id, for the sidebar.
 *
 * @param {string} name   The newest add-on's name, or '' when there is nothing new.
 * @param {string} pageId The page on screen.
 * @return {Object} `{ addons: { count, label } }`, or an empty object.
 */
export default function useNewAddon( name, pageId ) {
	const [ unseen, setUnseen ] = useState( !! name );

	useEffect( () => {
		if ( ! unseen || 'addons' !== pageId ) {
			return;
		}

		setUnseen( false );

		// If this fails, the badge shows again on the next visit: harmless.
		apiFetch( { path: '/loggedin/v1/addons/seen', method: 'POST' } ).catch(
			() => {}
		);
	}, [ unseen, pageId ] );

	if ( ! unseen ) {
		return {};
	}

	return {
		addons: {
			count: __( 'New', 'loggedin' ),
			label: sprintf(
				/* translators: %s: Add-on name. */
				__( 'New add-on: %s', 'loggedin' ),
				name
			),
		},
	};
}
