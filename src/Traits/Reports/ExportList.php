<?php
/**
 * Export List Rendering
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Traits\Reports;

use SugarCommerce\Exports\Controls;
use SugarCommerce\Reports\Format;

/**
 * A tab's exports as groups of rows, for a report with many: `'exports_layout'
 * => 'list'`.
 *
 * Fifteen cards side by side, each with its description, its filters and its
 * button, is a wall to read before anything can be done. A row is the
 * export's icon, its name and one line of what is in it, with its button on
 * the right; its filters wait behind "Options", closed, saying how many are
 * set. Rows are grouped under a heading each (`export_groups`), in the
 * order the groups are given, and anything in no group known comes last.
 *
 * A group can start closed (`collapsed`), or not be drawn at all
 * (`hidden`) -- its exports stay registered, for a run already started and
 * a link already sent.
 *
 * The button, the bar, Cancel and the file are the exports library's
 * controls, as on a card; the row hands them its filters and the period.
 *
 * @since 1.0.0
 */
trait ExportList {

	/**
	 * The exports, grouped, with the period they cover at the top.
	 *
	 * @param array<string, array<string, mixed>> $exports The tab's exports.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	protected function render_exports_list( array $exports ): void {
		$groups = $this->export_groups( $exports );
		?>
		<div class="reports-exports-section reports-exports-list">
			<?php $this->render_export_period( $exports ); ?>

			<?php foreach ( $groups as $group_id => $group ) : ?>
				<?php $this->render_export_group( (string) $group_id, $group ); ?>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * The groups to draw, each with its exports, in order.
	 *
	 * @param array<string, array<string, mixed>> $exports The tab's exports.
	 *
	 * @return array<string, array<string, mixed>> Group id => its settings
	 *                                             and `exports`. None empty,
	 *                                             none hidden.
	 * @since 1.0.0
	 */
	protected function export_groups( array $exports ): array {
		$groups = [];

		foreach ( (array) ( $this->config['export_groups'] ?? [] ) as $id => $group ) {
			$groups[ (string) $id ] = wp_parse_args(
				(array) $group,
				[
					'label'     => '',
					'icon'      => '',
					'collapsed' => false,
					'hidden'    => false,
				]
			) + [ 'exports' => [] ];
		}

		// Whatever names no group this report has: last, under "More" --
		// or under no heading at all when nothing is grouped.
		$rest = [
			'label'     => [] === $groups ? '' : __( 'More', 'sugarcommerce' ),
			'icon'      => '',
			'collapsed' => false,
			'hidden'    => false,
			'exports'   => [],
		];

		foreach ( $exports as $export_id => $export ) {
			$group = (string) ( $export['group'] ?? '' );

			if ( isset( $groups[ $group ] ) ) {
				$groups[ $group ]['exports'][ $export_id ] = $export;
			} else {
				$rest['exports'][ $export_id ] = $export;
			}
		}

		$groups['__rest'] = $rest;

		return array_filter( $groups, static fn( array $group ): bool => [] !== $group['exports'] && ! $group['hidden'] );
	}

	/**
	 * One group: its heading and its rows. One that starts closed is a
	 * disclosure, opened by its heading.
	 *
	 * @param string               $group_id Its id.
	 * @param array<string, mixed> $group    Its settings and exports.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	protected function render_export_group( string $group_id, array $group ): void {
		$collapsed = ! empty( $group['collapsed'] );
		$tag       = $collapsed ? 'details' : 'section';
		$heading   = '' === (string) $group['label'] ? '' : sprintf(
			'<h3 class="reports-export-group-title">%s<span>%s</span></h3>',
			'' === (string) $group['icon'] ? '' : Format::icon( $group['icon'], [ 'size' => 18 ] ),
			esc_html( (string) $group['label'] )
		);

		printf( '<%s class="reports-export-group" data-group="%s">', esc_html( $tag ), esc_attr( $group_id ) );

		if ( $collapsed ) {
			echo '<summary class="reports-export-group-summary">' . $heading . '</summary>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped above.
		} else {
			echo $heading; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped above.
		}

		echo '<ul class="reports-export-rows">';

		foreach ( $group['exports'] as $export_id => $export ) {
			$this->render_export_row( (string) $export_id, (array) $export );
		}

		printf( '</ul></%s>', esc_html( $tag ) );
	}

	/**
	 * One export: its icon, its name, what is in it, its options and its
	 * button.
	 *
	 * @param string               $export_id The export.
	 * @param array<string, mixed> $export    Its configuration.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	protected function render_export_row( string $export_id, array $export ): void {
		$filters = (array) ( $export['filters'] ?? [] );
		$set     = count( array_filter( $filters, static fn( $filter ): bool => [] !== array_filter( (array) ( $filter['default'] ?? '' ), static fn( $value ): bool => '' !== (string) $value ) ) );
		$icon    = (string) ( $export['icon'] ?? '' );
		?>
		<li class="reports-export-row" data-export-id="<?php echo esc_attr( $export_id ); ?>" data-report-id="<?php echo esc_attr( $this->id ); ?>">
			<span class="reports-export-icon" aria-hidden="true"><?php echo '' === $icon ? '' : Format::icon( $icon, [ 'size' => 18 ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped by the icon helper. ?></span>

			<div class="reports-export-text">
				<h4 class="reports-export-title"><?php echo esc_html( (string) ( $export['title'] ?? $export_id ) ); ?></h4>

				<?php if ( ! empty( $export['description'] ) ) : ?>
					<p class="reports-export-description"><?php echo esc_html( (string) $export['description'] ); ?></p>
				<?php endif; ?>

				<?php if ( ! empty( $export['note'] ) ) : ?>
					<p class="reports-export-note"><?php echo esc_html( (string) $export['note'] ); ?></p>
				<?php endif; ?>

				<?php if ( [] !== $filters ) : ?>
					<details class="reports-export-options">
						<summary>
							<?php esc_html_e( 'Options', 'sugarcommerce' ); ?>
							<span class="reports-export-options-count"<?php echo 0 === $set ? ' hidden' : ''; ?>><?php echo esc_html( number_format_i18n( $set ) ); ?></span>
						</summary>
						<div class="reports-export-filters">
							<?php $this->render_export_filters( $export_id, $filters ); ?>
						</div>
					</details>
				<?php endif; ?>
			</div>

			<?php
			Controls::render(
				'' !== (string) ( $export['export'] ?? '' ) ? (string) $export['export'] : $this->export_key( $export_id ),
				[ 'button' => (string) ( $export['button_text'] ?? __( 'Export', 'sugarcommerce' ) ) ]
			);
			?>
		</li>
		<?php
	}
}
