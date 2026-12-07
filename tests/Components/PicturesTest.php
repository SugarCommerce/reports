<?php
/**
 * Row picture tests: thumbnails, their placeholders and their size.
 *
 * @package SugarCommerce\Reports
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Tests\Components;

use SugarCommerce\Reports\Format;
use SugarCommerce\Reports\Pictures;
use SugarCommerce\Reports\Registry;
use SugarCommerce\Reports\Reports;
use SugarCommerce\Reports\RestApi;
use PHPUnit\Framework\TestCase;
use WP_REST_Request;

/**
 * A row's picture is drawn the same on the page, after a refresh and in a
 * table cell: a thumbnail cropped and rounded, a named icon on a grey tile
 * where the thing has no picture, both the size the component asks for,
 * decorative, sized before they load and loaded lazily.
 */
final class PicturesTest extends TestCase {

	private const string PHOTO = 'https://example.test/uploads/keys-24x24.jpg';

	private const string CUBE = 'heroicons-outline:cube';

	protected function tearDown(): void {
		Registry::instance()->unregister( 'takings' );
	}

	/**
	 * A report with its drawing reachable.
	 *
	 * @return Reports
	 */
	private function report(): Reports {
		return new class( 'takings', [] ) extends Reports {

			/**
			 * Capture whatever a method echoes.
			 *
			 * @param string $method  Method to call.
			 * @param mixed  ...$args Arguments for it.
			 *
			 * @return string
			 */
			public function capture( string $method, ...$args ): string {
				ob_start();

				try {
					$this->$method( ...$args );
				} finally {
					$markup = (string) ob_get_clean();
				}

				return $markup;
			}
		};
	}

	/**
	 * The image a thumbnail is.
	 *
	 * @param int $size Pixels each way.
	 *
	 * @return string
	 */
	private static function photo( int $size ): string {
		return sprintf( '<img class="reports-row-icon reports-row-thumb" src="%1$s" width="%2$d" height="%2$d" alt="" loading="lazy" decoding="async" />', self::PHOTO, $size );
	}

	/**
	 * The placeholder a thumbnail that names an icon is.
	 *
	 * @param int $size Pixels each way.
	 *
	 * @return string
	 */
	private static function tile( int $size ): string {
		return Format::icon(
			self::CUBE,
			[
				'size'  => $size,
				'class' => 'reports-row-icon reports-row-thumb',
				'style' => sprintf( 'padding:%dpx', (int) round( $size / 5 ) ),
			]
		);
	}

	/**
	 * A breakdown row's thumbnail goes before its name, the size the
	 * component asks for, and wins over its icon; a row with no picture
	 * has the placeholder, the same size, so the names line up.
	 */
	public function test_a_breakdown_draws_thumbnails_and_placeholders_at_its_size(): void {
		$html = $this->report()->capture(
			'render_breakdown_rows',
			[
				[ 'label' => 'Keys', 'value' => 2, 'thumbnail' => self::PHOTO, 'icon' => 'https://example.test/ignored.svg', 'url' => '/keys' ],
				[ 'label' => 'Drums', 'value' => 1, 'thumbnail' => self::CUBE ],
			],
			[ 'icon_size' => 24 ]
		);

		$this->assertStringContainsString( '<span class="reports-breakdown-label">' . self::photo( 24 ) . '<a href="/keys">Keys</a></span>', $html );
		$this->assertStringContainsString( '<span class="reports-breakdown-label">' . self::tile( 24 ) . 'Drums</span>', $html );
		$this->assertStringContainsString( 'width="24" height="24"', self::tile( 24 ) );
		$this->assertStringNotContainsString( 'ignored', $html );
	}

	/**
	 * A breakdown's footnote is a line under its list, escaped; one with
	 * none has no line.
	 */
	public function test_a_breakdown_can_have_a_footnote(): void {
		$with = $this->report()->capture(
			'render_breakdown',
			'collections',
			[
				'footnote'      => 'A product in <two> collections counts in each.',
				'data_callback' => static fn(): array => [ 'rows' => [ [ 'label' => 'Keys', 'value' => 2 ] ] ],
			]
		);

		$without = $this->report()->capture(
			'render_breakdown',
			'collections',
			[ 'data_callback' => static fn(): array => [ 'rows' => [] ] ]
		);

		$this->assertStringContainsString( '<p class="reports-breakdown-footnote">A product in &lt;two&gt; collections counts in each.</p>', $with );
		$this->assertStringNotContainsString( 'reports-breakdown-footnote', $without );
	}

	/**
	 * A stat list can have one too: what its figures leave out.
	 */
	public function test_a_stat_list_can_have_a_footnote(): void {
		$with = $this->report()->capture(
			'render_stat_list',
			'movement',
			[
				'footnote'      => 'Upgrades are <not> recorded.',
				'data_callback' => static fn(): array => [ 'rows' => [ [ 'label' => 'New', 'value' => 2 ] ] ],
			]
		);

		$this->assertStringContainsString( '<p class="reports-breakdown-footnote">Upgrades are &lt;not&gt; recorded.</p>', $with );
		$this->assertStringNotContainsString( 'reports-breakdown-footnote', $this->report()->capture( 'render_stat_list', 'movement', [ 'data_callback' => static fn(): array => [ 'rows' => [] ] ] ) );
	}

	/**
	 * Without a size, a picture is the 16px it always was; a size is kept
	 * between 12 and 48.
	 */
	public function test_a_size_defaults_to_sixteen_and_is_bounded(): void {
		$this->assertSame( 16, Pictures::size( [] ) );
		$this->assertSame( 16, Pictures::size( [ 'icon_size' => 'big' ] ) );
		$this->assertSame( 24, Pictures::size( [ 'icon_size' => 24 ] ) );
		$this->assertSame( 12, Pictures::size( [ 'icon_size' => 2 ] ) );
		$this->assertSame( 48, Pictures::size( [ 'icon_size' => 400 ] ) );

		$this->assertSame(
			'<img class="reports-row-icon" src="https://example.test/jp.svg" width="16" height="16" alt="" loading="lazy" decoding="async" />',
			Pictures::row( [ 'icon' => 'https://example.test/jp.svg' ] )
		);
	}

	/**
	 * A thumbnail that is neither a URL nor an icon draws nothing, and a row
	 * with an empty one falls back to its icon.
	 */
	public function test_an_empty_thumbnail_falls_back_to_the_icon(): void {
		$this->assertSame( '', Pictures::thumbnail( '', 24 ) );
		$this->assertSame( '', Pictures::thumbnail( [ 'x' ], 24 ) );
		$this->assertStringContainsString( 'src="https://example.test/jp.svg"', Pictures::row( [ 'thumbnail' => ' ', 'icon' => 'https://example.test/jp.svg' ] ) );
	}

	/**
	 * A stat list puts its pictures before the values, as it always has, or
	 * before the labels when it says so.
	 */
	public function test_a_stat_list_puts_its_pictures_where_it_says(): void {
		$rows = [
			[ 'label' => 'Best seller', 'value' => 'Keys', 'format' => 'text', 'thumbnail' => self::PHOTO ],
			[ 'label' => 'Best day', 'value' => 'Tuesday', 'format' => 'text', 'icon' => 'heroicons-outline:calendar' ],
		];

		$calendar = Pictures::glyph( 'heroicons-outline:calendar' );
		$default  = $this->report()->capture( 'render_stat_rows', $rows, [] );
		$labels   = $this->report()->capture( 'render_stat_rows', $rows, [ 'icon_before' => 'label' ] );

		$this->assertStringContainsString( '<dt>Best seller</dt><dd>' . self::photo( 16 ) . 'Keys</dd>', $default );
		$this->assertStringContainsString( '<dt>' . self::photo( 16 ) . 'Best seller</dt><dd>Keys</dd>', $labels );
		$this->assertStringContainsString( '<dt>' . $calendar . 'Best day</dt><dd>Tuesday</dd>', $labels );
	}

	/**
	 * A table column that names a thumbnail key draws that picture before
	 * the cell, at 24px; a row without one is the cell as it was.
	 */
	public function test_a_table_column_can_carry_a_thumbnail(): void {
		$column = [
			'label'     => 'Product',
			'thumbnail' => 'image',
		];

		$this->assertSame(
			'<span class="reports-cell-thumb">' . self::photo( 24 ) . '<span class="reports-cell-thumb-text"><a href="/keys">Keys</a></span></span>',
			Pictures::cell( '<a href="/keys">Keys</a>', [ 'image' => self::PHOTO ], $column )
		);
		$this->assertStringContainsString( self::tile( 24 ), Pictures::cell( 'Drums', [ 'image' => self::CUBE ], $column ) );
		$this->assertSame( 'Pads', Pictures::cell( 'Pads', [], $column ) );
		$this->assertSame( 'Pads', Pictures::cell( 'Pads', [ 'image' => self::PHOTO ], 'Product' ) );

		$html = $this->report()->capture(
			'render_table',
			'best',
			[
				'columns'       => [ 'title' => $column ],
				'data_callback' => static fn(): array => [ 'rows' => [ [ 'title' => 'Keys<script>x</script>', 'image' => self::PHOTO ] ] ],
			]
		);

		$this->assertStringContainsString( self::photo( 24 ) . '<span class="reports-cell-thumb-text">Keysx</span>', $html, 'The cell is still put through wp_kses_post().' );
	}

	/**
	 * A refresh sends the same: a photo's URL and its size for the script
	 * to build, a placeholder drawn, a stat list's placement, and a table
	 * cell with its thumbnail.
	 */
	public function test_a_refresh_sends_the_pictures(): void {
		new Reports(
			'takings',
			[
				'tabs'       => [ 'main' => [ 'label' => 'Main' ] ],
				'components' => [
					'products' => [
						'type'          => 'breakdown',
						'tab'           => 'main',
						'icon_size'     => 24,
						'data_callback' => static fn(): array => [
							'rows' => [
								[ 'label' => 'Keys', 'value' => 2, 'thumbnail' => self::PHOTO ],
								[ 'label' => 'Drums', 'value' => 1, 'thumbnail' => self::CUBE ],
							],
						],
					],
					'glance'   => [
						'type'          => 'stat_list',
						'tab'           => 'main',
						'icon_before'   => 'label',
						'data_callback' => static fn(): array => [
							'rows' => [
								[ 'label' => 'Best seller', 'value' => 'Keys', 'format' => 'text', 'thumbnail' => self::PHOTO ],
							],
						],
					],
					'best'     => [
						'type'          => 'table',
						'tab'           => 'main',
						'columns'       => [
							'title' => [
								'label'     => 'Product',
								'thumbnail' => 'image',
							],
						],
						'data_callback' => static fn(): array => [ 'rows' => [ [ 'title' => 'Keys', 'image' => self::PHOTO ] ] ],
					],
				],
			]
		);

		$request = new WP_REST_Request( 'GET', '/' );
		$request->set_param( 'report_id', 'takings' );
		$request->set_param( 'tab', 'main' );

		$components = RestApi::get_all_components_data( $request )->get_data()['components'];
		$products   = $components['products']['rows'];

		$this->assertSame(
			[
				'icon'      => '',
				'icon_html' => '',
				'thumbnail' => self::PHOTO,
				'icon_size' => 24,
			],
			array_intersect_key( $products[0], array_flip( [ 'icon', 'icon_html', 'thumbnail', 'icon_size' ] ) )
		);
		$this->assertSame( self::tile( 24 ), $products[1]['icon_html'] );
		$this->assertSame( '', $products[1]['thumbnail'] );

		$this->assertSame( 'label', $components['glance']['icon_before'] );
		$this->assertSame( 16, $components['glance']['rows'][0]['icon_size'] );
		$this->assertSame( self::PHOTO, $components['glance']['rows'][0]['thumbnail'] );

		$this->assertSame(
			'<span class="reports-cell-thumb">' . self::photo( 24 ) . '<span class="reports-cell-thumb-text">Keys</span></span>',
			$components['best']['rows'][0]['title']
		);
	}

	/**
	 * A sign for a picture -- a discount's "%" -- is the sign on a tile the
	 * thumbnail's size, in a table cell, a breakdown and a refresh alike,
	 * escaped, and decoration.
	 */
	public function test_a_sign_is_drawn_on_a_tile(): void {
		$tile = '<span class="reports-row-icon reports-row-thumb reports-row-sign" style="width:24px;height:24px;font-size:12px" aria-hidden="true">%</span>';

		$this->assertSame( $tile, Pictures::thumbnail( [ 'sign' => '%' ], 24 ) );
		$this->assertSame(
			'<span class="reports-cell-thumb">' . $tile . '<span class="reports-cell-thumb-text">Launch</span></span>',
			Pictures::cell( 'Launch', [ 'sign' => [ 'sign' => '%' ] ], [
				'label' => 'Code',
				'thumbnail' => 'sign',
			] )
		);
		$this->assertStringContainsString( 'font-size:10px" aria-hidden="true">&lt;b</span>', Pictures::thumbnail( [ 'sign' => '<b' ], 24 ), 'Two characters are smaller, and escaped.' );
		$this->assertSame( $tile, Pictures::row( [ 'thumbnail' => [ 'sign' => '%' ] ], 24 ) );
		$this->assertSame( $tile, Pictures::payload( [ 'thumbnail' => [ 'sign' => '%' ] ], 24 )['icon_html'] );
		$this->assertSame( '', Pictures::thumbnail( [ 'sign' => '  ' ], 24 ), 'No sign is no picture.' );
		$this->assertSame( '', Pictures::thumbnail( [ 'sign' => 5 ], 24 ) );
	}
}
