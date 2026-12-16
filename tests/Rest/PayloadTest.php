<?php
/**
 * REST payload tests.
 *
 * @package SugarCommerce\Reports
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Tests\Rest;

use SugarCommerce\Reports\Registry;
use SugarCommerce\Reports\Reports;
use SugarCommerce\Reports\RestApi;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;

/**
 * What the refresh endpoint sends, and why it is already formatted.
 *
 * A report table is drawn twice: once by PHP when the page loads, and again by
 * the script every time the data refreshes. Those were two different pieces of
 * code formatting the same rows, and they did not agree — which is not a thing
 * you notice by looking at either one.
 *
 * The script used the browser's locale for separators and the browser's format
 * for dates, so a site configured for one and viewed from another changed its
 * numbers on refresh. It printed a hardcoded `$`, so a shop in euros showed
 * dollars. And it wrote cells with `.html()` while PHP writes them through
 * `wp_kses_post()`, so a value holding a script tag was inert on load and ran
 * the first time the table refreshed.
 *
 * All four are the same bug, and the fix is that there is one formatter now:
 * the payload arrives ready to put on screen.
 */
final class PayloadTest extends TestCase {

	/**
	 * Forget the report.
	 */
	protected function tearDown(): void {
		Registry::instance()->unregister( 'takings' );
		unset( $GLOBALS['fk_thousands'] );
	}

	/**
	 * A report with one table, whose rows are whatever is passed in.
	 *
	 * @param array<int, array<string, mixed>> $rows    The rows its callback returns.
	 * @param array<string, mixed>             $columns The column configuration.
	 *
	 * @return void
	 */
	private function report( array $rows, array $columns ): void {
		new Reports(
			'takings',
			[
				'tabs'       => [ 'main' => [ 'label' => 'Main' ] ],
				'components' => [
					'orders' => [
						'type'          => 'table',
						'tab'           => 'main',
						'columns'       => $columns,
						'data_callback' => static fn(): array => [ 'rows' => $rows ],
					],
				],
			]
		);
	}

	/**
	 * The table component out of a refresh response.
	 *
	 * @return array<string, mixed>
	 */
	private function payload(): array {
		$request = new WP_REST_Request( 'GET', '/' );
		$request->set_param( 'report_id', 'takings' );
		$request->set_param( 'tab', 'main' );

		$response = RestApi::get_all_components_data( $request );
		$data     = is_array( $response ) ? $response : $response->get_data();

		return $data['components']['orders'] ?? [];
	}

	/**
	 * Cells arrive formatted, by the same formatter that renders the page.
	 */
	public function test_cells_are_formatted_before_they_are_sent(): void {
		$this->report(
			[ [ 'name' => 'Widget', 'sold' => 1204, 'takings' => 1050 ] ],
			[
				'name'    => 'Name',
				'sold'    => [ 'label' => 'Sold', 'format' => 'number' ],
				'takings' => [ 'label' => 'Takings', 'format' => 'currency' ],
			]
		);

		$row = $this->payload()['rows'][0] ?? [];

		$this->assertSame( 'Widget', $row['name'] ?? null, 'A column with no format is sent as it was.' );
		$this->assertSame( '1,204', $row['sold'] ?? null, 'A number column arrives unformatted.' );
		$this->assertSame( '$10.50', $row['takings'] ?? null, 'A currency column arrives unformatted.' );
	}

	/**
	 * A row's icon survives a refresh.
	 *
	 * The page draws a breakdown and a stat list with their pictures, and
	 * the script redraws both from this payload. Left out of it, every flag
	 * on the page would be there on load and gone thirty seconds later.
	 */
	public function test_a_rows_icon_is_sent_with_it(): void {
		new Reports(
			'takings',
			[
				'tabs'       => [ 'main' => [ 'label' => 'Main' ] ],
				'components' => [
					'countries' => [
						'type'          => 'breakdown',
						'tab'           => 'main',
						'data_callback' => static fn(): array => [
							'rows' => [
								[ 'label' => 'Japan', 'value' => 2, 'icon' => 'https://example.test/flags/jp.svg' ],
								[ 'label' => 'Not recorded', 'value' => 1 ],
							],
						],
					],
					'glance'    => [
						'type'          => 'stat_list',
						'tab'           => 'main',
						'data_callback' => static fn(): array => [
							'rows' => [
								[ 'label' => 'Top country', 'value' => 'Japan', 'format' => 'text', 'icon' => 'https://example.test/flags/jp.svg' ],
								[ 'label' => 'Best day', 'value' => 'Friday', 'format' => 'text' ],
							],
						],
					],
				],
			]
		);

		$request = new WP_REST_Request( 'GET', '/' );
		$request->set_param( 'report_id', 'takings' );
		$request->set_param( 'tab', 'main' );

		$components = RestApi::get_all_components_data( $request )->get_data()['components'];

		$this->assertSame( 'https://example.test/flags/jp.svg', $components['countries']['rows'][0]['icon'] ?? null );
		$this->assertSame( '', $components['countries']['rows'][1]['icon'] ?? null, 'A row without one says so with an empty string.' );
		$this->assertSame( 'https://example.test/flags/jp.svg', $components['glance']['rows'][0]['icon'] ?? null );
		$this->assertSame( '', $components['glance']['rows'][1]['icon'] ?? null );
	}

	/**
	 * Markup in a cell is sanitized, because the script writes it as HTML.
	 *
	 * The whole point. PHP's first render puts every cell through
	 * wp_kses_post(); the refresh put nothing through anything, so a script
	 * tag that was inert on page load ran as soon as the table refreshed.
	 */
	public function test_a_script_tag_in_a_cell_does_not_survive(): void {
		$this->report(
			[ [ 'name' => '<script>alert(1)</script>Widget' ] ],
			[ 'name' => 'Name' ]
		);

		$name = $this->payload()['rows'][0]['name'] ?? '';

		$this->assertStringNotContainsString( '<script', $name );
		$this->assertStringContainsString( 'Widget', $name, 'The rest of the value was thrown away with it.' );
	}

	/**
	 * Markup a report meant is kept.
	 *
	 * Escaping everything would be the easy answer and the wrong one: a
	 * formatter returning a badge is a feature, and this is the same rule the
	 * page render already applies rather than a stricter one invented here.
	 */
	public function test_markup_a_report_meant_is_kept(): void {
		$this->report(
			[ [ 'name' => '<strong>Widget</strong>' ] ],
			[ 'name' => 'Name' ]
		);

		$this->assertSame( '<strong>Widget</strong>', $this->payload()['rows'][0]['name'] ?? '' );
	}

	/**
	 * The unformatted values are sent alongside, for row action URLs.
	 *
	 * A row action's href substitutes {id} out of the row. Formatted for
	 * display an id is 1,204 and links to nothing, so the raw values travel
	 * too — and only the scalar ones, since nothing else can go in a URL.
	 */
	public function test_the_raw_values_travel_alongside(): void {
		$this->report(
			[ [ 'id' => 1204, 'meta' => [ 'nested' => true ], 'name' => 'Widget' ] ],
			[ 'id' => [ 'label' => 'ID', 'format' => 'number' ], 'name' => 'Name' ]
		);

		$payload = $this->payload();

		$this->assertSame( '1,204', $payload['rows'][0]['id'] ?? null, 'The display value is formatted.' );
		$this->assertSame( 1204, $payload['raw'][0]['id'] ?? null, 'The raw value is not.' );
		$this->assertArrayNotHasKey( 'meta', $payload['raw'][0] ?? [], 'A value that cannot go in a URL was sent anyway.' );

		// And it is not a cell either. There is no honest way to turn an
		// array into one — casting it warns and prints the word Array, which
		// is worse than an empty cell because it looks like data.
		$this->assertArrayNotHasKey( 'meta', $payload['rows'][0] ?? [] );
	}

	/**
	 * Columns can be a plain list of names.
	 *
	 * Three shapes are configuration a consumer already writes — a list of
	 * names, a map of name to label, a map of name to an array carrying a
	 * format — so all three are read rather than one being declared correct.
	 */
	public function test_columns_given_as_a_list_still_work(): void {
		$this->report( [ [ 'name' => 'Widget' ] ], [ 'name', 'sold' ] );

		$this->assertSame( 'Widget', $this->payload()['rows'][0]['name'] ?? null );
	}

	/**
	 * A table with no rows answers with no rows, not with an error.
	 */
	public function test_an_empty_table_is_an_empty_list(): void {
		$this->report( [], [ 'name' => 'Name' ] );

		$this->assertSame( [], $this->payload()['rows'] ?? null );
	}

	/**
	 * Everything the script writes as text arrives as text.
	 *
	 * The page prints these through esc_html(), where an entity is the
	 * character it stands for. The script sets textContent, where it is five
	 * letters: after the first refresh "Tom & Jerry" read "Tom &amp; Jerry",
	 * and 1 204 read "1&nbsp;204" on a site whose language writes thousands
	 * with a space.
	 */
	public function test_words_and_figures_arrive_as_text_and_not_entities(): void {
		$GLOBALS['fk_thousands'] = '&nbsp;';

		$rows = static fn(): array => [
			'rows' => [ [ 'label' => 'Tom & Jerry', 'value' => 12040, 'share' => 'R&amp;D' ] ],
		];

		new Reports(
			'takings',
			[
				'compact_tiles' => true,
				'tabs'          => [ 'main' => [ 'label' => 'Main' ] ],
				'components'    => [
					'sold'     => [
						'type'          => 'tile',
						'tab'           => 'main',
						'data_callback' => static fn(): array => [
							'value' => 12040,
							'note'  => number_format_i18n( 1204 ) . ' kits & loops',
							'state' => [ 'label' => 'Up & up', 'tone' => 'good' ],
						],
					],
					'goal'     => [
						'type'          => 'progress',
						'tab'           => 'main',
						'data_callback' => static fn(): array => [ 'value' => 1204, 'target' => 2408 ],
					],
					'products' => [ 'type' => 'breakdown', 'tab' => 'main', 'data_callback' => $rows ],
					'glance'   => [ 'type' => 'stat_list', 'tab' => 'main', 'data_callback' => $rows ],
				],
			]
		);

		$request = new WP_REST_Request( 'GET', '/' );
		$request->set_param( 'report_id', 'takings' );
		$request->set_param( 'tab', 'main' );

		$sent  = RestApi::get_all_components_data( $request )->get_data()['components'];
		$space = "\u{00A0}";

		$this->assertSame( "12{$space}040", $sent['sold']['exact_value'] ?? null );
		$this->assertSame( "1{$space}204 kits & loops", $sent['sold']['note'] ?? null );
		$this->assertSame( 'Up & up', $sent['sold']['state']['label'] ?? null );
		$this->assertSame( "1{$space}204 of 2{$space}408", $sent['goal']['formatted_figures'] ?? null );

		$this->assertSame( 'Tom & Jerry', $sent['products']['rows'][0]['label'] ?? null );
		$this->assertSame( 'R&D', $sent['products']['rows'][0]['share'] ?? null );
		$this->assertSame( "12{$space}040", $sent['products']['rows'][0]['formatted_value'] ?? null );

		$this->assertSame( 'Tom & Jerry', $sent['glance']['rows'][0]['label'] ?? null );
		$this->assertSame( "12{$space}040", $sent['glance']['rows'][0]['formatted_value'] ?? null );
	}
}
