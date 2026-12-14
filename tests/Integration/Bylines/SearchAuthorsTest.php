<?php
/**
 * Tests for searching matching co-authors.
 *
 * Covers CoAuthors_Plus::search_authors() with no arguments, a search keyword,
 * an ignored-authors list, and the combination of the two.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration\Bylines;

use Automattic\CoAuthorsPlus\Tests\Integration\TestCase;

/**
 * @coversDefaultClass \CoAuthors_Plus
 */
class SearchAuthorsTest extends TestCase {

	private $author1;

	private $editor1;

	public function set_up() {
		parent::set_up();

		$this->author1 = $this->create_author( 'author1' );
		$this->editor1 = $this->create_editor( 'editor1' );
	}

	/**
	 * Checks matching co-authors based on a search value when no arguments provided.
	 *
	 * @covers ::search_authors
	 */
	public function test_search_authors_no_args(): void {

		global $coauthors_plus;

		// Checks when search term is empty.
		$authors = $coauthors_plus->search_authors();

		$this->assertNotEmpty( $authors );
		$this->assertArrayHasKey( 'admin', $authors );
		$this->assertArrayHasKey( $this->author1->user_login, $authors );
		$this->assertArrayHasKey( $this->editor1->user_login, $authors );

		// Checks when search term is empty and any subscriber exists.
		$subscriber1 = $this->create_subscriber( 'subscriber1' );

		$authors = $coauthors_plus->search_authors();

		$this->assertNotEmpty( $authors );
		$this->assertArrayNotHasKey( $subscriber1->user_login, $authors );

		// Checks when search term is empty and any contributor exists.
		$contributor1 = $this->create_contributor( 'contributor1' );

		$authors = $coauthors_plus->search_authors();

		$this->assertNotEmpty( $authors );
		$this->assertArrayHasKey( $contributor1->user_login, $authors );
	}

	/**
	 * Checks matching co-authors based on a search value when only search keyword is provided.
	 *
	 * @covers ::search_authors
	 */
	public function test_search_authors_when_search_keyword_provided(): void {

		global $coauthors_plus;

		// Checks when author does not exist with searched term.
		$this->assertEmpty( $coauthors_plus->search_authors( 'test' ) );

		// Checks when author searched using ID.
		$authors = $coauthors_plus->search_authors( $this->author1->ID );

		$this->assertNotEmpty( $authors );
		$this->assertArrayHasKey( $this->author1->user_login, $authors );
		$this->assertArrayNotHasKey( $this->editor1->user_login, $authors );
		$this->assertArrayNotHasKey( 'admin', $authors );

		// Checks when author searched using display_name.
		$authors = $coauthors_plus->search_authors( $this->author1->display_name );

		$this->assertNotEmpty( $authors );
		$this->assertArrayHasKey( $this->author1->user_login, $authors );
		$this->assertArrayNotHasKey( $this->editor1->user_login, $authors );
		$this->assertArrayNotHasKey( 'admin', $authors );

		// Checks when author searched using user_email.
		$authors = $coauthors_plus->search_authors( $this->author1->user_email );

		$this->assertNotEmpty( $authors );
		$this->assertArrayHasKey( $this->author1->user_login, $authors );
		$this->assertArrayNotHasKey( $this->editor1->user_login, $authors );
		$this->assertArrayNotHasKey( 'admin', $authors );

		// Checks when author searched using user_login.
		$authors = $coauthors_plus->search_authors( $this->author1->user_login );

		$this->assertNotEmpty( $authors );
		$this->assertArrayHasKey( $this->author1->user_login, $authors );
		$this->assertArrayNotHasKey( $this->editor1->user_login, $authors );
		$this->assertArrayNotHasKey( 'admin', $authors );

		// Checks when any subscriber exists using ID but not author.
		$subscriber1 = $this->create_subscriber( 'subscriber_keyword' );

		$this->assertEmpty( $coauthors_plus->search_authors( $subscriber1->ID ) );
	}

	/**
	 * Checks matching co-authors based on a search value when only ignore authors are provided.
	 *
	 * @covers ::search_authors
	 */
	public function test_search_authors_when_ignored_authors_provided(): void {

		global $coauthors_plus;

		// Ignoring single author.
		$ignored_authors = array( $this->author1->user_nicename );

		$authors = $coauthors_plus->search_authors( '', $ignored_authors );

		$this->assertNotEmpty( $authors );
		$this->assertArrayNotHasKey( $this->author1->user_login, $authors );

		// Checks when ignoring author1 but also exists one more author with similar kind of data.
		$author2 = $this->create_author( 'author2' );

		$authors = $coauthors_plus->search_authors( '', $ignored_authors );

		$this->assertNotEmpty( $authors );
		$this->assertArrayNotHasKey( $this->author1->user_login, $authors );
		$this->assertArrayHasKey( $author2->user_login, $authors );

		// Ignoring multiple authors.
		$authors = $coauthors_plus->search_authors( '', array( $this->author1->user_nicename, $author2->user_nicename ) );

		$this->assertNotEmpty( $authors );
		$this->assertArrayNotHasKey( $this->author1->user_login, $authors );
		$this->assertArrayNotHasKey( $author2->user_login, $authors );
	}

	/**
	 * Checks matching co-authors based on a search value when search keyword as well as ignore authors are provided.
	 *
	 * @covers ::search_authors
	 */
	public function test_search_authors_when_search_keyword_and_ignored_authors_provided(): void {

		global $coauthors_plus;

		// Checks when ignoring author1.
		$ignored_authors = array( $this->author1->user_nicename );

		$this->assertEmpty( $coauthors_plus->search_authors( $this->author1->ID, $ignored_authors ) );

		// Checks when ignoring author1 but also exists one more author with similar kind of data.
		$author2 = $this->create_author( 'author2' );

		$authors = $coauthors_plus->search_authors( 'author', $ignored_authors );

		$this->assertNotEmpty( $authors );
		$this->assertArrayNotHasKey( $this->author1->user_login, $authors );
		$this->assertArrayHasKey( $author2->user_login, $authors );
	}

	/**
	 * Checks that a user whose user_nicename is changed by sanitize_title() is still found.
	 *
	 * @see https://github.com/Automattic/co-authors-plus/issues/142
	 *
	 * @covers ::search_authors
	 */
	public function test_search_authors_finds_user_with_unsanitized_nicename(): void {

		global $coauthors_plus;

		// Core sanitizes nicenames before this filter runs, so a filter can still save a raw value.
		$raw_nicename = static fn() => 'john doe';
		add_filter( 'pre_user_nicename', $raw_nicename );
		$author = $this->create_author( 'johndoe' );
		remove_filter( 'pre_user_nicename', $raw_nicename );

		$authors = $coauthors_plus->search_authors( 'johndoe' );

		$this->assertArrayHasKey( 'johndoe', $authors );
		$this->assertSame( $author->ID, $authors['johndoe']->ID );
	}

	/**
	 * Checks that demoted users do not use up the search result limit.
	 *
	 * @covers ::search_authors
	 */
	public function test_search_authors_finds_eligible_author_after_demoted_users(): void {
		$eligible = $this->create_author( 'zzzzsearchableauthor' );

		for ( $index = 1; $index <= 10; $index++ ) {
			$demoted = $this->create_author( sprintf( 'demotedsearch%02d', $index ) );
			$demoted->set_role( 'subscriber' );
		}

		$authors = $this->_cap->search_authors( 'search' );

		$this->assertArrayHasKey( $eligible->user_login, $authors );
	}

	/**
	 * Checks that a negative filtered offset uses WordPress's absint behavior.
	 *
	 * @covers ::search_authors
	 */
	public function test_search_authors_normalizes_negative_filtered_offset(): void {
		$eligible = $this->create_author( 'zzzzsearchableauthor' );

		for ( $index = 1; $index <= 15; $index++ ) {
			$demoted = $this->create_author( sprintf( 'demotedsearch%02d', $index ) );
			$demoted->set_role( 'subscriber' );
		}

		$negative_offset = static function ( $args ) {
			$args['offset'] = -5;
			return $args;
		};
		add_filter( 'coauthors_search_authors_get_terms_args', $negative_offset );

		try {
			$authors = $this->_cap->search_authors( 'search' );
		} finally {
			remove_filter( 'coauthors_search_authors_get_terms_args', $negative_offset );
		}

		$this->assertArrayHasKey( $eligible->user_login, $authors );
	}

	/**
	 * Checks that a linked profile makes a user without the author capability searchable.
	 *
	 * @covers ::search_authors
	 */
	public function test_search_authors_finds_subscriber_with_linked_guest_author(): void {

		global $coauthors_plus;

		$subscriber = $this->create_subscriber( 'linkedsubscriber' );

		$this->assertEmpty( $coauthors_plus->search_authors( 'linkedsubscriber' ) );

		$coauthors_plus->guest_authors->create_guest_author_from_user_id( $subscriber->ID );

		$authors = $coauthors_plus->search_authors( 'linkedsubscriber' );

		$this->assertArrayHasKey( 'linkedsubscriber', $authors );
		$this->assertSame( 'guest-author', $authors['linkedsubscriber']->type );
		$this->assertSame( 'linkedsubscriber', $authors['linkedsubscriber']->linked_account );
	}
}
