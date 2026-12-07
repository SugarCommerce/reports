<?php
/**
 * A tile's trend: the small chart under its figure.
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

/**
 * The period's shape, under a tile's number.
 *
 * A tile's callback may return `trend`: the same buckets as the report's
 * chart, each a `label` and a `value` -- `[ [ 'label' => '9–15 Nov',
 * 'value' => 25548034 ], … ]` -- with the value in the tile's own format,
 * so money is minor units as the figure above it is. It is drawn as a line
 * (the default) or as a strip of bars (`trend_style` => `bars`), with no
 * axes and no labels: a shape. Each bucket carries its label and its exact
 * value for the tooltip the script shows on hover.
 *
 * Drawn here, for the page and for a refresh alike, so the geometry is
 * worked out once and the script only shows tooltips. Hidden from a screen
 * reader: the figure and its change beside it already say it.
 *
 * @since 1.0.0
 */
final class Trend {

	/**
	 * The drawing's height, in its own units. Its width is 100.
	 */
	private const int HEIGHT = 28;

	/**
	 * The room left above the tallest point, so a line is not clipped.
	 */
	private const int HEADROOM = 3;

	/**
	 * The fewest points worth drawing: one is a dot, not a shape.
	 */
	public const int FEWEST = 2;

	/**
	 * The trend's markup.
	 *
	 * @param mixed                $points    What the callback returned as
	 *                                        `trend`.
	 * @param array<string, mixed> $component The tile's configuration.
	 *
	 * @return string Escaped markup; empty when there is nothing to draw:
	 *                fewer than two points, or every one nought.
	 * @since 1.0.0
	 */
	public static function html( mixed $points, array $component ): string {
		$points = self::points( $points );

		// Nothing happened in any bucket: a flat line along the floor would
		// look like a result, and the figure above already says nought.
		if ( count( $points ) < self::FEWEST || [] === array_filter( array_column( $points, 'value' ) ) ) {
			return '';
		}

		$bars   = 'bars' === ( $component['trend_style'] ?? 'line' );
		$values = array_column( $points, 'value' );
		$low    = min( 0.0, min( $values ) );
		$span   = ( max( $values ) - $low ) ?: 1.0;
		$count  = count( $points );
		$step   = 100 / $count;
		$format = (string) ( $component['value_format'] ?? 'number' );
		$money  = (string) ( $component['currency'] ?? 'USD' );
		$marks  = '';
		$hits   = '';
		$line   = [];

		foreach ( $points as $at => $point ) {
			$x = $bars ? ( $at + 0.5 ) * $step : ( $at / ( $count - 1 ) ) * 100;
			$y = self::HEIGHT - ( ( $point['value'] - $low ) / $span ) * ( self::HEIGHT - self::HEADROOM );

			if ( $bars ) {
				// A bar of nought is still a sliver, so a quiet bucket reads
				// as quiet and not as missing.
				$top    = min( $y, self::HEIGHT - 1 );
				$marks .= sprintf(
					'<rect class="reports-trend-bar" x="%s" y="%s" width="%s" height="%s" rx="0.6"/>',
					self::number( $at * $step + $step * 0.14 ),
					self::number( $top ),
					self::number( $step * 0.72 ),
					self::number( self::HEIGHT - $top )
				);
			} else {
				$line[] = self::number( $x ) . ',' . self::number( $y );
			}

			// The whole column is the target, not the line: nobody hits a
			// 1.5px stroke.
			$hits .= sprintf(
				'<rect class="reports-trend-hit" x="%1$s" y="0" width="%2$s" height="%3$d" data-x="%4$s" data-y="%5$s" data-tip="%6$s"/>',
				self::number( $bars ? $at * $step : max( 0, $x - ( 50 / ( $count - 1 ) ) ) ),
				self::number( $bars ? $step : 100 / ( $count - 1 ) ),
				self::HEIGHT,
				self::number( $x ),
				self::number( ( $y / self::HEIGHT ) * 100 ),
				esc_attr( $point['label'] . "\n" . Format::value( $point['raw'], $format, $money ) )
			);
		}

		if ( ! $bars ) {
			$marks = sprintf(
				'<path class="reports-trend-area" d="M0,%1$dL%2$sL100,%1$dZ"/><polyline class="reports-trend-line" points="%3$s"/>',
				self::HEIGHT,
				implode( 'L', $line ),
				implode( ' ', $line )
			);
		}

		return sprintf(
			'<div class="reports-tile-trend reports-tile-trend--%1$s" aria-hidden="true"><svg viewBox="0 0 100 %2$d" preserveAspectRatio="none" focusable="false">%3$s%4$s</svg><span class="reports-trend-dot" hidden></span></div>',
			$bars ? 'bars' : 'line',
			self::HEIGHT,
			$marks,
			$hits
		);
	}

	/**
	 * The points a callback gave, each a label, a number to draw and the
	 * value as given, for the formatter.
	 *
	 * @param mixed $points What the callback returned as `trend`.
	 *
	 * @return array<int, array{label: string, value: float, raw: mixed}>
	 * @since 1.0.0
	 */
	private static function points( mixed $points ): array {
		$found = [];

		foreach ( is_array( $points ) ? $points : [] as $point ) {
			$point = is_array( $point ) ? $point : [ 'value' => $point ];
			$value = $point['value'] ?? null;

			if ( ! is_numeric( $value ) ) {
				continue;
			}

			$found[] = [
				'label' => wp_strip_all_tags( (string) ( $point['label'] ?? '' ) ),
				'value' => (float) $value,
				'raw'   => $value,
			];
		}

		return $found;
	}

	/**
	 * A coordinate, short.
	 *
	 * @param float|int $number The number.
	 *
	 * @return string Two places at most, and no trailing noughts.
	 * @since 1.0.0
	 */
	private static function number( float|int $number ): string {
		$text = rtrim( rtrim( sprintf( '%.2F', $number ), '0' ), '.' );

		return '' === $text || '-0' === $text ? '0' : $text;
	}
}
