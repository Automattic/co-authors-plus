<?php
/**
 * Tests for CoAuthors_Plus::get_guest_author_post_count().
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration\GuestAuthors;

use Automattic\CoAuthorsPlus\Tests\Integration\TestCase;

/**
 * @coversDefaultClass \CoAuthors_Plus
 */
class GuestAuthorPostCountTest extends TestCase {

	/**
	 * Checks post count for a guest author with no linked account.
	 *
	 * @covers ::get_guest_author_post_count
	 */
	public function test_get_guest_author_post_count_without_linked_account(): void {
		global $coauthors_plus;

		$guest_author_id = $coauthors_plus->guest_authors->create(
			array(
				'display_name' => 'Unlinked Guest',
				'user_login'   => 'unlinked-guest',
			)
		);
		$guest_author = $coauthors_plus->guest_authors->get_guest_author_by( 'id', $guest_author_id );

		$post_ids = $this->factory()->post->create_many( 3, array( 'post_status' => 'publish' ) );
		foreach ( $post_ids as $post_id ) {
			$coauthors_plus->add_coauthors( $post_id, array( $guest_author->user_login ), true );
		}

		$this->assertSame( 3, $coauthors_plus->get_guest_author_post_count( $guest_author ) );
	}

	/**
	 * Checks that a guest author profile linked to a WP user using that
	 * user's own nicename (the common "replace this WP user's byline with a
	 * guest profile" mapping) reports the combined, de-duplicated total
	 * rather than counting shared posts twice.
	 *
	 * @see https://github.com/Automattic/co-authors-plus/issues/928
	 *
	 * @covers ::get_guest_author_post_count
	 */
	public function test_get_guest_author_post_count_with_linked_account_sharing_users_slug(): void {
		global $coauthors_plus;

		$author = $this->create_author( 'shared-slug-author' );

		// Posts authored directly by the WP user.
		$this->factory()->post->create_many(
			3,
			array(
				'post_author' => $author->ID,
				'post_status' => 'publish',
			)
		);

		$guest_author_id = $coauthors_plus->guest_authors->create_guest_author_from_user_id( $author->ID );
		$guest_author    = $coauthors_plus->guest_authors->get_guest_author_by( 'ID', $guest_author_id );

		// Precondition for this scenario: the linked guest profile shares the
		// WP user's own nicename/term, rather than having a distinct identity.
		$this->assertSame( $author->user_nicename, $guest_author->user_nicename );

		// More posts authored via the guest byline.
		$post_ids = $this->factory()->post->create_many( 2, array( 'post_status' => 'publish' ) );
		foreach ( $post_ids as $post_id ) {
			$coauthors_plus->add_coauthors( $post_id, array( $guest_author->user_login ), true );
		}

		$this->assertSame( 5, $coauthors_plus->get_guest_author_post_count( $guest_author ) );
	}

	/**
	 * Checks that a guest author profile linked to a WP user with its own slug,
	 * and so its own term, doesn't count posts bylined to the guest author twice.
	 *
	 * @see https://github.com/Automattic/co-authors-plus/issues/928
	 *
	 * @covers ::get_guest_author_post_count
	 */
	public function test_get_guest_author_post_count_with_linked_account_using_own_slug(): void {
		global $coauthors_plus;

		$author = $this->factory()->user->create_and_get(
			array(
				'role'         => 'author',
				'user_login'   => 'ownslug',
				'display_name' => 'Own Slug Author',
			)
		);

		// Posts authored directly by the WP user.
		$this->factory()->post->create_many(
			3,
			array(
				'post_author' => $author->ID,
				'post_status' => 'publish',
			)
		);

		$guest_author_id = $coauthors_plus->guest_authors->create_guest_author_from_user_id( $author->ID );
		$guest_author    = $coauthors_plus->guest_authors->get_guest_author_by( 'ID', $guest_author_id );

		// Precondition for this scenario: the pair has two different terms.
		$this->assertNotSame( $author->user_nicename, $guest_author->user_nicename );

		// More posts authored via the guest byline.
		$post_ids = $this->factory()->post->create_many( 2, array( 'post_status' => 'publish' ) );
		foreach ( $post_ids as $post_id ) {
			$coauthors_plus->add_coauthors( $post_id, array( $guest_author->user_login ) );
		}

		$this->assertSame( 5, $coauthors_plus->get_guest_author_post_count( $guest_author ) );
	}

	/**
	 * A post credited to both identities still counts once after linking.
	 *
	 * @see https://github.com/Automattic/co-authors-plus/issues/779
	 *
	 * @covers ::get_guest_author_post_count
	 * @covers ::filter_count_user_posts
	 */
	public function test_linking_accounts_after_they_share_a_post_counts_it_once(): void {
		$editor          = $this->create_editor( 'shared-post-editor' );
		$guest_author_id = $this->create_guest_author( 'shared-post-guest' );
		$guest_author    = $this->_cap->guest_authors->get_guest_author_by( 'ID', $guest_author_id );
		$post            = $this->create_post( $editor );
		$this->_cap->add_coauthors( $post->ID, array( $editor->user_nicename, $guest_author->user_nicename ) );

		$this->assertPostHasCoAuthors( $post->ID, array( $editor, $guest_author ) );
		$this->assertSame( 1, (int) count_user_posts( $editor->ID ) );
		$this->assertSame( 1, $this->_cap->get_guest_author_post_count( $guest_author ) );

		wp_set_current_user( $this->factory()->user->create( array( 'role' => 'administrator' ) ) );
		$original_post    = $_POST;
		$original_request = $_REQUEST;
		try {
			$_POST = array(
				'guest-author-nonce' => wp_create_nonce( 'guest-author-nonce' ),
				'cap-display_name'   => $guest_author->display_name,
				'cap-linked_account' => (string) $editor->ID,
			);
			$_REQUEST = $_POST;
			$this->assertSame( $guest_author_id, wp_update_post( array( 'ID' => $guest_author_id ) ) );
		} finally {
			$_POST    = $original_post;
			$_REQUEST = $original_request;
		}

		$linked_guest = $this->_cap->guest_authors->get_guest_author_by( 'ID', $guest_author_id );
		$this->assertSame( $editor->user_login, $linked_guest->linked_account );
		$this->assertSame( 1, (int) count_user_posts( $editor->ID ) );
		$this->assertSame( 1, $this->_cap->get_guest_author_post_count( $linked_guest ) );
	}

	/**
	 * Checks that an invalid $guest_author argument returns 0 rather than
	 * emitting a warning.
	 *
	 * @covers ::get_guest_author_post_count
	 */
	public function test_get_guest_author_post_count_with_invalid_argument(): void {
		global $coauthors_plus;

		$this->assertSame( 0, $coauthors_plus->get_guest_author_post_count( null ) );
		$this->assertSame( 0, $coauthors_plus->get_guest_author_post_count( 'not-an-object' ) );
	}
}
