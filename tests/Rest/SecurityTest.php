<?php
/**
 * Security tests.
 *
 * @package SugarCommerce\Reports
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Tests\Rest;

use PHPUnit\Framework\TestCase;
use RuntimeException;
use SugarCommerce\Reports\Registry;
use SugarCommerce\Reports\Reports;
use SugarCommerce\Reports\RestApi;
use SugarCommerce\Reports\Utils\Runtime;
use WP_REST_Request;

/**
 * What an attacker would try against a report's routes.
 */
final class SecurityTest extends TestCase {

	/**
	 * Forget the user, the capabilities and the sessions.
	 */
	protected function tearDown(): void {
		unset( $GLOBALS['rp_caps'], $GLOBALS['rp_transients'], $GLOBALS['rp_user_id'] );

		Registry::instance()->unregister( 'takings' );
	}

	/**
	 * A request with these parameters.
	 *
	 * @param array<string, mixed> $params Parameters.
	 */
	private function request( array $params ): WP_REST_Request {
		$request = new WP_REST_Request( 'GET', '/' );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return $request;
	}

	/**
	 * A failing callback's message stays on the server.
	 *
	 * It is the consumer's exception -- a database error with its query, a
	 * path, an API's reply -- and it went back to the browser as it was.
	 */
	public function test_a_failing_callback_does_not_say_why_to_the_browser(): void {
		new Reports(
			'takings',
			[
				'capability' => 'view_takings',
				'components' => [
					'total' => [
						'type'          => 'tile',
						'data_callback' => static function (): never {
							throw new RuntimeException( 'SQLSTATE[42S02] wp_secret_table' );
						},
					],
				],
			]
		);

		$answer = RestApi::get_component_data( $this->request( [ 'report_id' => 'takings', 'component_id' => 'total' ] ) );

		$this->assertInstanceOf( \WP_Error::class, $answer );
		$this->assertStringNotContainsString( 'wp_secret_table', $answer->get_error_message() );
		$this->assertSame( 500, $answer->get_error_data()['status'] ?? null );

		$all = RestApi::get_all_components_data( $this->request( [ 'report_id' => 'takings', 'tab' => '' ] ) );

		$this->assertStringNotContainsString( 'wp_secret_table', (string) wp_json_encode( $all ) );
	}
}
