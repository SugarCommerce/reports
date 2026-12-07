<?php
/**
 * Share bars, a tile's muted note and a column's tooltip.
 *
 * @package SugarCommerce\Reports
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Tests\Components;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Reports\Drawn;
use SugarCommerce\Reports\EmptyState;
use SugarCommerce\Reports\Share;
use SugarCommerce\Reports\TileData;

/**
 * A share bar is a ring laid flat: one bar of segments, each its share
 * wide, coloured by the row's own colour where it gives one, with the
 * legend under it. A tile can carry a muted line under its figure, and a
 * table's column a line that says what it means.
 */
final class ShareTest extends TestCase {

	/**
	 * Each part is a segment as wide as its share, with its figure and
	 * share in the legend and the tooltip; a row's own colour is kept.
	 */
	public function test_a_share_bar_draws_each_part_at_its_share(): void {
		$html = Share::body(
			[
				'rows' => [
					[
						'label'  => 'Stripe',
						'value'  => 7500,
						'colour' => '#f47230',
					],
					[
						'label' => 'PayPal <b>',
						'value' => 2500,
					],
				],
			],
			[
				'value_format' => 'currency',
				'currency'     => 'GBP',
			]
		);

		$this->assertStringContainsString( '<span class="reports-share-part" data-index="0" style="flex-grow:75;background:#f47230" data-tip="Stripe' . "\n" . '£75.00 · 75.0%"></span>', $html );

		// The first colour of the palette goes to the row without one.
		$this->assertStringContainsString( 'style="flex-grow:25;background:#3858e9"', $html );
		$this->assertStringContainsString( '<span class="reports-ring-value">£25.00</span><span class="reports-ring-share">25.0%</span>', $html );

		// A name out of somebody's database is plain text.
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( 'role="img" aria-label="Stripe 75.0%, PayPal 25.0%"', $html );
	}

	/**
	 * A tiny share keeps its real figure: the floor is the stylesheet's,
	 * so what is written is the share itself.
	 */
	public function test_a_tiny_share_is_still_its_real_share(): void {
		$html = Share::body(
			[
				'rows' => [
					[
						'label' => 'Big',
						'value' => 9990,
					],
					[
						'label' => 'Tiny',
						'value' => 10,
					],
				],
			],
			[ 'value_format' => 'integer' ]
		);

		$this->assertStringContainsString( 'flex-grow:0.1;', $html );
		$this->assertStringContainsString( '<span class="reports-ring-share">0.1%</span>', $html );
		$this->assertStringContainsString( 'min-width', (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/reports.css' ) );
	}

	/**
	 * Nothing to split is the empty state, and the type is one the page
	 * draws whole and a refresh sends drawn.
	 */
	public function test_a_share_bar_is_drawn_and_can_be_empty(): void {
		$this->assertTrue( Drawn::is( 'share' ) );
		$this->assertStringContainsString( 'Nothing here', Share::body( [ 'rows' => [] ], [ 'empty_message' => 'Nothing here' ] ) );

		$payload = Drawn::payload(
			'share',
			[
				'rows' => [
					[
						'label' => 'A',
						'value' => 1,
					],
				],
			],
			[]
		);

		$this->assertSame( 'share', $payload['type'] );
		$this->assertStringContainsString( 'reports-share-bar', $payload['html'] );
	}

	/**
	 * A tile's note is drawn under the figure and sent by a refresh.
	 */
	public function test_a_tile_carries_a_muted_note(): void {
		$renderer = self::renderer();

		$tile = $renderer->draw(
			'fees',
			[
				'type'          => 'tile',
				'title'         => 'Fees',
				'data_callback' => static fn(): array => [
					'value' => 12,
					'note'  => '2.9% of what was paid',
				],
			]
		);

		$this->assertStringContainsString( '<p class="reports-tile-note">2.9% of what was paid</p>', $tile );

		$plain = $renderer->draw(
			'plain',
			[
				'type'          => 'tile',
				'title'         => 'Orders',
				'data_callback' => static fn(): array => [ 'value' => 3 ],
			]
		);

		$this->assertStringNotContainsString( 'reports-tile-note', $plain );

		$payload = TileData::payload(
			[
				'value' => 12,
				'note'  => '<i>3.1%</i> of what was paid',
			],
			[],
			false
		);

		$this->assertSame( '3.1% of what was paid', $payload['note'] );
		$this->assertArrayNotHasKey( 'note', TileData::payload( [ 'value' => 1 ], [], false ) );
	}

	/**
	 * A tile's state is a pill on its title row, sent by a refresh; one
	 * with no words is none, and a tone nobody knows is neutral.
	 */
	public function test_a_tile_carries_a_state(): void {
		$renderer = self::renderer();

		$tile = $renderer->draw(
			'rate',
			[
				'type'          => 'tile',
				'title'         => 'Dispute rate',
				'data_callback' => static fn(): array => [
					'value' => '0.9%',
					'state' => [
						'label' => 'At <b>risk</b>',
						'tone'  => 'bad',
					],
				],
			]
		);

		$this->assertStringContainsString( '<span class="reports-tile-state" data-tone="bad">At risk</span>', $tile );

		$plain = $renderer->draw(
			'plain',
			[
				'type'          => 'tile',
				'title'         => 'Orders',
				'data_callback' => static fn(): array => [ 'value' => 3 ],
			]
		);

		$this->assertStringNotContainsString( 'reports-tile-state', $plain );

		$payload = TileData::payload(
			[
				'value' => 1,
				'state' => [
					'label' => 'Watch',
					'tone'  => 'orange',
				],
			],
			[],
			false
		);

		$this->assertSame(
			[
				'label' => 'Watch',
				'tone'  => 'neutral',
			],
			$payload['state']
		);
		$this->assertNull( TileData::payload( [ 'state' => [ 'label' => '' ] ], [], false )['state'] );
		$this->assertArrayNotHasKey( 'state', TileData::payload( [ 'value' => 1 ], [], false ) );
		$this->assertStringContainsString( 'hidden', TileData::state_html( null ) );
	}

	/**
	 * A column's tooltip is on its heading, for the pointer and a screen
	 * reader; a column without one is as it was.
	 */
	public function test_a_column_heading_can_say_what_it_means(): void {
		$table = self::renderer()->draw(
			'money',
			[
				'type'          => 'table',
				'title'         => 'By gateway',
				'columns'       => [
					'name' => 'Gateway',
					'kept' => [
						'label'   => 'You keep',
						'tooltip' => 'Paid, minus <em>refunds</em> and fees.',
					],
				],
				'data_callback' => static fn(): array => [
					'rows' => [
						[
							'name' => 'Stripe',
							'kept' => '£1.00',
						],
					],
				],
			]
		);

		$this->assertStringContainsString( 'class="has-tip"', $table );
		$this->assertStringContainsString( 'data-tip="Paid, minus refunds and fees." aria-description="Paid, minus refunds and fees."', $table );
		$this->assertSame( 1, substr_count( $table, 'data-tip=' ) );
	}

	/**
	 * A chart with `hide_when_empty` and no series of its own -- a line of
	 * the period before is not one -- is drawn hidden; with one, it shows.
	 */
	public function test_a_chart_with_no_series_can_hide_itself(): void {
		$chart = static fn( array $datasets ): array => [
			'type'            => 'chart',
			'title'           => 'Taken in over time',
			'hide_when_empty' => true,
			'data_callback'   => static fn(): array => [
				'labels'   => [ 'Mon', 'Tue' ],
				'datasets' => $datasets,
			],
		];

		$this->assertMatchesRegularExpression( '/data-component-id="t"\s+data-ajax-refresh="true"\s+hidden\s*>/', self::renderer()->draw( 't', $chart( [] ) ) );
		$this->assertMatchesRegularExpression( '/data-component-id="t"\s+data-ajax-refresh="true"\s+>/', self::renderer()->draw( 't', $chart( [ [ 'label' => 'Stripe', 'data' => [ 1, 2 ] ] ] ) ) );

		$this->assertTrue( EmptyState::nothing( [ 'datasets' => [ [ 'comparison' => true, 'data' => [ 1 ] ] ] ] ) );
		$this->assertFalse( EmptyState::nothing( [ 'datasets' => [ [ 'data' => [ 1 ] ] ] ] ) );
		$this->assertTrue( EmptyState::nothing( [ 'rows' => [] ] ) );
	}

	/**
	 * Something that draws one component and hands back what it printed.
	 *
	 * @return object
	 */
	private static function renderer(): object {
		return new class() {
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
	}
}
