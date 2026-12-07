<?php
/**
 * A waterfall: from one figure to another, a step at a time.
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

use SugarCommerce\Text\Numbers;

/**
 * How one figure became another: what was taken, less the fees, less the
 * refunds, is what was kept.
 *
 * A `waterfall` component's callback returns `rows` in order, each a
 * `label`, a `value` (a size, in the component's `value_format`) and a
 * `kind`: `start` (the figure it starts from), `less` or `add` (a step
 * down or up from the running figure) and `total` (where it ends: the
 * running figure, unless the row gives its own `value`). A step with
 * `optional` set and nothing in it is left out -- a fee a shop is not
 * charged -- and a `note` is a grey word after the figure. A `footnote`
 * in what it returns, or on the component, goes under the rows.
 *
 * Each row is a bar on one scale -- the start the full width, each step
 * where it falls from the one before -- with its figure at the end, signed,
 * and a step's share of the start beside it. Markup and CSS: the figures
 * are all there to read without a pointer, so there is nothing to hover.
 *
 * @since 1.0.0
 */
final class Waterfall {

	/**
	 * The minus sign a step down is written with: a real one, the width of
	 * the figures, not a hyphen.
	 */
	private const string MINUS = "\u{2212}";

	/**
	 * The rows, with where each bar starts and ends.
	 *
	 * @param array<string, mixed> $data What the callback returned.
	 *
	 * @return array<int, array<string, mixed>> Each row with `kind`, `from`
	 *                                          and `to` (running figures)
	 *                                          and `amount`, its size.
	 * @since 1.0.0
	 */
	public static function steps( array $data ): array {
		$steps   = [];
		$running = 0.0;
		$ints    = true;

		foreach ( (array) ( $data['rows'] ?? [] ) as $row ) {
			$row    = (array) $row;
			$kind   = in_array( $row['kind'] ?? '', [ 'start', 'less', 'add', 'total' ], true ) ? $row['kind'] : 'less';
			$given  = is_numeric( $row['value'] ?? null );
			$amount = $given ? abs( (float) $row['value'] ) : 0.0;
			$ints   = $ints && ( ! $given || is_int( $row['value'] ) );

			if ( in_array( $kind, [ 'less', 'add' ], true ) && 0.0 === $amount && ! empty( $row['optional'] ) ) {
				continue;
			}

			$from = match ( $kind ) {
				'start', 'total' => 0.0,
				default          => $running,
			};

			$running = match ( $kind ) {
				'start' => $amount,
				'less'  => $running - $amount,
				'add'   => $running + $amount,
				'total' => $given ? (float) $row['value'] : $running,
			};

			$steps[] = $row + [
				'kind'   => $kind,
				'from'   => $from,
				'to'     => $running,
				'amount' => 'total' === $kind ? $running : $amount,
				// Where it ended, in the shape the rows were given in: whole
				// minor units when they were, so money is not read as a
				// decimal amount and printed a hundred times too small.
				'raw'    => 'total' === $kind && ! $given ? ( $ints ? (int) round( $running ) : $running ) : ( $row['value'] ?? 0 ),
			];
		}

		return $steps;
	}

	/**
	 * What the waterfall shows inside its card.
	 *
	 * @param array<string, mixed> $data      What the callback returned.
	 * @param array<string, mixed> $component The component's configuration.
	 *
	 * @return string Escaped markup.
	 * @since 1.0.0
	 */
	public static function body( array $data, array $component ): string {
		$steps = self::steps( $data );
		$start = 0.0;

		foreach ( $steps as $step ) {
			if ( 'start' === $step['kind'] ) {
				$start = $step['amount'];
				break;
			}
		}

		if ( $start <= 0 ) {
			return '<p class="reports-drawn-empty">'
				. EmptyState::html( (string) ( $component['empty_message'] ?? __( 'No data available', 'sugarcommerce' ) ), $component )
				. '</p>';
		}

		// One scale for every bar: the largest the running figure reached.
		$scale    = max( array_merge( [ $start ], array_column( $steps, 'from' ), array_column( $steps, 'to' ) ) );
		$format   = (string) ( $component['value_format'] ?? 'number' );
		$currency = (string) ( $component['currency'] ?? 'USD' );
		$rows     = '';

		foreach ( $steps as $step ) {
			$low   = max( 0.0, min( $step['from'], $step['to'] ) );
			$high  = max( 0.0, $step['from'], $step['to'] );
			$value = Format::value( $step['raw'], $format, $currency );
			$sign  = match ( $step['kind'] ) {
				'less'  => self::MINUS,
				'add'   => '+',
				default => $step['to'] < 0 ? self::MINUS : '',
			};

			// A step's share of the start, quietly, before its figure; the
			// start and the end are not shares of anything.
			$share = in_array( $step['kind'], [ 'less', 'add' ], true ) ? self::share( $step['amount'], $start ) : '';

			$note = wp_strip_all_tags( (string) ( $step['note'] ?? '' ) );

			$rows .= sprintf(
				'<li class="reports-waterfall-row reports-waterfall-row--%1$s"><span class="reports-waterfall-label">%2$s%3$s</span><span class="reports-waterfall-track"><span class="reports-waterfall-bar" style="left:%4$s%%;width:%5$s%%"></span></span><span class="reports-waterfall-share">%7$s</span><span class="reports-waterfall-value">%6$s</span></li>',
				esc_attr( $step['kind'] ),
				esc_html( wp_strip_all_tags( (string) ( $step['label'] ?? '' ) ) ),
				'' === $note ? '' : '<span class="reports-waterfall-note">' . esc_html( $note ) . '</span>',
				esc_attr( (string) round( $low / $scale * 100, 2 ) ),
				// A step of a penny is still a sliver, so it reads as small
				// and not as missing.
				esc_attr( (string) max( 0.4, round( ( $high - $low ) / $scale * 100, 2 ) ) ),
				esc_html( $sign . ltrim( $value, '-' ) ),
				esc_html( $share )
			);
		}

		$footnote = trim( wp_strip_all_tags( (string) ( $data['footnote'] ?? $component['footnote'] ?? '' ) ) );

		return '<ol class="reports-waterfall">' . $rows . '</ol>'
			. ( '' === $footnote ? '' : '<p class="reports-breakdown-footnote">' . esc_html( $footnote ) . '</p>' );
	}

	/**
	 * A step's share of where it started: "3.2%", or "<0.1%" for one too
	 * small to show, which "0.0%" would call nothing.
	 *
	 * @param float $amount The step.
	 * @param float $start  The start.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private static function share( float $amount, float $start ): string {
		$percent = $amount / $start * 100;

		if ( $amount > 0 && $percent < 0.05 ) {
			return '<' . Numbers::percent_i18n( 0.1, 1 );
		}

		return Numbers::percent_i18n( $percent, 1 );
	}
}
