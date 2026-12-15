/**
 * Selectors for the addons store.
 */

/**
 * Return the cached catalogue items.
 *
 * The first invocation triggers the `getItems` resolver, which
 * fetches the catalogue from the REST API and dispatches `setItems`.
 * Subsequent reads return the cached array.
 *
 * @param {Object} state Store state.
 * @return {Array} Catalogue rows.
 */
export function getItems( state ) {
	return state.items;
}

/**
 * Did the last fetch get the paid add-ons from the licensing backend?
 *
 * The free WordPress.org add-ons are listed either way.
 *
 * @param {Object} state Store state.
 * @return {boolean} Whether the paid add-ons loaded.
 */
export function isPremiumLoaded( state ) {
	return state.premiumLoaded;
}

/**
 * Is a user-triggered refresh currently in flight?
 *
 * @param {Object} state Store state.
 * @return {boolean} Refreshing.
 */
export function isRefreshing( state ) {
	return state.isRefreshing;
}
