/**
 * The filter bar's searchable controls are as wide as what they say: the
 * stylesheet asks for it with `field-sizing`, and a browser without that is
 * given a `size` from the text or the placeholder, kept up as it changes.
 */

import { afterEach, describe, expect, test } from 'vitest';

import { sizeFilters } from '../../assets/js/reports/filters';

afterEach( () => {
	document.body.innerHTML = '';
} );

/**
 * A bar with a currency control and a product control.
 *
 * @return {HTMLInputElement[]} The two inputs.
 */
function bar() {
	document.body.innerHTML =
		'<div class="reports-controls-bar">' +
		'<div class="field-kit__combobox"><input class="field-kit__combobox-input" placeholder="GBP — British Pound (£)"></div>' +
		'<div class="field-kit__combobox"><input class="field-kit__combobox-input" placeholder="All products" value="Cinematic Bass Loops Vol. 2"></div>' +
		'</div>' +
		'<input class="field-kit__combobox-input outside" placeholder="Somewhere else">';

	return Array.from( document.querySelectorAll( 'input' ) );
}

describe( 'a filter bar control', () => {
	test( 'is sized to the longer of its text and its placeholder', () => {
		const [ currency, product, outside ] = bar();

		sizeFilters( document, () => false );

		expect( currency.size ).toBe( 'GBP — British Pound (£)'.length );
		expect( product.size ).toBe( 'Cinematic Bass Loops Vol. 2'.length );
		expect( outside.size ).toBe( 20 );
	} );

	test( 'follows what is typed into it', () => {
		const [ , product ] = bar();

		sizeFilters( document, () => false );

		product.value = 'Cinematic Bass Loops Vol. 2, the deluxe edition';
		product.dispatchEvent( new Event( 'input', { bubbles: true } ) );

		expect( product.size ).toBe(
			'Cinematic Bass Loops Vol. 2, the deluxe edition'.length
		);
	} );

	test( 'is left to the stylesheet where it can size it', () => {
		const [ currency ] = bar();

		sizeFilters( document, () => true );

		expect( currency.size ).toBe( 20 );
	} );
} );
