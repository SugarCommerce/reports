<?php
/**
 * Report figure cache tests.
 *
 * @package SugarCommerce\Reports
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Tests\Figures;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Reports\Cache;

/**
 * A figure is worked out once and kept: five minutes for a period still
 * running, a day for one that has ended, and not at all when the filter
 * says 0.
 *
 * Times are a little ahead of now and on a five-minute boundary, so which
 * five minutes a moment falls in never depends on when the suite runs.
 */
final class CacheTest extends TestCase {

	/**
	 * How many times a figure was worked out.
	 *
	 * @var int
	 */
	private int $worked = 0;

	/**
	 * The start of a five-minute slice an hour from now.
	 *
	 * @var int
	 */
	private int $slice;

	/**
	 * Forget the last test's transients and filters.
	 */
	protected function setUp(): void {
		$GLOBALS['rp_transients']        = [];
		$GLOBALS['rp_transient_expires'] = [];

		unset( $GLOBALS['fk_filters']['myplugin_report_cache_seconds'], $GLOBALS['fk_filters']['myplugin_stats_cache_seconds'] );

		$this->worked = 0;
		$this->slice  = ( intdiv( time(), Cache::LIVE ) + 12 ) * Cache::LIVE;
	}

	/**
	 * Forget this test's transients and filters.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['rp_transients'], $GLOBALS['rp_transient_expires'], $GLOBALS['fk_filters']['myplugin_report_cache_seconds'], $GLOBALS['fk_filters']['myplugin_stats_cache_seconds'] );
	}

	/**
	 * A period, from Unix times.
	 *
	 * @param int $start Its first moment.
	 * @param int $end   The first moment after it.
	 *
	 * @return array{start: string, end: string}
	 */
	private function period( int $start, int $end ): array {
		return [
			'start' => gmdate( 'Y-m-d H:i:s', $start ),
			'end'   => gmdate( 'Y-m-d H:i:s', $end ),
		];
	}

	/**
	 * Ask for a figure that counts how often it is worked out.
	 *
	 * @param array<string, string> $range The period.
	 * @param array<int, mixed>     $args  What else is asked.
	 *
	 * @return mixed
	 */
	private function ask( array $range, array $args = [] ): mixed {
		return ( new Cache( 'myplugin_stats', 'myplugin_report_cache_seconds' ) )->remember(
			'count',
			$range,
			$args,
			function (): int {
				return ++$this->worked;
			}
		);
	}

	/**
	 * How long the one transient written is kept.
	 *
	 * @return int
	 */
	private function kept_for(): int {
		$this->assertCount( 1, $GLOBALS['rp_transient_expires'] );

		return (int) current( $GLOBALS['rp_transient_expires'] );
	}

	public function test_a_running_period_is_kept_for_five_minutes(): void {
		$week = $this->period( $this->slice - 7 * 86400, $this->slice + 10 );

		$this->assertSame( 1, $this->ask( $week ) );
		$this->assertSame( 1, $this->ask( $week ), 'Kept.' );
		$this->assertSame( 300, $this->kept_for() );
		$this->assertSame( 1, $this->worked );
	}

	public function test_a_period_that_has_ended_is_kept_for_a_day(): void {
		$this->ask( $this->period( time() - 14 * 86400, time() - 7 * 86400 ) );

		$this->assertSame( 86400, $this->kept_for() );
	}

	public function test_a_period_that_ended_moments_ago_still_counts_as_running(): void {
		$this->ask( $this->period( time() - 86400, time() - 60 ) );

		$this->assertSame( 300, $this->kept_for() );
	}

	public function test_a_running_period_s_ends_are_taken_down_to_five_minutes(): void {
		$start = $this->slice - 86400;

		$this->ask( $this->period( $start, $this->slice ) );
		$this->ask( $this->period( $start + 299, $this->slice + 299 ) );

		$this->assertSame( 1, $this->worked, 'The same five minutes: one figure.' );

		$this->ask( $this->period( $start, $this->slice + 300 ) );

		$this->assertSame( 2, $this->worked, 'The next five minutes: worked out again.' );
	}

	public function test_an_ended_period_is_kept_by_the_second(): void {
		$end = $this->slice - 30 * 86400;

		$this->ask( $this->period( $end - 86400, $end ) );
		$this->ask( $this->period( $end - 86400, $end + 1 ) );

		$this->assertSame( 2, $this->worked, 'Not running: not rounded.' );
	}

	public function test_what_else_was_asked_is_part_of_the_key(): void {
		$week = $this->period( $this->slice - 7 * 86400, $this->slice );

		$this->ask( $week, [ 'login' ] );
		$this->ask( $week, [ 'logout' ] );

		$this->assertSame( 2, $this->worked );
		$this->assertStringStartsWith( 'myplugin_stats_', (string) array_key_first( $GLOBALS['rp_transients'] ) );
	}

	public function test_an_update_finds_nothing_the_version_before_kept(): void {
		$ended = $this->period( $this->slice - 30 * 86400, $this->slice - 29 * 86400 );
		$work  = function (): int {
			return ++$this->worked;
		};

		$this->assertSame( 1, ( new Cache( 'myplugin_stats', '', Cache::LIVE, '1.0.0' ) )->remember( 'count', $ended, [], $work ) );
		$this->assertSame( 1, ( new Cache( 'myplugin_stats', '', Cache::LIVE, '1.0.0' ) )->remember( 'count', $ended, [], $work ), 'Kept for the day.' );
		$this->assertSame( 2, ( new Cache( 'myplugin_stats', '', Cache::LIVE, '1.1.0' ) )->remember( 'count', $ended, [], $work ), 'Not after an update.' );
		$this->assertSame( 2, ( new Cache( 'myplugin_stats', '', Cache::LIVE, '1.1.0' ) )->remember( 'count', $ended, [], $work ), 'Kept under the new one.' );
		$this->assertSame( 3, ( new Cache( 'myplugin_stats' ) )->remember( 'count', $ended, [], $work ), 'None named is a version of its own.' );
		$this->assertCount( 3, $GLOBALS['rp_transients'] );
	}

	public function test_a_value_of_false_is_kept_like_any_other(): void {
		$cache = new Cache( 'myplugin_stats' );
		$week  = $this->period( $this->slice - 7 * 86400, $this->slice );
		$work  = function (): bool {
			++$this->worked;

			return false;
		};

		$this->assertFalse( $cache->remember( 'any', $week, [], $work ) );
		$this->assertFalse( $cache->remember( 'any', $week, [], $work ) );
		$this->assertSame( 1, $this->worked );
	}

	public function test_the_filter_is_told_whether_the_period_runs_and_0_switches_it_off(): void {
		$seen = [];

		$GLOBALS['fk_filters']['myplugin_report_cache_seconds'][] = static function ( $seconds, $running ) use ( &$seen ): int {
			$seen[] = [ $seconds, $running ];

			return 0;
		};

		$week = $this->period( $this->slice - 7 * 86400, $this->slice );

		$this->ask( $week );
		$this->ask( $week );

		$this->assertSame( 2, $this->worked, 'Worked out every time.' );
		$this->assertSame( [], $GLOBALS['rp_transients'], 'Nothing kept.' );
		$this->assertSame( [ 300, true ], $seen[0] );
	}

	public function test_the_filter_is_named_from_the_prefix_unless_named(): void {
		$GLOBALS['fk_filters']['myplugin_stats_cache_seconds'][] = static fn(): int => 0;

		$week = $this->period( $this->slice - 7 * 86400, $this->slice );
		$work = function (): int {
			return ++$this->worked;
		};

		( new Cache( 'myplugin_stats' ) )->remember( 'count', $week, [], $work );
		( new Cache( 'myplugin_stats' ) )->remember( 'count', $week, [], $work );

		$this->assertSame( 2, $this->worked, '{prefix}_cache_seconds said 0.' );
	}

	public function test_a_longer_lifetime_from_the_filter_rounds_to_it(): void {
		$GLOBALS['fk_filters']['myplugin_report_cache_seconds'][] = static fn( $seconds, $running ): int => $running ? 3600 : $seconds;

		$hour  = ( intdiv( $this->slice, 3600 ) + 1 ) * 3600;
		$start = $hour - 86400;

		$this->ask( $this->period( $start, $hour ) );
		$this->ask( $this->period( $start, $hour + 3599 ) );

		$this->assertSame( 1, $this->worked, 'The same hour.' );
		$this->assertSame( 3600, $this->kept_for() );
	}

	public function test_a_running_period_can_be_kept_for_less(): void {
		$cache = new Cache( 'myplugin_stats', 'myplugin_report_cache_seconds', 60 );
		$start = $this->slice - 86400;
		$work  = function (): int {
			return ++$this->worked;
		};

		$cache->remember( 'count', $this->period( $start, $this->slice ), [], $work );
		$cache->remember( 'count', $this->period( $start, $this->slice + 59 ), [], $work );

		$this->assertSame( 1, $this->worked, 'The same minute: one figure.' );
		$this->assertSame( 60, $this->kept_for() );

		$cache->remember( 'count', $this->period( $start, $this->slice + 60 ), [], $work );

		$this->assertSame( 2, $this->worked, 'The next minute: worked out again.' );
	}

	public function test_a_shorter_lifetime_leaves_an_ended_period_a_day(): void {
		( new Cache( 'myplugin_stats', '', 60 ) )->remember( 'count', $this->period( time() - 14 * 86400, time() - 7 * 86400 ), [], static fn(): int => 1 );

		$this->assertSame( 86400, $this->kept_for() );
	}
}
