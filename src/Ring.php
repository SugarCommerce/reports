<?php
/**
 * A ring: a whole split into a few parts, with a legend.
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

/**
 * Two to six parts of one whole: new and returning customers, discounts by
 * kind. A long list is a breakdown's job, ranked bars being easier to read
 * than angles; a ring is for the few parts whose share is the point.
 *
 * A `ring` component's callback returns `rows` as a breakdown's: a `label`,
 * a `value` in the component's `value_format`, and a `note` under the label
 * if it likes. A row's picture is not drawn: the colour key beside it is
 * its picture, and a second one is clutter. Past six, the smallest are put
 * together as one part, `other_label` ("Other").
 *
 * The parts are coloured in a fixed order -- the first row always the
 * first colour -- from a palette checked for colour-blind separation, and
 * each has its name, figure and share in the legend beside it, so colour
 * never carries a part alone. Under the pointer a part's tooltip says the
 * same. In the middle, the whole, shortened when it is long, over the
 * component's `center_label`.
 *
 * Drawn here as SVG, for the page and a refresh alike; the script only
 * shows tooltips and lights a part and its legend row together.
 *
 * @since 1.0.0
 */
final class Ring {

	/**
	 * The parts' colours, in the order they are given out.
	 *
	 * The admin's blue, then the categorical order the data-viz palette
	 * validates: neighbours stay apart for the commonest colour blindness
	 * (worst adjacent ΔE 11.8). A component's `colors` replaces it.
	 */
	public const array COLOURS = [ '#3858e9', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17' ];

	/**
	 * The most parts drawn; past it the smallest become one.
	 */
	public const int MOST = 6;

	/**
	 * The gap between two parts, in hundredths of the ring.
	 */
	private const float GAP = 0.8;

	/**
	 * The parts a callback gave, the smallest put together past MOST.
	 *
	 * @param array<string, mixed> $data      What the callback returned.
	 * @param array<string, mixed> $component The component's configuration.
	 *
	 * @return array<int, array<string, mixed>> Rows, each with `number`,
	 *                                          its value as a float.
	 * @since 1.0.0
	 */
	public static function parts( array $data, array $component ): array {
		$parts = [];

		foreach ( (array) ( $data['rows'] ?? [] ) as $row ) {
			$row = (array) $row;

			if ( is_numeric( $row['value'] ?? null ) && (float) $row['value'] > 0 ) {
				$parts[] = $row + [ 'number' => (float) $row['value'] ];
			}
		}

		if ( count( $parts ) <= self::MOST ) {
			return $parts;
		}

		$rest  = array_slice( $parts, self::MOST - 1 );
		$sum   = array_sum( array_column( $rest, 'number' ) );
		$whole = array_reduce( $rest, static fn( $carry, array $row ) => is_int( $carry ) && is_int( $row['value'] ) ? $carry + $row['value'] : $sum, 0 );

		return [
			...array_slice( $parts, 0, self::MOST - 1 ),
			[
				'label'  => (string) ( $component['other_label'] ?? __( 'Other', 'sugarcommerce' ) ),
				'value'  => $whole,
				'number' => $sum,
			],
		];
	}

	/**
	 * What the ring shows inside its card.
	 *
	 * @param array<string, mixed> $data      What the callback returned.
	 * @param array<string, mixed> $component The component's configuration.
	 *
	 * @return string Escaped markup.
	 * @since 1.0.0
	 */
	public static function body( array $data, array $component ): string {
		$parts = self::parts( $data, $component );
		$total = array_sum( array_column( $parts, 'number' ) );

		if ( [] === $parts || $total <= 0 ) {
			return '<p class="reports-drawn-empty">'
				. EmptyState::html( (string) ( $component['empty_message'] ?? __( 'No data available', 'sugarcommerce' ) ), $component )
				. '</p>';
		}

		$format   = (string) ( $component['value_format'] ?? 'number' );
		$currency = (string) ( $component['currency'] ?? 'USD' );
		$colours  = array_values( array_filter( array_map( 'sanitize_hex_color', (array) ( $component['colors'] ?? self::COLOURS ) ) ) ) ?: self::COLOURS;
		$start    = 0.0;
		$segments = '';
		$legend   = '';
		$whole    = 0;

		foreach ( $parts as $at => $part ) {
			$colour = $colours[ $at % count( $colours ) ];
			$share  = $part['number'] / $total * 100;
			$value  = Format::value( $part['value'], $format, $currency );
			$said   = Format::share( $part, $part['number'], $total );
			$length = count( $parts ) > 1 ? max( 0.01, $share - self::GAP ) : 100.0;
			$whole  = is_int( $whole ) && is_int( $part['value'] ) ? $whole + $part['value'] : $total;

			// A circumference of 100 makes a part's dash its share: drawn
			// from twelve o'clock, clockwise, each after the one before.
			$segments .= sprintf(
				'<circle class="reports-ring-part" data-index="%1$d" cx="21" cy="21" r="15.9155" stroke="%2$s" stroke-dasharray="%3$s %4$s" stroke-dashoffset="%5$s" data-tip="%6$s"/>',
				$at,
				esc_attr( $colour ),
				self::number( $length ),
				self::number( 100 - $length ),
				self::number( 25 - $start ),
				esc_attr( wp_strip_all_tags( (string) ( $part['label'] ?? '' ) ) . "\n" . $value . ' · ' . $said )
			);

			$note = wp_strip_all_tags( (string) ( $part['note'] ?? '' ) );

			$legend .= sprintf(
				'<li class="reports-ring-row" data-index="%1$d"><span class="reports-ring-key" style="background:%2$s"></span><span class="reports-ring-label">%3$s%4$s</span><span class="reports-ring-value">%5$s</span><span class="reports-ring-share">%6$s</span></li>',
				$at,
				esc_attr( $colour ),
				// A part with somewhere to go names it as a link, as a
				// breakdown's row does.
				empty( $part['url'] )
					? esc_html( wp_strip_all_tags( (string) ( $part['label'] ?? '' ) ) )
					: sprintf( '<a href="%s">%s</a>', esc_url( (string) $part['url'] ), esc_html( wp_strip_all_tags( (string) ( $part['label'] ?? '' ) ) ) ),
				'' === $note ? '' : '<span class="reports-ring-note">' . esc_html( $note ) . '</span>',
				esc_html( $value ),
				esc_html( $said )
			);

			$start += $share;
		}

		$centre = Format::compact( $whole, $format, $currency ) ?? Format::value( $whole, $format, $currency );
		$label  = (string) ( $data['center_label'] ?? $component['center_label'] ?? '' );

		return sprintf(
			'<div class="reports-ring"><div class="reports-ring-figure"><svg viewBox="0 0 42 42" aria-hidden="true" focusable="false"><circle class="reports-ring-track" cx="21" cy="21" r="15.9155"/>%1$s</svg>'
			. '<p class="reports-ring-centre" aria-hidden="true"><strong>%2$s</strong>%3$s</p></div><ul class="reports-ring-legend">%4$s</ul></div>',
			$segments,
			esc_html( $centre ),
			'' === $label ? '' : '<span>' . esc_html( $label ) . '</span>',
			$legend
		);
	}

	/**
	 * A length along the ring, short.
	 *
	 * @param float $number The number.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function number( float $number ): string {
		$text = rtrim( rtrim( sprintf( '%.3F', $number ), '0' ), '.' );

		return '' === $text || '-0' === $text ? '0' : $text;
	}
}
