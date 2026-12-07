<?php
/**
 * The picture over an empty card
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

/**
 * What a card shows when its period has nothing in it: a quiet icon in a
 * soft circle, and the sentence under it.
 *
 * One piece for every kind of card -- a breakdown, a stat list, a table and
 * the chart -- so an empty screen reads as one empty screen and not as five
 * kinds of "No data available". Each component may name the icon of what
 * it counts with `empty_icon` (`set:name`): a cube for products, a globe for
 * countries. Without one a list has an inbox and a chart a chart.
 *
 * The icon is decoration -- the sentence says what it means -- so it is
 * hidden from a screen reader.
 *
 * @since 1.0.0
 */
final class EmptyState {

	/**
	 * The icon a list has unless it names another.
	 */
	public const string ICON = 'heroicons-outline:inbox';

	/**
	 * The icon a chart has unless it names another.
	 */
	public const string CHART_ICON = 'heroicons-outline:chart-bar';

	/**
	 * How big the icon is, in pixels.
	 */
	public const int SIZE = 22;

	/**
	 * The icon, in its circle.
	 *
	 * @param array<string, mixed> $component The component's configuration.
	 * @param string               $fallback  The icon when it names none.
	 *
	 * @return string Escaped markup.
	 * @since 1.0.0
	 */
	public static function figure( array $component, string $fallback = self::ICON ): string {
		$named = (string) ( $component['empty_icon'] ?? '' );
		$icon  = '' !== $named ? Format::icon( $named, [ 'size' => self::SIZE ] ) : '';

		// One that draws nothing -- a typo -- is the fallback, so the circle
		// is never empty.
		if ( '' === $icon ) {
			$icon = Format::icon( $fallback, [ 'size' => self::SIZE ] );
		}

		return '<span class="reports-empty-figure" aria-hidden="true">' . $icon . '</span>';
	}

	/**
	 * The icon and the sentence, for inside a card's empty element.
	 *
	 * @param string               $message   What to say.
	 * @param array<string, mixed> $component The component's configuration.
	 * @param string               $fallback  The icon when it names none.
	 *
	 * @return string Escaped markup.
	 * @since 1.0.0
	 */
	public static function html( string $message, array $component, string $fallback = self::ICON ): string {
		return self::figure( $component, $fallback ) . '<span class="reports-empty-words">' . esc_html( $message ) . '</span>';
	}

	/**
	 * Whether what a list's callback answered has no rows: a breakdown, a
	 * stat list, a table, a map, a ring, a share bar or a waterfall -- or,
	 * for a chart, no series.
	 *
	 * @param mixed $raw What the callback answered.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function nothing( mixed $raw ): bool {
		$raw = (array) $raw;

		// A chart: no series of its own, a line of the period before not
		// being something that happened in this one.
		if ( array_key_exists( 'datasets', $raw ) ) {
			return [] === array_filter( (array) $raw['datasets'], static fn( $set ): bool => is_array( $set ) && empty( $set['comparison'] ) );
		}

		return [] === (array) ( $raw['rows'] ?? $raw );
	}
}
