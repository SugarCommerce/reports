/**
 * Stacked bars: one bar cut into parts, rounded only at its outer end, a
 * gap between the parts, a tiny part still seen and a part of nothing
 * not drawn.
 */

import { afterEach, describe, expect, test } from 'vitest';

import {
	cornersOf,
	isStacked,
	STACK,
	styleStack,
} from '../../assets/js/reports/charts/stack';
import {
	chartOptions,
	createCharts,
} from '../../assets/js/reports/charts/charts';
import { translator } from '../../assets/js/lib/text';
import { FakeChart, STRINGS } from './support/page';

const t = translator( STRINGS );

afterEach( () => {
	document.body.innerHTML = '';
	FakeChart.made = [];
} );

/**
 * A stacked bar chart's configuration.
 *
 * @param {number[][]} series  A list of figures for each series.
 * @param {Object=}    options Chart.js options over the stacked axes.
 * @return {Object} The configuration.
 */
function stacked( series, options = {} ) {
	return {
		type: 'bar',
		data: {
			labels: series[ 0 ].map( ( _, at ) => 'Week ' + ( at + 1 ) ),
			datasets: series.map( ( data, at ) => ( {
				type: 'bar',
				label: 'Series ' + at,
				data,
				stack: 'refused',
			} ) ),
		},
		options: {
			scales: { x: { stacked: true }, y: { stacked: true } },
			...options,
		},
	};
}

/**
 * Enough of a Chart.js chart for placeInStack().
 *
 * @param {Object}   config The configuration.
 * @param {number[]} hidden The series hidden with the legend.
 * @return {Object} The chart.
 */
function fakeChart( config, hidden = [] ) {
	const metas = config.data.datasets.map( ( dataset, index ) => ( {
		index,
		type: dataset.type || config.type,
		stack: dataset.stack,
		order: dataset.order || 0,
		vAxisID: config.options.indexAxis === 'y' ? 'x' : 'y',
		iAxisID: config.options.indexAxis === 'y' ? 'y' : 'x',
	} ) );

	return {
		data: config.data,
		options: config.options,
		scales: {
			x: { options: config.options.scales.x || {} },
			y: { options: config.options.scales.y || {} },
		},
		getDatasetMeta: ( index ) => metas[ index ],
		getSortedVisibleDatasetMetas: () =>
			metas
				.filter( ( meta ) => ! hidden.includes( meta.index ) )
				.sort( ( a, b ) => a.order - b.order || a.index - b.index ),
	};
}

/**
 * What a scriptable option resolves to for one part.
 *
 * @param {Object} chart        The chart.
 * @param {string} key          The option.
 * @param {number} datasetIndex The series.
 * @param {number} dataIndex    The bucket.
 * @return {*} The value.
 */
function resolve( chart, key, datasetIndex, dataIndex ) {
	const option = chart.data.datasets[ datasetIndex ][ key ];

	return typeof option === 'function'
		? option( { type: 'data', chart, datasetIndex, dataIndex } )
		: option;
}

describe( 'whether a chart stacks', () => {
	test( 'the value axis says so, or a series names its stack', () => {
		expect( isStacked( stacked( [ [ 1 ] ] ) ) ).toBe( true );
		expect(
			isStacked( {
				type: 'bar',
				data: { datasets: [ { data: [ 1 ] } ] },
				options: {},
			} )
		).toBe( false );
		expect(
			isStacked( {
				type: 'bar',
				data: { datasets: [ { data: [ 1 ], stack: 'a' } ] },
				options: {},
			} )
		).toBe( true );
		expect(
			isStacked( {
				type: 'bar',
				data: { datasets: [ { data: [ 1 ], stack: 'a' } ] },
				options: { scales: { y: { stacked: false } } },
			} )
		).toBe( false );

		// On their side, the value axis is x.
		expect(
			isStacked( {
				type: 'bar',
				data: { datasets: [ { data: [ 1 ] } ] },
				options: { indexAxis: 'y', scales: { x: { stacked: true } } },
			} )
		).toBe( true );
	} );

	test( 'bars standing alone are left as they were', () => {
		const datasets = [ { type: 'bar', data: [ 0, 4 ] } ];

		styleStack( datasets, { type: 'bar', options: {} } );

		expect( datasets[ 0 ] ).toEqual( { type: 'bar', data: [ 0, 4 ] } );
	} );
} );

describe( 'one bar cut into parts', () => {
	test( 'only the outer end is rounded; the joins are square', () => {
		const config = stacked( [
			[ 10, 4 ],
			[ 20, 0 ],
			[ 30, 0 ],
		] );

		styleStack( config.data.datasets, config );

		const chart = fakeChart( config );

		// Week 1: three parts, the top one rounded at the top only.
		expect( resolve( chart, 'borderRadius', 0, 0 ) ).toBe( 0 );
		expect( resolve( chart, 'borderRadius', 1, 0 ) ).toBe( 0 );
		expect( resolve( chart, 'borderRadius', 2, 0 ) ).toEqual( {
			topLeft: STACK.radius,
			topRight: STACK.radius,
			bottomLeft: 0,
			bottomRight: 0,
		} );

		// Week 2: the bottom part is the whole bar, so it is the top too.
		expect( resolve( chart, 'borderRadius', 0, 1 ) ).toEqual(
			cornersOf( 'top', STACK.radius )
		);
	} );

	test( 'a gap under every part that sits on another', () => {
		const config = stacked( [
			[ 10, 4 ],
			[ 20, 0 ],
			[ 30, 0 ],
		] );

		styleStack( config.data.datasets, config );

		const chart = fakeChart( config );

		expect( resolve( chart, 'borderWidth', 0, 0 ) ).toBe( 0 );
		expect( resolve( chart, 'borderWidth', 1, 0 ) ).toEqual( {
			bottom: STACK.gap,
		} );
		expect( resolve( chart, 'borderWidth', 2, 0 ) ).toEqual( {
			bottom: STACK.gap,
		} );
		expect( resolve( chart, 'borderWidth', 0, 1 ) ).toBe( 0 );

		// The gap is the surface showing through, not a stroke.
		expect( config.data.datasets[ 1 ].borderColor ).toBe(
			'rgba(0, 0, 0, 0)'
		);
		expect( config.data.datasets[ 1 ].hoverBorderColor ).toBe(
			'rgba(0, 0, 0, 0)'
		);
		expect( config.data.datasets[ 1 ].borderSkipped ).toBe( false );
	} );

	test( 'a part of nothing is not drawn, and a tiny one is seen', () => {
		const config = stacked( [
			[ 0, 300 ],
			[ 1, '0' ],
		] );

		styleStack( config.data.datasets, config );

		expect( config.data.datasets[ 0 ].data ).toEqual( [ null, 300 ] );
		expect( config.data.datasets[ 1 ].data ).toEqual( [ 1, null ] );
		expect( config.data.datasets[ 1 ].minBarLength ).toBe(
			STACK.min + STACK.gap
		);

		// The part of one is the whole bar in week 1: rounded, no gap.
		const chart = fakeChart( config );

		expect( resolve( chart, 'borderRadius', 1, 0 ) ).toEqual(
			cornersOf( 'top', STACK.radius )
		);
		expect( resolve( chart, 'borderWidth', 1, 0 ) ).toBe( 0 );
	} );

	test( 'hiding the top series rounds the one under it', () => {
		const config = stacked( [ [ 10 ], [ 20 ] ] );

		styleStack( config.data.datasets, config );

		const chart = fakeChart( config, [ 1 ] );

		expect( resolve( chart, 'borderRadius', 0, 0 ) ).toEqual(
			cornersOf( 'top', STACK.radius )
		);
	} );

	test( 'stacks are kept apart, and drawn in `order`', () => {
		const config = stacked( [ [ 10 ], [ 20 ] ] );

		config.data.datasets[ 1 ].stack = 'other';
		styleStack( config.data.datasets, config );

		let chart = fakeChart( config );

		expect( resolve( chart, 'borderRadius', 0, 0 ) ).toEqual(
			cornersOf( 'top', STACK.radius )
		);

		const ordered = stacked( [ [ 10 ], [ 20 ] ] );

		ordered.data.datasets[ 0 ].order = 2;
		styleStack( ordered.data.datasets, ordered );
		chart = fakeChart( ordered );

		// The first series is drawn last, on top.
		expect( resolve( chart, 'borderRadius', 0, 0 ) ).toEqual(
			cornersOf( 'top', STACK.radius )
		);
		expect( resolve( chart, 'borderWidth', 1, 0 ) ).toBe( 0 );
	} );

	test( 'below the line, the end is the bottom', () => {
		const config = stacked( [ [ -10 ], [ -20 ] ] );

		styleStack( config.data.datasets, config );

		const chart = fakeChart( config );

		expect( resolve( chart, 'borderRadius', 1, 0 ) ).toEqual(
			cornersOf( 'bottom', STACK.radius )
		);
		expect( resolve( chart, 'borderWidth', 1, 0 ) ).toEqual( {
			top: STACK.gap,
		} );
	} );

	test( 'on their side, and on a reversed axis (right to left)', () => {
		const config = stacked( [ [ 10 ], [ 20 ] ], {
			indexAxis: 'y',
			scales: { x: { stacked: true }, y: { stacked: true } },
		} );

		styleStack( config.data.datasets, config );

		let chart = fakeChart( config );

		expect( resolve( chart, 'borderRadius', 1, 0 ) ).toEqual(
			cornersOf( 'right', STACK.radius )
		);
		expect( resolve( chart, 'borderWidth', 1, 0 ) ).toEqual( {
			left: STACK.gap,
		} );

		config.options.scales.x.reverse = true;
		chart = fakeChart( config );

		expect( resolve( chart, 'borderRadius', 1, 0 ) ).toEqual(
			cornersOf( 'left', STACK.radius )
		);
		expect( resolve( chart, 'borderWidth', 1, 0 ) ).toEqual( {
			right: STACK.gap,
		} );
	} );

	test( 'the chart may set its own look, and a series its own', () => {
		const config = stacked( [ [ 10 ], [ 20 ] ] );

		config.stack = { gap: 3, radius: 6, min: 5 };
		config.data.datasets[ 0 ].borderRadius = 2;
		styleStack( config.data.datasets, config );

		const chart = fakeChart( config );

		expect( config.data.datasets[ 0 ].borderRadius ).toBe( 2 );
		expect( resolve( chart, 'borderRadius', 1, 0 ) ).toEqual(
			cornersOf( 'top', 6 )
		);
		expect( resolve( chart, 'borderWidth', 1, 0 ) ).toEqual( {
			bottom: 3,
		} );
		expect( config.data.datasets[ 1 ].minBarLength ).toBe( 8 );
	} );

	test( "a series' own options, outside a data point, are nothing", () => {
		const config = stacked( [ [ 10 ] ] );

		styleStack( config.data.datasets, config );

		expect(
			config.data.datasets[ 0 ].borderRadius( { type: 'dataset' } )
		).toBe( 0 );
	} );
} );

describe( 'drawn on the page', () => {
	test( 'the tooltip leaves out a part of nothing', () => {
		const options = chartOptions( stacked( [ [ 1 ] ] ) );

		expect( options.plugins.tooltip.filter( { raw: null } ) ).toBe( false );
		expect( options.plugins.tooltip.filter( { raw: 0 } ) ).toBe( true );
		expect( options.plugins.tooltip.filter( { raw: 3 } ) ).toBe( true );

		// Bars standing alone keep every item.
		expect(
			chartOptions( {
				type: 'bar',
				data: { datasets: [ { data: [ 1 ] } ] },
			} ).plugins.tooltip.filter
		).toBeUndefined();
	} );

	test( 'drawn, and drawn again from a refresh, as one bar', () => {
		const charts = createCharts( { Chart: FakeChart, t } );
		const config = stacked( [
			[ 10, 0 ],
			[ 20, 5 ],
		] );

		document.body.innerHTML =
			'<div class="reports-chart-container"><canvas class="reports-chart-canvas" data-chart-id="refused"></canvas></div>';

		const element = document.querySelector( 'canvas' );

		element.setAttribute( 'data-chart-config', JSON.stringify( config ) );
		charts.init( document );

		let [ first, second ] = FakeChart.made[ 0 ].config.data.datasets;

		// Not the rounded corners a bar standing alone has.
		expect( typeof first.borderRadius ).toBe( 'function' );
		expect( first.data ).toEqual( [ 10, null ] );
		expect( typeof second.borderWidth ).toBe( 'function' );

		charts.update( 'refused', {
			labels: [ 'Week 1', 'Week 2' ],
			datasets: [
				{ type: 'bar', data: [ 0, 2 ], stack: 'refused' },
				{ type: 'bar', data: [ 7, 0 ], stack: 'refused' },
			],
		} );

		[ first, second ] = charts.charts.refused.data.datasets;

		expect( typeof first.borderRadius ).toBe( 'function' );
		expect( first.data ).toEqual( [ null, 2 ] );
		expect( second.data ).toEqual( [ 7, null ] );
	} );
} );
