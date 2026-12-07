<?php
/**
 * Menu Registration
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Traits\Reports;

use SugarCommerce\Fields\Support\PageHeader;

/**
 * Putting the report in the admin menu, and keeping it highlighted.
 *
 * The highlighting is the awkward half: core decides what to highlight from
 * the query string alone, and gets it wrong the moment a page is not where
 * its slug says it is — so the parent and the submenu are corrected by hand.
 *
 * @since 1.0.0
 */
trait MenuBuilder {

    /**
     * Register the admin menu page.
     *
     * @return void
     * @since 1.0.0
     */
    public function register_menu(): void {
        if ( ! empty( $this->menu_setting( 'parent_slug' ) ) ) {
            // False for anybody without the capability (core registers the
            // page so the URL still refuses properly): there is no screen
            // for them, so nothing to hang help or options off -- and false
            // is not a hook suffix, which would be a fatal on every admin
            // page they open.
            $hook_suffix = add_submenu_page(
                    $this->menu_setting( 'parent_slug' ),
                    $this->menu_setting( 'page_title' ),
                    $this->menu_setting( 'menu_title' ),
                    $this->menu_setting( 'capability' ),
                    $this->menu_setting( 'menu_slug' ),
                    [ $this, 'render_page' ],
                    // Where it sits under its parent, as at the top level;
                    // null is after whatever is there.
                    is_numeric( $this->menu_setting( 'position' ) ) ? $this->menu_setting( 'position' ) : null
            );

            if ( ! is_string( $hook_suffix ) ) {
                return;
            }

            $this->hook_suffix = $hook_suffix;
        } else {
            $this->hook_suffix = add_menu_page(
                    $this->menu_setting( 'page_title' ),
                    $this->menu_setting( 'menu_title' ),
                    $this->menu_setting( 'capability' ),
                    $this->menu_setting( 'menu_slug' ),
                    [ $this, 'render_page' ],
                    $this->menu_setting( 'icon' ),
                    $this->menu_setting( 'position' )
            );
        }

        // Help tabs, when the page loads. Whether there are any is a
        // question for the configuration, which is only built for the page
        // that shows it.
        add_action( 'load-' . $this->hook_suffix, [ $this, 'register_help_tabs' ] );

        // And screen options. Here rather than in init_hooks() because both
        // of these hang off load-{$hook_suffix}, and the hook suffix is what
        // registering the menu just returned.
        $this->init_screen_options();
    }

    /**
     * Register help tabs for the reports screen.
     *
     * @return void
     * @since 1.0.0
     */
    public function register_help_tabs(): void {
        $screen = get_current_screen();

        if ( ! $screen || ( empty( $this->config['help_tabs'] ) && empty( $this->config['help_sidebar'] ) ) ) {
            return;
        }

        if ( ! empty( $this->config['help_tabs'] ) ) {
            foreach ( $this->config['help_tabs'] as $tab_id => $tab ) {
                $screen->add_help_tab( [
					'id'       => $this->id . '_' . $tab_id,
					'title'    => $tab['title'] ?? $tab_id,
					'content'  => $tab['content'] ?? '',
					'callback' => $tab['callback'] ?? null,
					'priority' => $tab['priority'] ?? 10,
                ] );
            }
        }

        if ( ! empty( $this->config['help_sidebar'] ) ) {
            $screen->set_help_sidebar( $this->config['help_sidebar'] );
        }
    }

    /**
     * Add custom body class to the reports page.
     *
     * @param string $classes Space-separated list of body classes.
     *
     * @return string
     * @since 1.0.0
     */
    public function add_body_class( string $classes ): string {
        $screen = get_current_screen();

        if ( ! $screen || $screen->id !== $this->hook_suffix ) {
            return $classes;
        }

        // The kit's, because the header is the kit's. Its rules take core's
        // padding off #wpcontent so a full-bleed header reaches both edges,
        // and put it back on .wrap so the content below still lines up. The
        // reports screen rendered the header and none of that, so the header
        // sat inside core's gutter while claiming the whole width — which is
        // the misalignment you can see and cannot name.
        $classes .= ' ' . PageHeader::body_class();

        // Add generic reports class
        $classes .= ' reports';

        // Add report-specific class
        $classes .= ' reports-' . $this->id;

        // Which way the sections are laid out, so the stylesheet can tell
        // the two apart without the markup having to say it twice.
        $classes .= ' reports-layout--' . $this->get_layout();

        // Add custom class from config if provided
        if ( ! empty( $this->config['body_class'] ) ) {
            $classes .= ' ' . sanitize_html_class( $this->config['body_class'] );
        }

        return $classes;
    }

    /**
     * Fix parent menu highlight for report pages.
     *
     * @param string $parent_file The parent file.
     *
     * @return string
     * @since 1.0.0
     */
    public function fix_parent_menu_highlight( string $parent_file ): string {
        global $plugin_page;

        if ( $plugin_page === $this->menu_setting( 'menu_slug' ) ) {
            return $this->menu_setting( 'parent_slug' );
        }

        return $parent_file;
    }

    /**
     * Fix submenu highlight for report pages.
     *
     * @param string|null $submenu_file The submenu file.
     *
     * @return string|null
     * @since 1.0.0
     */
    public function fix_submenu_highlight( ?string $submenu_file ): ?string {
        global $plugin_page;

        if ( $plugin_page === $this->menu_setting( 'menu_slug' ) ) {
            return $this->menu_setting( 'menu_slug' );
        }

        return $submenu_file;
    }
}
