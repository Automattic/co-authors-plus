<?php
/**
 * Which users a guest author can be created from or linked to on multisite.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration\GuestAuthors;

use Automattic\CoAuthorsPlus\Tests\Integration\TestCase;
use RuntimeException;
use WPDieException;

/**
 * Creating a guest author from a user copies their email, and linking one shows
 * their login. A site administrator can only see the users of their own site,
 * so both are limited to that site's members.
 *
 * @group ms-required
 *
 * @coversDefaultClass \CoAuthors_Guest_Authors
 */
class GuestAuthorSiteMembersTest extends TestCase {

	/**
	 * @var int
	 */
	private $blog_id;

	/**
	 * A network user who is only a member of the main site.
	 *
	 * @var \WP_User
	 */
	private $network_user;

	public function set_up() {
		parent::set_up();

		$this->network_user = $this->factory()->user->create_and_get(
			array(
				'user_login' => 'elsewhere',
				'user_email' => 'elsewhere@example.com',
			)
		);

		$this->blog_id = (int) $this->factory()->blog->create();
		$admin_id      = $this->factory()->user->create();
		add_user_to_blog( $this->blog_id, $admin_id, 'administrator' );

		switch_to_blog( $this->blog_id );
		wp_set_current_user( $admin_id );
	}

	public function tear_down() {
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		restore_current_blog();
		parent::tear_down();
	}

	/**
	 * Save a guest author the way the classic edit screen does.
	 *
	 * @param string $linked_user_id Submitted linked account.
	 * @param int    $post_id        Existing guest author to save, or 0 for a new one.
	 * @return int Guest author post ID.
	 */
	private function save_guest_author_linked_to( string $linked_user_id, int $post_id = 0 ): int {
		if ( ! $post_id ) {
			$post_id = (int) wp_insert_post(
				array(
					'post_type'   => $this->_cap->guest_authors->post_type,
					'post_status' => 'auto-draft',
				)
			);
		}

		$_POST    = array(
			'guest-author-nonce' => wp_create_nonce( 'guest-author-nonce' ),
			'cap-display_name'   => 'Pen Name',
			'cap-linked_account' => $linked_user_id,
		);
		$_REQUEST = $_POST;

		$saved = (int) wp_update_post(
			array(
				'ID'          => $post_id,
				'post_type'   => $this->_cap->guest_authors->post_type,
				'post_status' => 'publish',
				'post_title'  => 'Pen Name',
			)
		);

		$_POST    = array();
		$_REQUEST = array();
		$this->_cap->guest_authors->delete_guest_author_cache( $saved );

		return $saved;
	}

	/**
	 * @covers ::manage_guest_author_save_meta_fields
	 */
	public function test_cannot_link_a_user_from_another_site(): void {
		$this->assertFalse( is_user_member_of_blog( $this->network_user->ID ) );

		$guest_id = $this->save_guest_author_linked_to( (string) $this->network_user->ID );

		$this->assertSame( '', $this->_cap->guest_authors->get_guest_author_by( 'ID', $guest_id )->linked_account );
	}

	/**
	 * @covers ::manage_guest_author_save_meta_fields
	 */
	public function test_can_link_a_member_of_the_site(): void {
		add_user_to_blog( $this->blog_id, $this->network_user->ID, 'author' );

		$guest_id = $this->save_guest_author_linked_to( (string) $this->network_user->ID );

		$this->assertSame( 'elsewhere', $this->_cap->guest_authors->get_guest_author_by( 'ID', $guest_id )->linked_account );
	}

	/**
	 * A user linked another way, such as with WP-CLI, is still shown as the
	 * dropdown's selected user, so saving the profile submits them again.
	 *
	 * @covers ::manage_guest_author_save_meta_fields
	 */
	public function test_saving_keeps_an_existing_link_to_a_user_from_another_site(): void {
		$guest_id = $this->save_guest_author_linked_to( '' );
		update_post_meta( $guest_id, 'cap-linked_account', 'elsewhere' );

		$this->save_guest_author_linked_to( (string) $this->network_user->ID, $guest_id );

		$this->assertSame( 'elsewhere', $this->_cap->guest_authors->get_guest_author_by( 'ID', $guest_id )->linked_account );
	}

	/**
	 * @covers ::handle_create_guest_author_action
	 */
	public function test_cannot_create_a_guest_author_from_a_user_on_another_site(): void {
		$_GET = array(
			'action'  => 'cap-create-guest-author',
			'nonce'   => wp_create_nonce( 'create-guest-author' ),
			'user_id' => (string) $this->network_user->ID,
		);

		// The success path redirects and exits.
		add_filter(
			'wp_redirect',
			static function () {
				throw new RuntimeException( 'Redirected after creating the guest author.' );
			}
		);

		try {
			$this->_cap->guest_authors->handle_create_guest_author_action();
			$this->fail( 'The action should stop.' );
		} catch ( WPDieException $e ) {
			unset( $e );
		} catch ( RuntimeException $e ) {
			$this->fail( $e->getMessage() );
		}

		$this->assertFalse( $this->_cap->guest_authors->get_guest_author_by( 'user_email', 'elsewhere@example.com', true ) );
	}
}
