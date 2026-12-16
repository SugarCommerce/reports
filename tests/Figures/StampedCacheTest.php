<?php
/**
 * Stamped cache tests.
 *
 * @package SugarCommerce\Reports
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Tests\Figures;

use PHPUnit\Framework\TestCase;
use SugarCommerce\Reports\StampedCache;

/**
 * An answer is worked out once between two writes to what it reads, and
 * never outlives the write.
 *
 * Each test is several requests in one process: next_request() ends one as
 * WordPress's shutdown would, and starts the next.
 */
final class StampedCacheTest extends TestCase {

	/**
	 * How many times an answer was worked out.
	 *
	 * @var int
	 */
	private int $worked = 0;

	/**
	 * The context every key is made with, which a test can change.
	 *
	 * @var array<int, mixed>
	 */
	private array $context = [ 'GBP', false ];

	/**
	 * The cache under test.
	 *
	 * @var StampedCache
	 */
	private StampedCache $cache;

	/**
	 * A cache with nothing kept and no stamps.
	 */
	protected function setUp(): void {
		$GLOBALS['rp_transients']        = [];
		$GLOBALS['rp_transient_expires'] = [];

		unset( $GLOBALS['fk_options']['myplugin_stats_version'], $GLOBALS['fk_actions']['shutdown'], $GLOBALS['rp_object_cache'] );

		// The options table, which this request's copy of the stamps can be
		// behind. Null for a table that agrees with it.
		$GLOBALS['fk_options_table'] = null;
		$GLOBALS['wpdb']             = new class() {
			public string $options = 'wp_options';

			public function prepare( string $query, mixed ...$args ): string {
				return vsprintf( str_replace( '%s', "'%s'", $query ), $args );
			}

			public function get_var( string $query ): ?string {
				$name  = 1 === preg_match( "/option_name = '([^']+)'/", $query, $found ) ? $found[1] : '';
				$value = $GLOBALS['fk_options_table'][ $name ] ?? get_option( $name, null );

				return null === $value ? null : serialize( $value );
			}
		};

		$this->worked  = 0;
		$this->context = [ 'GBP', false ];
		$this->cache   = new StampedCache( 'myplugin_stats_version', 'myplugin_stats', fn(): array => $this->context, [ 'order', 'customer' ] );
	}

	/**
	 * Leave nothing behind for the next suite.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['rp_transients'], $GLOBALS['rp_transient_expires'], $GLOBALS['fk_options']['myplugin_stats_version'], $GLOBALS['fk_actions']['shutdown'], $GLOBALS['rp_object_cache'], $GLOBALS['fk_options_table'], $GLOBALS['wpdb'] );
	}

	/**
	 * Ask for an answer that counts how often it is worked out.
	 *
	 * @param string[]|null $kinds What it reads.
	 * @param string        $name  What it is.
	 *
	 * @return int How many times it has been worked out.
	 */
	private function ask( ?array $kinds = null, string $name = 'revenue' ): int {
		return (int) $this->cache->remember( $name, [ 'range' => 'june' ], fn(): int => ++$this->worked, $kinds );
	}

	/**
	 * End this request and start the next.
	 *
	 * @return void
	 */
	private function next_request(): void {
		do_action( 'shutdown' );
		unset( $GLOBALS['fk_actions']['shutdown'] );

		$this->cache->forget();
	}

	public function test_an_answer_is_worked_out_once_a_request_and_kept_for_the_next(): void {
		$this->assertSame( 1, $this->ask() );
		$this->assertSame( 1, $this->ask(), 'Remembered in this request.' );

		$this->next_request();
		$this->assertSame( 1, $this->ask(), 'Kept for the next request.' );

		$GLOBALS['rp_transients'] = [];
		$this->assertSame( 1, $this->ask(), 'From the request\'s own memory, not the store.' );
		$this->assertSame( 1, $this->worked );
	}

	public function test_a_write_retires_only_what_reads_that_kind(): void {
		$this->assertSame( 1, $this->ask( [ 'order' ], 'revenue' ) );
		$this->assertSame( 2, $this->ask( [ 'cart' ], 'funnel' ) );
		$this->next_request();

		$this->cache->bump( 'cart' );
		$this->next_request();

		$this->assertSame( 1, $this->ask( [ 'order' ], 'revenue' ), 'Revenue does not read baskets.' );
		$this->assertSame( 3, $this->ask( [ 'cart' ], 'funnel' ), 'The funnel does.' );
	}

	public function test_the_default_kinds_are_used_when_none_are_named(): void {
		$this->ask();
		$this->next_request();

		$this->cache->bump( 'cart' );
		$this->next_request();
		$this->assertSame( 1, $this->ask(), 'Carts are not among the defaults.' );

		$this->cache->bump( 'customer' );
		$this->next_request();
		$this->assertSame( 2, $this->ask(), 'Customers are.' );
	}

	public function test_with_no_defaults_any_write_retires_an_answer_naming_no_kinds(): void {
		$cache = new StampedCache( 'myplugin_stats_version', 'myplugin_stats' );
		$work  = function (): int {
			return ++$this->worked;
		};

		$cache->remember( 'all', [], $work );
		$cache->forget();
		$this->assertSame( 1, $cache->remember( 'all', [], $work ) );

		$cache->bump( 'anything' );
		$this->assertSame( 2, $cache->remember( 'all', [], $work ), 'Worked out afresh after the write.' );
		$cache->flush();
		$cache->forget();
		$this->assertSame( 3, $cache->remember( 'all', [], $work ), 'And the stamp moved.' );
	}

	public function test_writes_move_the_stamps_once_as_the_request_ends(): void {
		$this->cache->bump( 'order' );
		$this->cache->bump( 'order' );
		$this->cache->bump( 'customer' );

		$this->assertSame( [], $this->cache->stamps(), 'Nothing written before the request ends.' );
		$this->assertCount( 1, $GLOBALS['fk_actions']['shutdown'], 'One flush, however many writes.' );
		$this->assertSame( [ $this->cache, 'flush' ], $GLOBALS['fk_actions']['shutdown'][0] );

		do_action( 'shutdown' );

		$stamps = $this->cache->stamps();

		$this->assertSame( [ 'order', 'customer' ], array_keys( $stamps ) );
		$this->assertSame( $stamps['order'], $stamps['customer'], 'One write moved both.' );

		$this->cache->flush();
		$this->assertSame( $stamps, $this->cache->stamps(), 'Nothing left to move.' );
	}

	public function test_a_stamp_another_request_moved_meanwhile_is_kept(): void {
		// This request began, and read the stamps, before the order came.
		$GLOBALS['fk_options']['myplugin_stats_version'] = [ 'order' => 'before', 'cart' => 'before' ];
		$this->cache->bump( 'cart' );

		// The request that took the order has ended since.
		$GLOBALS['fk_options_table'] = [ 'myplugin_stats_version' => [ 'order' => 'after', 'cart' => 'before' ] ];
		$this->cache->flush();

		$stamps = $this->cache->stamps();

		$this->assertSame( 'after', $stamps['order'], 'Put back, the figures from before the order were current again.' );
		$this->assertNotSame( 'before', $stamps['cart'] );
	}

	public function test_a_request_that_wrote_works_out_afresh_and_keeps_nothing(): void {
		$this->ask( [ 'order' ] );
		$this->next_request();

		$this->cache->bump( 'order' );
		$kept = count( $GLOBALS['rp_transients'] );

		$this->assertSame( 2, $this->ask( [ 'order' ] ), 'Not the answer from before the write.' );
		$this->assertSame( 2, $this->ask( [ 'order' ] ), 'Remembered for the rest of the request.' );
		$this->assertCount( $kept, $GLOBALS['rp_transients'], 'Nothing kept under a stamp about to move.' );

		$this->next_request();
		$this->assertSame( 3, $this->ask( [ 'order' ] ) );
	}

	public function test_nothing_is_kept_when_a_write_happens_while_it_is_worked_out(): void {
		$work = function (): int {
			$this->cache->bump( 'order' );

			return ++$this->worked;
		};

		$this->assertSame( 1, $this->cache->remember( 'revenue', [], $work, [ 'order' ] ) );
		$this->assertSame( [], $GLOBALS['rp_transients'], 'Not stored.' );

		$this->assertSame( 2, $this->cache->remember( 'revenue', [], $work, [ 'order' ] ), 'Nor remembered for the request.' );
	}

	public function test_a_write_to_another_kind_while_it_is_worked_out_still_keeps_it(): void {
		$this->cache->remember(
			'revenue',
			[],
			function (): int {
				$this->cache->bump( 'cart' );

				return ++$this->worked;
			},
			[ 'order' ]
		);

		$this->assertCount( 1, $GLOBALS['rp_transients'] );
	}

	public function test_the_context_is_part_of_the_key(): void {
		$this->assertSame( 1, $this->ask() );

		$this->context = [ 'USD', false ];
		$this->assertSame( 2, $this->ask(), 'Another currency, asked again in the same request.' );

		$this->context = [ 'GBP', false ];
		$this->assertSame( 1, $this->ask() );
	}

	public function test_a_context_can_be_a_list(): void {
		$work = function (): int {
			return ++$this->worked;
		};

		( new StampedCache( 'myplugin_stats_version', 'myplugin_stats', [ 'GBP' ] ) )->remember( 'revenue', [], $work );
		( new StampedCache( 'myplugin_stats_version', 'myplugin_stats', [ 'GBP' ] ) )->remember( 'revenue', [], $work );
		( new StampedCache( 'myplugin_stats_version', 'myplugin_stats', [ 'EUR' ] ) )->remember( 'revenue', [], $work );

		$this->assertSame( 2, $this->worked );
	}

	public function test_answers_are_kept_where_they_always_were(): void {
		$GLOBALS['fk_options']['myplugin_stats_version'] = [
			'customer' => 'b',
			'order'    => 'a',
			'cart'     => 'c',
		];

		$this->ask();

		// The key a plugin that kept these by hand made: name, then the
		// arguments followed by the context, then the stamps it reads.
		$key    = 'revenue_' . md5( (string) wp_json_encode( [ [ 'range' => 'june' ], 'GBP', false ] ) );
		$stored = md5( $key . '_' . (string) wp_json_encode( [ 'customer' => 'b', 'order' => 'a' ] ) );

		$this->assertSame( [ 'myplugin_stats_' . $stored ], array_keys( $GLOBALS['rp_transients'] ) );
		$this->assertSame( [ 'answer' => 1 ], $GLOBALS['rp_transients'][ 'myplugin_stats_' . $stored ] );
		$this->assertSame( StampedCache::TTL, $GLOBALS['rp_transient_expires'][ 'myplugin_stats_' . $stored ] );
	}

	public function test_a_persistent_object_cache_is_used_when_there_is_one(): void {
		$GLOBALS['rp_object_cache'] = [];

		$this->ask();
		$this->next_request();
		$this->assertSame( 1, $this->ask() );

		$this->assertSame( [], $GLOBALS['rp_transients'] );
		$this->assertCount( 1, $GLOBALS['rp_object_cache']['myplugin_stats'] );
	}

	public function test_a_value_of_false_is_kept_like_any_other(): void {
		$work = function (): bool {
			++$this->worked;

			return false;
		};

		$this->assertFalse( $this->cache->remember( 'any', [], $work ) );
		$this->cache->forget();
		$this->assertFalse( $this->cache->remember( 'any', [], $work ) );
		$this->assertSame( 1, $this->worked );
	}

	public function test_two_plugins_keep_their_own_stamps(): void {
		$other = new StampedCache( 'otherplugin_stats_version', 'otherplugin_stats' );

		$other->bump( 'order' );
		$other->flush();

		$this->assertSame( [], $this->cache->stamps() );
		$this->assertArrayHasKey( 'order', $other->stamps() );

		unset( $GLOBALS['fk_options']['otherplugin_stats_version'] );
	}

	public function test_a_memo_lasts_the_request_and_any_write_ends_it(): void {
		$work = function (): int {
			return ++$this->worked;
		};

		$this->assertSame( 1, $this->cache->memo( 'abandoned', [ 'june' ], $work ) );
		$this->assertSame( 1, $this->cache->memo( 'abandoned', [ 'june' ], $work ) );
		$this->assertSame( [], $GLOBALS['rp_transients'], 'Never stored.' );

		$this->cache->bump( 'cart' );
		$this->assertSame( 2, $this->cache->memo( 'abandoned', [ 'june' ], $work ) );

		$this->cache->forget();
		$this->assertSame( 3, $this->cache->memo( 'abandoned', [ 'june' ], $work ), 'Not kept after the request.' );
	}
}
