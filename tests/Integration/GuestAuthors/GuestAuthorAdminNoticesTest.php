<?php
/**
 * Tests for the notices shown after a guest author action redirects back.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration\GuestAuthors;

use Automattic\CoAuthorsPlus\Tests\Integration\TestCase;

/**
 * @covers \CoAuthors_Guest_Authors::action_admin_notices
 */
class GuestAuthorAdminNoticesTest extends TestCase {

	/**
	 * @var string|null
	 */
	private $previous_pagenow;

	public function set_up() {
		parent::set_up();
		$this->previous_pagenow = $GLOBALS['pagenow'] ?? null;
		$GLOBALS['pagenow']     = $this->_cap->guest_authors->parent_page; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The notices only show on the guest authors screen.
	}

	public function tear_down() {
		$GLOBALS['pagenow'] = $this->previous_pagenow; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring the value from set_up().
		$_REQUEST           = array();
		parent::tear_down();
	}

	/**
	 * @param string $message Message the redirect adds to the URL.
	 * @return string Notice markup.
	 */
	private function notices_for( string $message ): string {
		$_REQUEST['message'] = $message;

		ob_start();
		$this->_cap->guest_authors->action_admin_notices();
		return (string) ob_get_clean();
	}

	public function test_reports_a_deleted_guest_author(): void {
		$notice = $this->notices_for( 'guest-author-deleted' );

		$this->assertStringContainsString( 'notice-success', $notice );
		$this->assertStringContainsString( 'Guest author deleted.', $notice );
	}

	public function test_reports_a_guest_author_that_could_not_be_deleted(): void {
		$notice = $this->notices_for( 'delete-error' );

		$this->assertStringContainsString( 'notice-error', $notice );
		$this->assertStringContainsString( 'could not be deleted', $notice );
	}

	public function test_ignores_an_unknown_message(): void {
		$this->assertSame( '', $this->notices_for( 'something-else' ) );
	}
}
