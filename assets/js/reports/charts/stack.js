/**
 * Stacked bars drawn as one bar cut into parts.
 *
 * Chart.js rounds each segment of a stack as if it were a bar of its own,
 * and with every corner rounded a stack reads as a pile of pills. Here a
 * stack is one bar: only its outer end is rounded (the top, for a bar of
 * positive figures), the joins inside it are square, and a thin gap -- the
 * surface showing through, not a stroke drawn round anything -- separates
 * one part from the next. A part too small to see is drawn a few pixels
 * tall rather than not at all, and a part of nothing is not drawn.
 *
 * Which part is the outer end is worked out as the chart draws, from the
 * series that are showing: hide the top one with the legend and the one
 * under it is rounded instead.
 */

/**
 * The look, where the chart's `stack` says nothing: a 2px gap between
 * parts, a 4px rounded end, and no part drawn shorter than 3px of colour.
 */
export const STACK = { gap: 2, radius: 4, min: 3 };

/**
 * A see-through border is the gap: Chart.js fills a bar's border and its
 * inside separately, so a border of nothing leaves the surface showing.
 */
const CLEAR = 'rgba(0, 0, 0, 0)';

/**
 * Whether a chart stacks its bars.
 *
 * As Chart.js decides it: the value axis says `stacked`, or says nothing
 * and a bar series names its `stack`.
 *
 * @param {Object} config The chart's configuration: `options`, `data`.
 * @return {boolean} Whether it does.
 */
export function isStacked( config ) {
	const options = ( config && config.options ) || {};
	const axis = options.indexAxis === 'y' ? 'x' : 'y';
	const stacked = ( ( options.scales || {} )[ axis ] || {} ).stacked;

	if ( stacked !== undefined ) {
		return !! stacked;
	}

	return ( ( config && config.data && config.data.datasets ) || [] ).some(
		( dataset ) => dataset && dataset.stack !== undefined
	);
}

/**
 * A series' figure at one bucket.
 *
 * @param {Object}  dataset    The series.
 * @param {number}  index      The bucket.
 * @param {boolean} horizontal Whether the bars lie on their side.
 * @return {number} The figure; 0 for none.
 */
function valueAt( dataset, index, horizontal ) {
	const point = ( ( dataset && dataset.data ) || [] )[ index ];
	const number =
		point !== null && typeof point === 'object'
			? point[ horizontal ? 'x' : 'y' ]
			: point;

	return Number( number ) || 0;
}

/**
 * Where one part sits in its stack.
 *
 * @param {Object} chart        The Chart.js chart.
 * @param {number} datasetIndex The part's series.
 * @param {number} index        The bucket.
 * @return {Object|null} `end` and `base` -- the sides it grows towards and
 *                       from -- and whether a part of the same sign is
 *                       drawn `before` it (under it) and `beyond` it (over
 *                       it). Null for a part of nothing.
 */
export function placeInStack( chart, datasetIndex, index ) {
	const horizontal = ( chart.options || {} ).indexAxis === 'y';
	const datasets = chart.data.datasets;
	const value = valueAt( datasets[ datasetIndex ], index, horizontal );

	if ( ! value ) {
		return null;
	}

	const own = chart.getDatasetMeta( datasetIndex );
	const key = ( meta ) =>
		[ meta.stack || meta.type, meta.vAxisID, meta.iAxisID ].join( '|' );
	let seen = false;
	let before = false;
	let beyond = false;

	// In the order Chart.js stacks them: by `order`, then as given.
	chart.getSortedVisibleDatasetMetas().forEach( ( meta ) => {
		if ( meta.type !== 'bar' || key( meta ) !== key( own ) ) {
			return;
		}

		if ( meta.index === datasetIndex ) {
			seen = true;

			return;
		}

		const other = valueAt( datasets[ meta.index ], index, horizontal );

		if ( ! other || Math.sign( other ) !== Math.sign( value ) ) {
			return;
		}

		if ( seen ) {
			beyond = true;
		} else {
			before = true;
		}
	} );

	// A positive bar grows up, or right; a negative one or a reversed
	// axis turns it round.
	const scale = ( chart.scales || {} )[ own.vAxisID ];
	const reversed = !! ( scale && scale.options && scale.options.reverse );
	const flipped = value < 0 !== reversed;
	const ends = horizontal ? [ 'right', 'left' ] : [ 'top', 'bottom' ];
	const [ end, base ] = flipped ? [ ends[ 1 ], ends[ 0 ] ] : ends;

	return { end, base, before, beyond };
}

/**
 * The two corners on one side of a bar, rounded.
 *
 * @param {string} side   top, bottom, left or right.
 * @param {number} radius How far.
 * @return {Object} Chart.js's corner radii.
 */
export function cornersOf( side, radius ) {
	const corners = {
		topLeft: 0,
		topRight: 0,
		bottomLeft: 0,
		bottomRight: 0,
	};
	const rounded = {
		top: [ 'topLeft', 'topRight' ],
		bottom: [ 'bottomLeft', 'bottomRight' ],
		left: [ 'topLeft', 'bottomLeft' ],
		right: [ 'topRight', 'bottomRight' ],
	}[ side ];

	( rounded || [] ).forEach( ( corner ) => {
		corners[ corner ] = radius;
	} );

	return corners;
}

/**
 * Style a stacked chart's bars, keeping whatever a series says itself.
 *
 * Before styleDataset(), whose defaults -- every corner rounded -- are for
 * a bar standing alone.
 *
 * @param {Object[]} datasets The series, changed in place.
 * @param {Object}   config   The chart's configuration: `type`, `options`,
 *                            and `stack` -- `gap`, `radius` and `min`, in
 *                            pixels -- for a look of its own.
 * @return {Object[]} The series.
 */
export function styleStack( datasets, config ) {
	if ( ! isStacked( { ...config, data: { datasets } } ) ) {
		return datasets;
	}

	const look = { ...STACK, ...( ( config && config.stack ) || {} ) };
	const place = ( context ) =>
		context.type === 'data'
			? placeInStack(
					context.chart,
					context.datasetIndex,
					context.dataIndex
				)
			: null;

	datasets.forEach( ( dataset ) => {
		if ( ( dataset.type || config.type ) !== 'bar' ) {
			return;
		}

		const set = ( key, value ) => {
			if ( dataset[ key ] === undefined ) {
				dataset[ key ] = value;
			}
		};

		// Only the stack's outer end is rounded.
		set( 'borderRadius', ( context ) => {
			const at = place( context );

			return at && ! at.beyond ? cornersOf( at.end, look.radius ) : 0;
		} );

		// The gap, on the side a part sits on another.
		set( 'borderWidth', ( context ) => {
			const at = place( context );

			return at && at.before ? { [ at.base ]: look.gap } : 0;
		} );
		set( 'borderColor', CLEAR );
		set( 'hoverBorderColor', CLEAR );
		set( 'borderSkipped', false );

		// A part of one in a stack of three hundred is under a pixel: drawn
		// tall enough to see, its gap on top of that.
		set( 'minBarLength', look.min + look.gap );

		// A part of nothing is not drawn -- the least length would draw it
		// -- and is left out of the tooltip.
		dataset.data = ( dataset.data || [] ).map( ( point ) =>
			point === 0 || point === '0' ? null : point
		);
	} );

	return datasets;
}
