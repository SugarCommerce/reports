/**
 * A report screen, put together: the notices and the section row tidied,
 * the date picker, filters, tables, exports, Refresh and Screen Options
 * listened to, the charts drawn, the tables paged and the refresh timer
 * started -- in that order, as the page always did it.
 */

import { on } from '../lib/dom';
import { createRest } from '../lib/rest';
import { translator } from '../lib/text';
import { createCharts } from './charts/charts';
import { followShares, updateComponents } from './components';
import { bindDatePicker } from './date-picker';
import { bindExportOptions, bindExports } from './exports';
import { bindFilters, markAutoForms, sizeFilters } from './filters';
import { bindMapLinks, drawMaps } from './map';
import { repositionNotices, revealCurrentSection } from './page';
import { createRefresh } from './refresh';
import { bindScreenOptions } from './screen-options';
import { bindTips, createTooltip } from './tooltip';
import { initPagination, bindPaging } from './tables/paging';
import { readTableConfigs, updateTable } from './tables/rows';
import { bindSorting } from './tables/sort';

/**
 * Start the report on a page.
 *
 * @param {Document} root             The page.
 * @param {Object}   options          What it needs.
 * @param {Object}   options.settings What PHP handed over (lib/config).
 * @param {Function} options.apiFetch wp.apiFetch.
 * @param {Function} options.Chart    Chart.js's Chart.
 * @param {Function} options.href     The address now.
 * @param {Function} options.navigate Loads an address.
 * @param {Function} options.reload   Loads the page again.
 * @param {Object=}  options.log      Where a failed refresh is reported.
 * @return {Object} The parts, for the tests: charts, tables, refresh.
 */
export function initReports(
	root,
	{ settings, apiFetch, Chart, href, navigate, reload, log }
) {
	const t = translator( settings.i18n );
	const rest = createRest( apiFetch, settings.restNonce );
	const url = settings.restUrl;
	const preset = settings.defaultPreset;
	const charts = createCharts( {
		Chart,
		palette: settings.chartDefaults?.colors,
		t,
	} );
	let tables = {};

	const refresh = createRefresh( root, {
		rest,
		url,
		preset,
		href,
		t,
		log,
		update: ( components ) =>
			updateComponents( root, components, {
				icons: settings.changeIcons,
				chart: charts.update,
				table: ( wrapper, id, values ) =>
					updateTable( wrapper, tables[ id ], values, t ),
			} ),
	} );

	repositionNotices( root );
	revealCurrentSection( root );

	bindDatePicker( root, { href, navigate } );
	markAutoForms( root );
	bindFilters( root );
	sizeFilters( root );

	// A bar's share where the pointer is on it.
	followShares( root );
	bindSorting( root );
	bindPaging( root, t );
	bindExports( root, { preset, href } );
	bindExportOptions( root );
	on( root, 'click', '.reports-refresh-button', ( event ) => {
		event.preventDefault();
		refresh.refresh();
	} );
	bindScreenOptions( root, { rest, url, reload } );

	// Maps, rings and trends: one tooltip for them all, and a map's
	// drawing fetched when there is a map, again after a refresh redraws
	// one.
	// A static file, but through apiFetch as every request is.
	const getMap = ( src ) =>
		apiFetch( { url: src, parse: false } ).then( ( response ) =>
			response && response.ok ? response.text() : ''
		);

	if ( root.body || root.ownerDocument?.body ) {
		bindTips( root, createTooltip( root.ownerDocument || root ) );
	}

	bindMapLinks( root, { href, navigate } );

	drawMaps( root, getMap );
	root.addEventListener( 'reports:drawn', () => drawMaps( root, getMap ) );

	charts.init( root );
	charts.sparklines( root );
	tables = readTableConfigs( root, t );
	initPagination( root, t );
	refresh.start();

	return { charts, tables, refresh };
}
