<?php
/**
 * A tab's exports as groups of rows.
 *
 * @package SugarCommerce\Reports
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Tests\Exports;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Exports\Exports;
use SugarCommerce\Reports\Format;
use SugarCommerce\Reports\Registry;
use SugarCommerce\Reports\Reports;

/**
 * `'exports_layout' => 'list'`: a card a group, in the groups' order, a row
 * an export with its icon, its line and its button; its filters behind a
 * closed "Options" saying how many are set; a closed group a disclosure, a
 * hidden one not drawn, and anything in no group last.
 */
final class ExportListTest extends TestCase {

	protected function tearDown(): void {
		Registry::instance()->unregister( 'takings' );

		foreach ( [ 'orders', 'refunds', 'tax', 'secret', 'stray' ] as $key ) {
			Exports::unregister( 'takings-' . $key );
		}

		unset( $GLOBALS['rp_caps'] );
	}

	/**
	 * The tab, drawn.
	 *
	 * @param array<string, mixed> $config What differs from a list of five.
	 *
	 * @return string
	 */
	private function draw( array $config = [] ): string {
		$GLOBALS['rp_caps'] = [ 'manage_options' ];

		$export = static fn( string $title, string $group, array $more = [] ): array => $more + [
			'title'          => $title,
			'description'    => $title . ', one per row.',
			'group'          => $group,
			'headers'        => [ 'id' => 'ID' ],
			'total_callback' => static fn(): int => 1,
			'data_callback'  => static fn(): array => [ [ 'id' => 1 ] ],
		];

		$report = new class( 'takings', $config + [
			'exports_layout' => 'list',
			'export_groups'  => [
				'money' => [
					'label' => 'Money',
					'icon'  => 'heroicons-outline:banknotes',
				],
				'tax'   => [
					'label'     => 'Tax',
					'collapsed' => true,
				],
				'gone'  => [
					'label'  => 'Gone',
					'hidden' => true,
				],
			],
			'exports'        => [
				'stray'   => $export( 'Stray', '' ),
				'tax'     => $export( 'Tax by rate', 'tax', [ 'note' => 'Only this shop’s sales.' ] ),
				'orders'  => $export(
					'Orders',
					'money',
					[
						'icon'    => 'heroicons-outline:shopping-cart',
						'filters' => [
							'status'  => [
								'type'    => 'select',
								'label'   => 'Status',
								'options' => [ '' => 'Any', 'paid' => 'Paid' ],
							],
							'country' => [
								'type'    => 'select',
								'label'   => 'Country',
								'default' => 'GB',
								'options' => [ '' => 'All', 'GB' => 'UK' ],
							],
						],
					]
				),
				'refunds' => $export( 'Refunds', 'money' ),
				'secret'  => $export( 'Secret', 'gone' ),
			],
		] ) extends Reports {

			/**
			 * The tab's exports, as the screen draws them.
			 *
			 * @return string
			 */
			public function tab(): string {
				ob_start();
				$this->render_tab_content( 'default' );

				return (string) ob_get_clean();
			}
		};

		return $report->tab();
	}

	/**
	 * The groups in their order, the rows in theirs, a closed group a
	 * disclosure, a hidden one not there, and the stray one last.
	 */
	public function test_rows_are_grouped_in_order(): void {
		$html = $this->draw();

		$this->assertStringContainsString( 'reports-exports-list', $html );
		$this->assertStringNotContainsString( 'reports-export-card', $html, 'Rows, not cards.' );

		preg_match_all( '{<(section|details) class="reports-export-group" data-group="([^"]+)"}', $html, $groups );
		$this->assertSame( [ 'money', 'tax', '__rest' ], $groups[2] );
		$this->assertSame( [ 'section', 'details', 'section' ], $groups[1] );
		$this->assertStringNotContainsString( 'details class="reports-export-group" data-group="tax" open', $html, 'The closed group starts closed.' );

		preg_match_all( '{<h4 class="reports-export-title">([^<]+)</h4>}', $html, $titles );
		$this->assertSame( [ 'Orders', 'Refunds', 'Tax by rate', 'Stray' ], $titles[1] );
		$this->assertStringNotContainsString( 'Secret', $html );
		$this->assertStringContainsString( '<span>More</span>', $html );

		$this->assertStringContainsString( '<span class="reports-export-icon" aria-hidden="true">' . Format::icon( 'heroicons-outline:shopping-cart', [ 'size' => 18 ] ) . '</span>', $html );
		$this->assertStringContainsString( Format::icon( 'heroicons-outline:banknotes', [ 'size' => 18 ] ) . '<span>Money</span>', $html );
		$this->assertStringContainsString( '<p class="reports-export-note">Only this shop’s sales.</p>', $html );
	}

	/**
	 * A row's filters are behind "Options", closed, saying how many are set
	 * -- the country chosen by default -- and its button is the library's.
	 */
	public function test_filters_wait_behind_options(): void {
		$html = $this->draw();

		preg_match( '{<li class="reports-export-row" data-export-id="orders".*?</li>}s', $html, $row );

		$this->assertNotEmpty( $row );
		$this->assertMatchesRegularExpression( '{<details class="reports-export-options">\s*<summary>\s*Options\s*<span class="reports-export-options-count">1</span>}', $row[0] );
		$this->assertStringContainsString( 'name="filter_status"', $row[0] );
		$this->assertStringContainsString( 'data-sugarcommerce-exports="takings-orders"', $row[0] );
		$this->assertStringContainsString( '<span class="button-text">Export CSV</span>', $row[0] );

		preg_match( '{<li class="reports-export-row" data-export-id="refunds".*?</li>}s', $html, $plain );
		$this->assertStringNotContainsString( 'reports-export-options', $plain[0], 'No filters, no Options.' );
	}

	/**
	 * Without the list layout, the cards are as they were.
	 */
	public function test_the_grid_is_still_the_default(): void {
		$html = $this->draw( [ 'exports_layout' => 'grid' ] );

		$this->assertStringContainsString( 'reports-export-card', $html );
		$this->assertStringNotContainsString( 'reports-export-row', $html );
	}

	/**
	 * Nothing grouped, no heading at all.
	 */
	public function test_with_no_groups_there_is_no_heading(): void {
		$html = $this->draw( [ 'export_groups' => [] ] );

		$this->assertStringNotContainsString( 'reports-export-group-title', $html );
		$this->assertSame( 5, substr_count( $html, '<li class="reports-export-row"' ) );
	}
}
