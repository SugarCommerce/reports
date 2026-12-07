/**
 * Components drawn again from a refresh.
 *
 * Icons arrive drawn: a refreshed tile shows the arrow PHP drew into the
 * settings, and a row that names an icon shows the SVG the server sent, so
 * the script holds no idea of its own of what an icon looks like.
 */

import { afterEach, describe, expect, test, vi } from 'vitest';

import {
	followShares,
	rowIcon,
	updateBreakdown,
	updateComponents,
	updateProgress,
	updateStatList,
	updateTile,
} from '../../assets/js/reports/components';
import { ARROWS } from './support/page';

afterEach( () => {
	document.body.innerHTML = '';
} );

/**
 * A tile as TileRenderer draws one.
 *
 * @return {Element} The tile.
 */
function tile() {
	document.body.innerHTML = `<div class="reports-tile" data-component-id="t"><div class="reports-tile-value">$1</div><div class="reports-tile-change change-down">${ ARROWS.down } 7.2%</div></div>`;

	return document.querySelector( '.reports-tile' );
}

/**
 * The tile's change against the period before.
 *
 * @return {Element|null} The change, or null when there is none.
 */
const change = () => document.querySelector( '.reports-tile-change' );

describe( 'a tile', () => {
	test( 'its figure, formatted when the server formatted it', () => {
		const element = tile();

		updateTile( element, { value: 5, formatted_value: '$5.00' }, ARROWS );
		expect(
			element.querySelector( '.reports-tile-value' ).textContent
		).toBe( '$5.00' );

		updateTile( element, { value: 7 }, ARROWS );
		expect(
			element.querySelector( '.reports-tile-value' ).textContent
		).toBe( '7' );

		updateTile( element, {}, ARROWS );
		expect(
			element.querySelector( '.reports-tile-value' ).textContent
		).toBe( '7' );
		expect( change().textContent ).toContain( '7.2%' );
	} );

	[
		[ 'up', 'up' ],
		[ 'down', 'down' ],
		[ 'neutral', 'neutral' ],
		[ 'sideways', 'neutral' ],
	].forEach( ( [ direction, drawn ] ) => {
		test( `a change going ${ direction }: the config's arrow, then the figure`, () => {
			updateTile(
				tile(),
				{ change: -12.34, change_direction: direction },
				ARROWS
			);

			expect( change().className ).toBe(
				'reports-tile-change change-' + drawn
			);
			expect( change().innerHTML ).toBe( ARROWS[ drawn ] + ' 12.3%' );
		} );
	} );

	// Nothing to compare against is an empty chip, as the page drew it --
	// not "0.0%" -- and a chip that had a figure loses it.
	[
		[ null, null ],
		[ null, 'neutral' ],
		[ 0, null ],
		[ 4.2, '' ],
	].forEach( ( [ value, direction ] ) => {
		test( `a change of ${ value } going ${ direction }: an empty level chip`, () => {
			updateTile(
				tile(),
				{ change: value, change_direction: direction },
				ARROWS
			);

			expect( change().className ).toBe(
				'reports-tile-change change-neutral'
			);
			expect( change().innerHTML ).toBe( '' );
		} );
	} );

	test( 'a level change the server worked out is still said', () => {
		updateTile(
			tile(),
			{ change: 0, change_direction: 'neutral' },
			ARROWS
		);

		expect( change().innerHTML ).toBe( ARROWS.neutral + ' 0.0%' );
	} );

	test( "the server's figure for the change, and its tone", () => {
		updateTile(
			tile(),
			{
				change: 40.25,
				change_direction: 'up',
				formatted_change: '40,3%',
				change_tone: 'bad',
			},
			ARROWS
		);

		expect( change().innerHTML ).toBe( ARROWS.up + ' 40,3%' );
		expect( change().dataset.tone ).toBe( 'bad' );

		// The next refresh says nothing of a tone: the tile is coloured by
		// its direction again.
		updateTile(
			document.querySelector( '.reports-tile' ),
			{ change: 3, change_direction: 'down' },
			ARROWS
		);

		expect( change().dataset.tone ).toBeUndefined();
	} );

	test( 'its muted note, made when the page had none and kept when not sent', () => {
		const element = tile();

		updateTile( element, { note: '2.9% of what was paid' }, ARROWS );

		const note = element.querySelector( '.reports-tile-note' );

		expect( note.textContent ).toBe( '2.9% of what was paid' );
		expect( note.previousElementSibling.className ).toBe(
			'reports-tile-value'
		);

		updateTile( element, { value: 3 }, ARROWS );
		expect( note.textContent ).toBe( '2.9% of what was paid' );

		updateTile( element, { note: '' }, ARROWS );
		expect( element.querySelectorAll( '.reports-tile-note' ) ).toHaveLength(
			1
		);
		expect( note.textContent ).toBe( '' );
	} );

	test( 'its state pill, made on the title row and hidden for none', () => {
		document.body.innerHTML = `<div class="reports-tile" data-component-id="t"><div class="reports-tile-header"><span class="reports-tile-label">Dispute rate</span></div><div class="reports-tile-value">0.2%</div></div>`;

		const element = document.querySelector( '.reports-tile' );

		updateTile(
			element,
			{ state: { label: 'At risk', tone: 'bad' } },
			ARROWS
		);

		const pill = element.querySelector(
			'.reports-tile-header .reports-tile-state'
		);

		expect( pill.textContent ).toBe( 'At risk' );
		expect( pill.dataset.tone ).toBe( 'bad' );
		expect( pill.hidden ).toBe( false );

		updateTile( element, { value: 3 }, ARROWS );
		expect( pill.textContent ).toBe( 'At risk' );

		updateTile( element, { state: null }, ARROWS );
		expect(
			element.querySelectorAll( '.reports-tile-state' )
		).toHaveLength( 1 );
		expect( pill.hidden ).toBe( true );
		expect( pill.dataset.tone ).toBeUndefined();
	} );

	test( 'no arrows handed over: the figure alone', () => {
		updateTile(
			tile(),
			{ change: '3', change_direction: 'up' },
			undefined
		);

		expect( change().innerHTML ).toBe( ' 3.0%' );
	} );
} );

describe( "a row's icon", () => {
	test( 'a thumbnail is a rounded picture of the size the row says, before its icon', () => {
		const [ image ] = rowIcon( {
			thumbnail: 'https://example.test/keys.jpg',
			icon: 'https://example.test/ignored.svg',
			icon_size: 24,
		} );

		expect( image.outerHTML ).toBe(
			'<img class="reports-row-icon reports-row-thumb" src="https://example.test/keys.jpg" width="24" height="24" alt="" loading="lazy" decoding="async">'
		);
	} );

	test( 'an icon is drawn at the size the row says, 16 when it says none', () => {
		expect(
			rowIcon( {
				icon: 'https://example.test/jp.svg',
				icon_size: 24,
			} )[ 0 ].width
		).toBe( 24 );
		expect(
			rowIcon( {
				icon: 'https://example.test/jp.svg',
				icon_size: 'x',
			} )[ 0 ].width
		).toBe( 16 );
	} );

	test( 'a named icon is the markup the server drew', () => {
		const [ svg ] = rowIcon( {
			icon: 'https://example.test/ignored.svg',
			icon_html:
				'  <svg class="sugarcommerce-icon reports-row-icon"></svg> ',
		} );

		expect( svg.outerHTML ).toBe(
			'<svg class="sugarcommerce-icon reports-row-icon"></svg>'
		);
	} );

	test( 'a URL is a picture, built attribute by attribute', () => {
		const [ image ] = rowIcon( {
			icon: 'https://example.test/jp.svg" onerror="alert(1)',
			icon_html: '',
		} );

		expect( image.outerHTML ).toBe(
			'<img class="reports-row-icon" src="https://example.test/jp.svg&quot; onerror=&quot;alert(1)" width="16" height="16" alt="" loading="lazy" decoding="async">'
		);
		expect( image.hasAttribute( 'onerror' ) ).toBe( false );
	} );

	test( 'neither is nothing', () => {
		expect( rowIcon( { icon: '', icon_html: '', thumbnail: '' } ) ).toEqual(
			[]
		);
		expect( rowIcon( {} ) ).toEqual( [] );
	} );
} );

describe( 'a breakdown', () => {
	test( 'its footnote goes with its rows', () => {
		document.body.innerHTML =
			'<div id="c"><ul class="reports-breakdown"></ul><p class="reports-breakdown-empty" hidden>None.</p><p class="reports-breakdown-footnote">Counted twice.</p></div>';

		const footnote = document.querySelector(
			'.reports-breakdown-footnote'
		);

		updateBreakdown( document.querySelector( '#c' ), { rows: [] } );

		expect( footnote.hidden ).toBe( true );
		expect(
			document.querySelector( '.reports-breakdown-empty' ).hidden
		).toBe( false );

		updateBreakdown( document.querySelector( '#c' ), {
			rows: [ { label: 'Keys', formatted_value: '1' } ],
		} );

		expect( footnote.hidden ).toBe( false );
	} );

	test( 'its rows, each with its icon, link, bar, share and figure', () => {
		document.body.innerHTML =
			'<div id="c"><ul class="reports-breakdown"><li>old</li></ul><p class="reports-breakdown-empty">None.</p></div>';

		updateBreakdown( document.querySelector( '#c' ), {
			rows: [
				{
					label: 'Japan',
					icon: 'https://example.test/jp.svg',
					url: '/jp?a=1&b=2',
					width: 75.5,
					share: '13.6%',
					formatted_value: '$140.64',
				},
				{ label: '<b>Plain</b>' },
			],
		} );

		const rows = document.querySelectorAll( '.reports-breakdown-row' );

		expect( rows ).toHaveLength( 2 );
		expect( rows[ 0 ].outerHTML ).toBe(
			'<li class="reports-breakdown-row"><span class="reports-breakdown-label"><img class="reports-row-icon" src="https://example.test/jp.svg" width="16" height="16" alt="" loading="lazy" decoding="async"><a href="/jp?a=1&amp;b=2">Japan</a></span><span class="reports-breakdown-track"><span class="reports-breakdown-fill" style="width: 75.5%;"></span></span><span class="reports-breakdown-share" style="--reports-share-at: 75.5%;">13.6%</span><span class="reports-breakdown-value">$140.64</span></li>'
		);
		expect( rows[ 1 ].outerHTML ).toBe(
			'<li class="reports-breakdown-row"><span class="reports-breakdown-label">&lt;b&gt;Plain&lt;/b&gt;</span><span class="reports-breakdown-track"><span class="reports-breakdown-fill" style="width: 0%;"></span></span><span class="reports-breakdown-share" style="--reports-share-at: 0%;"></span><span class="reports-breakdown-value"></span></li>'
		);
		expect(
			document.querySelector( '.reports-breakdown-empty' ).hidden
		).toBe( true );
	} );

	test( 'emptied by a refresh, it says so', () => {
		document.body.innerHTML =
			'<div id="c"><ul class="reports-breakdown"><li>old</li></ul><p class="reports-breakdown-empty" hidden>None.</p></div>';

		updateBreakdown( document.querySelector( '#c' ), { rows: 'nope' } );

		expect(
			document.querySelector( '.reports-breakdown' ).children
		).toHaveLength( 0 );
		expect(
			document.querySelector( '.reports-breakdown-empty' ).hidden
		).toBe( false );
	} );
} );

describe( "a bar's share", () => {
	test( "follows the pointer along the bar, and the bar's end off it", () => {
		document.body.innerHTML =
			'<ol class="reports-breakdown"><li class="reports-breakdown-row"><span class="reports-breakdown-label">A</span><span class="reports-breakdown-track"><span class="reports-breakdown-fill" style="width: 40%;"></span></span><span class="reports-breakdown-share">12%</span></li></ol>';

		const track = document.querySelector( '.reports-breakdown-track' );
		const share = document.querySelector( '.reports-breakdown-share' );

		track.getBoundingClientRect = () => ( { left: 100, width: 200 } );

		const stop = followShares( document.body );
		const point = ( clientX, target ) =>
			target.dispatchEvent(
				new MouseEvent( 'pointermove', { bubbles: true, clientX } )
			);

		point( 150, track );
		expect( share.style.getPropertyValue( '--reports-share-at' ) ).toBe(
			'25.00%'
		);

		point( 20, document.querySelector( '.reports-breakdown-label' ) );
		expect( share.style.getPropertyValue( '--reports-share-at' ) ).toBe(
			'40%'
		);

		stop();
	} );
} );

describe( 'a stat list', () => {
	test( 'its rows: a label, and the icon before the figure', () => {
		document.body.innerHTML =
			'<div id="c"><dl class="reports-stat-list"></dl><p class="reports-empty">None.</p></div>';

		updateStatList( document.querySelector( '#c' ), {
			rows: [
				{
					label: 'Keys',
					icon_html: '<svg class="i"></svg>',
					formatted_value: '$263.67',
				},
				{ label: 'Drums' },
			],
		} );

		expect( document.querySelector( '.reports-stat-list' ).innerHTML ).toBe(
			'<div class="reports-stat-row"><dt>Keys</dt><dd><svg class="i"></svg>$263.67</dd></div><div class="reports-stat-row"><dt>Drums</dt><dd></dd></div>'
		);
		expect( document.querySelector( '.reports-empty' ).hidden ).toBe(
			true
		);
	} );

	test( 'a list that asks puts each icon before its label', () => {
		document.body.innerHTML =
			'<div id="c"><dl class="reports-stat-list"></dl><p class="reports-empty">None.</p></div>';

		updateStatList( document.querySelector( '#c' ), {
			icon_before: 'label',
			rows: [
				{
					label: 'Best day',
					icon_html: '<svg class="i"></svg>',
					formatted_value: 'Tuesday',
				},
				{
					label: 'Best seller',
					thumbnail: 'https://example.test/keys.jpg',
					icon_size: 16,
					formatted_value: 'Keys',
				},
			],
		} );

		expect( document.querySelector( '.reports-stat-list' ).innerHTML ).toBe(
			'<div class="reports-stat-row"><dt><svg class="i"></svg>Best day</dt><dd>Tuesday</dd></div>' +
				'<div class="reports-stat-row"><dt><img class="reports-row-icon reports-row-thumb" src="https://example.test/keys.jpg" width="16" height="16" alt="" loading="lazy" decoding="async">Best seller</dt><dd>Keys</dd></div>'
		);
	} );

	test( 'its footnote goes with its rows', () => {
		document.body.innerHTML =
			'<div id="c"><dl class="reports-stat-list"></dl><p class="reports-empty" hidden>None.</p><p class="reports-breakdown-footnote">Not recorded.</p></div>';

		const footnote = document.querySelector(
			'.reports-breakdown-footnote'
		);

		updateStatList( document.querySelector( '#c' ), { rows: [] } );
		expect( footnote.hidden ).toBe( true );

		updateStatList( document.querySelector( '#c' ), {
			rows: [ { label: 'New', formatted_value: '£10' } ],
		} );
		expect( footnote.hidden ).toBe( false );
	} );

	test( 'emptied by a refresh, it says so', () => {
		document.body.innerHTML =
			'<div id="c"><dl class="reports-stat-list"><div>old</div></dl><p class="reports-empty" hidden>None.</p></div>';

		updateStatList( document.querySelector( '#c' ), { rows: [] } );

		expect( document.querySelector( '.reports-stat-list' ).innerHTML ).toBe(
			''
		);
		expect( document.querySelector( '.reports-empty' ).hidden ).toBe(
			false
		);
	} );
} );

describe( 'a progress bar', () => {
	const bar = () => {
		document.body.innerHTML =
			'<div id="c"><div class="reports-progress-track" aria-valuenow="1"><div class="reports-progress-fill"></div></div><span class="reports-progress-percent"></span><span class="reports-progress-figures"></span></div>';

		return document.querySelector( '#c' );
	};

	test( 'the server’s figures, the bar kept between 0 and 100', () => {
		[
			[ '45.4516', '45.4516%', '45' ],
			[ 140, '100%', '100' ],
			[ -3, '0%', '0' ],
			[ 'x', '0%', '0' ],
		].forEach( ( [ percent, width, now ] ) => {
			const element = bar();

			updateProgress( element, {
				percent,
				formatted_percent: '45%',
				formatted_figures: '$1 of $2',
			} );

			expect(
				element.querySelector( '.reports-progress-fill' ).style.width
			).toBe( width );
			expect(
				element
					.querySelector( '.reports-progress-track' )
					.getAttribute( 'aria-valuenow' )
			).toBe( now );
		} );

		expect(
			document.querySelector( '.reports-progress-percent' ).textContent
		).toBe( '45%' );
		expect(
			document.querySelector( '.reports-progress-figures' ).textContent
		).toBe( '$1 of $2' );

		updateProgress( bar(), { percent: 1 } );
		expect(
			document.querySelector( '.reports-progress-percent' ).textContent
		).toBe( '' );
	} );
} );

describe( 'every component a refresh sent', () => {
	test( 'each drawn by its type, or by what it is on the page', () => {
		document.body.innerHTML = `
			<div class="reports-tile" data-component-id="tile"><div class="reports-tile-value">old</div></div>
			<div class="reports-chart-wrapper" data-component-id="chart"></div>
			<div class="reports-table-wrapper" data-component-id="table"></div>
			<div data-component-id="bar"><div class="reports-progress-fill"></div></div>
			<div data-component-id="list"><ul class="reports-breakdown"></ul></div>
			<div data-component-id="stats"><dl class="reports-stat-list"></dl></div>
			<div data-component-id="html">untouched</div>`;

		const chart = vi.fn();
		const table = vi.fn();

		updateComponents(
			document,
			{
				tile: { value: 1, formatted_value: 'one' },
				chart: { labels: [] },
				table: { rows: [] },
				bar: { type: 'progress', percent: 50 },
				list: { type: 'breakdown', rows: [ { label: 'A' } ] },
				stats: { type: 'stat_list', rows: [ { label: 'B' } ] },
				html: { type: 'html', content: 'changed' },
				missing: { type: 'tile', value: 2 },
			},
			{ icons: ARROWS, chart, table }
		);

		expect(
			document.querySelector( '.reports-tile-value' ).textContent
		).toBe( 'one' );
		expect( chart ).toHaveBeenCalledWith( 'chart', { labels: [] } );
		expect( table ).toHaveBeenCalledWith(
			document.querySelector( '[data-component-id="table"]' ),
			'table',
			{ rows: [] }
		);
		expect(
			document.querySelector(
				'[data-component-id="bar"] .reports-progress-fill'
			).style.width
		).toBe( '50%' );
		expect(
			document.querySelector( '.reports-breakdown' ).textContent
		).toBe( 'A' );
		expect(
			document.querySelector( '.reports-stat-list' ).textContent
		).toBe( 'B' );
		expect(
			document.querySelector( '[data-component-id="html"]' ).textContent
		).toBe( 'untouched' );
	} );

	test( 'a list that hides itself comes and goes with what it has', () => {
		document.body.innerHTML = `
			<div class="reports-drawn-wrapper" data-component-id="ring" hidden><div class="reports-drawn"></div></div>
			<div data-component-id="list"><ul class="reports-breakdown"></ul></div>
			<div data-component-id="kept"><ul class="reports-breakdown"></ul></div>`;

		const draw = ( values ) =>
			updateComponents( document, values, {
				icons: ARROWS,
				chart: vi.fn(),
				table: vi.fn(),
			} );
		const ring = document.querySelector( '[data-component-id="ring"]' );
		const list = document.querySelector( '[data-component-id="list"]' );
		const kept = document.querySelector( '[data-component-id="kept"]' );

		draw( {
			ring: { type: 'ring', html: '<p>drawn</p>', hidden: false },
			list: { type: 'breakdown', rows: [], hidden: true },
			kept: { type: 'breakdown', rows: [] },
		} );

		expect( ring.hidden ).toBe( false );
		expect( ring.textContent ).toBe( 'drawn' );
		expect( list.hidden ).toBe( true );
		expect( kept.hidden ).toBe( false );

		draw( { ring: { type: 'ring', html: '', hidden: true } } );

		expect( ring.hidden ).toBe( true );
	} );

	test( 'a type the server names wins over the element', () => {
		document.body.innerHTML =
			'<div class="reports-chart-wrapper" data-component-id="x"><div class="reports-tile-value">old</div></div>';

		const chart = vi.fn();

		updateComponents(
			document,
			{ x: { type: 'tile', value: 3 } },
			{ icons: ARROWS, chart, table: vi.fn() }
		);

		expect( chart ).not.toHaveBeenCalled();
		expect(
			document.querySelector( '.reports-tile-value' ).textContent
		).toBe( '3' );
	} );

	test( 'an id with a quote in it is looked for, not a broken selector', () => {
		document.body.innerHTML =
			'<div class="reports-tile" data-component-id=\'a"b\'><div class="reports-tile-value">old</div></div>';

		updateComponents(
			document,
			{ 'a"b': { value: 'new' } },
			{ icons: ARROWS, chart: vi.fn(), table: vi.fn() }
		);

		expect(
			document.querySelector( '.reports-tile-value' ).textContent
		).toBe( 'new' );
	} );

	test( 'nothing sent is nothing drawn', () => {
		expect( () =>
			updateComponents( document, [], {
				icons: ARROWS,
				chart: vi.fn(),
				table: vi.fn(),
			} )
		).not.toThrow();
	} );
} );
