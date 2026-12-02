/**
 * The world maps on a report: the map fetched, once, only when one is on
 * the page, and each country shaded as the server said.
 *
 * The server sends each country's step of shade and its tooltip
 * (`data-map-shades`: code => [ step, "Name\nvalue" ]), so nothing is
 * counted or formatted here. A country with nothing is left grey, with its
 * own name and the component's words for nothing. A country with something
 * is a link, when the map names a filter: pressing it narrows the report to
 * that country, as choosing it from the filter would.
 */

import { all } from '../lib/dom';

/**
 * Each map's drawing, by address: fetched once however many maps, and
 * however many refreshes, there are.
 */
const drawings = new Map();

/**
 * The map's SVG, as text.
 *
 * @param {string}   src  Its address.
 * @param {Function} load ( src ) => a promise of its text: wp.apiFetch,
 *                        which every request of the report goes through.
 * @return {Promise<string>} The SVG, or '' when it could not be had.
 */
export function loadMap( src, load ) {
	if ( ! drawings.has( src ) ) {
		drawings.set(
			src,
			Promise.resolve()
				.then( () => load( src ) )
				.then( ( text ) => ( typeof text === 'string' ? text : '' ) )
				.catch( () => '' )
		);
	}

	return drawings.get( src );
}

/**
 * Forget the maps fetched, for the tests.
 */
export function forgetMaps() {
	drawings.clear();
}

/**
 * The address a country narrows the report to: this one, with the filter
 * set to it.
 *
 * @param {string} href   The address now.
 * @param {string} filter The filter's key, as `country`.
 * @param {string} code   The country.
 * @return {string} The address.
 */
export function filterUrl( href, filter, code ) {
	const url = new URL( href );

	url.searchParams.set( 'filter_' + filter, code );

	return url.toString();
}

/**
 * Shade one map's countries from what the server said.
 *
 * @param {Element} map The `.reports-map`.
 */
export function shadeMap( map ) {
	let shades = {};

	try {
		shades = JSON.parse( map.getAttribute( 'data-map-shades' ) || '{}' );
	} catch {
		shades = {};
	}

	const filter = map.getAttribute( 'data-map-filter' ) || '';
	const none = map.getAttribute( 'data-map-none' ) || '';

	all( 'path', map ).forEach( ( path ) => {
		const code = path.getAttribute( 'data-code' ) || '';
		const shade = code ? shades[ code ] : null;
		const name = path.getAttribute( 'data-name' ) || '';

		if ( Array.isArray( shade ) ) {
			path.setAttribute( 'data-step', String( shade[ 0 ] ) );
			path.setAttribute( 'data-tip', String( shade[ 1 ] ) );
			path.classList.toggle( 'is-link', filter !== '' );
		} else {
			path.removeAttribute( 'data-step' );
			path.setAttribute( 'data-tip', none ? name + '\n' + none : name );
			path.classList.remove( 'is-link' );
		}
	} );
}

/**
 * Draw every map on the page that has not been drawn: the SVG put in its
 * place, then shaded.
 *
 * @param {Element|Document} root Where the maps are.
 * @param {Function}         load As loadMap().
 * @return {Promise<void>} Settles when every map is drawn.
 */
export function drawMaps( root, load ) {
	const maps = all( '.reports-map', root ).filter(
		( map ) => ! map.querySelector( '.reports-map-canvas svg' )
	);

	return Promise.all(
		maps.map( ( map ) =>
			loadMap( map.getAttribute( 'data-map-src' ) || '', load ).then(
				( text ) => {
					const canvas = map.querySelector( '.reports-map-canvas' );
					const parsed = text
						? new window.DOMParser().parseFromString(
								text,
								'image/svg+xml'
							)
						: null;
					const svg = parsed?.documentElement;

					if (
						! canvas ||
						! svg ||
						svg.nodeName.toLowerCase() !== 'svg' ||
						canvas.querySelector( 'svg' )
					) {
						return;
					}

					// Our own file, but a drawing and nothing else: no script
					// in it runs, whatever it says.
					svg.querySelectorAll( 'script, foreignObject' ).forEach(
						( element ) => element.remove()
					);
					svg.setAttribute( 'focusable', 'false' );
					canvas.append( map.ownerDocument.importNode( svg, true ) );
					shadeMap( map );
				}
			)
		)
	).then( () => undefined );
}

/**
 * Narrow the report to a country pressed on a map.
 *
 * @param {Element|Document} root             Where the maps are.
 * @param {Object}           options          What it needs.
 * @param {Function}         options.href     The address now.
 * @param {Function}         options.navigate Loads an address.
 * @return {Function} Stops listening.
 */
export function bindMapLinks( root, { href, navigate } ) {
	const press = ( event ) => {
		const path =
			event.target instanceof window.Element
				? event.target.closest( '.reports-map path.is-link' )
				: null;
		const map = path?.closest( '.reports-map' );
		const filter = map?.getAttribute( 'data-map-filter' );
		const code = path?.getAttribute( 'data-code' );

		if ( ! path || ! root.contains( path ) || ! filter || ! code ) {
			return;
		}

		event.preventDefault();
		navigate( filterUrl( href(), filter, code ) );
	};

	root.addEventListener( 'click', press );

	return () => root.removeEventListener( 'click', press );
}
