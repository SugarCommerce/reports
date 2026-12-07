<?php
/**
 * A figure against the one before it.
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

/**
 * How a figure has changed since the period before, said so it means
 * something.
 *
 * A percentage needs a base big enough to divide by. Three refused
 * checkouts last month and 309 this month is "up 10,200%", which is true
 * and tells nobody anything; "up from 3" does. So:
 *
 * - Nothing the period before: no change at all. There was nothing to
 *   change from, and the figure beside it already says what there is now.
 * - A count that was under `change_floor` (ten unless the component says;
 *   0 turns it off): where it came from, "from 3", not a percentage.
 * - Anything else: the percentage, and past 999% just "999%+" -- the
 *   difference between a thousand and ten thousand per cent is noise.
 *
 * Money and shares have no floor unless the component gives one: £3 is a
 * figure, not a count of three things.
 *
 * @since 1.0.0
 */
final class Change {

	/**
	 * Under this many the period before, a count's change is said as
	 * where it came from.
	 */
	public const int FLOOR = 10;

	/**
	 * The most a percentage says; anything over is "999%+".
	 */
	public const int CAP = 999;

	/**
	 * The formats a count is written in, which the floor applies to.
	 */
	private const array COUNTS = [ 'number', 'integer' ];

	/**
	 * A figure against the one before it.
	 *
	 * @param mixed                $value     This period's figure.
	 * @param mixed                $previous  The period before's.
	 * @param array<string, mixed> $component The tile or chart: its
	 *                                        `value_format`, `currency` and
	 *                                        `change_floor`.
	 *
	 * @return array{size: float, direction: string, label: string, from: bool}|null
	 *         The change in per cent (no sign), its direction, what the chip
	 *         says beside the arrow -- `40.3%`, `999%+` or `from 3` -- and
	 *         whether that is where it came from. Null when there is nothing
	 *         to say: either figure is not a number, or the one before is 0.
	 * @since 1.0.0
	 */
	public static function between( mixed $value, mixed $previous, array $component = [] ): ?array {
		if ( ! is_numeric( $value ) || ! is_numeric( $previous ) || 0.0 === (float) $previous ) {
			return null;
		}

		$now    = (float) $value;
		$before = (float) $previous;
		$size   = abs( ( $now - $before ) / $before ) * 100;
		$way    = $now > $before ? 'up' : ( $now < $before ? 'down' : 'neutral' );
		$from   = 'neutral' !== $way && abs( $before ) < self::floor( $component );

		return [
			'size'      => $size,
			'direction' => $way,
			'label'     => $from ? self::from( $previous, $component ) : self::label( $size ),
			'from'      => $from,
		];
	}

	/**
	 * A percentage as a chip says it: one decimal, as the site writes
	 * numbers, with no sign (the arrow beside it says which way), and
	 * "999%+" past the cap.
	 *
	 * @param float $size The change, in per cent.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function label( float $size ): string {
		if ( abs( $size ) > self::CAP ) {
			return number_format_i18n( self::CAP ) . '%+';
		}

		return Format::change_size( $size );
	}

	/**
	 * A change in words, for a chart's headline, where there is no arrow
	 * beside it: "Up 40% on the period before", "Down from 8 in the period
	 * before", "Same as the period before".
	 *
	 * @param mixed                $value     This period's figure.
	 * @param mixed                $previous  The period before's.
	 * @param array<string, mixed> $component As for self::between().
	 *
	 * @return string '' when there is nothing to say.
	 * @since 1.0.0
	 */
	public static function sentence( mixed $value, mixed $previous, array $component = [] ): string {
		$change = self::between( $value, $previous, $component );

		if ( null === $change ) {
			return '';
		}

		$up = 'up' === $change['direction'];

		if ( 'neutral' === $change['direction'] ) {
			return __( 'Same as the period before', 'sugarcommerce' );
		}

		if ( $change['from'] ) {
			return sprintf(
				$up
					/* translators: %s: the figure the period before, "3" */
					? __( 'Up from %s in the period before', 'sugarcommerce' )
					/* translators: %s: the figure the period before, "8" */
					: __( 'Down from %s in the period before', 'sugarcommerce' ),
				self::figure( $previous, $component )
			);
		}

		if ( $change['size'] > self::CAP ) {
			return sprintf(
				/* translators: %s: the most a change is said as, "999%" */
				__( 'Up over %s on the period before', 'sugarcommerce' ),
				number_format_i18n( self::CAP ) . '%'
			);
		}

		return sprintf(
			$up
				/* translators: %s: a percentage, "40.3%" */
				? __( 'Up %s on the period before', 'sugarcommerce' )
				/* translators: %s: a percentage, "12.0%" */
				: __( 'Down %s on the period before', 'sugarcommerce' ),
			Format::change_size( $change['size'] )
		);
	}

	/**
	 * The figure under which a change is said as where it came from.
	 *
	 * @param array<string, mixed> $component Its `change_floor`, or its
	 *                                        `value_format` for the default.
	 *
	 * @return float 0 for none.
	 * @since 1.0.0
	 */
	public static function floor( array $component ): float {
		if ( isset( $component['change_floor'] ) && is_numeric( $component['change_floor'] ) ) {
			return max( 0.0, (float) $component['change_floor'] );
		}

		return in_array( (string) ( $component['value_format'] ?? 'number' ), self::COUNTS, true ) ? (float) self::FLOOR : 0.0;
	}

	/**
	 * "from 3": the figure before, as the component writes its figures.
	 *
	 * @param mixed                $previous  The period before's figure.
	 * @param array<string, mixed> $component Its `value_format` and `currency`.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function from( mixed $previous, array $component ): string {
		/* translators: %s: the figure the period before, "3" */
		return sprintf( __( 'from %s', 'sugarcommerce' ), self::figure( $previous, $component ) );
	}

	/**
	 * The figure before, as the component writes its figures.
	 *
	 * @param mixed                $previous  The period before's figure.
	 * @param array<string, mixed> $component Its `value_format` and `currency`.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function figure( mixed $previous, array $component ): string {
		return Format::value( $previous, (string) ( $component['value_format'] ?? 'number' ), (string) ( $component['currency'] ?? 'USD' ) );
	}
}
