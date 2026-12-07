<?php
/**
 * Export Handler Trait
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2025, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Traits\Reports;

use SugarCommerce\Exports\Exports;
use SugarCommerce\Reports\RestApi;

/**
 * A report's exports, handed to sugarcommerce/exports.
 *
 * The report keeps the cards -- the title, the description, the filters, the
 * period under them all -- and says what a row is; the exports library
 * writes the file, a batch at a time from the browser or in the background,
 * deletes what nobody finished and hands the file over. An export here is
 * registered there as `{report}-{export}`, with the report's capability.
 *
 * Its callbacks are called as they always were: `total_callback` with the
 * period and the filters, `data_callback` with those and `offset`, `limit`
 * and `after`, and `filename` with the period and the export's
 * configuration.
 *
 * @since 1.0.0
 */
trait ExportHandler {

	use ExportForm;
	use ExportList;

	/**
	 * The name the exports library knows one of this report's exports by.
	 *
	 * @param string $export_id The export's key on this report.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function export_key( string $export_id ): string {
		return $this->id . '-' . sanitize_key( $export_id );
	}

	/**
	 * Hand an export to the exports library.
	 *
	 * @param string               $key    The export's key on this report.
	 * @param array<string, mixed> $export Its configuration, normalized.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	protected function register_export( string $key, array $export ): void {
		$report = $this;

		Exports::register(
			$this->export_key( $key ),
			[
				'title'      => (string) ( $export['title'] ?? $key ),
				'capability' => (string) $this->get_config( 'capability', 'manage_options' ),
				'columns'    => (array) ( $export['headers'] ?? [] ),
				'batch_size' => (int) ( $export['batch_size'] ?? 0 ) > 0 ? (int) $export['batch_size'] : RestApi::BATCH_SIZE,
				'count'      => $export['total_callback'] ?? null,
				'rows'       => $export['data_callback'] ?? null,
				'background' => (bool) ( $export['background'] ?? true ),

				// The period and the card's filters, from what the card
				// sent: resolved once, as it starts, the way the screen
				// resolves them, and kept for every batch after.
				'args'       => static fn( array $given ): array => [
					'date_range' => RestApi::date_range( $given, $report ),
					'filters'    => RestApi::sanitize_filters( $given['filters'] ?? [] ),
				],

				'filename'   => static function ( array $args ) use ( $key, $export ): string {
					$name = $export['filename'] ?? $key;

					return (string) ( is_callable( $name ) ? call_user_func( $name, (array) ( $args['date_range'] ?? [] ), $export ) : $name );
				},
			]
		);
	}

	/**
	 * Find export configuration by ID.
	 *
	 * @param string $export_id Export ID.
	 *
	 * @return array|null Export config or null if not found.
	 * @since 1.0.0
	 */
	public function find_export_config( string $export_id ): ?array {
		foreach ( $this->exports as $tab_exports ) {
			if ( isset( $tab_exports[ $export_id ] ) ) {
				return $tab_exports[ $export_id ];
			}
		}

		return null;
	}
}
