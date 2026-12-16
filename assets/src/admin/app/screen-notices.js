/**
 * Loggedin's own notices, drawn inside the screen with the kit's Notice.
 *
 * PHP adds them to the `notices` script var (`loggedin_admin_script_vars`)
 * instead of printing WordPress admin notices, which sit above the screen.
 * Each action is a link: answering a notice reloads the page. A notice
 * that sets `dismissible` gets a Dismiss button: it hides at once, and
 * the server keeps it hidden for this user.
 */

/**
 * WordPress dependencies
 */
import apiFetch from '@wordpress/api-fetch';
import { useState } from '@wordpress/element';

/**
 * Internal dependencies
 */
import { Button, Notice } from '../ui';

/**
 * The notices above every page.
 *
 * @param {Object}        props         Props.
 * @param {Array<Object>} props.notices Notices from PHP: `id`, `tone`, `title`, and optionally `text`, `items`, `actions` (`label`, `href`, `primary`) and `dismissible`.
 * @return {Element|null} Notices.
 */
export default function ScreenNotices( { notices } ) {
	const [ dismissed, setDismissed ] = useState( [] );
	const shown = ( notices || [] ).filter(
		( notice ) => ! dismissed.includes( notice.id )
	);

	if ( ! shown.length ) {
		return null;
	}

	const dismiss = ( id ) => {
		setDismissed( ( ids ) => [ ...ids, id ] );

		// If this fails, the notice shows again on the next visit: harmless.
		apiFetch( {
			path: `/loggedin/v1/notices/${ encodeURIComponent( id ) }/dismiss`,
			method: 'POST',
		} ).catch( () => {} );
	};

	return shown.map(
		( { id, tone, title, text, items, actions, dismissible } ) => (
			<Notice
				key={ id }
				tone={ tone }
				title={ title }
				onDismiss={ dismissible ? () => dismiss( id ) : undefined }
				actions={
					actions?.length
						? actions.map( ( action ) => (
								<Button
									key={ action.href }
									variant={
										action.primary ? 'primary' : 'secondary'
									}
									size="compact"
									href={ action.href }
								>
									{ action.label }
								</Button>
						  ) )
						: null
				}
			>
				{ text }
				{ items?.length > 0 && (
					<ul className="loggedin-notice__list">
						{ items.map( ( item ) => (
							<li key={ item }>{ item }</li>
						) ) }
					</ul>
				) }
			</Notice>
		)
	);
}
