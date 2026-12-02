/**
 * CSV exports: the filters a card's fields say, and what the card adds to
 * its export as the exports library's controls start it.
 */

import { afterEach, beforeEach, describe, expect, test, vi } from 'vitest';

import { COLLECT, gatherExportFilters } from '../../assets/js/reports/exports';
import { cleanup, layout, startReport } from './support/page';

beforeEach( () => {
	layout();
	vi.useFakeTimers();
} );

afterEach( () => {
	cleanup();
	vi.useRealTimers();
} );

const $ = ( selector ) => document.querySelector( selector );

describe( "a card's filters", () => {
	test( 'by name without filter_, each kind as a form sends it', () => {
		document.body.innerHTML = `<div class="reports-export-card">
			<input class="reports-filter-input" type="checkbox" name="filter_gateway[]" value="stripe" checked>
			<input class="reports-filter-input" type="checkbox" name="filter_gateway[]" value="paypal">
			<input class="reports-filter-input" type="checkbox" name="filter_none[]" value="x">
			<select class="reports-filter-input" name="filter_status[]" multiple>
				<option value="a" selected>A</option><option value="b">B</option><option value="c" selected disabled>C</option>
				<optgroup disabled><option value="d" selected>D</option></optgroup><option selected> E  e </option>
			</select>
			<select class="reports-filter-input" name="filter_empty" multiple><option value="z">Z</option></select>
			<select class="reports-filter-input" name="country"><option value="GB" selected>UK</option></select>
			<input class="reports-filter-input" type="text" name="filter_q" value="">
			<input class="reports-filter-input" type="text" name="filter_min" value="5">
			<textarea class="reports-filter-input" name="filter_note">a\r\nb</textarea>
			<input class="reports-filter-input" type="text" value="no name">
			<input type="text" name="filter_not_a_filter" value="x">
		</div>`;

		expect( gatherExportFilters( $( '.reports-export-card' ) ) ).toEqual( {
			gateway: [ 'stripe' ],
			none: [],
			status: [ 'a', 'E e' ],
			empty: [],
			country: 'GB',
			min: '5',
			note: 'a\nb',
		} );
	} );

	test( 'no card, no filters', () => {
		expect( gatherExportFilters( null ) ).toEqual( {} );
	} );
} );

describe( 'an export starting', () => {
	const href =
		'https://example.test/wp-admin/admin.php?page=reports&tab=exports&date_preset=custom&date_start=2026-01-01&date_end=2026-01-31';

	/**
	 * Fire the controls' collect event, as they do just before they start.
	 *
	 * @return {Object} What the card added.
	 */
	const collect = () => {
		const detail = { export: 'sales-orders', args: {} };

		$( '.sugarcommerce-exports' ).dispatchEvent(
			new window.CustomEvent( COLLECT, { bubbles: true, detail } )
		);

		return detail.args;
	};

	test( 'the card adds its filters and the period at the top', () => {
		startReport( { href } );

		expect( collect() ).toEqual( {
			filters: { status: 'complete' },
			date_preset: 'custom',
			date_start: '2026-01-01',
			date_end: '2026-01-31',
		} );
	} );

	test( "with no period in the address, the report's own", () => {
		startReport( {
			href: 'https://example.test/wp-admin/admin.php?page=reports',
		} );

		expect( collect() ).toMatchObject( { date_preset: 'last_30' } );
	} );
} );
