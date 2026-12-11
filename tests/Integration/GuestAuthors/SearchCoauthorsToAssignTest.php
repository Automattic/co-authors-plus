<?php
/**
 * Tests for the AJAX search behind the "Reassign to another co-author" field
 * on the delete guest author screen.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration\GuestAuthors;

use WPAjaxDieContinueException;

/**
 * @covers \CoAuthors_Guest_Authors::handle_ajax_search_coauthors_to_assign
 * @covers \CoAuthors_Guest_Authors::handle_delete_guest_author_action
 */
class SearchCoauthorsToAssignTest extends \WP_Ajax_UnitTestCase {

	public function set_up() {
		parent::set_up();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		unset( $_GET['term'], $_GET['guest_author'] );
		$_POST = array();

		parent::tear_down();
	}

	/**
	 * The guest author being deleted is left out of the results even when its
	 * login differs from its nicename.
	 */
	public function test_excludes_guest_author_whose_login_differs_from_nicename(): void {
		global $coauthors_plus;

		$deleting = $coauthors_plus->guest_authors->create(
			array(
				'display_name' => 'Reassign Deleting',
				'user_login'   => 'Reassign Deleting',
			)
		);
		$coauthors_plus->guest_authors->create(
			array(
				'display_name' => 'Reassign Target',
				'user_login'   => 'reassign-target',
			)
		);

		$guest_author = $coauthors_plus->guest_authors->get_guest_author_by( 'ID', $deleting );
		$this->assertNotSame( $guest_author->user_login, $guest_author->user_nicename );

		$_GET['term']         = 'Reassign';
		$_GET['guest_author'] = (string) $deleting;

		try {
			$this->_handleAjax( 'search_coauthors_to_assign' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$values = wp_list_pluck( json_decode( $this->_last_response, true ), 'value' );

		$this->assertSame( array( 'cap-reassign-target' ), $values );
	}

	/**
	 * A guest author named "jo" and, created after it, a user whose nicename is
	 * also "jo". Core doesn't know about guest authors, so nothing stops this.
	 *
	 * @return array{0: int, 1: \WP_User} The guest author ID and the user.
	 */
	private function create_guest_author_and_user_sharing_a_nicename(): array {
		global $coauthors_plus;

		$guest_id = $coauthors_plus->guest_authors->create(
			array(
				'display_name' => 'Jo Guest',
				'user_login'   => 'jo',
			)
		);
		$user     = self::factory()->user->create_and_get(
			array(
				'role'          => 'author',
				'user_login'    => 'joanne',
				'user_nicename' => 'jo',
				'display_name'  => 'Jo User',
			)
		);

		return array( $guest_id, $user );
	}

	/**
	 * Run the search and return its results, keyed by label.
	 *
	 * @param string $term         Search term.
	 * @param int    $guest_author ID of the guest author being deleted.
	 * @return array<string, string> Values keyed by label.
	 */
	private function search( string $term, int $guest_author ): array {
		$_GET['term']         = $term;
		$_GET['guest_author'] = (string) $guest_author;

		try {
			$this->_handleAjax( 'search_coauthors_to_assign' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$results              = json_decode( $this->_last_response, true );
		$this->_last_response = '';

		return wp_list_pluck( $results, 'value', 'label' );
	}

	/**
	 * Deleting a guest author leaves out only that guest author, not a user
	 * whose nicename happens to be the same.
	 */
	public function test_includes_a_user_sharing_the_deleted_guest_authors_nicename(): void {
		list( $guest_id ) = $this->create_guest_author_and_user_sharing_a_nicename();

		$results = $this->search( 'Jo', $guest_id );

		$this->assertArrayHasKey( 'Jo User', $results );
		$this->assertArrayNotHasKey( 'Jo Guest', $results );
	}

	/**
	 * Choosing the user from the suggestions moves the posts to that user, not
	 * to the guest author who shares their nicename.
	 */
	public function test_reassigns_to_the_chosen_user_not_a_guest_author_sharing_their_nicename(): void {
		global $coauthors_plus;

		list( $other_guest_id, $user ) = $this->create_guest_author_and_user_sharing_a_nicename();

		$deleting_id = $coauthors_plus->guest_authors->create(
			array(
				'display_name' => 'Sam Deleting',
				'user_login'   => 'sam',
			)
		);
		$post_id     = self::factory()->post->create( array( 'post_author' => $user->ID ) );
		$coauthors_plus->add_coauthors( $post_id, array( 'sam' ) );

		$results = $this->search( 'Jo', $deleting_id );
		$this->assertArrayHasKey( 'Jo User', $results );
		$this->assertArrayHasKey( 'Jo Guest', $results );
		$this->assertNotSame( $results['Jo User'], $results['Jo Guest'] );

		$_POST = array(
			'action'            => 'delete-guest-author',
			'_wpnonce'          => wp_create_nonce( 'delete-guest-author' ),
			'id'                => (string) $deleting_id,
			'reassign'          => 'reassign-another',
			'leave-assigned-to' => $results['Jo User'],
		);

		$redirect = static function ( $location ) {
			throw new \Exception( $location );
		};
		add_filter( 'wp_redirect', $redirect, 99 );
		$exception = null;
		try {
			$coauthors_plus->guest_authors->handle_delete_guest_author_action();
		} catch ( \Exception $e ) {
			$exception = $e;
		}
		remove_filter( 'wp_redirect', $redirect, 99 );

		$this->assertNotNull( $exception, 'Deleting the guest author should redirect.' );
		$this->assertNotInstanceOf( \WPDieException::class, $exception, $exception->getMessage() );
		$this->assertStringContainsString( 'message=guest-author-deleted', $exception->getMessage() );

		$coauthors = get_coauthors( $post_id );
		$this->assertCount( 1, $coauthors );
		$this->assertSame( 'wpuser', $coauthors[0]->type );
		$this->assertSame( $user->ID, $coauthors[0]->ID );
		$this->assertNotFalse( $coauthors_plus->guest_authors->get_guest_author_by( 'ID', $other_guest_id ) );
	}

	public function test_returns_matching_author_when_guest_author_post_is_missing(): void {
		global $coauthors_plus;

		$coauthors_plus->guest_authors->create(
			array(
				'display_name' => 'Reassign Available',
				'user_login'   => 'reassign-available',
			)
		);

		$_GET['term']         = 'Reassign Available';
		$_GET['guest_author'] = (string) PHP_INT_MAX;

		try {
			$this->_handleAjax( 'search_coauthors_to_assign' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		$values = wp_list_pluck( json_decode( $this->_last_response, true ), 'value' );

		$this->assertContains( 'cap-reassign-available', $values );
	}
}
