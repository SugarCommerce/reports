<?php
/**
 * A tile's figure, as the page and a refresh both write it.
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

/**
 * A tile's value -- exact, or short with the exact figure kept -- its
 * change and its trend, worked out once for the page and the refresh.
 *
 * A short figure is for a big number on a tile: `£667k`, not
 * `£667,007.35`. It is asked for by the report (`compact_tiles`) or by a
 * tile (`compact`, which wins), and only money and counts of ten thousand
 * or more are shortened. The exact figure stays on the tile, as its
 * tooltip (`title`) and as the words a screen reader reads; the short one
 * is hidden from it.
 */
final class TileData {

	/**
	 * Whether a tile shortens its figure.
	 *
	 * @param array<string, mixed> $component The tile.
	 * @param bool                 $report    The report's `compact_tiles`.
	 *
	 * @return bool
	 */
	public static function compacts( array $component, bool $report ): bool {
		return (bool) ( $component['compact'] ?? $report );
	}

	/**
	 * The figure, and its short form when it has one.
	 *
	 * @param mixed                $value     The tile's value.
	 * @param array<string, mixed> $component The tile.
	 * @param bool                 $compact   Whether to shorten it.
	 *
	 * @return array{0: string, 1: string|null} The exact figure, and the
	 *                                          short one or null.
	 */
	public static function figures( mixed $value, array $component, bool $compact ): array {
		$format   = (string) ( $component['value_format'] ?? 'number' );
		$currency = (string) ( $component['currency'] ?? 'USD' );
		$exact    = Format::value( $value, $format, $currency );

		return [ $exact, $compact ? Format::compact( $value, $format, $currency ) : null ];
	}

	/**
	 * What goes inside `.reports-tile-value`.
	 *
	 * @param mixed                $value     The tile's value.
	 * @param array<string, mixed> $component The tile.
	 * @param bool                 $compact   Whether to shorten it.
	 *
	 * @return string Escaped markup: the figure, or the short figure for
	 *                the eye and the exact one for a screen reader.
	 */
	public static function value_html( mixed $value, array $component, bool $compact ): string {
		[ $exact, $short ] = self::figures( $value, $component, $compact );

		if ( null === $short ) {
			return esc_html( $exact );
		}

		return '<span class="reports-tile-short" aria-hidden="true">' . esc_html( $short ) . '</span><span class="screen-reader-text">' . esc_html( $exact ) . '</span>';
	}

	/**
	 * What a refresh sends for a tile.
	 *
	 * @param mixed                $raw       What the callback returned.
	 * @param array<string, mixed> $component The tile.
	 * @param bool                 $compact   Whether to shorten it.
	 *
	 * @return array<string, mixed>
	 */
	public static function payload( mixed $raw, array $component, bool $compact ): array {
		$raw   = (array) $raw;
		$value = $raw['value'] ?? 0;

		[ $change, $direction ] = Format::tile_change( $raw );
		[ $exact, $short ]      = self::figures( $value, $component, $compact );

		$payload = [
			'type'             => 'tile',
			'value'            => $value,
			'formatted_value'  => $short ?? $exact,
			'change'           => $change,
			'change_direction' => $direction,
			// Written here, as the page wrote it, so a refresh says "40,3%"
			// on a German site and not "40.3%".
			'formatted_change' => null !== $change && is_numeric( $change ) ? Format::change_size( (float) $change ) : null,
			'change_tone'      => is_string( $direction ) ? Format::tone( $direction, (string) ( $component['rising'] ?? 'good' ) ) : null,
		];

		if ( null !== $short ) {
			$payload['exact_value'] = $exact;
		}

		if ( array_key_exists( 'note', $raw ) ) {
			$payload['note'] = wp_strip_all_tags( (string) $raw['note'] );
		}

		if ( array_key_exists( 'trend', $raw ) ) {
			$payload['trend_html'] = Trend::html( $raw['trend'], $component );
		}

		return $payload;
	}
}
