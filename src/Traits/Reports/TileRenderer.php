<?php
/**
 * Tile Rendering
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Traits\Reports;

use SugarCommerce\Reports\Format;
use SugarCommerce\Reports\TileData;
use SugarCommerce\Reports\Trend;

/**
 * The row of figures across the top of a report.
 *
 * A number, what it is, and whether it went up. The comparison is the part
 * worth getting right: an arrow with no period attached to it says a number
 * changed without saying since when, which is not information.
 *
 * @since 1.0.0
 */
trait TileRenderer {

    /**
     * Render a grid of tiles.
     *
     * @param array $tiles Tile components.
     *
     * @return void
     * @since 1.0.0
     */
    protected function render_tiles_grid( array $tiles ): void {
        echo '<div class="reports-tiles-grid">';

        foreach ( $tiles as $component_id => $component ) {
            $this->render_tile( $component_id, $component );
        }

        echo '</div>';
    }

    /**
     * Render a tile component.
     *
     * @param string $component_id Component ID.
     * @param array  $component    Component configuration.
     *
     * @return void
     * @since 1.0.0
     */
    protected function render_tile( string $component_id, array $component ): void {
        $data = [];

        // Get data if callback exists
        if ( ! empty( $component['data_callback'] ) && is_callable( $component['data_callback'] ) ) {
            $data = call_user_func( $component['data_callback'], $this->date_range, $component );
        }

        $value          = $data['value'] ?? 0;
        $label          = $component['title'] ?? '';
        $icon_color     = $component['icon_color'] ?? 'gray';

        // Worked out from the value before when the callback did not say.
        [ $change, $change_direction, $change_label ] = Format::tile_change( (array) $data, $component );

        // The period under the figure, but for one that is as things stand
        // now, whatever the period.
        $period_label = ( $component['show_period'] ?? true ) ? $this->get_period_label() : '';

        // `heroicons-outline:banknotes`, or a Dashicons name with or
        // without its `dashicons-` prefix.
        $icon = Format::icon( $component['icon'] ?? '' );

        ?>
        <div class="reports-tile<?php echo ! empty( $this->config['tile_icons'] ) && '' !== $icon ? ' has-icon' : ''; ?>"
            data-component-id="<?php echo esc_attr( $component_id ); ?>">

            <div class="reports-tile-header">
                <?php if ( '' !== $icon ) : ?>
                    <span class="reports-tile-icon icon-<?php echo esc_attr( $icon_color ); ?>">
						<?php echo $icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped by the icon helper. ?>
					</span>
                <?php endif; ?>
                <span class="reports-tile-label"><?php echo esc_html( $label ); ?></span>
                <?php if ( is_array( $data ) && array_key_exists( 'state', $data ) ) : ?>
                    <?php // Where the figure stands against a line: "Fine", "At risk". A refresh replaces it. ?>
                    <?php echo TileData::state_html( $data['state'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped as it is built. ?>
                <?php endif; ?>
            </div>

            <?php
            // Short, `£667k`, when the report or the tile asks and the
            // figure is big; the exact one is its tooltip and what a
            // screen reader reads.
            $compact = TileData::compacts( $component, ! empty( $this->config['compact_tiles'] ) );
            [ $exact, $short ] = TileData::figures( $value, $component, $compact );
            ?>
            <div class="reports-tile-value"<?php echo null === $short ? '' : ' title="' . esc_attr( $exact ) . '"'; ?>>
                <?php echo TileData::value_html( $value, $component, $compact ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped as it is built. ?>
            </div>

            <?php
            // The period's shape under the figure, when the callback gave
            // one: the same buckets as the report's chart.
            echo Trend::html( $data['trend'] ?? null, $component ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped as it is built.
            ?>

            <?php if ( is_array( $data ) && array_key_exists( 'note', $data ) ) : ?>
                <?php // A muted second line, when the callback gave one: a refresh replaces it. ?>
                <p class="reports-tile-note"><?php echo esc_html( (string) $data['note'] ); ?></p>
            <?php endif; ?>

            <?php if ( ! empty( $component['sparkline'] ) ) : ?>
                <?php
                /*
                 * A tile says what a number is now. A sparkline is the cheapest
                 * way to also say where it is going, which is the question the
                 * number on its own always provokes — and unlike a chart it
                 * costs no title, no axes and no legend.
                 *
                 * No axes and no numbers on purpose: it is a shape, not a
                 * reading. Anyone who wants the values wants the chart, which
                 * is a component of its own. Hidden from assistive technology
                 * for the same reason — the figure and the change beside it
                 * already say everything a sparkline could.
                 */
                ?>
                <div class="reports-tile-sparkline" aria-hidden="true">
                    <canvas data-sparkline="<?php echo esc_attr( (string) wp_json_encode( array_map( 'floatval', (array) $component['sparkline'] ) ) ); ?>"
                        data-direction="<?php echo esc_attr( (string) $change_direction ); ?>"></canvas>
                </div>
            <?php endif; ?>

            <div class="reports-tile-footer">
                <?php if ( null !== $change_label && $change_direction ) : ?>
                    <?php
                    $direction = in_array( $change_direction, [ 'up', 'down' ], true ) ? $change_direction : 'neutral';
                    $tone      = Format::tone( $direction, (string) ( $component['rising'] ?? 'good' ) );
                    ?>
                    <div class="reports-tile-change change-<?php echo esc_attr( $direction ); ?>"<?php echo null !== $tone ? ' data-tone="' . esc_attr( $tone ) . '"' : ''; ?>>
                        <?php echo Format::change_icon( $direction ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped by the icon helper. ?>
                        <?php
                        // The magnitude only -- "40.3%", or "from 3" for a
                        // count too small to divide by: the arrow beside it
                        // carries the direction, so a sign here would say
                        // it twice. Written as the site writes numbers.
                        echo esc_html( (string) $change_label );
                        ?>
                    </div>
                <?php else : ?>
                    <div class="reports-tile-change change-neutral"></div>
                <?php endif; ?>

                <?php if ( $period_label ) : ?>
                    <span class="reports-tile-period"><?php echo esc_html( $period_label ); ?></span>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render a tiles group component.
     *
     * @param string $component_id Component ID.
     * @param array  $component    Component configuration.
     *
     * @return void
     * @since 1.0.0
     */
    protected function render_tiles_group( string $component_id, array $component ): void {
        $tiles   = $component['tiles'] ?? [];
        $columns = $component['columns'] ?? 4;

        if ( empty( $tiles ) ) {
            return;
        }

        ?>
        <div class="reports-tiles-wrapper"
            data-component-id="<?php echo esc_attr( $component_id ); ?>">

            <?php if ( ! empty( $component['title'] ) ) : ?>
                <h3 class="reports-tiles-wrapper-title"><?php echo esc_html( $component['title'] ); ?></h3>
            <?php endif; ?>

            <div class="reports-tiles-grid reports-tiles-columns-<?php echo esc_attr( $columns ); ?>">
                <?php
                foreach ( $tiles as $tile_id => $tile ) :
                    $tile = wp_parse_args( $tile, [
						'type'         => 'tile',
						'icon'         => Format::TILE_ICON,
						'icon_color'   => 'gray',
						'value_format' => 'number',
                    ] );
                    $this->render_tile( $component_id . '_' . $tile_id, $tile );
                endforeach;
                ?>
            </div>
        </div>
        <?php
    }
}
