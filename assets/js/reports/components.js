/**
 * The components a refresh draws again: tiles, charts, tables, progress
 * bars, breakdowns and stat lists.
 *
 * The server sends each one worked out and formatted by the code that drew
 * the page, so what is drawn here is what the page would have been drawn
 * with. Icons arrive drawn as well -- the arrow beside a tile's change in
 * the settings, a row's named icon as `icon_html` -- so the script holds no
 * idea of its own of what an icon looks like.
 */

import { all, make, nodes, one, quoted } from '../lib/dom';

/**
 * The small picture a row can carry.
 *
 * A flag, a logo, a thumbnail: the row gives its URL as `icon`, or as
 * `thumbnail` for a picture of the thing itself, cropped to a rounded
 * square, and the element is built here, attribute by attribute, `icon_size`
 * square, the same one the page was drawn with (Pictures::row()) -- its URL
 * came from a callback this script knows nothing about, and an attribute set
 * this way cannot be talked out of. Decoration, with the words beside it, so
 * the alternative text is empty. A row that names an icon -- or a thumbnail
 * placeholder, an icon on a grey tile -- arrives with it drawn, as inline SVG
 * the server built and escaped, and that is inserted as it is.
 *
 * @param {Object} row A breakdown or stat list row.
 * @return {Node[]} The picture, or nothing.
 */
export function rowIcon( row ) {
	if ( row.icon_html ) {
		return nodes( row.icon_html );
	}

	const url = row.thumbnail || row.icon;

	if ( ! url ) {
		return [];
	}

	const size = String( parseInt( row.icon_size, 10 ) || 16 );
	const image = make(
		'img',
		row.thumbnail
			? 'reports-row-icon reports-row-thumb'
			: 'reports-row-icon'
	);

	image.setAttribute( 'src', url );
	image.setAttribute( 'width', size );
	image.setAttribute( 'height', size );
	image.setAttribute( 'alt', '' );
	image.setAttribute( 'loading', 'lazy' );
	image.setAttribute( 'decoding', 'async' );

	return [ image ];
}

/**
 * Set the text of whatever matches inside an element.
 *
 * @param {Element} root     Where to look.
 * @param {string}  selector What to set.
 * @param {*}       text     The text.
 */
const setText = ( root, selector, text ) =>
	all( selector, root ).forEach( ( element ) => {
		element.textContent = text;
	} );

/**
 * A tile's figure and its change.
 *
 * The rule the page was drawn by (TileRenderer): a change and a direction
 * to show it in, or an empty chip. The server sends `change: null` for a
 * tile with nothing to compare against -- no earlier figure, or an earlier
 * one of nought -- and that once read as 0, so a refresh gave those tiles a
 * "0.0%" they were not drawn with.
 *
 * @param {Element} tile   The tile.
 * @param {Object}  values The tile's data.
 * @param {Object}  icons  The arrows PHP drew: up, down, neutral.
 */
export function updateTile( tile, values, icons ) {
	if ( values.value !== undefined ) {
		all( '.reports-tile-value', tile ).forEach( ( figure ) => {
			const shown = values.formatted_value || values.value;

			// A big figure arrives short, with the exact one beside it:
			// the short one for the eye, the exact one as its tooltip and
			// for a screen reader (TileData::value_html()).
			if ( values.exact_value ) {
				const short = make( 'span', 'reports-tile-short', shown );

				short.setAttribute( 'aria-hidden', 'true' );
				figure.replaceChildren(
					short,
					make( 'span', 'screen-reader-text', values.exact_value )
				);
				figure.setAttribute( 'title', values.exact_value );
			} else {
				figure.textContent = shown;
				figure.removeAttribute( 'title' );
			}
		} );
	}

	// The period's shape under the figure, drawn by the server; gone when
	// the period has none.
	if ( values.trend_html !== undefined ) {
		all( '.reports-tile-trend', tile ).forEach( ( trend ) =>
			trend.remove()
		);
		one( '.reports-tile-value', tile )?.after(
			...nodes( values.trend_html || '' )
		);
	}

	// The muted line under the figure (and its trend), when the tile has
	// one.
	if ( values.note !== undefined ) {
		let note = one( '.reports-tile-note', tile );

		if ( ! note ) {
			note = make( 'p', 'reports-tile-note' );
			(
				one( '.reports-tile-trend', tile ) ||
				one( '.reports-tile-value', tile )
			)?.after( note );
		}

		note.textContent = values.note || '';
	}

	// Where the figure stands against a line, in a pill on the title row:
	// made when the page had none, hidden when the period has none.
	if ( values.state !== undefined ) {
		let pill = one( '.reports-tile-state', tile );

		if ( ! pill ) {
			pill = make( 'span', 'reports-tile-state' );
			one( '.reports-tile-header', tile )?.append( pill );
		}

		if ( values.state && values.state.label ) {
			pill.textContent = values.state.label;
			pill.dataset.tone = values.state.tone || 'neutral';
			pill.hidden = false;
		} else {
			pill.textContent = '';
			delete pill.dataset.tone;
			pill.hidden = true;
		}
	}

	if ( values.change === undefined ) {
		return;
	}

	all( '.reports-tile-change', tile ).forEach( ( change ) => {
		change.classList.remove( 'change-up', 'change-down', 'change-neutral' );

		// A tile whose figure is better falling says so with a tone; one
		// that does not is coloured by its direction.
		if ( values.change_tone ) {
			change.dataset.tone = values.change_tone;
		} else {
			delete change.dataset.tone;
		}

		if ( values.change === null || ! values.change_direction ) {
			change.classList.add( 'change-neutral' );
			change.replaceChildren();

			return;
		}

		const direction = [ 'up', 'down' ].includes( values.change_direction )
			? values.change_direction
			: 'neutral';

		change.classList.add( 'change-' + direction );
		change.innerHTML = ( icons || {} )[ direction ] || '';
		// The server's figure, written as the site writes numbers; worked
		// out here only from an older server that sends none.
		change.append(
			document.createTextNode(
				' ' +
					( values.formatted_change ||
						Math.abs( values.change ).toFixed( 1 ) + '%' )
			)
		);
	} );
}

/**
 * A progress bar. The server did the division and the formatting.
 *
 * @param {Element} component The progress wrapper.
 * @param {Object}  values    percent, formatted_percent, formatted_figures.
 */
export function updateProgress( component, values ) {
	const percent = Math.max(
		0,
		Math.min( 100, parseFloat( values.percent ) || 0 )
	);

	all( '.reports-progress-fill', component ).forEach( ( fill ) => {
		fill.style.width = percent + '%';
	} );
	all( '.reports-progress-track', component ).forEach( ( track ) =>
		track.setAttribute( 'aria-valuenow', String( Math.round( percent ) ) )
	);
	setText(
		component,
		'.reports-progress-percent',
		values.formatted_percent || ''
	);
	setText(
		component,
		'.reports-progress-figures',
		values.formatted_figures || ''
	);
}

/**
 * A breakdown's rows: label (with its icon, and a link when it has one),
 * a bar, its share and its figure.
 *
 * @param {Element} component The breakdown wrapper.
 * @param {Object}  values    `rows`.
 */
export function updateBreakdown( component, values ) {
	const list = one( '.reports-breakdown', component );
	const rows = Array.isArray( values.rows ) ? values.rows : [];

	list?.replaceChildren();
	all( '.reports-breakdown-empty', component ).forEach( ( empty ) => {
		empty.hidden = rows.length > 0;
	} );

	// The footnote says how to read the rows, and goes with them.
	all( '.reports-breakdown-footnote', component ).forEach( ( footnote ) => {
		footnote.hidden = rows.length === 0;
	} );

	rows.forEach( ( row ) => {
		const item = make( 'li', 'reports-breakdown-row' );
		const label = make( 'span', 'reports-breakdown-label' );
		const track = make( 'span', 'reports-breakdown-track' );
		const fill = make( 'span', 'reports-breakdown-fill' );

		label.append( ...rowIcon( row ) );

		if ( row.url ) {
			const link = document.createElement( 'a' );

			link.setAttribute( 'href', row.url );
			link.textContent = row.label || '';
			label.append( link );
		} else {
			label.append( document.createTextNode( row.label || '' ) );
		}

		fill.style.width = ( row.width || 0 ) + '%';
		track.append( fill );

		// The share over the end of the bar, on hover.
		const share = make(
			'span',
			'reports-breakdown-share',
			row.share || ''
		);

		share.style.setProperty(
			'--reports-share-at',
			( row.width || 0 ) + '%'
		);

		item.append(
			label,
			track,
			share,
			make( 'span', 'reports-breakdown-value', row.formatted_value || '' )
		);

		list?.append( item );
	} );
}

/**
 * A stat list's rows: a label and a figure, with the row's icon before the
 * figure, or before the label for a list that says `icon_before: 'label'`.
 *
 * @param {Element} component The stat list wrapper.
 * @param {Object}  values    `rows`.
 */
export function updateStatList( component, values ) {
	const list = one( '.reports-stat-list', component );
	const rows = Array.isArray( values.rows ) ? values.rows : [];

	list?.replaceChildren();
	all( '.reports-empty', component ).forEach( ( empty ) => {
		empty.hidden = rows.length > 0;
	} );

	// A footnote, as a breakdown's: with the rows.
	all( '.reports-breakdown-footnote', component ).forEach( ( footnote ) => {
		footnote.hidden = rows.length === 0;
	} );

	rows.forEach( ( row ) => {
		const item = make( 'div', 'reports-stat-row' );
		const term = document.createElement( 'dt' );
		const figure = document.createElement( 'dd' );
		const icon = rowIcon( row );
		const beforeLabel = values.icon_before === 'label';

		term.append(
			...( beforeLabel ? icon : [] ),
			document.createTextNode( row.label || '' )
		);
		figure.append(
			...( beforeLabel ? [] : icon ),
			document.createTextNode( row.formatted_value || '' )
		);
		item.append( term, figure );

		list?.append( item );
	} );
}

/**
 * A map, a ring or a waterfall: drawn by the server whole, put in place of
 * what was there (Drawn::payload()). A map's SVG is put back afterwards by
 * whoever listens for `reports:drawn`.
 *
 * @param {Element} component The card.
 * @param {Object}  values    `html`.
 */
export function updateDrawn( component, values ) {
	const body = one( '.reports-drawn', component );

	if ( ! body ) {
		return;
	}

	body.replaceChildren( ...nodes( values.html || '' ) );
	component.dispatchEvent(
		new window.CustomEvent( 'reports:drawn', { bubbles: true } )
	);
}

/**
 * Draw every component a refresh sent.
 *
 * @param {Document|Element} root          The page.
 * @param {Object}           components    Component id => its data.
 * @param {Object}           options       What drawing needs.
 * @param {Object}           options.icons The tile arrows PHP drew.
 * @param {Function}         options.chart ( id, data ) => draws a chart.
 * @param {Function}         options.table ( wrapper, id, data ) => draws a table.
 */
export function updateComponents( root, components, { icons, chart, table } ) {
	Object.keys( components || {} ).forEach( ( id ) => {
		const values = components[ id ];
		const elements = all( `[data-component-id="${ quoted( id ) }"]`, root );
		const has = ( name ) =>
			elements.some( ( element ) => element.classList.contains( name ) );

		if ( ! elements.length ) {
			return;
		}

		if ( values.type === 'tile' || has( 'reports-tile' ) ) {
			elements.forEach( ( element ) =>
				updateTile( element, values, icons )
			);
		} else if (
			values.type === 'chart' ||
			has( 'reports-chart-wrapper' )
		) {
			chart( id, values );
		} else if (
			values.type === 'table' ||
			has( 'reports-table-wrapper' )
		) {
			elements.forEach( ( element ) => table( element, id, values ) );
		} else if ( values.type === 'progress' ) {
			elements.forEach( ( element ) =>
				updateProgress( element, values )
			);
		} else if ( values.type === 'breakdown' ) {
			elements.forEach( ( element ) =>
				updateBreakdown( element, values )
			);
		} else if ( values.type === 'stat_list' ) {
			elements.forEach( ( element ) =>
				updateStatList( element, values )
			);
		} else if ( typeof values.html === 'string' ) {
			elements.forEach( ( element ) => updateDrawn( element, values ) );
		}

		// A list that hides itself while it has nothing (`hide_when_empty`)
		// comes and goes with the period.
		if ( typeof values.hidden === 'boolean' ) {
			elements.forEach( ( element ) => {
				element.hidden = values.hidden;
			} );
		}
	} );
}

/**
 * A breakdown row's share follows the pointer along the bar, where the
 * reader is looking; with the keyboard, or the pointer off the bar, it stays
 * over the end of the filled part.
 *
 * @param {Element} root Where the breakdowns are.
 * @return {Function} Stops following.
 */
export function followShares( root ) {
	const move = ( event ) => {
		const row =
			event.target instanceof window.Element
				? event.target.closest( '.reports-breakdown-row' )
				: null;
		const track = row?.querySelector( '.reports-breakdown-track' );
		const share = row?.querySelector( '.reports-breakdown-share' );

		if ( ! track || ! share || ! root.contains( row ) ) {
			return;
		}

		const box = track.getBoundingClientRect();

		if ( box.width <= 0 ) {
			return;
		}

		const at = ( ( event.clientX - box.left ) / box.width ) * 100;
		const fill = track.querySelector( '.reports-breakdown-fill' );

		share.style.setProperty(
			'--reports-share-at',
			at >= 0 && at <= 100
				? at.toFixed( 2 ) + '%'
				: fill?.style.width || '50%'
		);
	};

	root.addEventListener( 'pointermove', move );

	return () => root.removeEventListener( 'pointermove', move );
}
