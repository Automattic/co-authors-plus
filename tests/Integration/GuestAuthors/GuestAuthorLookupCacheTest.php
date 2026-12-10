<?php
/**
 * Tests that guest author lookups don't outlive the data they were built from.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration\GuestAuthors;

use Automattic\CoAuthorsPlus\Tests\Integration\TestCase;
use CoAuthors_Guest_Authors;

/**
 * Guest author lookups are cached with no expiry, so a persistent object
 * cache keeps them until something deletes them.
 *
 * @coversDefaultClass \CoAuthors_Guest_Authors
 */
class GuestAuthorLookupCacheTest extends TestCase {

	/**
	 * Lookups cached by 4.2.1 and earlier could describe a post that isn't a
	 * guest author, so they must not be read after an upgrade.
	 *
	 * @covers ::get_cache_key
	 * @covers ::get_guest_author_by
	 * @covers ::get_all_linked_accounts
	 */
	public function test_lookups_cached_by_earlier_versions_are_not_read(): void {
		$victim  = $this->create_editor( 'victim' );
		$post_id = $this->factory()->post->create();

		foreach ( array( 'linked_account', 'user_login', 'user_email' ) as $key ) {
			$value = 'user_email' === $key ? $victim->user_email : $victim->user_login;
			wp_cache_set(
				md5( 'guest-author-' . $key . '-' . $value ),
				(object) array(
					'ID'             => $post_id,
					'linked_account' => $victim->user_login,
					'user_login'     => $victim->user_login,
					'user_email'     => $victim->user_email,
					'type'           => 'guest-author',
				),
				CoAuthors_Guest_Authors::$cache_group
			);

			$this->assertFalse( $this->_cap->guest_authors->get_guest_author_by( $key, $value ), $key );
		}

		wp_cache_set(
			'all-linked-accounts',
			array(
				array(
					'ID'         => $victim->ID,
					'user_login' => $victim->user_login,
				),
			),
			CoAuthors_Guest_Authors::$cache_group
		);

		$this->assertSame( array(), $this->_cap->guest_authors->get_all_linked_accounts() );
	}

	/**
	 * Core's Delete Permanently, XML-RPC and `wp post delete` all go through
	 * wp_delete_post(), not the plugin's own delete().
	 *
	 * @covers ::delete_guest_author_cache
	 */
	public function test_deleting_a_guest_author_post_clears_its_lookups(): void {
		$user     = $this->create_author( 'linked' );
		$guest_id = $this->_cap->guest_authors->create(
			array(
				'display_name'   => 'Pen Name',
				'user_login'     => 'penname',
				'linked_account' => $user->user_login,
			)
		);

		$guest_authors = $this->_cap->guest_authors;
		$this->assertSame( $guest_id, (int) $guest_authors->get_guest_author_by( 'linked_account', $user->user_login )->ID );
		$this->assertSame( $guest_id, (int) $guest_authors->get_guest_author_by( 'user_nicename', 'penname' )->ID );
		$this->assertNotEmpty( $guest_authors->get_all_linked_accounts() );

		wp_delete_post( $guest_id, true );

		$this->assertFalse( $guest_authors->get_guest_author_by( 'linked_account', $user->user_login ) );
		$this->assertFalse( $guest_authors->get_guest_author_by( 'user_nicename', 'penname' ) );
		$this->assertFalse( $guest_authors->get_guest_author_by( 'ID', $guest_id ) );
		$this->assertSame( array(), $guest_authors->get_all_linked_accounts() );
	}
}
