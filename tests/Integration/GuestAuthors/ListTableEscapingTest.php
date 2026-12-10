<?php
/**
 * Tests that the guest authors list table escapes the values it shows.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration\GuestAuthors;

use Automattic\CoAuthorsPlus\Tests\Integration\TestCase;

/**
 * @coversDefaultClass \CoAuthors_WP_List_Table
 */
class ListTableEscapingTest extends TestCase {

	public function set_up() {
		parent::set_up();

		// WP_List_Table resolves its screen from the admin page hook.
		$GLOBALS['hook_suffix'] = 'users_page_view-guest-authors';
	}

	public function tear_down() {
		unset( $GLOBALS['hook_suffix'] );

		parent::tear_down();
	}

	/**
	 * @covers ::column_default
	 */
	public function test_names_are_escaped(): void {
		$table = new \CoAuthors_WP_List_Table();
		$item  = (object) array(
			'first_name' => '<em>First</em>',
			'last_name'  => 'Smith & Jones',
		);

		$this->assertSame( '&lt;em&gt;First&lt;/em&gt;', $table->column_default( $item, 'first_name' ) );
		$this->assertSame( 'Smith &amp; Jones', $table->column_default( $item, 'last_name' ) );
	}
}
