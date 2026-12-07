<?php
/**
 * REST Permissions
 *
 * @package     SugarCommerce\Reports
 * @copyright   Copyright (c) 2026, ArrayPress Limited
 * @license     GPL2+
 * @since       1.0.0
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Traits\RestApi;

use SugarCommerce\Reports\Registry;
use WP_Error;
use WP_REST_Request;

/**
 * Who is allowed to ask.
 *
 * The capability the report declared, not a hardcoded one — a report about
 * orders and a report about site health are not the same secret. Checked on
 * the endpoint rather than where the buttons are drawn: a page that hides a
 * control has hidden a control, not closed a route.
 *
 * @since 1.0.0
 */
trait Permissions {

	/**
	 * Check permissions for REST API access.
	 *
	 * The request is read as it came, not as the route's arguments would
	 * have made it: WordPress also asks this for the `Allow` header of an
	 * answer whose arguments failed their checks. So a missing or malformed
	 * `report_id` is a 400 here, never a fatal error.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return true|WP_Error
	 * @since 1.0.0
	 */
	public static function check_permissions( WP_REST_Request $request ) {
		$report_id = $request->get_param( 'report_id' );
		$report_id = is_string( $report_id ) ? sanitize_key( $report_id ) : '';

		if ( '' === $report_id ) {
			return new WP_Error( 'invalid_report', __( 'Invalid report ID.', 'sugarcommerce' ), [ 'status' => 400 ] );
		}

		$report = Registry::instance()->get( $report_id );

		if ( ! $report ) {
			return new WP_Error( 'invalid_report', __( 'Invalid report ID.', 'sugarcommerce' ), [ 'status' => 404 ] );
		}

		$capability = $report->get_config( 'capability', 'manage_options' );

		if ( ! current_user_can( $capability ) ) {
			return new WP_Error( 'rest_forbidden', __( 'Permission denied.', 'sugarcommerce' ), [ 'status' => 403 ] );
		}

		return true;
	}
}
