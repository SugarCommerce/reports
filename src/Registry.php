<?php
/**
 * Reports Registry
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2025, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports;

/**
 * Singleton registry for managing multiple report pages.
 *
 * @since 1.0.0
 */
class Registry {

	/**
	 * Singleton instance.
	 *
	 * @var Registry|null
	 */
	private static ?Registry $instance = null;

	/**
	 * Registered report pages.
	 *
	 * @var array<string, Reports>
	 */
	private array $reports = [];

	/**
	 * Get singleton instance.
	 *
	 * @return Registry
	 * @since 1.0.0
	 */
	public static function instance(): Registry {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor for singleton.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {
	}

	/**
	 * Register a reports instance.
	 *
	 * @param string  $id      Unique identifier.
	 * @param Reports $reports Reports instance.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public static function register( string $id, Reports $reports ): void {
		self::instance()->reports[ $id ] = $reports;
	}

	/**
	 * Get a registered reports page.
	 *
	 * @param string $id Reports ID.
	 *
	 * @return Reports|null
	 * @since 1.0.0
	 */
	public function get( string $id ): ?Reports {
		return $this->reports[ $id ] ?? null;
	}

	/**
	 * Check if a reports page is registered.
	 *
	 * @param string $id Reports ID.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function has( string $id ): bool {
		return isset( $this->reports[ $id ] );
	}

	/**
	 * Get all registered reports pages.
	 *
	 * @return array<string, Reports>
	 * @since 1.0.0
	 */
	public function all(): array {
		return $this->reports;
	}

	/**
	 * Unregister a reports page.
	 *
	 * @param string $id Reports ID.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function unregister( string $id ): bool {
		if ( isset( $this->reports[ $id ] ) ) {
			unset( $this->reports[ $id ] );

			return true;
		}

		return false;
	}
}
