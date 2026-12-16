/**
 * The "New" badge on the Add-ons sidebar item.
 *
 * PHP names the newest add-on in `boot.newAddon` for users who can
 * install plugins. The badge stays until a release removes it.
 */

/**
 * WordPress dependencies
 */
import { __, sprintf } from '@wordpress/i18n';

/**
 * Badges by page id, for the sidebar.
 *
 * @param {string} name The newest add-on's name, or '' when there is nothing new.
 * @return {Object} `{ addons: { count, label } }`, or an empty object.
 */
export default function newAddonBadges( name ) {
	if ( ! name ) {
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
