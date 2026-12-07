<?php
/**
 * A figure against the one before it.
 *
 * @package SugarCommerce\Reports
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Tests\Figures;

use SugarCommerce\Reports\Change;
use SugarCommerce\Reports\Format;
use SugarCommerce\Reports\TileData;
use PHPUnit\Framework\TestCase;

/**
 * A percentage needs a base big enough to divide by: 3 to 309 is "up from
 * 3", not "up 10,200%".
 */
final class ChangeTest extends TestCase {

	/**
	 * Nothing the period before is no change at all: no chip.
	 */
	public function test_nothing_before_says_nothing(): void {
		$this->assertNull( Change::between( 309, 0 ) );
		$this->assertNull( Change::between( 309, '0' ) );
		$this->assertSame( '', Change::sentence( 309, 0 ) );
		$this->assertSame( [ null, null, null ], Format::tile_change( [ 'value' => 309, 'previous_value' => 0 ] ) );
	}

	/**
	 * Either figure not a number: nothing to work out.
	 */
	public function test_a_figure_that_is_not_a_number_says_nothing(): void {
		$this->assertNull( Change::between( 'n/a', 4 ) );
		$this->assertNull( Change::between( 4, null ) );
	}

	/**
	 * A count under ten the period before is said as where it came from.
	 */
	public function test_a_small_count_is_said_as_where_it_came_from(): void {
		$change = Change::between( 309, 3 );

		$this->assertSame( 'up', $change['direction'] );
		$this->assertTrue( $change['from'] );
		$this->assertSame( 'from 3', $change['label'] );
		$this->assertSame( 'Up from 3 in the period before', Change::sentence( 309, 3 ) );
		$this->assertSame( 'Down from 8 in the period before', Change::sentence( 2, 8 ) );
		$this->assertSame( [ 10200.0, 'up', 'from 3' ], Format::tile_change( [ 'value' => 309, 'previous_value' => 3 ], [ 'value_format' => 'integer' ] ) );
	}

	/**
	 * Ten or more is a base worth a percentage.
	 */
	public function test_a_count_of_ten_or_more_is_a_percentage(): void {
		$change = Change::between( 14, 10 );

		$this->assertFalse( $change['from'] );
		$this->assertSame( '40.0%', $change['label'] );
		$this->assertSame( 'Up 40.0% on the period before', Change::sentence( 14, 10 ) );
		$this->assertSame( 'Down 50.0% on the period before', Change::sentence( 10, 20 ) );
	}

	/**
	 * The floor is the component's to set, and 0 turns it off.
	 */
	public function test_the_floor_is_configurable(): void {
		$this->assertSame( 'from 40', Change::between( 60, 40, [ 'change_floor' => 50 ] )['label'] );
		$this->assertSame( '999%+', Change::between( 309, 3, [ 'change_floor' => 0 ] )['label'] );
		$this->assertSame( '50.0%', Change::between( 6, 4, [ 'change_floor' => 0 ] )['label'] );
		$this->assertSame( 0.0, Change::floor( [ 'change_floor' => 0 ] ) );
		$this->assertSame( 10.0, Change::floor( [] ) );
		$this->assertSame( 10.0, Change::floor( [ 'value_format' => 'integer' ] ) );
	}

	/**
	 * Money and shares have no floor unless asked for: £3 is a figure, not
	 * a count of three things.
	 */
	public function test_money_has_no_floor_by_default(): void {
		$change = Change::between( 600, 400, [ 'value_format' => 'currency' ] );

		$this->assertFalse( $change['from'] );
		$this->assertSame( '50.0%', $change['label'] );
		$this->assertSame( 0.0, Change::floor( [ 'value_format' => 'currency' ] ) );
	}

	/**
	 * Past 999% a percentage is noise: "999%+".
	 */
	public function test_a_huge_percentage_is_capped(): void {
		$this->assertSame( '999%+', Change::label( 10200 ) );
		$this->assertSame( '999.0%', Change::label( 999 ) );
		$this->assertSame( '999%+', Change::between( 30900, 300, [ 'value_format' => 'currency' ] )['label'] );
		$this->assertSame( 'Up over 999% on the period before', Change::sentence( 30900, 300, [ 'value_format' => 'currency' ] ) );

		// A change a callback gave is capped the same way.
		$this->assertSame( [ 5000, 'up', '999%+' ], Format::tile_change( [ 'change' => 5000, 'change_direction' => 'up' ] ) );
	}

	/**
	 * No change is said as the same, not as an arrow and a nought.
	 */
	public function test_the_same_figure_is_the_same(): void {
		$this->assertSame( 'neutral', Change::between( 12, 12 )['direction'] );
		$this->assertSame( 'Same as the period before', Change::sentence( 12, 12 ) );
		$this->assertSame( 'Same as the period before', Change::sentence( 3, 3 ) );
	}

	/**
	 * A change a callback gave in words is printed as it gave it.
	 */
	public function test_a_change_in_words_is_kept(): void {
		$this->assertSame( [ 'steady', 'neutral', 'steady' ], Format::tile_change( [ 'change' => 'steady', 'change_direction' => 'neutral' ] ) );
	}

	/**
	 * A refresh sends the chip's words the page drew.
	 */
	public function test_a_refresh_sends_the_same_words(): void {
		$payload = TileData::payload( [ 'value' => 309, 'previous_value' => 3 ], [ 'value_format' => 'integer' ], false );

		$this->assertSame( 'from 3', $payload['formatted_change'] );
		$this->assertSame( 'up', $payload['change_direction'] );

		$payload = TileData::payload( [ 'value' => 309, 'previous_value' => 0 ], [], false );

		$this->assertNull( $payload['change'] );
		$this->assertNull( $payload['formatted_change'] );
	}
}
