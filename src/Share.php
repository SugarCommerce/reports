<?php
/**
 * A share bar: one whole split across a single bar, with a legend.
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

/**
 * A ring laid flat: two to six parts of one whole, as one horizontal bar
 * cut into segments, for a full-width card where a ring would float in
 * space. A length along one line is read more surely than an angle, which
 * is why a wide card is better with this than with a ring.
 *
 * A `share` component's callback returns `rows` as a ring's: a `label`, a
 * `value` in the component's `value_format`, a `note` and a `url` if it
 * likes, and -- unlike a ring -- a `colour` of its own, so a series keeps
 * its colour whatever else is in the period (a ring's parts are coloured
 * by their place). Past six, the smallest are put together, as a ring
 * does. A row without a colour takes the next of the palette that stands
 * apart from those given (Palette::distinct()).
 *
 * A tiny part still shows: every segment is at least a few pixels wide
 * (the stylesheet's floor), and its real share is in the legend and in its
 * tooltip, so the floor never changes a figure anybody reads. Each part's
 * name, figure and share are in the legend under the bar, so colour never
 * carries a part alone; the bar is one image to a screen reader, named by
 * the same words.
 *
 * @since 1.0.0
 */
final class Share {

	/**
	 * What the bar shows inside its card.
	 *
	 * @param array<string, mixed> $data      What the callback returned.
	 * @param array<string, mixed> $component The component's configuration.
	 *
	 * @return string Escaped markup.
	 * @since 1.0.0
	 */
	public static function body( array $data, array $component ): string {
		$parts = Ring::parts( $data, $component );
		$total = array_sum( array_column( $parts, 'number' ) );

		if ( [] === $parts || $total <= 0 ) {
			return '<p class="reports-drawn-empty">'
				. EmptyState::html( (string) ( $component['empty_message'] ?? __( 'No data available', 'sugarcommerce' ) ), $component )
				. '</p>';
		}

		$format   = (string) ( $component['value_format'] ?? 'number' );
		$currency = (string) ( $component['currency'] ?? 'USD' );
		$palette  = (array) ( $component['colors'] ?? Ring::COLOURS );
		$colours  = Palette::distinct( array_map( static fn( array $part ): string => (string) ( $part['colour'] ?? '' ), $parts ), $palette );
		$segments = '';
		$legend   = '';
		$named    = [];

		foreach ( $parts as $at => $part ) {
			$colour = $colours[ $at ];
			$label  = wp_strip_all_tags( (string) ( $part['label'] ?? '' ) );
			$value  = Format::value( $part['value'], $format, $currency );
			$said   = Format::share( $part, $part['number'], $total );
			$note   = wp_strip_all_tags( (string) ( $part['note'] ?? '' ) );

			$named[] = $label . ' ' . $said;

			$segments .= sprintf(
				'<span class="reports-share-part" data-index="%1$d" style="flex-grow:%2$s;background:%3$s" data-tip="%4$s"></span>',
				$at,
				esc_attr( self::number( $part['number'] / $total * 100 ) ),
				esc_attr( $colour ),
				esc_attr( $label . "\n" . $value . ' · ' . $said )
			);

			$legend .= sprintf(
				'<li class="reports-ring-row" data-index="%1$d"><span class="reports-ring-key" style="background:%2$s"></span><span class="reports-ring-label">%3$s%4$s</span><span class="reports-ring-value">%5$s</span><span class="reports-ring-share">%6$s</span></li>',
				$at,
				esc_attr( $colour ),
				empty( $part['url'] )
					? esc_html( $label )
					: sprintf( '<a href="%s">%s</a>', esc_url( (string) $part['url'] ), esc_html( $label ) ),
				'' === $note ? '' : '<span class="reports-ring-note">' . esc_html( $note ) . '</span>',
				esc_html( $value ),
				esc_html( $said )
			);
		}

		return sprintf(
			'<div class="reports-share"><div class="reports-share-bar" role="img" aria-label="%1$s">%2$s</div><ul class="reports-ring-legend reports-share-legend">%3$s</ul></div>',
			esc_attr( implode( ', ', $named ) ),
			$segments,
			$legend
		);
	}

	/**
	 * A share, short.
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
