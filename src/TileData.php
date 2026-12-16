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
 *
 * @since 1.0.0
 */
final class TileData {

	/**
	 * What a state's pill can be coloured as.
	 */
	public const TONES = [ 'good', 'warn', 'bad', 'neutral' ];

	/**
	 * Whether a tile shortens its figure.
	 *
	 * @param array<string, mixed> $component The tile.
	 * @param bool                 $report    The report's `compact_tiles`.
	 *
	 * @return bool
	 * @since 1.0.0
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
	 * @since 1.0.0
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
	 * @since 1.0.0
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
	 * @since 1.0.0
	 */
	public static function payload( mixed $raw, array $component, bool $compact ): array {
		$raw   = (array) $raw;
		$value = $raw['value'] ?? 0;

		[ $change, $direction, $label ] = Format::tile_change( $raw, $component );
		[ $exact, $short ]      = self::figures( $value, $component, $compact );

		$payload = [
			'type'             => 'tile',
			'value'            => $value,
			'formatted_value'  => Format::plain( $short ?? $exact ),
			'change'           => $change,
			'change_direction' => $direction,
			// Written here, as the page wrote it, so a refresh says "40,3%"
			// on a German site and not "40.3%" -- or "from 3".
			'formatted_change' => null === $label ? null : Format::plain( $label ),
			'change_tone'      => is_string( $direction ) ? Format::tone( $direction, (string) ( $component['rising'] ?? 'good' ) ) : null,
		];

		if ( null !== $short ) {
			$payload['exact_value'] = Format::plain( $exact );
		}

		if ( array_key_exists( 'note', $raw ) ) {
			$payload['note'] = Format::plain( wp_strip_all_tags( (string) $raw['note'] ) );
		}

		if ( array_key_exists( 'trend', $raw ) ) {
			$payload['trend_html'] = Trend::html( $raw['trend'], $component );
		}

		if ( array_key_exists( 'state', $raw ) ) {
			$state = self::state( $raw['state'] );

			if ( null !== $state ) {
				$state['label'] = Format::plain( $state['label'] );
			}

			$payload['state'] = $state;
		}

		return $payload;
	}

	/**
	 * A tile's state, as the page and a refresh both read it: a word in a
	 * coloured pill beside the title -- "Fine", "Watch", "At risk" -- for a
	 * figure that is judged against a line, not only compared with the
	 * period before.
	 *
	 * @param mixed $state `label` and `tone` (`good`, `warn`, `bad` or
	 *                     `neutral`), or anything else for none.
	 *
	 * @return array{label: string, tone: string}|null Null for no state.
	 * @since 1.0.0
	 */
	public static function state( mixed $state ): ?array {
		if ( ! is_array( $state ) ) {
			return null;
		}

		$label = trim( wp_strip_all_tags( (string) ( $state['label'] ?? '' ) ) );
		$tone  = (string) ( $state['tone'] ?? '' );

		if ( '' === $label ) {
			return null;
		}

		return [
			'label' => $label,
			'tone'  => in_array( $tone, self::TONES, true ) ? $tone : 'neutral',
		];
	}

	/**
	 * A tile's state pill.
	 *
	 * @param mixed $state As self::state() reads it.
	 *
	 * @return string Escaped markup; an empty pill, hidden, for none, so a
	 *                refresh has somewhere to write one.
	 * @since 1.0.0
	 */
	public static function state_html( mixed $state ): string {
		$state = self::state( $state );

		if ( null === $state ) {
			return '<span class="reports-tile-state" hidden></span>';
		}

		return '<span class="reports-tile-state" data-tone="' . esc_attr( $state['tone'] ) . '">' . esc_html( $state['label'] ) . '</span>';
	}
}
