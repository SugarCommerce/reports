/**
 * Filters apply themselves.
 *
 * Choosing a country and then having to press a button to mean it is one
 * step more than the choice needed. A form with a field somebody types into
 * still waits for Enter, so it keeps its button; the others are marked
 * `reports-filter-form--auto`, which hides it.
 */

import { all, isShown, on } from '../lib/dom';

const CHOICES =
	'.reports-filter-form select, .reports-filter-form input[type="checkbox"], .reports-filter-form input[type="radio"], .reports-filter-form input[type="date"]';

/**
 * Mark the forms that have nothing to type into.
 *
 * A combobox has a text input too, but it is the face of a select: what it
 * changes is the select, which is heard.
 *
 * @param {Document|Element} root The page.
 */
export function markAutoForms( root ) {
	all( '.reports-filter-form', root ).forEach( ( form ) => {
		const typed = all(
			'input[type="text"], input[type="search"], input[type="number"]',
			form
		).filter(
			( input ) =>
				! input.matches( '.field-kit__combobox input' ) &&
				isShown( input )
		);

		if ( ! typed.length ) {
			form.classList.add( 'reports-filter-form--auto' );
		}
	} );
}

/**
 * Submit a filter form as soon as one of its choices changes.
 *
 * @param {Document|Element} root The page.
 */
export function bindFilters( root ) {
	on( root, 'change', CHOICES, ( event, field ) => {
		const form = field.closest( 'form' );

		if ( ! form ) {
			return;
		}

		form.classList.add( 'reports-filter-form--busy' );

		if ( typeof form.requestSubmit === 'function' ) {
			form.requestSubmit();
		} else {
			form.submit();
		}
	} );
}

/**
 * Size each searchable control in the filter bar to what it says, for a
 * browser without `field-sizing`.
 *
 * The stylesheet asks for the input to be as wide as its text or its
 * placeholder; where that is not understood the input falls back to its
 * `size`, so that is set to the longer of the two, in characters, and set
 * again as the text changes. The cap and the floor are the stylesheet's.
 *
 * @param {Document|Element} root     The page.
 * @param {Function=}        supports CSS.supports, or a stand-in.
 */
export function sizeFilters( root, supports ) {
	const test =
		supports ||
		( window.CSS && window.CSS.supports
			? window.CSS.supports.bind( window.CSS )
			: () => false );

	if ( test( 'field-sizing', 'content' ) ) {
		return;
	}

	const size = ( input ) => {
		input.size = Math.max(
			1,
			String( input.value || '' ).length,
			String( input.placeholder || '' ).length
		);
	};

	const inputs = () =>
		all( '.reports-controls-bar .field-kit__combobox-input', root );

	// The kit builds its controls when the page is ready, and this may run
	// first: once now and once after.
	inputs().forEach( size );
	window.setTimeout( () => inputs().forEach( size ), 0 );

	on(
		root,
		'input',
		'.reports-controls-bar .field-kit__combobox-input',
		( event, input ) => size( input )
	);
}
