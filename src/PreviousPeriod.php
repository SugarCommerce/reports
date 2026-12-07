<?php
/**
 * The previous period on a chart
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

use InvalidArgumentException;
use SugarCommerce\Dates\Models\Range;
use Throwable;

/**
 * A faint dashed line of the same span before, behind a chart's first series.
 *
 * Asked for with `previous_period` on a chart: `true`, or an array with
 * `label` (what the legend calls it; "Previous period" unless told) and
 * `dataset` (which series it is the past of; the first unless told). The
 * chart's own data callback is asked again for the period of the same
 * length that ends where this one starts, and that series is drawn against
 * the same axis as the one it is the past of -- one axis, so the two can be
 * read off the same lines.
 *
 * The buckets are matched by their place: the third day of this week
 * beside the third day of last. The range the callback is handed says what
 * it is the period before (`previous_of`: this period's `start` and `end`),
 * so one that can cut it at this period's bounds moved back does. A period
 * that has nothing before it to compare -- all time -- gets no line.
 *
 * @since 1.0.0
 */
final class PreviousPeriod {

	/**
	 * How strongly the line is drawn, against its series' colour.
	 */
	public const float ALPHA = 0.45;

	/**
	 * The colour when the series has none of its own, or one that is not hex.
	 */
	public const string GREY = '#a7aaad';

	/**
	 * A chart's data with the previous period's line added, when the chart
	 * asks for one.
	 *
	 * @param array<string, mixed> $data      What the data callback returned:
	 *                                        `labels` and `datasets`.
	 * @param array<string, mixed> $component The chart's configuration.
	 * @param array<string, mixed> $range     The range it was drawn for.
	 *
	 * @return array<string, mixed> The data, with one more dataset or as it was.
	 * @since 1.0.0
	 */
	public static function add( array $data, array $component, array $range ): array {
		$option   = $component['previous_period'] ?? false;
		$callback = $component['data_callback'] ?? null;

		if ( false === $option || null === $option || ! is_callable( $callback ) ) {
			return $data;
		}

		$option   = is_array( $option ) ? $option : [];
		$datasets = array_values( (array) ( $data['datasets'] ?? [] ) );
		$at       = max( 0, (int) ( $option['dataset'] ?? 0 ) );
		$series   = $datasets[ $at ] ?? null;
		$before   = self::range( $range );

		if ( ! is_array( $series ) || null === $before ) {
			return $data;
		}

		try {
			$then = (array) call_user_func( $callback, $before, $component );
		} catch ( Throwable ) {
			// The comparison is extra. A failure in it leaves the chart as
			// it would have been without it.
			return $data;
		}

		$past = array_values( (array) ( $then['datasets'] ?? [] ) )[ $at ] ?? null;

		if ( ! is_array( $past ) ) {
			return $data;
		}

		$count = count( (array) ( $data['labels'] ?? [] ) );
		$count = $count > 0 ? $count : count( (array) ( $series['data'] ?? [] ) );
		$label = (string) ( $option['label'] ?? __( 'Previous period', 'sugarcommerce' ) );

		$extra = [];

		// On the axis of the series it is the past of.
		if ( isset( $series['yAxisID'] ) ) {
			$extra['yAxisID'] = $series['yAxisID'];
		}

		$data['datasets']   = $datasets;
		$data['datasets'][] = Datasets::previous(
			$label,
			self::fit( array_values( (array) ( $past['data'] ?? [] ) ), $count ),
			is_string( $series['borderColor'] ?? null ) ? $series['borderColor'] : '',
			$extra
		);

		return $data;
	}

	/**
	 * The period of the same length that ends where a range starts.
	 *
	 * @param array<string, mixed> $range The range a chart was drawn for.
	 *
	 * @return array<string, mixed>|null The same range -- its filters and all
	 *                                   -- moved back; null for all time, or
	 *                                   for a range that is not one.
	 * @since 1.0.0
	 */
	public static function range( array $range ): ?array {
		$start = (string) ( $range['start'] ?? '' );
		$end   = (string) ( $range['end'] ?? '' );

		if ( '' === $start || '' === $end || 'all_time' === ( $range['preset'] ?? '' ) ) {
			return null;
		}

		try {
			$previous = Range::between( $start, $end )->previous();
		} catch ( InvalidArgumentException ) {
			return null;
		}

		// What it is the period before, for a callback that would rather
		// cut it at this period's bucket bounds moved back -- the third day
		// of this week beside the day exactly a period before it -- than at
		// the calendar's, where a period starting mid-week begins with a
		// short bucket this one does not have.
		$range['previous_of'] = [
			'start' => $start,
			'end'   => $end,
		];

		$range['start']  = $previous->start();
		$range['end']    = $previous->end();
		$range['preset'] = 'previous';

		unset( $range['start_local'], $range['end_local'] );

		return $range;
	}

	/**
	 * A series made the length of the chart's buckets.
	 *
	 * @param array<int, mixed> $values The previous period's values.
	 * @param int               $count  How many buckets the chart has.
	 *
	 * @return array<int, mixed> Cut short, or filled out with gaps.
	 * @since 1.0.0
	 */
	private static function fit( array $values, int $count ): array {
		$values = array_slice( $values, 0, $count );

		return array_pad( $values, $count, null );
	}
}
