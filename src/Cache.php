<?php
/**
 * Report Figure Cache
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

/**
 * A report's figures, kept for a while.
 *
 * A report page asks for a dozen figures, and on a big table each one is a
 * tenth of a second to most of one. Most of them are about a period that
 * has ended, which cannot change, and the rest about one still running,
 * where a figure five minutes old is good enough.
 *
 * So a period still running -- its end within five minutes of now -- is
 * kept for five minutes, and one that has ended for a day. A running
 * period's end is a different second each time it is asked for, so it is
 * kept under its start and end taken down to the length it is kept for:
 * everybody asking in the same five minutes is given the same figure.
 *
 *     $cache = new Cache( 'myplugin_stats', 'myplugin_report_cache_seconds' );
 *
 *     $count = $cache->remember( 'orders', $range, [ $status ], fn() => count_orders( $range, $status ) );
 *
 * The filter is handed the lifetime and whether the period is running; 0
 * works every figure out every time, which a test of the query itself
 * wants.
 *
 * A figure that should follow now more closely -- a count on a list that
 * new rows arrive in -- names a shorter lifetime for a running period:
 *
 *     $cache = new Cache( 'myplugin_counts', '', MINUTE_IN_SECONDS );
 *
 * A plugin names its version, and an update finds nothing the version
 * before it kept -- a figure the update works out another way is never
 * served as it was, for a day, from before:
 *
 *     $cache = new Cache( 'myplugin_stats', '', Cache::LIVE, MYPLUGIN_VERSION );
 *
 * @since 1.0.0
 */
final class Cache {

	/**
	 * Seconds a figure for a period still running is kept, and how near
	 * now its end has to be for it to count as running.
	 */
	public const int LIVE = 300;

	/**
	 * Seconds a figure for a period that has ended is kept: a day.
	 */
	public const int ENDED = 86400;

	/**
	 * The filter that decides how long, in seconds.
	 *
	 * @var string
	 */
	private readonly string $filter;

	/**
	 * Seconds a figure for a period still running is kept.
	 *
	 * @var int
	 */
	private readonly int $live;

	/**
	 * Name it.
	 *
	 * @param string $prefix  What every transient's name starts with,
	 *                        `{prefix}_{hash}`.
	 * @param string $filter  The lifetime's filter. `{prefix}_cache_seconds`
	 *                        when not named, so a plugin can keep the one
	 *                        it already has.
	 * @param int    $live    Seconds a figure for a period still running is
	 *                        kept, before the filter: LIVE unless shorter
	 *                        (or longer) is wanted. Whether a period is
	 *                        running is still its end within LIVE of now.
	 * @param string $version The plugin's version, kept under with the rest:
	 *                        an update finds nothing kept before it. None
	 *                        when not said.
	 * @since 1.0.0
	 */
	public function __construct( private readonly string $prefix, string $filter = '', int $live = self::LIVE, private readonly string $version = '' ) {
		$this->filter = '' !== $filter ? $filter : $prefix . '_cache_seconds';
		$this->live   = max( 1, $live );
	}

	/**
	 * A figure from the cache, or worked out and kept.
	 *
	 * Kept under what was asked and the period -- a running period's ends
	 * taken down to the lifetime, so the same few minutes are one key -- and
	 * the version named, and a value of null or false is kept like any
	 * other.
	 *
	 * @param string               $what  Which figure.
	 * @param array<string, mixed> $range The period: `start` and `end` in
	 *                                    UTC, as the report hands it over.
	 * @param array<int, mixed>    $args  Whatever else the figure depends on.
	 * @param callable(): mixed    $work  Works it out.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	public function remember( string $what, array $range, array $args, callable $work ): mixed {
		$start   = $this->moment( $range['start'] ?? '' );
		$end     = $this->moment( $range['end'] ?? '' );
		$running = $end >= time() - self::LIVE;

		/**
		 * Filters how long a report figure is kept, in seconds; 0 works every
		 * one out every time.
		 *
		 * @param int  $seconds The lifetime for a period still running (LIVE
		 *                      unless the cache was given another), ENDED
		 *                      for one that has ended.
		 * @param bool $running Whether the period runs up to now.
		 */
		$seconds = (int) apply_filters( $this->filter, $running ? $this->live : self::ENDED, $running );

		if ( $seconds < 1 ) {
			return $work();
		}

		$when = $running ? [ intdiv( $start, $seconds ), intdiv( $end, $seconds ) ] : [ $start, $end ];
		$key  = $this->prefix . '_' . md5( (string) wp_json_encode( [ $what, $when, $args, $this->version ] ) );
		$kept = get_transient( $key );

		if ( is_array( $kept ) && array_key_exists( 'value', $kept ) ) {
			return $kept['value'];
		}

		$value = $work();

		set_transient( $key, [ 'value' => $value ], $seconds );

		return $value;
	}

	/**
	 * A UTC date as a Unix time; 0 for one that cannot be read.
	 *
	 * @param mixed $date `Y-m-d H:i:s`, in UTC.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	private function moment( mixed $date ): int {
		return (int) strtotime( (string) $date . ' UTC' );
	}
}
