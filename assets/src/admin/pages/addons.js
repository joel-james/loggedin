/**
 * More → Add-ons: every add-on, its state, and its license.
 *
 * Data flow: `useAddons` → the `loggedin/addons` store → REST. The first
 * render starts the store's `getItems` resolver, which fetches
 * `/loggedin/v1/addons`.
 */

/**
 * WordPress dependencies
 */
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import {
	AddonCard,
	AddonCardSkeleton,
	Button,
	Icon,
	Modal,
	Notice,
	SectionHead,
	StoreButton,
	TextField,
} from '../ui';
import useAddons from '../hooks/use-addons';

/**
 * Footer for a free add-on from WordPress.org: no license, and the
 * action comes from REST, worked out for the current user.
 *
 * @param {Object}   addon    Catalogue row from REST.
 * @param {Function} navigate Switches to a page of this screen.
 * @param {Function} hrefFor  Address of a page of this screen.
 * @return {{ status: Object, action: ?Element }} Footer parts.
 */
function wporgFooterFor( addon, navigate, hrefFor ) {
	switch ( addon.action ) {
		case 'open':
			return {
				status: { tone: 'on', text: __( 'Active', 'loggedin' ) },
				action: (
					<Button
						variant="tertiary"
						size="compact"
						href={ hrefFor( addon.page ) }
						onClick={ ( event ) => {
							event.preventDefault();
							navigate( addon.page );
						} }
					>
						{ __( 'Open', 'loggedin' ) }
					</Button>
				),
			};

		case 'activate':
			return {
				status: {
					tone: 'warning',
					text: __( 'Installed · not active', 'loggedin' ),
				},
				action: (
					<Button
						variant="primary"
						size="compact"
						href={ addon.action_url }
					>
						{ __( 'Activate', 'loggedin' ) }
					</Button>
				),
			};

		case 'install':
			return {
				status: {
					tone: 'off',
					text: __( 'Not installed', 'loggedin' ),
				},
				action: (
					<Button
						variant="secondary"
						size="compact"
						href={ addon.action_url }
						icon={ <Icon name="download" size={ 16 } /> }
					>
						{ __( 'Install', 'loggedin' ) }
					</Button>
				),
			};

		case 'get':
			return {
				status: {
					tone: 'off',
					text: __( 'Not installed', 'loggedin' ),
				},
				action: (
					<StoreButton
						href={ addon.action_url }
						icon="download"
						variant="secondary"
					>
						{ __( 'Get add-on', 'loggedin' ) }
					</StoreButton>
				),
			};

		default:
			return {
				status: {
					tone: 'warning',
					text: __( 'Installed · not active', 'loggedin' ),
				},
			};
	}
}

/**
 * What an add-on's footer says, and the one action it offers.
 *
 * @param {Object}   addon    Catalogue row from REST.
 * @param {Function} onManage Opens the license modal.
 * @return {{ status: Object, action: ?Element }} Footer parts.
 */
function footerFor( addon, onManage ) {
	if ( addon.is_active && ! addon.is_premium ) {
		return { status: { tone: 'on', text: __( 'Active', 'loggedin' ) } };
	}

	if ( addon.is_active && addon.is_license_active ) {
		return {
			status: { tone: 'on', text: __( 'Active · licensed', 'loggedin' ) },
			action: (
				<Button variant="tertiary" size="compact" onClick={ onManage }>
					{ __( 'Manage license', 'loggedin' ) }
				</Button>
			),
		};
	}

	if ( addon.is_active ) {
		return {
			status: {
				tone: 'warning',
				text: __( 'Installed · no license', 'loggedin' ),
			},
			action: (
				<Button variant="primary" size="compact" onClick={ onManage }>
					{ __( 'Activate license', 'loggedin' ) }
				</Button>
			),
		};
	}

	const href = addon.homepage || addon.link;

	return {
		status: {
			tone: 'off',
			text: __( 'Not installed', 'loggedin' ),
		},
		action: href && (
			<StoreButton href={ href } icon="cart" variant="secondary">
				{ __( 'Get add-on', 'loggedin' ) }
			</StoreButton>
		),
	};
}

/**
 * The coloured labels beside an add-on's name: New for the newest one,
 * then Premium or Free.
 *
 * @param {Object} addon Catalogue row from REST.
 * @return {Array} Tags for AddonCard.
 */
function tagsFor( addon ) {
	const tags = [];

	if ( addon.is_new ) {
		tags.push( { tone: 'new', text: __( 'New', 'loggedin' ) } );
	}

	tags.push(
		addon.is_premium
			? { tone: 'premium', text: __( 'Premium', 'loggedin' ) }
			: { tone: 'free', text: __( 'Free', 'loggedin' ) }
	);

	return tags;
}

/**
 * The license key modal for one add-on.
 *
 * @param {Object}   props              Props.
 * @param {Object}   props.addon        Catalogue row.
 * @param {Function} props.onActivate   `(id, key) => Promise<{ success, error? }>`.
 * @param {Function} props.onDeactivate `(id) => Promise<{ success, error? }>`.
 * @param {Function} props.onClose      Closes the modal.
 * @return {Element} Modal.
 */
function LicenseModal( { addon, onActivate, onDeactivate, onClose } ) {
	const [ key, setKey ] = useState( addon.license_key || '' );
	const [ working, setWorking ] = useState( false );
	const [ error, setError ] = useState( '' );
	const active = addon.is_license_active;

	// Follow the stored key when the row changes, e.g. after activation.
	useEffect( () => {
		setKey( addon.license_key || '' );
	}, [ addon.license_key ] );

	const submit = async ( event ) => {
		event.preventDefault();

		if ( working ) {
			return;
		}

		if ( ! active && ! key.trim() ) {
			setError(
				__(
					'Enter the license key from your purchase email.',
					'loggedin'
				)
			);
			return;
		}

		setWorking( true );
		setError( '' );

		const result = active
			? await onDeactivate( addon.id )
			: await onActivate( addon.id, key.trim() );

		setWorking( false );

		if ( result?.success ) {
			onClose();
			return;
		}

		setError(
			result?.error ||
				__( 'Something went wrong. Try again.', 'loggedin' )
		);
	};

	return (
		<Modal
			className="loggedin-modal"
			title={ sprintf(
				/* translators: %s: Add-on name. */
				__( '%s license', 'loggedin' ),
				addon.title || ''
			) }
			size="medium"
			onRequestClose={ onClose }
		>
			<form className="loggedin-modal__body" onSubmit={ submit }>
				{ error && (
					<Notice
						tone="error"
						title={ __(
							'The license was not changed',
							'loggedin'
						) }
					>
						{ error }
					</Notice>
				) }
				{ active ? (
					<p>
						{ __(
							'This site is licensed. Deactivate the license to move it to another site.',
							'loggedin'
						) }
					</p>
				) : (
					<TextField
						label={ __( 'License key', 'loggedin' ) }
						value={ key }
						onChange={ setKey }
					/>
				) }
				<div className="loggedin-modal__actions">
					<Button
						variant="tertiary"
						onClick={ onClose }
						disabled={ working }
					>
						{ __( 'Cancel', 'loggedin' ) }
					</Button>
					<Button
						type="submit"
						variant={ active ? 'secondary' : 'primary' }
						isDestructive={ active }
						isBusy={ working }
						aria-disabled={ working }
					>
						{ active
							? __( 'Deactivate license', 'loggedin' )
							: __( 'Activate license', 'loggedin' ) }
					</Button>
				</div>
			</form>
		</Modal>
	);
}

/**
 * The Add-ons page.
 *
 * @param {Object}   props          Page props.
 * @param {Function} props.navigate Switches to another page.
 * @param {Function} props.hrefFor  Address of a page.
 * @return {Element} Page content.
 */
export function AddonsPage( { navigate, hrefFor } ) {
	const {
		items,
		isLoading,
		isRefreshing,
		premiumLoaded,
		refresh,
		activateLicense,
		deactivateLicense,
	} = useAddons();

	// The row is looked up again on each render, so the modal follows
	// a license change without being reopened.
	const [ managing, setManaging ] = useState( null );
	const addon = items.find(
		( item ) => Number( item.id ) === Number( managing )
	);

	return (
		<>
			<SectionHead
				title={ __( 'Add-ons', 'loggedin' ) }
				action={
					<Button
						variant="tertiary"
						size="compact"
						icon={ <Icon name="refresh" size={ 16 } /> }
						isBusy={ isRefreshing }
						aria-disabled={ isRefreshing }
						onClick={ () => ! isRefreshing && refresh() }
					>
						{ isRefreshing
							? __( 'Refreshing…', 'loggedin' )
							: __( 'Refresh list', 'loggedin' ) }
					</Button>
				}
			/>
			{ isLoading && (
				<div className="loggedin-addons" aria-busy="true">
					<p className="screen-reader-text" role="status">
						{ __( 'Loading add-ons…', 'loggedin' ) }
					</p>
					{ [ 1, 2, 3, 4 ].map( ( n ) => (
						<AddonCardSkeleton key={ n } />
					) ) }
				</div>
			) }
			{ ! isLoading && ! items.length && (
				<Notice
					tone="info"
					title={ __( 'No add-ons to show', 'loggedin' ) }
				>
					{ __(
						'The list could not be loaded. Refresh it, or try again later.',
						'loggedin'
					) }
				</Notice>
			) }
			{ ! isLoading && items.length > 0 && ! premiumLoaded && (
				<Notice
					tone="warning"
					title={ __( 'Paid add-ons not loaded', 'loggedin' ) }
				>
					{ __(
						'The paid add-ons could not be loaded. Refresh the list, or try again later.',
						'loggedin'
					) }
				</Notice>
			) }
			{ ! isLoading && items.length > 0 && (
				<div
					className={ `loggedin-addons${
						isRefreshing ? ' loggedin-addons--refreshing' : ''
					}` }
					aria-busy={ isRefreshing }
				>
					{ items.map( ( item ) => {
						const { status, action } =
							item.source === 'wordpress.org'
								? wporgFooterFor( item, navigate, hrefFor )
								: footerFor( item, () =>
										setManaging( item.id )
								  );

						return (
							<AddonCard
								key={ item.id }
								title={ item.title }
								href={ item.homepage || item.link }
								image={ item.icon }
								description={ item.description }
								status={ status }
								action={ action }
								tags={ tagsFor( item ) }
							/>
						);
					} ) }
				</div>
			) }
			{ addon && (
				<LicenseModal
					addon={ addon }
					onActivate={ activateLicense }
					onDeactivate={ deactivateLicense }
					onClose={ () => setManaging( null ) }
				/>
			) }
		</>
	);
}
