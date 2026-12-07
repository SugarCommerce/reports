<?php
/**
 * A report's exports, through sugarcommerce/exports.
 *
 * @package SugarCommerce\Reports
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Tests\Exports;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Exports\Export;
use SugarCommerce\Exports\Exports;
use SugarCommerce\Exports\Run;
use SugarCommerce\Exports\Runner;
use SugarCommerce\Reports\Registry;
use SugarCommerce\Reports\Reports;

/**
 * The report keeps its cards and says what a row is; the exports library
 * writes the file. Every callback a report's export was ever given is
 * called as it always was, and the file is the file it always was.
 */
final class ExportsTest extends TestCase {

	/**
	 * What the callbacks were handed.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $asked = [];

	/**
	 * Runs written, to clear away.
	 *
	 * @var Run[]
	 */
	private array $runs = [];

	/**
	 * Forget the report, its exports and their files.
	 */
	protected function tearDown(): void {
		foreach ( $this->runs as $run ) {
			$run->delete();
		}

		foreach ( [ 'takings', 'lazy_takings' ] as $id ) {
			Registry::instance()->unregister( $id );

			foreach ( [ 'orders', 'refunds', 'log' ] as $key ) {
				Exports::unregister( $id . '-' . $key );
			}
		}

		unset( $GLOBALS['rp_caps'] );
	}

	/**
	 * A report with an orders export of seven rows, read by key.
	 *
	 * @param string $id    The report.
	 * @param bool   $lazy  Whether it is built only when asked.
	 *
	 * @return Reports
	 */
	private function report( string $id = 'takings', bool $lazy = false ): Reports {
		$config = [
			'capability'     => 'view_takings',
			'default_preset' => 'last_30',
			'exports'        => [
				'orders' => [
					'title'          => 'Orders',
					'batch_size'     => 3,
					'headers'        => [
						'number' => 'Order',
						'total'  => 'Total',
					],
					'filename'       => function ( array $range, array $export ): string {
						$this->asked['filename'][] = $range;

						return 'orders-' . substr( (string) $range['start'], 0, 10 );
					},
					'total_callback' => function ( array $args ): int {
						$this->asked['total'][] = $args;

						return 7;
					},
					'data_callback'  => function ( array $args ): array {
						$this->asked['data'][] = $args;

						$after = (int) ( $args['after'] ?? 0 );
						$rows  = [];

						for ( $id = $after + 1; $id <= min( 7, $after + (int) $args['limit'] ); $id++ ) {
							$rows[] = [
								'number' => '#' . $id,
								'total'  => -1 * $id,
							];
						}

						return [
							'rows'   => $rows,
							'cursor' => [] === $rows ? null : $after + count( $rows ),
						];
					},
				],
			],
		];

		return Reports::register( $id, $lazy ? [ 'build' => static fn(): array => $config ] : $config );
	}

	/**
	 * Each of the report's exports is the library's, by the report's name
	 * and its own, with the report's capability.
	 */
	public function test_a_reports_export_is_registered_with_the_library(): void {
		$this->report();

		$export = Exports::get( 'takings-orders' );

		$this->assertInstanceOf( Export::class, $export );
		$this->assertSame( 'Orders', $export->title() );
		$this->assertSame( 'view_takings', $export->capability() );
		$this->assertSame( [
			'number' => 'Order',
			'total' => 'Total',
		], $export->columns() );
		$this->assertSame( 3, $export->batch_size() );
	}

	/**
	 * A report built only when asked is not built by registering, and its
	 * exports are there by name all the same -- for a background action or
	 * a download link, on a request that never draws the report.
	 */
	public function test_a_lazy_reports_exports_are_found_by_name(): void {
		$report = $this->report( 'lazy_takings', true );

		$this->assertFalse( $report->is_built() );
		$this->assertInstanceOf( Export::class, Exports::get( 'lazy_takings-orders' ) );
		$this->assertTrue( $report->is_built() );
	}

	/**
	 * An export added to a report that is already registered is the
	 * library's too.
	 */
	public function test_an_added_export_is_registered(): void {
		$this->report()->add_export(
			'refunds',
			[
				'total_callback' => static fn(): int => 1,
				'data_callback'  => static fn(): array => [],
			]
		);

		$this->assertInstanceOf( Export::class, Exports::get( 'takings-refunds' ) );
	}

	/**
	 * The card's period and filters become the date range and the filters
	 * every callback is handed, resolved as the screen resolves them, and
	 * the file is what the report always wrote.
	 */
	public function test_the_callbacks_are_called_as_they_always_were(): void {
		$this->report();

		$export = Exports::get( 'takings-orders' );
		$run    = Runner::start(
			$export,
			[
				'date_preset' => 'custom',
				'date_start'  => '2026-01-01',
				'date_end'    => '2026-01-31',
				'filters'     => [
					'status'  => '<b>refunded</b>',
					'country' => [ 'GB', 'FR' ],
				],
			],
			false,
			1
		);

		$this->assertInstanceOf( Run::class, $run );

		$this->runs[] = $run;

		while ( $run->is_running() ) {
			$this->assertInstanceOf( Run::class, Runner::batch( $run, $export ) );
		}

		$total = $this->asked['total'][0];

		$this->assertSame( '2026-01-01', substr( (string) $total['date_range']['start'], 0, 10 ) );
		$this->assertSame( 'custom', $total['date_range']['preset'] );
		$this->assertSame( [
			'status' => 'refunded',
			'country' => [ 'GB', 'FR' ],
		], $total['filters'] );

		$this->assertSame( [ null, 3, 6 ], array_column( $this->asked['data'], 'after' ) );
		$this->assertSame( [ 0, 3, 6 ], array_column( $this->asked['data'], 'offset' ) );
		$this->assertSame( $total['date_range'], $this->asked['data'][2]['date_range'] );

		$this->assertSame( $total['date_range'], $this->asked['filename'][0] );
		$this->assertStringStartsWith( 'orders-2026-01-01-', $run->filename() );

		$this->assertSame(
			"\xEF\xBB\xBF" . "Order,Total\n#1,-1\n#2,-2\n#3,-3\n#4,-4\n#5,-5\n#6,-6\n#7,-7\n",
			file_get_contents( $run->file() )
		);
	}

	/**
	 * The card draws the library's controls, with the export's own words on
	 * the button, and nothing for somebody without the capability.
	 */
	public function test_the_card_draws_the_librarys_controls(): void {
		$report = $this->report();
		$export = $report->find_export_config( 'orders' );
		$export = array_merge( $export, [ 'button_text' => 'Export CSV' ] );

		$GLOBALS['rp_caps'] = [ 'view_takings' ];

		$html = self::capture( $report, $export );

		$this->assertStringContainsString( 'data-sugarcommerce-exports="takings-orders"', $html );
		$this->assertStringContainsString( '<span class="button-text">Export CSV</span>', $html );

		$GLOBALS['rp_caps'] = [ 'read' ];

		$this->assertStringNotContainsString( 'sugarcommerce-exports', self::capture( $report, $export ) );
	}

	/**
	 * A card can be for an export the plugin registered itself: the card
	 * draws that one's controls, and the report registers nothing of its
	 * own for it -- added at the start or later.
	 */
	public function test_a_card_can_name_an_export_registered_elsewhere(): void {
		Exports::register(
			'takings_log',
			[
				'title'      => 'Log',
				'capability' => 'view_takings',
				'columns'    => [ 'what' => 'What' ],
				'count'      => static fn(): int => 1,
				'rows'       => static fn(): array => [ [ 'what' => 'Logged in' ] ],
			]
		);

		$report = Reports::register(
			'takings',
			[
				'capability' => 'view_takings',
				'exports'    => [
					// Callbacks or not: the named export is the one used.
					'log' => [
						'title'          => 'Log',
						'export'         => 'takings_log',
						'total_callback' => static fn(): int => 2,
						'data_callback'  => static fn(): array => [],
					],
				],
			]
		);

		$report->add_export(
			'refunds',
			[
				'export'         => 'takings_log',
				'total_callback' => static fn(): int => 2,
				'data_callback'  => static fn(): array => [],
			]
		);

		$this->assertNull( Exports::get( 'takings-log' ), 'Nothing of the report\'s own.' );
		$this->assertNull( Exports::get( 'takings-refunds' ) );

		$GLOBALS['rp_caps'] = [ 'view_takings' ];

		$html = self::capture( $report, (array) $report->find_export_config( 'log' ) );

		$this->assertStringContainsString( 'data-sugarcommerce-exports="takings_log"', $html );
		$this->assertStringNotContainsString( 'takings-log', $html );

		Exports::unregister( 'takings_log' );
	}

	/**
	 * One export's card, as markup.
	 *
	 * @param Reports              $report The report.
	 * @param array<string, mixed> $export The export.
	 *
	 * @return string
	 */
	private static function capture( Reports $report, array $export ): string {
		$render = new \ReflectionMethod( $report, 'render_export_card' );

		ob_start();
		$render->invoke( $report, 'orders', $export );

		return (string) ob_get_clean();
	}
}
