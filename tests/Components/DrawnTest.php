<?php
/**
 * Maps, rings, waterfalls, tile trends and short figures.
 *
 * @package SugarCommerce\Reports
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Tests\Components;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Reports\EmptyState;
use SugarCommerce\Reports\Format;
use SugarCommerce\Reports\Map;
use SugarCommerce\Reports\Registry;
use SugarCommerce\Reports\Reports;
use SugarCommerce\Reports\RestApi;
use SugarCommerce\Reports\Ring;
use SugarCommerce\Reports\TileData;
use SugarCommerce\Reports\Trend;
use SugarCommerce\Reports\Waterfall;
use WP_REST_Request;

/**
 * The components drawn whole on the server, and the two things a tile
 * gained: a short figure with the exact one kept, and the period's shape.
 *
 * Each is drawn by one piece of PHP for the page and the refresh alike, so
 * what is pinned here is what both show: the arithmetic (a map's steps and
 * shares, a ring's arcs, a waterfall's running figure), the money (minor
 * units stay minor units), and the escaping of names that came out of
 * somebody's database.
 */
final class DrawnTest extends TestCase {

	/**
	 * Forget the report.
	 */
	protected function tearDown(): void {
		Registry::instance()->unregister( 'drawn' );
	}

	/**
	 * Big money and big counts shorten to three figures with a suffix.
	 */
	public function test_a_big_figure_is_shortened(): void {
		$this->assertSame( '£667k', Format::compact( 66700735, 'currency', 'GBP' ) );
		$this->assertSame( '£12.3k', Format::compact( '12345.67', 'currency', 'GBP' ) );
		$this->assertSame( '13.7k', Format::compact( 13683, 'integer' ) );
		$this->assertSame( '1.23M', Format::compact( 1234567, 'number' ) );
		$this->assertSame( '¥12.3M', Format::compact( 12345600, 'currency', 'JPY' ) );
		$this->assertSame( '-$15k', Format::compact( -1500000, 'currency', 'USD' ) );
	}

	/**
	 * 999,950 is a million, not "1000k"; 12,000 is "12k", not "12.0k".
	 */
	public function test_a_short_figure_rolls_over_and_drops_noughts(): void {
		$this->assertSame( '1M', Format::compact( 999950, 'number' ) );
		$this->assertSame( '12k', Format::compact( 12000, 'number' ) );
	}

	/**
	 * Under ten thousand, and anything that is not money or a count, is
	 * printed as it is.
	 */
	public function test_a_small_figure_or_a_rate_is_not_shortened(): void {
		$this->assertNull( Format::compact( 999999, 'currency', 'GBP' ) );
		$this->assertNull( Format::compact( 9999, 'integer' ) );
		$this->assertNull( Format::compact( 250000, 'percentage' ) );
		$this->assertNull( Format::compact( 'a lot', 'number' ) );
	}

	/**
	 * A short figure keeps the exact one: as the tooltip and for a screen
	 * reader, the short one hidden from it.
	 */
	public function test_a_tile_keeps_the_exact_figure_beside_the_short_one(): void {
		$tile = [
			'value_format' => 'currency',
			'currency'     => 'GBP',
		];

		$html = TileData::value_html( 66700735, $tile, true );

		$this->assertStringContainsString( '<span class="reports-tile-short" aria-hidden="true">£667k</span>', $html );
		$this->assertStringContainsString( '<span class="screen-reader-text">£667,007.35</span>', $html );

		// Not asked for: the exact figure alone, as it always was.
		$this->assertSame( '£667,007.35', TileData::value_html( 66700735, $tile, false ) );

		// A tile's own `compact` wins over the report's.
		$this->assertFalse( TileData::compacts( [ 'compact' => false ], true ) );
		$this->assertTrue( TileData::compacts( [], true ) );
	}

	/**
	 * A refresh sends the short figure and the exact one, and the trend.
	 */
	public function test_a_refreshed_tile_carries_the_exact_figure_and_its_trend(): void {
		$payload = TileData::payload(
			[
				'value'          => 66700735,
				'previous_value' => 50000000,
				'trend'          => [
					[
						'label' => 'Week 1',
						'value' => 100,
					],
					[
						'label' => 'Week 2',
						'value' => 300,
					],
				],
			],
			[
				'value_format' => 'currency',
				'currency'     => 'GBP',
			],
			true
		);

		$this->assertSame( '£667k', $payload['formatted_value'] );
		$this->assertSame( '£667,007.35', $payload['exact_value'] );
		$this->assertSame( 'up', $payload['change_direction'] );
		$this->assertStringContainsString( 'reports-tile-trend', $payload['trend_html'] );
	}

	/**
	 * A trend's points carry their bucket and their exact value, in the
	 * tile's money, for the tooltip.
	 */
	public function test_a_trend_point_says_its_bucket_and_its_value(): void {
		$html = Trend::html(
			[
				[
					'label' => '2–8 Nov',
					'value' => 4900,
				],
				[
					'label' => '9–15 Nov',
					'value' => 9800,
				],
				[
					'label' => '<b>16–22 Nov</b>',
					'value' => 0,
				],
			],
			[
				'value_format' => 'currency',
				'currency'     => 'GBP',
			]
		);

		$this->assertSame( 3, substr_count( $html, 'class="reports-trend-hit"' ) );
		$this->assertStringContainsString( 'data-tip="2–8 Nov' . "\n" . '£49.00"', $html );
		$this->assertStringContainsString( 'data-tip="9–15 Nov' . "\n" . '£98.00"', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( 'reports-trend-line', $html );

		// The tallest point is at the top of the drawing, half of it half
		// way down, a nought on the floor.
		$this->assertStringContainsString( 'points="0,15.5 50,3 100,28"', $html );
	}

	/**
	 * Bars when asked, and nothing for a period of noughts or one point.
	 */
	public function test_a_trend_draws_bars_and_nothing_for_nothing(): void {
		$bars = Trend::html( [ 1, 2, 3, 4 ], [ 'trend_style' => 'bars' ] );

		$this->assertSame( 4, substr_count( $bars, 'class="reports-trend-bar"' ) );
		$this->assertSame( '', Trend::html( [ 0, 0, 0 ], [] ) );
		$this->assertSame( '', Trend::html( [ 5 ], [] ) );
		$this->assertSame( '', Trend::html( null, [] ) );
	}

	/**
	 * A map shades by rank in five steps, so the small markets show.
	 */
	public function test_a_map_shades_countries_by_rank(): void {
		$countries = Map::countries(
			[
				'rows' => [
					[
						'code' => 'us',
						'label' => 'United States',
						'value' => 100000,
					],
					[
						'code' => 'GB',
						'label' => 'United Kingdom',
						'value' => 900,
					],
					[
						'code' => 'DE',
						'label' => 'Germany',
						'value' => 800,
					],
					[
						'code' => 'FR',
						'label' => 'France',
						'value' => 700,
					],
					[
						'code' => 'ES',
						'label' => 'Spain',
						'value' => 600,
					],
					[
						'code' => '',
						'label' => 'Not recorded',
						'value' => 5000,
					],
					[
						'code' => 'IT',
						'label' => 'Italy',
						'value' => 0,
					],
				],
			]
		);

		$this->assertSame( [ 'US', 'GB', 'DE', 'FR', 'ES' ], array_keys( $countries ) );
		$this->assertSame(
			[
				'US' => 5,
				'GB' => 4,
				'DE' => 3,
				'FR' => 2,
				'ES' => 1,
			],
			Map::steps( $countries )
		);
	}

	/**
	 * The line under the map: how many, the share of the world, and the
	 * share of the whole the top three took -- of the whole with the
	 * orders that have no country.
	 */
	public function test_a_map_says_how_many_and_how_concentrated(): void {
		$data = [
			'rows'  => [
				[
					'code' => 'US',
					'value' => 500,
				],
				[
					'code' => 'GB',
					'value' => 200,
				],
				[
					'code' => 'DE',
					'value' => 100,
				],
				[
					'code' => 'FR',
					'value' => 100,
				],
			],
			'total' => 1000,
		];

		$this->assertSame(
			'4 countries · 2% of the world · 80% of revenue from 3 countries',
			Map::figures( Map::countries( $data ), $data, [ 'top_share' => '%1$s of revenue from %2$s countries' ] )
		);

		// Three or fewer: no "from 3 countries", which would be the count
		// said again.
		$few = [
			'rows' => [
				[
					'code' => 'US',
					'value' => 1,
				],
			],
		];

		$this->assertSame( '1 country · 0% of the world', Map::figures( Map::countries( $few ), $few, [] ) );
	}

	/**
	 * The map's markup: where the drawing is, what the script shades it
	 * with, a table for a screen reader, the names escaped.
	 */
	public function test_a_map_draws_its_shades_and_a_table(): void {
		$html = Map::body(
			[
				'rows' => [
					[
						'code' => 'GB',
						'label' => '<script>x</script>United Kingdom',
						'value' => 4900,
						'note' => '12 orders',
					],
				],
			],
			[
				'title'        => 'Sales by country',
				'value_format' => 'currency',
				'currency'     => 'GBP',
				'filter'       => 'country',
			]
		);

		$this->assertStringContainsString( 'data-map-src="', $html );
		$this->assertStringContainsString( 'maps/world-110m.svg', $html );
		$this->assertStringContainsString( 'data-map-filter="country"', $html );
		$this->assertStringContainsString( '<th scope="row">United Kingdom</th><td>£49.00 · 12 orders</td>', $html );
		$this->assertStringNotContainsString( '<script>', $html );

		$shades = json_decode( html_entity_decode( (string) preg_replace( '/.*data-map-shades="([^"]*)".*/s', '$1', $html ) ), true );

		$this->assertSame( [ 'GB' => [ 5, "United Kingdom\n£49.00 · 12 orders" ] ], $shades );
	}

	/**
	 * A map with nothing on it says so, and draws no map.
	 */
	public function test_an_empty_map_is_an_empty_state(): void {
		$html = Map::body( [ 'rows' => [] ], [ 'empty_message' => 'No orders.' ] );

		$this->assertStringContainsString( 'No orders.', $html );
		$this->assertStringNotContainsString( 'reports-map-canvas', $html );
	}

	/**
	 * The drawing ships with the library: Natural Earth's countries, keyed
	 * by their ISO codes, small enough to fetch.
	 */
	public function test_the_map_is_a_small_svg_keyed_by_country(): void {
		$svg = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/' . Map::ASSET );

		$this->assertStringStartsWith( '<svg', $svg );
		$this->assertLessThan( 100 * 1024, strlen( $svg ) );
		$this->assertGreaterThan( 150, substr_count( $svg, 'data-code="' ) );

		foreach ( [ 'GB', 'US', 'FR', 'NO', 'JP', 'BR', 'AU', 'ZA' ] as $code ) {
			$this->assertStringContainsString( 'data-code="' . $code . '"', $svg, $code );
		}

		$this->assertStringNotContainsString( '<script', $svg );
	}

	/**
	 * A ring's arcs are its shares, from twelve o'clock round, each in the
	 * colour of its place in the list.
	 */
	public function test_a_ring_draws_each_share_in_order(): void {
		$html = Ring::body(
			[
				'rows' => [
					[
						'label' => 'New',
						'value' => 25,
					],
					[
						'label' => 'Returning',
						'value' => 75,
					],
				],
			],
			[ 'value_format' => 'integer' ]
		);

		// A quarter, less the gap between parts, starting at the top.
		$this->assertStringContainsString( 'stroke="#3858e9" stroke-dasharray="24.2 75.8" stroke-dashoffset="25"', $html );
		// Then three quarters, starting where the first ended.
		$this->assertStringContainsString( 'stroke="#f47230" stroke-dasharray="74.2 25.8" stroke-dashoffset="0"', $html );
		$this->assertStringContainsString( '<span class="reports-ring-share">25.0%</span>', $html );
		$this->assertStringContainsString( 'data-tip="New' . "\n" . '25 · 25.0%"', $html );
		$this->assertStringContainsString( '<strong>100</strong>', $html );
	}

	/**
	 * Past six parts, the smallest are one, "Other"; money stays minor
	 * units in the legend and is shortened in the middle.
	 */
	public function test_a_ring_folds_the_smallest_parts_and_keeps_its_money(): void {
		$rows = [];

		foreach ( range( 1, 8 ) as $at ) {
			$rows[] = [
				'label' => 'Part ' . $at,
				'value' => ( 10 - $at ) * 1000000,
			];
		}

		$parts = Ring::parts( [ 'rows' => $rows ], [] );

		$this->assertCount( Ring::MOST, $parts );
		$this->assertSame( 'Other', $parts[5]['label'] );
		$this->assertSame( 4000000 + 3000000 + 2000000, $parts[5]['value'] );

		$html = Ring::body(
			[ 'rows' => $rows ],
			[
				'value_format' => 'currency',
				'currency'     => 'GBP',
			]
		);

		$this->assertStringContainsString( '£90,000.00', $html );
		$this->assertStringContainsString( '<strong>£440k</strong>', $html );
	}

	/**
	 * A waterfall runs from its start to where it ends, each step a bar
	 * where it falls, a fee nobody charged left out.
	 */
	public function test_a_waterfall_steps_down_to_what_is_kept(): void {
		$data = [
			'rows' => [
				[
					'label' => 'Gross',
					'value' => 10000,
					'kind' => 'start',
				],
				[
					'label' => 'Fees',
					'value' => 500,
					'kind' => 'less',
				],
				[
					'label' => 'Platform',
					'value' => 0,
					'kind' => 'less',
					'optional' => true,
				],
				[
					'label' => 'Refunds',
					'value' => 1500,
					'kind' => 'less',
				],
				[
					'label' => 'Kept',
					'kind' => 'total',
				],
			],
		];

		$steps = Waterfall::steps( $data );

		$this->assertSame( [ 'Gross', 'Fees', 'Refunds', 'Kept' ], array_column( $steps, 'label' ) );
		$this->assertSame( 8000, $steps[3]['raw'] );

		$html = Waterfall::body(
			$data,
			[
				'value_format' => 'currency',
				'currency'     => 'GBP',
			]
		);

		$this->assertStringContainsString( 'left:95%;width:5%', $html );
		$this->assertStringContainsString( 'left:80%;width:15%', $html );
		$this->assertStringContainsString( '<span class="reports-waterfall-value">−£5.00</span>', $html );
		$this->assertStringContainsString( '<span class="reports-waterfall-value">£80.00</span>', $html );
		$this->assertStringContainsString( '<span class="reports-waterfall-share">15.0%</span>', $html );
		$this->assertStringNotContainsString( 'Platform', $html );
	}

	/**
	 * A waterfall with nothing taken is an empty state, not a row of
	 * noughts.
	 */
	public function test_an_empty_waterfall_is_an_empty_state(): void {
		$html = Waterfall::body( [
			'rows' => [
				[
					'label' => 'Gross',
					'value' => 0,
					'kind' => 'start',
				],
			],
		], [ 'empty_message' => 'Nothing yet.' ] );

		$this->assertStringContainsString( 'Nothing yet.', $html );
		$this->assertStringNotContainsString( 'reports-waterfall-row', $html );
	}

	/**
	 * The page and a refresh draw the same markup, and a report's
	 * `compact_tiles` reaches the refresh.
	 */
	public function test_a_refresh_sends_the_drawing_the_page_had(): void {
		$map = [
			'type'          => 'map',
			'tab'           => 'main',
			'data_callback' => static fn(): array => [
				'rows' => [
					[
						'code' => 'GB',
						'label' => 'UK',
						'value' => 5,
					],
				],
			],
		];

		new Reports(
			'drawn',
			[
				'compact_tiles' => true,
				'tabs'          => [ 'main' => [ 'label' => 'Main' ] ],
				'components'    => [
					'where'   => $map,
					'takings' => [
						'type'          => 'tile',
						'tab'           => 'main',
						'value_format'  => 'currency',
						'currency'      => 'GBP',
						'data_callback' => static fn(): array => [ 'value' => 66700735 ],
					],
				],
			]
		);

		$request = new WP_REST_Request( 'GET', '/' );
		$request->set_param( 'report_id', 'drawn' );
		$request->set_param( 'tab', 'main' );

		$response   = RestApi::get_all_components_data( $request );
		$components = ( is_array( $response ) ? $response : $response->get_data() )['components'];

		$this->assertSame( 'map', $components['where']['type'] );
		// The title a component is given when it names none is the
		// table's caption on the page and in the refresh alike.
		$this->assertSame( Map::body( [
			'rows' => [
				[
					'code' => 'GB',
					'label' => 'UK',
					'value' => 5,
				],
			],
		], $map + [ 'title' => 'Where' ] ), $components['where']['html'] );
		$this->assertSame( '£667k', $components['takings']['formatted_value'] );
		$this->assertSame( '£667,007.35', $components['takings']['exact_value'] );
	}

	/**
	 * On the page: each in its card, with its data, and a tile with its
	 * short figure, the exact one as its tooltip, and its trend.
	 */
	public function test_the_page_draws_them_in_their_cards(): void {
		$renderer = new class() {
			use \SugarCommerce\Reports\Traits\Reports\ComponentRenderer;

			/**
			 * @var array<string, mixed>
			 */
			protected array $date_range = [
				'start' => '2026-08-01',
				'end' => '2026-08-31',
				'preset' => 'this_month',
			];

			/**
			 * @var array<string, mixed>
			 */
			protected array $config = [ 'compact_tiles' => true ];

			/**
			 * The period label.
			 *
			 * @return string
			 */
			protected function get_period_label(): string {
				return 'This month';
			}

			/**
			 * Render one and hand back what it printed.
			 *
			 * @param string               $id        Component id.
			 * @param array<string, mixed> $component Its configuration.
			 *
			 * @return string
			 */
			public function draw( string $id, array $component ): string {
				ob_start();
				$this->render_component( $id, $component );

				return (string) ob_get_clean();
			}
		};

		$ring = $renderer->draw(
			'split',
			[
				'type'          => 'ring',
				'title'         => 'New and returning',
				'data_callback' => static fn(): array => [
					'rows' => [
						[
							'label' => 'New',
							'value' => 1,
						],
					],
				],
			]
		);

		$this->assertStringContainsString( 'class="reports-drawn-wrapper reports-ring-wrapper reports-component--half" data-component-id="split" data-component-type="ring"', $ring );
		$this->assertStringContainsString( '<h3 class="reports-drawn-title">New and returning</h3>', $ring );
		$this->assertStringContainsString( 'reports-ring-part', $ring );

		$tile = $renderer->draw(
			'takings',
			[
				'type'          => 'tile',
				'title'         => 'Net revenue',
				'value_format'  => 'currency',
				'currency'      => 'GBP',
				'data_callback' => static fn(): array => [
					'value' => 66700735,
					'trend' => [ 1, 2, 3 ],
				],
			]
		);

		$this->assertStringContainsString( 'title="£667,007.35"', $tile );
		$this->assertStringContainsString( '>£667k</span>', $tile );
		$this->assertStringContainsString( 'reports-tile-trend--line', $tile );
	}

	/**
	 * With `hide_when_empty`, a ring or a breakdown with nothing in its
	 * period is drawn hidden, and its refresh says whether to hide it; a
	 * ring's part with a `url` names it as a link.
	 */
	public function test_a_list_with_nothing_hides_itself_and_a_part_can_link(): void {
		$rows = [ 'rows' => [] ];

		new Reports(
			'hiding',
			[
				'tabs'       => [ 'main' => [ 'label' => 'Main' ] ],
				'components' => [
					'empty' => [
						'type'            => 'ring',
						'tab'             => 'main',
						'hide_when_empty' => true,
						'data_callback'   => static function () use ( &$rows ): array {
							return $rows;
						},
					],
					'kept'  => [
						'type'          => 'ring',
						'tab'           => 'main',
						'data_callback' => static fn(): array => [ 'rows' => [] ],
					],
				],
			]
		);

		$request = new WP_REST_Request( 'GET', '/' );
		$request->set_param( 'report_id', 'hiding' );
		$request->set_param( 'tab', 'main' );

		$read = static function () use ( $request ): array {
			$response = RestApi::get_all_components_data( $request );

			return ( is_array( $response ) ? $response : $response->get_data() )['components'];
		};

		$this->assertTrue( $read()['empty']['hidden'] );
		$this->assertArrayNotHasKey( 'hidden', $read()['kept'] );

		$rows = [
			'rows' => [
				[
					'label' => 'Stripe',
					'value' => 3,
					'url'   => 'https://example.com/gateways',
				],
				[
					'label' => 'PayPal',
					'value' => 1,
				],
			],
		];

		$this->assertFalse( $read()['empty']['hidden'] );
		$this->assertStringContainsString( '<a href="https://example.com/gateways">Stripe</a>', Ring::body( $rows, [] ) );
		$this->assertStringContainsString( '<span class="reports-ring-label">PayPal', Ring::body( $rows, [] ) );

		$this->assertTrue( EmptyState::nothing( [ 'rows' => [] ] ) );
		$this->assertTrue( EmptyState::nothing( [] ) );
		$this->assertFalse( EmptyState::nothing( $rows ) );
	}

	/**
	 * On the page, a list that hides itself with nothing in it is hidden;
	 * with something, or without the flag, it is not.
	 */
	public function test_the_page_hides_an_empty_list_that_asks(): void {
		$renderer = new class() {
			use \SugarCommerce\Reports\Traits\Reports\ComponentRenderer;

			/**
			 * @var array<string, mixed>
			 */
			protected array $date_range = [
				'start'  => '2026-08-01',
				'end'    => '2026-08-31',
				'preset' => 'this_month',
			];

			/**
			 * @var array<string, mixed>
			 */
			protected array $config = [];

			/**
			 * The period label.
			 *
			 * @return string
			 */
			protected function get_period_label(): string {
				return 'This month';
			}

			/**
			 * Render one and hand back what it printed.
			 *
			 * @param string               $id        Component id.
			 * @param array<string, mixed> $component Its configuration.
			 *
			 * @return string
			 */
			public function draw( string $id, array $component ): string {
				ob_start();
				$this->render_component( $id, $component );

				return (string) ob_get_clean();
			}
		};

		$some = static fn(): array => [
			'rows' => [
				[
					'label' => 'A',
					'value' => 1,
				],
			],
		];
		$none = static fn(): array => [ 'rows' => [] ];

		foreach ( [ 'ring', 'breakdown' ] as $type ) {
			$this->assertMatchesRegularExpression( '/data-component-type="' . $type . '"\s*hidden>/', $renderer->draw( 'x', [ 'type' => $type, 'hide_when_empty' => true, 'data_callback' => $none ] ) );
			$this->assertDoesNotMatchRegularExpression( '/data-component-type="' . $type . '"\s*hidden>/', $renderer->draw( 'x', [ 'type' => $type, 'hide_when_empty' => true, 'data_callback' => $some ] ) );
			$this->assertDoesNotMatchRegularExpression( '/data-component-type="' . $type . '"\s*hidden>/', $renderer->draw( 'x', [ 'type' => $type, 'data_callback' => $none ] ) );
		}
	}

	/**
	 * Series with no colour of their own take the palette in its order;
	 * one with a colour keeps it, unless it is too pale for white or too
	 * like one given before it.
	 */
	public function test_series_colours_stay_apart_and_readable(): void {
		$this->assertSame(
			[
				'a' => Ring::COLOURS[0],
				'b' => Ring::COLOURS[1],
				'c' => Ring::COLOURS[2],
			],
			\SugarCommerce\Reports\Palette::distinct(
				[
					'a' => '',
					'b' => '',
					'c' => '',
				]
			)
		);

		$this->assertSame(
			[
				'loops' => '#ee7fac',
				// A hair from Loops' pink: the palette's first.
				'kits'  => Ring::COLOURS[0],
				// Lemon chiffon: too pale on white. Not the palette's
				// orange either, which is too like Loops' own pink.
				'pads'  => Ring::COLOURS[2],
				'drums' => '#123456',
			],
			\SugarCommerce\Reports\Palette::distinct(
				[
					'loops' => '#EE7FAC',
					'kits'  => '#ef80ad',
					'pads'  => '#fffacd',
					'drums' => '#123456',
				]
			)
		);
	}

	/**
	 * A thing with a colour of its own draws its initials, or its icon, on
	 * it; and a refresh sends the same tile.
	 */
	public function test_a_picture_can_be_a_tile_of_its_own_colour(): void {
		$monogram = \SugarCommerce\Reports\Pictures::row(
			[
				'thumbnail' => [
					'sign'       => 'LO',
					'background' => '#4f46e5',
					'color'      => '#ffffff',
				],
			],
			24
		);

		$this->assertStringContainsString( 'background:#4f46e5;color:#ffffff', $monogram );
		$this->assertStringContainsString( '>LO</span>', $monogram );

		$icon = \SugarCommerce\Reports\Pictures::payload(
			[
				'thumbnail' => [
					'icon'       => 'heroicons-outline:star',
					'background' => '#4f46e5',
					'color'      => 'javascript:alert(1)',
				],
			],
			24
		);

		$this->assertStringContainsString( 'background:#4f46e5', $icon['icon_html'] );
		$this->assertStringContainsString( '<svg', $icon['icon_html'] );
		$this->assertStringNotContainsString( 'javascript', $icon['icon_html'] );
	}
}
