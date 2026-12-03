/**
 * The tooltip a map country, a ring's part and a tile's trend show under
 * the pointer.
 *
 * Whatever has one carries it as `data-tip`, written by the server: a label
 * and a value on two lines ("United Kingdom\n£107,105.34"). One tooltip
 * for the page, placed by the pointer and kept inside the window; the value
 * leads and the label follows, since the reader already knows what they
 * pointed at and wants the number. Every word goes in as text, never as
 * markup: a country's or a product's name came from somebody's database.
 */

import { make } from '../lib/dom';

/**
 * The page's tooltip.
 *
 * @param {Document} doc The page.
 * @return {Object} { element, show( tip, x, y ), hide() }.
 */
export function createTooltip( doc = document ) {
	const element = make( 'div', 'reports-tooltip' );

	element.setAttribute( 'role', 'tooltip' );
	element.hidden = true;
	doc.body.append( element );

	return {
		element,

		show( tip, x, y ) {
			const [ label, ...rest ] = String( tip ).split( '\n' );
			const value = rest.join( ' ' );

			element.replaceChildren();

			if ( value ) {
				element.append(
					make( 'strong', 'reports-tooltip-value', value )
				);
			}

			element.append( make( 'span', 'reports-tooltip-label', label ) );
			element.hidden = false;

			// Beside the pointer, and turned back inside the window at
			// its edges: a country on the right of a phone is still read.
			const view = doc.defaultView;
			const width = element.offsetWidth || 0;
			const height = element.offsetHeight || 0;
			const left = Math.min(
				x + 14,
				( view?.innerWidth || 0 ) - width - 8
			);
			const top = y - height - 14 < 8 ? y + 18 : y - height - 14;

			element.style.left = Math.max( 8, left ) + 'px';
			element.style.top = Math.max( 8, top ) + 'px';
		},

		hide() {
			element.hidden = true;
		},
	};
}

/**
 * Light a ring's part and its legend row together, and dim the rest.
 *
 * @param {Element}     ring  The ring.
 * @param {string|null} index The part, or null for none.
 */
export function lightRing( ring, index ) {
	ring.classList.toggle( 'has-active', index !== null );
	ring.querySelectorAll( '[data-index]' ).forEach( ( part ) =>
		part.classList.toggle(
			'is-active',
			index !== null && part.getAttribute( 'data-index' ) === index
		)
	);
}

/**
 * Show tooltips for whatever has one, now or after a refresh.
 *
 * @param {Element|Document} root    Where they are.
 * @param {Object}           tooltip From createTooltip().
 * @return {Function} Stops listening.
 */
export function bindTips( root, tooltip ) {
	let lit = null;

	const clear = () => {
		tooltip.hide();
		root.querySelectorAll( '.reports-trend-dot' ).forEach( ( dot ) => {
			dot.hidden = true;
		} );

		if ( lit ) {
			lightRing( lit, null );
			lit = null;
		}
	};

	const point = ( event ) => {
		const target =
			event.target instanceof window.Element ? event.target : null;
		const tipped = target?.closest( '[data-tip]' );
		const ring = target?.closest( '.reports-ring, .reports-share' );

		clear();

		// A ring or a share bar lights the part under the pointer, from it or from
		// its row in the legend.
		if ( ring && root.contains( ring ) ) {
			const part = target.closest( '[data-index]' );

			if ( part ) {
				lit = ring;
				lightRing( ring, part.getAttribute( 'data-index' ) );
			}
		}

		if ( ! tipped || ! root.contains( tipped ) ) {
			return;
		}

		tooltip.show(
			tipped.getAttribute( 'data-tip' ),
			event.clientX,
			event.clientY
		);

		// A trend's point: a dot on the line where the bucket is.
		const dot = tipped
			.closest( '.reports-tile-trend' )
			?.querySelector( '.reports-trend-dot' );

		if ( dot ) {
			dot.style.left = tipped.getAttribute( 'data-x' ) + '%';
			dot.style.top = tipped.getAttribute( 'data-y' ) + '%';
			dot.hidden = false;
		}
	};

	root.addEventListener( 'pointermove', point );
	root.addEventListener( 'pointerdown', point );
	root.addEventListener( 'pointerleave', clear );

	return () => {
		root.removeEventListener( 'pointermove', point );
		root.removeEventListener( 'pointerdown', point );
		root.removeEventListener( 'pointerleave', clear );
	};
}
