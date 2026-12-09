/**
 * A report screen: the date range, refreshing in place, the charts, the
 * tables' pages and sorting, the CSV exports and Screen Options.
 *
 * Loaded by Traits\AssetManager on the report's own screen, under the
 * copy's handle, with its settings published before it. Chart.js (MIT,
 * https://www.chartjs.org) is bundled in, with every chart type, scale and
 * plugin registered, as the file it replaces had them.
 *
 * A row action's `confirm` is asked in the page with sugarcommerce/fields'
 * dialog, bundled from the sibling package at build time; its look is the
 * stylesheet Fields\Dialog::style() registers, which the report's depends on.
 */

import apiFetch from '@wordpress/api-fetch';
import domReady from '@wordpress/dom-ready';
import Chart from 'chart.js/auto';

import { askOnClick } from '../../../fields/assets/js/dialog/ask.js';

import { config } from './lib/config';
import { initReports } from './reports/init';
import { rowQuestion } from './reports/tables/rows';

const settings = config();

domReady( () => {
	// Rows drawn again on each refresh and page ask too: one listener.
	askOnClick(
		document,
		'.reports-row-action[data-reports-confirm]',
		( link ) => rowQuestion( link, settings.i18n )
	);

	initReports( document, {
		settings,
		apiFetch,
		Chart,
		href: () => window.location.href,
		navigate: ( address ) => {
			window.location.href = address;
		},
		reload: () => window.location.reload(),
	} );
} );
