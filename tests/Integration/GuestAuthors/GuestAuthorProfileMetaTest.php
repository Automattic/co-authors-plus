<?php
/**
 * Tests that guest author profile fields are only written by the plugin.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration\GuestAuthors;

use Automattic\CoAuthorsPlus\Tests\Integration\TestCase;

/**
 * A guest author's profile lives in its post meta. The guest author screen
 * sanitizes each field, but core's Custom Fields box, the `add-meta` AJAX
 * action and XML-RPC's `custom_fields` write any meta key that isn't
 * protected, without sanitizing it.
 *
 * @coversDefaultClass \CoAuthors_Guest_Authors
 */
class GuestAuthorProfileMetaTest extends TestCase {

	/**
	 * @covers ::filter_is_protected_meta
	 */
	public function test_profile_fields_are_protected_meta(): void {
		$guest_authors = $this->_cap->guest_authors;

		foreach ( $guest_authors->get_guest_author_fields() as $field ) {
			$meta_key = $guest_authors->get_post_meta_key( $field['key'] );
			$this->assertTrue( is_protected_meta( $meta_key, 'post' ), $meta_key );
		}
	}

	/**
	 * @covers ::filter_is_protected_meta
	 */
	public function test_other_meta_keys_are_unaffected(): void {
		$this->assertFalse( is_protected_meta( 'cap-something_else', 'post' ) );
		$this->assertFalse( is_protected_meta( 'display_name', 'post' ) );
		$this->assertFalse( is_protected_meta( 'cap-display_name', 'user' ) );
	}

	/**
	 * Core's meta capabilities refuse protected keys, which is what the
	 * Custom Fields box, `add-meta` and XML-RPC check.
	 *
	 * @covers ::filter_is_protected_meta
	 */
	public function test_administrator_cannot_write_profile_fields_as_custom_fields(): void {
		$guest_id = $this->_cap->guest_authors->create(
			array(
				'display_name' => 'Pen Name',
				'user_login'   => 'penname',
			)
		);
		wp_set_current_user( $this->factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertTrue( current_user_can( 'edit_post', $guest_id ) );
		$this->assertFalse( current_user_can( 'add_post_meta', $guest_id, 'cap-display_name' ) );
		$this->assertFalse( current_user_can( 'edit_post_meta', $guest_id, 'cap-display_name' ) );
		$this->assertFalse( current_user_can( 'add_post_meta', $guest_id, 'cap-linked_account' ) );
		$this->assertFalse( current_user_can( 'add_post_meta', $guest_id, 'CAP-linked_account' ) );
	}

	/**
	 * @covers \CoAuthors_Plus::filter_author_archive_title
	 */
	public function test_guest_author_archive_title_is_escaped(): void {
		$guest_id = $this->_cap->guest_authors->create(
			array(
				'display_name' => 'Pen Name',
				'user_login'   => 'penname',
			)
		);
		update_post_meta( $guest_id, 'cap-display_name', 'Pen <em>Name</em>' );

		$this->go_to( home_url( '/?author_name=penname' ) );

		$this->assertSame( 'Author: Pen &lt;em&gt;Name&lt;/em&gt;', get_the_archive_title() );
	}

	/**
	 * @covers ::coauthors_wp_list_authors
	 */
	public function test_list_authors_escapes_a_name_without_posts(): void {
		$guest_id = $this->_cap->guest_authors->create(
			array(
				'display_name' => 'Pen Name',
				'user_login'   => 'penname',
			)
		);
		update_post_meta( $guest_id, 'cap-display_name', 'Pen <em>Name</em>' );

		$list = coauthors_wp_list_authors(
			array(
				'echo'       => false,
				'hide_empty' => false,
			)
		);

		$this->assertStringContainsString( 'Pen &lt;em&gt;Name&lt;/em&gt;', $list );
		$this->assertStringNotContainsString( '<em>', $list );
	}
}
