/**
 * Maps, rings, trends and short tile figures: drawn by the server, put in
 * place and given tooltips here.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';

import {
	updateComponents,
	updateTile,
} from '../../assets/js/reports/components';
import {
	bindMapLinks,
	drawMaps,
	filterUrl,
	forgetMaps,
	loadMap,
	shadeMap,
} from '../../assets/js/reports/map';
import {
	bindTips,
	createTooltip,
	lightRing,
} from '../../assets/js/reports/tooltip';
import { ARROWS } from './support/page';

const SVG =
	'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><path data-code="GB" data-name="United Kingdom" d="M0,0L1,1Z"/><path data-code="FR" data-name="France" d="M2,2L3,3Z"/><path data-name="Somaliland" d="M4,4Z"/><script>window.ran = true</script></svg>';

/**
 * A map as Map::body() draws one.
 *
 * @param {string} filter The filter a country narrows to.
 * @return {Element} The `.reports-map`.
 */
function map( filter = 'country' ) {
	const shades = JSON.stringify( {
		GB: [ 5, 'United Kingdom\n£107,105.34 · 2,117 orders' ],
	} ).replace( /"/g, '&quot;' );

	document.body.innerHTML = `<div class="reports-drawn-wrapper" data-component-id="where"><div class="reports-drawn"><div class="reports-map" data-map-src="/map.svg" data-map-filter="${ filter }" data-map-shades="${ shades }" data-map-none="No orders"><div class="reports-map-canvas"></div></div></div></div>`;

	return document.querySelector( '.reports-map' );
}

afterEach( () => {
	document.body.innerHTML = '';
	forgetMaps();
	delete window.ran;
} );

describe( 'a map', () => {
	test( 'is fetched once, drawn, and shaded as the server said', async () => {
		const element = map();
		const load = vi.fn( () => Promise.resolve( SVG ) );

		await drawMaps( document, load );
		await drawMaps( document, load );

		expect( load ).toHaveBeenCalledTimes( 1 );
		expect( load ).toHaveBeenCalledWith( '/map.svg' );

		const gb = element.querySelector( 'path[data-code="GB"]' );
		const fr = element.querySelector( 'path[data-code="FR"]' );

		expect( gb.getAttribute( 'data-step' ) ).toBe( '5' );
		expect( gb.getAttribute( 'data-tip' ) ).toBe(
			'United Kingdom\n£107,105.34 · 2,117 orders'
		);
		expect( gb.classList.contains( 'is-link' ) ).toBe( true );

		// Nothing there: grey, its own name and the words for nothing.
		expect( fr.hasAttribute( 'data-step' ) ).toBe( false );
		expect( fr.getAttribute( 'data-tip' ) ).toBe( 'France\nNo orders' );
		expect( fr.classList.contains( 'is-link' ) ).toBe( false );

		// A drawing, nothing else: no script of it runs.
		expect( element.querySelector( 'script' ) ).toBe( null );
		expect( window.ran ).toBe( undefined );
	} );

	test( 'a map with no filter shades but links nowhere', () => {
		const element = map( '' );

		element.querySelector( '.reports-map-canvas' ).innerHTML = SVG;
		shadeMap( element );

		expect(
			element
				.querySelector( 'path[data-code="GB"]' )
				.classList.contains( 'is-link' )
		).toBe( false );
	} );

	test( 'a drawing that could not be had leaves the card as it was', async () => {
		const element = map();

		await drawMaps( document, () => Promise.reject( new Error( 'x' ) ) );

		expect( element.querySelector( 'svg' ) ).toBe( null );
		expect( await loadMap( '/map.svg', () => '' ) ).toBe( '' );
	} );

	test( 'pressing a country narrows the report to it', async () => {
		const element = map();
		const navigate = vi.fn();

		await drawMaps( document, () => Promise.resolve( SVG ) );
		bindMapLinks( document, {
			href: () =>
				'https://example.test/wp-admin/admin.php?page=reports&tab=overview&filter_country=US',
			navigate,
		} );

		element
			.querySelector( 'path[data-code="FR"]' )
			.dispatchEvent(
				new window.MouseEvent( 'click', { bubbles: true } )
			);
		expect( navigate ).not.toHaveBeenCalled();

		element
			.querySelector( 'path[data-code="GB"]' )
			.dispatchEvent(
				new window.MouseEvent( 'click', { bubbles: true } )
			);
		expect( navigate ).toHaveBeenCalledWith(
			'https://example.test/wp-admin/admin.php?page=reports&tab=overview&filter_country=GB'
		);
	} );

	test( 'the address keeps everything else', () => {
		expect(
			filterUrl(
				'https://example.test/wp-admin/admin.php?page=r&date_preset=last_7',
				'country',
				'JP'
			)
		).toBe(
			'https://example.test/wp-admin/admin.php?page=r&date_preset=last_7&filter_country=JP'
		);
	} );

	test( 'a refresh puts the new drawing in and the map back', async () => {
		map();

		const load = vi.fn( () => Promise.resolve( SVG ) );
		const drawn = vi.fn( () => drawMaps( document, load ) );

		document.addEventListener( 'reports:drawn', drawn );

		updateComponents(
			document,
			{
				where: {
					type: 'map',
					html: '<div class="reports-map" data-map-src="/map.svg" data-map-filter="" data-map-shades="{}"><div class="reports-map-canvas"></div></div><p class="reports-map-figures">2 countries</p>',
				},
			},
			{ icons: ARROWS, chart: vi.fn(), table: vi.fn() }
		);

		document.removeEventListener( 'reports:drawn', drawn );

		expect( drawn ).toHaveBeenCalledTimes( 1 );
		expect(
			document.querySelector( '.reports-map-figures' ).textContent
		).toBe( '2 countries' );

		await drawn.mock.results[ 0 ].value;

		expect( document.querySelector( '.reports-map svg' ) ).not.toBe( null );
	} );
} );

describe( 'the tooltip', () => {
	test( 'shows what is under the pointer, value first, as text', () => {
		document.body.innerHTML =
			'<div id="r"><span class="tipped" data-tip="&lt;b&gt;Japan&lt;/b&gt;&#10;¥1,000"></span><span class="plain"></span></div>';

		const tooltip = createTooltip( document );
		const root = document.getElementById( 'r' );

		bindTips( root, tooltip );

		document.querySelector( '.tipped' ).dispatchEvent(
			new window.MouseEvent( 'pointermove', {
				bubbles: true,
				clientX: 40,
				clientY: 80,
			} )
		);

		expect( tooltip.element.hidden ).toBe( false );
		expect(
			tooltip.element.querySelector( '.reports-tooltip-value' )
				.textContent
		).toBe( '¥1,000' );
		expect(
			tooltip.element.querySelector( '.reports-tooltip-label' )
				.textContent
		).toBe( '<b>Japan</b>' );
		expect( tooltip.element.querySelector( 'b' ) ).toBe( null );

		document
			.querySelector( '.plain' )
			.dispatchEvent(
				new window.MouseEvent( 'pointermove', { bubbles: true } )
			);

		expect( tooltip.element.hidden ).toBe( true );
	} );

	test( 'a trend point puts a dot on the line where its bucket is', () => {
		document.body.innerHTML =
			'<div id="r"><div class="reports-tile-trend"><svg><rect class="reports-trend-hit" data-x="50" data-y="10.7" data-tip="9–15 Nov&#10;£98.00"></rect></svg><span class="reports-trend-dot" hidden></span></div></div>';

		const root = document.getElementById( 'r' );
		const dot = root.querySelector( '.reports-trend-dot' );

		bindTips( root, createTooltip( document ) );
		root.querySelector( 'rect' ).dispatchEvent(
			new window.MouseEvent( 'pointermove', { bubbles: true } )
		);

		expect( dot.hidden ).toBe( false );
		expect( dot.style.left ).toBe( '50%' );
		expect( dot.style.top ).toBe( '10.7%' );

		root.dispatchEvent( new window.MouseEvent( 'pointerleave' ) );
		expect( dot.hidden ).toBe( true );
	} );

	test( 'a ring lights a part and its legend row together', () => {
		document.body.innerHTML =
			'<div id="r"><div class="reports-ring"><svg><circle class="reports-ring-part" data-index="0" data-tip="New&#10;3"></circle><circle class="reports-ring-part" data-index="1"></circle></svg><ul><li class="reports-ring-row" data-index="0"></li><li class="reports-ring-row" data-index="1"><span class="x"></span></li></ul></div></div>';

		const root = document.getElementById( 'r' );
		const ring = root.querySelector( '.reports-ring' );

		bindTips( root, createTooltip( document ) );
		root.querySelector( '.x' ).dispatchEvent(
			new window.MouseEvent( 'pointermove', { bubbles: true } )
		);

		expect( ring.classList.contains( 'has-active' ) ).toBe( true );
		expect(
			[ ...ring.querySelectorAll( '.is-active' ) ].map( ( part ) =>
				part.getAttribute( 'data-index' )
			)
		).toEqual( [ '1', '1' ] );

		lightRing( ring, null );
		expect( ring.querySelector( '.is-active' ) ).toBe( null );
	} );

	test( 'a share bar lights a segment and its legend row together', () => {
		document.body.innerHTML =
			'<div id="r"><div class="reports-share"><div class="reports-share-bar"><span class="reports-share-part" data-index="0" data-tip="Stripe&#10;£75.00 · 75.0%"></span><span class="reports-share-part" data-index="1"></span></div><ul><li class="reports-ring-row" data-index="0"></li><li class="reports-ring-row" data-index="1"></li></ul></div></div>';

		const root = document.getElementById( 'r' );
		const share = root.querySelector( '.reports-share' );
		const tooltip = createTooltip( document );

		bindTips( root, tooltip );
		root.querySelector( '.reports-share-part' ).dispatchEvent(
			new window.MouseEvent( 'pointermove', { bubbles: true } )
		);

		expect( share.classList.contains( 'has-active' ) ).toBe( true );
		expect(
			[ ...share.querySelectorAll( '.is-active' ) ].map( ( part ) =>
				part.getAttribute( 'data-index' )
			)
		).toEqual( [ '0', '0' ] );
		expect( tooltip.element.textContent ).toContain( '75.0%' );
	} );
} );

describe( 'a short tile figure', () => {
	test( 'keeps the exact one as its tooltip and for a screen reader', () => {
		document.body.innerHTML =
			'<div class="reports-tile" data-component-id="t"><div class="reports-tile-value">£1</div><div class="reports-tile-change"></div></div>';

		const tile = document.querySelector( '.reports-tile' );
		const figure = tile.querySelector( '.reports-tile-value' );

		updateTile(
			tile,
			{
				value: 66700735,
				formatted_value: '£667k',
				exact_value: '£667,007.35',
				trend_html: '<div class="reports-tile-trend"><svg></svg></div>',
			},
			ARROWS
		);

		expect( figure.getAttribute( 'title' ) ).toBe( '£667,007.35' );
		expect(
			figure.querySelector( '[aria-hidden="true"]' ).textContent
		).toBe( '£667k' );
		expect(
			figure.querySelector( '.screen-reader-text' ).textContent
		).toBe( '£667,007.35' );
		expect( figure.nextElementSibling.className ).toBe(
			'reports-tile-trend'
		);

		// A small figure, and a period with no shape: plain, and gone.
		updateTile(
			tile,
			{ value: 4900, formatted_value: '£49.00', trend_html: '' },
			ARROWS
		);

		expect( figure.textContent ).toBe( '£49.00' );
		expect( figure.hasAttribute( 'title' ) ).toBe( false );
		expect( tile.querySelector( '.reports-tile-trend' ) ).toBe( null );
	} );
} );
