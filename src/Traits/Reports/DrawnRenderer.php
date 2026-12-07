<?php
/**
 * Maps, rings and waterfalls on the page.
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Traits\Reports;

use SugarCommerce\Reports\Drawn;
use SugarCommerce\Reports\EmptyState;

/**
 * The card round a component drawn whole on the server (Drawn): its
 * title, its description, and what it draws, with its data, on the first
 * render -- a refresh puts new markup in the same place.
 *
 * @since 1.0.0
 */
trait DrawnRenderer {

	/**
	 * A map, a ring, a share bar or a waterfall, in its card.
	 *
	 * @param string               $component_id The component.
	 * @param array<string, mixed> $component    Its configuration.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	protected function render_drawn( string $component_id, array $component ): void {
		$type  = (string) ( $component['type'] ?? '' );
		$width = $this->get_width_class( (string) ( $component['width'] ?? 'half' ) );
		$data  = $this->component_data( $component );

		// With `hide_when_empty`, a period with nothing to draw takes no
		// room: the card is there, hidden, for a refresh that has some.
		$hidden = ! empty( $component['hide_when_empty'] ) && EmptyState::nothing( $data );

		printf(
			'<div class="reports-drawn-wrapper reports-%1$s-wrapper %2$s" data-component-id="%3$s" data-component-type="%1$s"%7$s>%4$s%5$s<div class="reports-drawn">%6$s</div></div>',
			esc_attr( $type ),
			esc_attr( trim( $width . ' ' . ( $component['class'] ?? '' ) ) ),
			esc_attr( $component_id ),
			empty( $component['title'] ) ? '' : '<h3 class="reports-drawn-title">' . esc_html( (string) $component['title'] ) . '</h3>',
			empty( $component['description'] ) ? '' : '<p class="reports-drawn-description">' . esc_html( (string) $component['description'] ) . '</p>',
			Drawn::body( $type, $data, $component ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped as it is built.
			$hidden ? ' hidden' : ''
		);
	}
}
