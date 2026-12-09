<?php
/**
 * Row action tests.
 *
 * @package SugarCommerce\Reports\Tests
 */

declare( strict_types=1 );

namespace SugarCommerce\Reports\Tests\Components;

use SugarCommerce\Reports\Traits\Reports\TableRenderer;
use PHPUnit\Framework\TestCase;

/**
 * A row action that asks first carries its question for the page to ask
 * (assets/js/reports.js, in sugarcommerce/fields' dialog), not an inline
 * confirm() the browser asks.
 */
final class RowActionsTest extends TestCase {

	/**
	 * The row actions a table draws for a row.
	 *
	 * @param array<string, array<string, mixed>> $actions The actions.
	 * @param array<string, mixed>                $row     The row.
	 *
	 * @return string Their markup.
	 */
	private function draw( array $actions, array $row ): string {
		$table = new class() {
			use TableRenderer;

			/**
			 * Draw the actions.
			 *
			 * @param array<string, array<string, mixed>> $actions The actions.
			 * @param array<string, mixed>                $row     The row.
			 *
			 * @return string
			 */
			public function actions( array $actions, array $row ): string {
				ob_start();
				$this->render_row_actions( $actions, $row );

				return (string) ob_get_clean();
			}
		};

		return $table->actions( $actions, $row );
	}

	public function test_a_question_is_an_attribute_not_an_onclick(): void {
		$html = $this->draw(
			[
				'edit'   => [ 'label' => 'Edit', 'url' => '/edit/{id}' ],
				'delete' => [ 'label' => 'Delete', 'url' => '/delete/{id}', 'confirm' => 'Delete "order" #7? It\'s gone.' ],
			],
			[ 'id' => 7 ]
		);

		$this->assertStringNotContainsString( 'onclick', $html );
		$this->assertStringContainsString( 'data-reports-confirm="Delete &quot;order&quot; #7? It&#039;s gone."', $html );
		$this->assertSame( 1, substr_count( $html, 'data-reports-confirm' ) );
	}
}
