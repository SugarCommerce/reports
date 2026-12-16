<?php
/**
 * Figures Kept Until What They Are Read From Changes
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

use Closure;

/**
 * A stamp for each kind of record, and answers kept under the stamps of
 * what they are read from.
 *
 * `Cache` keeps a figure for a while and lets it go stale for that while.
 * This keeps it until it is wrong: the way WooCommerce keeps its report
 * figures (a transient version) and WordPress its query results
 * (`last_changed`). Every answer is stored under a key that includes the
 * stamps of the records it reads, and a write to one of those moves its
 * stamp. Nothing is ever deleted to keep it right -- an answer from before
 * the write is under a key nobody asks for again, and goes when it expires.
 *
 * There is a stamp for each kind of record the plugin names, so a write
 * retires only what reads that kind: a visitor's basket moves the carts'
 * stamp, which a checkout funnel is kept under and the revenue is not.
 *
 * The stamps are one option, not the object cache's `last_changed`: on a
 * host with no persistent object cache that is new on every request, and
 * an answer kept under it would never be found again. With a persistent
 * cache (Redis, Memcached) the answers go there; without one, in
 * transients.
 *
 * A request that writes moves the stamps once, as it ends (`shutdown`), not
 * once a write: an import of a thousand orders is one option write, not a
 * thousand. From its first write to a kind on, the request works out
 * afresh, and keeps nothing, that reads that kind: an answer worked out
 * between two of its writes would otherwise be kept under a stamp the
 * second write is about to retire -- harmless -- or found again by the
 * request itself before the stamp moved, which is not. An answer worked
 * out while a write to what it reads happened is not kept either.
 *
 *     $cache = new StampedCache(
 *         'myplugin_stats_version',
 *         'myplugin_stats',
 *         fn() => [ myplugin_currency(), get_locale() ]
 *     );
 *
 *     add_action( 'myplugin_add_order', fn() => $cache->bump( 'order' ) );
 *
 *     $revenue = $cache->remember( 'revenue', [ $range ], fn() => myplugin_revenue( $range ), [ 'order' ] );
 *
 * Each plugin makes its own, under an option and a group of its own, so two
 * never retire each other's answers.
 *
 * @since 1.0.0
 */
final class StampedCache {

	/**
	 * Seconds an answer is kept, at most, unless another is named: six
	 * hours.
	 *
	 * A ceiling for what nothing invalidates: a report of "today" whose day
	 * has turned with nothing written since.
	 */
	public const int TTL = 21600;

	/**
	 * Answers worked out in this request, kept or not.
	 *
	 * @var array<string, mixed>
	 */
	private array $answers = [];

	/**
	 * What memo() has worked out in this request.
	 *
	 * @var array<string, mixed>
	 */
	private array $memos = [];

	/**
	 * The kinds of record this request has written to, waiting for the
	 * stamps to move.
	 *
	 * @var array<string, true>
	 */
	private array $dirty = [];

	/**
	 * How many writes this request has made: an answer whose working out
	 * saw this move is not one to hand back again.
	 *
	 * @var int
	 */
	private int $writes = 0;

	/**
	 * What else every answer depends on.
	 *
	 * @var array<int|string, mixed>|Closure(): array<int|string, mixed>
	 */
	private readonly array|Closure $context;

	/**
	 * Name it.
	 *
	 * @param string        $option   The option holding the stamps, kind => stamp.
	 *                                Autoloaded: every report reads it.
	 * @param string        $group    The object cache group, and what every
	 *                                transient's name starts with, `{group}_{hash}`.
	 * @param array|Closure $context  Whatever else every answer depends on -- the
	 *                                currency, the mode, the locale, a hash of the
	 *                                plugin's version and settings -- as a list, or
	 *                                a closure handing one over, asked on every
	 *                                lookup so a currency switched mid-request is
	 *                                seen. A closure rather than any callable: a
	 *                                list such as `[ 'Order', 'total' ]` would
	 *                                otherwise be read as a method to call.
	 * @param string[]|null $defaults The kinds an answer reads when it names none;
	 *                                every kind, any write, when null.
	 * @param int           $ttl      Seconds an answer is kept, at most.
	 * @since 1.0.0
	 */
	public function __construct(
		private readonly string $option,
		private readonly string $group,
		array|Closure $context = [],
		private readonly ?array $defaults = null,
		private readonly int $ttl = self::TTL
	) {
		$this->context = $context;
	}

	/**
	 * An answer, worked out once for as long as nothing it reads has
	 * changed.
	 *
	 * Kept under its name, the arguments and the context, then under the
	 * stamps of the kinds it reads. A value of null or false is kept like
	 * any other.
	 *
	 * @param string            $name    What it is, such as `sold_products`. Starts the key.
	 * @param mixed             $args    Everything it depends on besides the records and
	 *                                   the context: the range, the filters. Anything that
	 *                                   encodes as JSON.
	 * @param callable(): mixed $compute Works it out.
	 * @param string[]|null     $kinds   The kinds of record it reads; the defaults named
	 *                                   at construction when not said.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	public function remember( string $name, mixed $args, callable $compute, ?array $kinds = null ): mixed {
		$key   = $this->key( $name, $args );
		$kinds = $kinds ?? $this->defaults;

		if ( array_key_exists( $key, $this->answers ) ) {
			return $this->answers[ $key ];
		}

		// Written to already in this request: the stamps have not moved yet,
		// so what is stored under them is from before the write.
		if ( $this->written( $kinds ) ) {
			return $this->work( $key, $compute, $this->answers );
		}

		$stored = md5( $key . '_' . (string) wp_json_encode( $this->stamps_of( $kinds ) ) );
		$found  = wp_using_ext_object_cache()
			? wp_cache_get( $stored, $this->group )
			: get_transient( $this->group . '_' . $stored );

		if ( is_array( $found ) && array_key_exists( 'answer', $found ) ) {
			$this->answers[ $key ] = $found['answer'];

			return $found['answer'];
		}

		$answer = $this->work( $key, $compute, $this->answers );

		// Kept only if nothing it reads was written while it was worked out.
		if ( ! $this->written( $kinds ) ) {
			if ( wp_using_ext_object_cache() ) {
				wp_cache_set( $stored, [ 'answer' => $answer ], $this->group, $this->ttl );
			} else {
				set_transient( $this->group . '_' . $stored, [ 'answer' => $answer ], $this->ttl );
			}
		}

		return $answer;
	}

	/**
	 * Something worked out once for this request and not kept after it:
	 * forgotten, as every answer is, the moment anything is written.
	 *
	 * For a figure that changes with the clock as well as with the data --
	 * a basket left long enough becomes abandoned with nothing written -- so
	 * it cannot be kept between requests, but several parts of one screen
	 * should not count it once each.
	 *
	 * @param string            $name    What it is.
	 * @param mixed             $args    What it depends on, besides the context.
	 * @param callable(): mixed $compute Works it out.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	public function memo( string $name, mixed $args, callable $compute ): mixed {
		$key = $this->key( $name, $args );

		if ( array_key_exists( $key, $this->memos ) ) {
			return $this->memos[ $key ];
		}

		return $this->work( $key, $compute, $this->memos );
	}

	/**
	 * A kind of record has been written to in this request.
	 *
	 * Forgets this request's answers at once, and moves the kind's stamp as
	 * the request ends -- once, however many writes there were.
	 *
	 * @param string $kind The kind, such as `order`.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function bump( string $kind ): void {
		$this->answers = [];
		$this->memos   = [];
		++$this->writes;

		if ( [] === $this->dirty ) {
			add_action( 'shutdown', [ $this, 'flush' ], 0 );
		}

		$this->dirty[ $kind ] = true;
	}

	/**
	 * Move the stamps of what this request wrote to, in one option write:
	 * every answer read from them and kept so far is out of date.
	 *
	 * Runs at `shutdown`; a test that is several requests in one process
	 * calls it to end one.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function flush(): void {
		if ( [] === $this->dirty ) {
			return;
		}

		$stamps = $this->stored();
		$now    = uniqid( '', true );

		foreach ( array_keys( $this->dirty ) as $kind ) {
			$stamps[ $kind ] = $now;
		}

		update_option( $this->option, $stamps, true );

		$this->dirty = [];
	}

	/**
	 * Every kind's stamp. A kind never written to has none.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	public function stamps(): array {
		$stamps = get_option( $this->option, [] );

		return is_array( $stamps ) ? $stamps : [];
	}

	/**
	 * Every kind's stamp as the options table has it now.
	 *
	 * This request's own copy is from when it began. Written back with one
	 * stamp moved, it would put back every stamp another request has moved
	 * since -- a visitor's basket saved while an order was being paid for
	 * made the figures from before the order current again.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	private function stored(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The cached copy is the one that is out of date.
		$stored = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $this->option ) );
		$stamps = null === $stored ? [] : maybe_unserialize( $stored );

		return is_array( $stamps ) ? $stamps : [];
	}

	/**
	 * Forget this request's answers and writes, as a new request would. For
	 * tests, which are many requests in one process: flush() first, or the
	 * writes are forgotten unmoved.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function forget(): void {
		$this->answers = [];
		$this->memos   = [];
		$this->dirty   = [];
	}

	/**
	 * What an answer is known by in this request: its name, then a hash of
	 * the arguments followed by the context.
	 *
	 * The context's values follow the arguments in one list, rather than as
	 * a list of their own, so a plugin that kept answers that way before
	 * finds them again under this.
	 *
	 * @param string $name What it is.
	 * @param mixed  $args What it depends on.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function key( string $name, mixed $args ): string {
		$context = $this->context instanceof Closure ? (array) ( $this->context )() : $this->context;

		return $name . '_' . md5( (string) wp_json_encode( [ $args, ...array_values( $context ) ] ) );
	}

	/**
	 * Work an answer out, and hand it back for the rest of the request
	 * unless something was written while it was worked out.
	 *
	 * @param string               $key     What it is known by.
	 * @param callable(): mixed    $compute Works it out.
	 * @param array<string, mixed> $kept    The request's answers to add it to.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	private function work( string $key, callable $compute, array &$kept ): mixed {
		$writes = $this->writes;
		$answer = $compute();

		if ( $writes === $this->writes ) {
			$kept[ $key ] = $answer;
		}

		return $answer;
	}

	/**
	 * Whether this request has written to any of these kinds; to any kind
	 * at all for null.
	 *
	 * @param string[]|null $kinds The kinds.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function written( ?array $kinds ): bool {
		if ( null === $kinds ) {
			return [] !== $this->dirty;
		}

		return [] !== array_intersect_key( $this->dirty, array_flip( $kinds ) );
	}

	/**
	 * The stamps of these kinds, in the option's order; all of them for
	 * null.
	 *
	 * @param string[]|null $kinds The kinds.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	private function stamps_of( ?array $kinds ): array {
		$stamps = $this->stamps();

		return null === $kinds ? $stamps : array_intersect_key( $stamps, array_flip( $kinds ) );
	}
}
