/**
 * What an export card adds when its export starts.
 *
 * The button, the bar, Cancel and the file are sugarcommerce/exports'
 * controls, with a script of their own. Just before they start they fire
 * `sugarcommerce-exports:collect`, bubbling, with `detail.args` to add to;
 * the card hands over its filters and the period at the top of the screen,
 * which the server turns into the export's date range as the screen does.
 */

import { all, on } from '../lib/dom';
import { currentEnd, currentPreset, currentStart } from './location';

/**
 * The event the export controls fire as they start.
 */
export const COLLECT = 'sugarcommerce-exports:collect';

/**
 * What holds one export's fields: a card, or a row of the list layout.
 */
export const EXPORT = '.reports-export-card, .reports-export-row';

/**
 * A field's value, as a form would send it.
 *
 * @param {Element} field An input, select or textarea.
 * @return {string} Its value.
 */
const valueOf = ( field ) => String( field.value ?? '' ).replace( /\r/g, '' );

/**
 * The options chosen in a multiple select.
 *
 * @param {HTMLSelectElement} select The select.
 * @return {string[]} Their values.
 */
const chosen = ( select ) =>
	Array.from( select.options )
		.filter(
			( option ) =>
				option.selected &&
				! option.disabled &&
				! (
					option.parentNode.disabled &&
					option.parentNode.nodeName === 'OPTGROUP'
				)
		)
		.map( valueOf );

/**
 * The filters an export card's fields say, by name without `filter_`.
 *
 * Checkboxes are a list of what is ticked (empty when none is), a multiple
 * select a list of what is chosen, anything else its value when it has one.
 *
 * @param {Element} card The `.reports-export-card`.
 * @return {Object} Filter => value, or filter => list.
 */
export function gatherExportFilters( card ) {
	const filters = {};

	all( '.reports-filter-input', card ).forEach( ( field ) => {
		const name = field.getAttribute( 'name' );

		if ( ! name ) {
			return;
		}

		const key = name.replace( /^filter_/, '' ).replace( /\[]$/, '' );

		if ( field.matches( 'input[type="checkbox"]' ) ) {
			filters[ key ] = filters[ key ] || [];

			if ( field.checked ) {
				filters[ key ].push( valueOf( field ) );
			}
		} else if ( field.matches( 'select[multiple]' ) ) {
			filters[ key ] = chosen( field );
		} else if ( valueOf( field ) ) {
			filters[ key ] = valueOf( field );
		}
	} );

	return filters;
}

/**
 * Add a card's filters and the period to its export as it starts.
 *
 * @param {Document|Element} root           The page.
 * @param {Object}           options        What it needs.
 * @param {string=}          options.preset The report's default preset.
 * @param {Function}         options.href   The address now.
 */
export function bindExports( root, { preset, href } ) {
	on( root, COLLECT, EXPORT, ( event, card ) => {
		const args = event.detail && event.detail.args;

		if ( ! args ) {
			return;
		}

		// Read now, not when the page opened: the period can have been
		// changed since without the page being loaded again.
		const address = href();

		args.filters = gatherExportFilters( card );
		args.date_preset = currentPreset( address, preset );
		args.date_start = currentStart( address );
		args.date_end = currentEnd( address );
	} );
}

/**
 * How many of an export's filters are set: a value, or a list with
 * anything in it.
 *
 * @param {Element} row The export's card or row.
 * @return {number} How many.
 */
export function countSet( row ) {
	return Object.values( gatherExportFilters( row ) ).filter( ( value ) =>
		Array.isArray( value ) ? value.length > 0 : value !== ''
	).length;
}

/**
 * Keep each row's "Options" saying how many of its filters are set, so a
 * file narrowed behind a closed disclosure says so.
 *
 * @param {Document|Element} root The page.
 */
export function bindExportOptions( root ) {
	const update = ( event, row ) => {
		const count = row.querySelector( '.reports-export-options-count' );

		if ( ! count ) {
			return;
		}

		const set = countSet( row );

		count.textContent = String( set );
		count.hidden = set === 0;
	};

	on( root, 'change', '.reports-export-row', update );
	on( root, 'input', '.reports-export-row', update );
}
