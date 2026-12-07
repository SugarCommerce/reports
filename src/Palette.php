<?php
/**
 * Colours for series that have their own: kept apart, and readable.
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

/**
 * A colour for each of several series, from the colours the things they
 * are about have -- a collection's own colour -- falling back to the
 * report's categorical order where one has none, or one that will not do.
 *
 * A colour will not do when it is too pale to read against the white of
 * the card (OKLab lightness over 0.82), or too like a colour already given
 * to a series before it (OKLab ΔE under 15, the floor below which people
 * with full colour vision cannot tell two lines apart). The fallback is
 * the first colour of the palette, in its fixed order, that is neither;
 * so a series keeps the colour it was given as long as it can, and two
 * collections that both chose teal do not draw one line.
 *
 * The same answer for the same list, so a chart's lines and a list's bars
 * agree, and a refresh does not repaint them.
 *
 * @since 1.0.0
 */
final class Palette {

	/**
	 * Lighter than this is too pale for a line on white.
	 */
	public const float PALEST = 0.82;

	/**
	 * Closer than this, two colours read as one (OKLab ΔE × 100).
	 */
	public const float NEAREST = 15.0;

	/**
	 * A colour for each, in order.
	 *
	 * @param array<int|string, string> $wanted  Each series' own colour, as
	 *                                           hex; empty for none. Keys kept.
	 * @param string[]                  $palette The fallback order; the
	 *                                           validated one of Ring when
	 *                                           not given.
	 *
	 * @return array<int|string, string> Each series' colour, as `#rrggbb`.
	 * @since 1.0.0
	 */
	public static function distinct( array $wanted, array $palette = Ring::COLOURS ): array {
		$given   = [];
		$own     = [];
		$palette = array_values( array_filter( array_map( [ self::class, 'hex' ], $palette ) ) ) ?: Ring::COLOURS;

		foreach ( $wanted as $key => $colour ) {
			$colour = self::hex( (string) $colour );

			if ( '' !== $colour && self::usable( $colour, $given ) ) {
				$own[] = $colour;
			} else {
				$colour = self::fallback( $palette, $given, $own );
			}

			$given[ $key ] = $colour;
		}

		return $given;
	}

	/**
	 * Whether a colour reads on white and stands apart from those given.
	 *
	 * @param string   $colour `#rrggbb`.
	 * @param string[] $given  The colours already given.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function usable( string $colour, array $given ): bool {
		$lab = self::oklab( $colour );

		if ( $lab[0] > self::PALEST ) {
			return false;
		}

		foreach ( $given as $other ) {
			if ( self::distance( $lab, self::oklab( $other ) ) < self::NEAREST ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * How far apart two colours look: OKLab ΔE, × 100.
	 *
	 * @param string $one `#rrggbb`.
	 * @param string $two `#rrggbb`.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	public static function difference( string $one, string $two ): float {
		return self::distance( self::oklab( $one ), self::oklab( $two ) );
	}

	/**
	 * The next of the palette in its order: one not given yet, and not like
	 * a series' own colour. Its own neighbours were checked together when
	 * the palette was made, so they are not held to each other again here.
	 * When none will do -- more series than colours -- the one furthest
	 * from every colour given, so there is always an answer and it is the
	 * least alike.
	 *
	 * @param string[] $palette The order.
	 * @param string[] $given   Already given.
	 * @param string[] $own     Of those, the series' own colours.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function fallback( array $palette, array $given, array $own ): string {
		foreach ( $palette as $colour ) {
			if ( ! in_array( $colour, $given, true ) && self::usable( $colour, $own ) ) {
				return $colour;
			}
		}

		$best  = $palette[0];
		$apart = -1.0;

		foreach ( $palette as $colour ) {
			$nearest = min( array_map( static fn( string $other ): float => self::difference( $colour, $other ), $given ?: [ '#ffffff' ] ) );

			if ( $nearest > $apart ) {
				$best  = $colour;
				$apart = $nearest;
			}
		}

		return $best;
	}

	/**
	 * A colour as `#rrggbb`, or '' for one that is not.
	 *
	 * @param string $colour `#rgb` or `#rrggbb`.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function hex( string $colour ): string {
		$colour = strtolower( trim( $colour ) );

		if ( 1 === preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $colour, $short ) ) {
			return '#' . $short[1] . $short[1] . $short[2] . $short[2] . $short[3] . $short[3];
		}

		return 1 === preg_match( '/^#[0-9a-f]{6}$/', $colour ) ? $colour : '';
	}

	/**
	 * A colour in OKLab.
	 *
	 * @param string $colour `#rrggbb`.
	 *
	 * @return array{0: float, 1: float, 2: float} L, a, b.
	 * @since 1.0.0
	 */
	private static function oklab( string $colour ): array {
		$linear = [];

		foreach ( [ 1, 3, 5 ] as $at ) {
			$channel  = hexdec( substr( $colour, $at, 2 ) ) / 255;
			$linear[] = $channel <= 0.04045 ? $channel / 12.92 : ( ( $channel + 0.055 ) / 1.055 ) ** 2.4;
		}

		[ $r, $g, $b ] = $linear;

		$l = ( 0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b ) ** ( 1 / 3 );
		$m = ( 0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b ) ** ( 1 / 3 );
		$s = ( 0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b ) ** ( 1 / 3 );

		return [
			0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
			1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s,
			0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s,
		];
	}

	/**
	 * The distance between two OKLab colours, × 100.
	 *
	 * @param array{0: float, 1: float, 2: float} $one A colour.
	 * @param array{0: float, 1: float, 2: float} $two Another.
	 *
	 * @return float
	 * @since 1.0.0
	 */
	private static function distance( array $one, array $two ): float {
		return sqrt( ( $one[0] - $two[0] ) ** 2 + ( $one[1] - $two[1] ) ** 2 + ( $one[2] - $two[2] ) ** 2 ) * 100;
	}
}
