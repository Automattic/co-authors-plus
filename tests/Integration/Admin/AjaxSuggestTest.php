<?php
/**
 * Tests for the classic editor search-as-you-type AJAX handler.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration\Admin;

use WPAjaxDieContinueException;

/**
 * @covers \CoAuthors_Plus::ajax_suggest
 */
class AjaxSuggestTest extends \WP_Ajax_UnitTestCase {

	/**
	 * @var \WP_User
	 */
	private $author;

	public function set_up() {
		parent::set_up();

		$this->author = self::factory()->user->create_and_get(
			array(
				'role'         => 'author',
				'user_login'   => 'suggestauthor',
				'display_name' => 'Suggest Author',
				'user_email'   => 'suggest@example.com',
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
	}

	/**
	 * Run the AJAX handler and return the decoded results.
	 *
	 * @param string $existing_authors Comma-separated nicenames to leave out of the results.
	 * @return array
	 */
	private function get_suggestions( string $existing_authors = '' ): array {
		// _handleAjax() rebuilds $_REQUEST from $_POST and $_GET.
		$_POST['_wpnonce']         = wp_create_nonce( 'coauthors-search' );
		$_POST['term']             = 'suggestauthor';
		$_POST['existing_authors'] = wp_slash( $existing_authors );

		try {
			$this->_handleAjax( 'coauthors_ajax_suggest' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		return json_decode( $this->_last_response, true );
	}

	public function test_results_include_email_by_default(): void {
		$results = $this->get_suggestions();

		$this->assertCount( 1, $results );
		$this->assertSame( 'suggest@example.com', $results[0]['email'] );
	}

	/**
	 * @dataProvider data_roles_that_cannot_set_authors
	 *
	 * @param string $role Role of the user searching.
	 */
	public function test_user_who_cannot_set_authors_gets_no_results( string $role ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

		$this->assertSame( array(), $this->get_suggestions() );
	}

	public function data_roles_that_cannot_set_authors(): array {
		return array(
			'Subscriber'  => array( 'subscriber' ),
			'Contributor' => array( 'contributor' ),
			'Author'      => array( 'author' ),
		);
	}

	public function test_user_who_can_only_set_authors_on_pages_gets_results(): void {
		wp_get_current_user()->add_cap( 'edit_others_posts', false );

		$this->assertCount( 1, $this->get_suggestions() );
	}

	/**
	 * The coauthors_edit_author_cap filter decides who can be found, not who can search.
	 */
	public function test_searching_does_not_need_the_cap_to_be_found(): void {
		add_filter(
			'coauthors_edit_author_cap',
			static function () {
				return 'byline_eligible';
			}
		);
		$this->author->add_cap( 'byline_eligible' );

		$this->assertFalse( current_user_can( 'byline_eligible' ) );
		$this->assertCount( 1, $this->get_suggestions() );
	}

	public function test_filter_can_remove_email(): void {
		add_filter(
			'coauthors_ajax_suggest_author_data',
			static function ( $result ) {
				unset( $result['email'] );
				return $result;
			}
		);

		$results = $this->get_suggestions();

		$this->assertArrayNotHasKey( 'email', $results[0] );
		$this->assertSame( 'Suggest Author', $results[0]['label'] );
	}

	public function test_filter_cannot_change_nicename(): void {
		add_filter(
			'coauthors_ajax_suggest_author_data',
			static function ( $result ) {
				$result['nicename'] = 'someone-else';
				return $result;
			}
		);

		$results = $this->get_suggestions();

		$this->assertSame( $this->author->user_nicename, $results[0]['nicename'] );
	}

	public function test_filter_non_array_return_is_ignored(): void {
		add_filter( 'coauthors_ajax_suggest_author_data', '__return_false' );

		$results = $this->get_suggestions();

		$this->assertCount( 1, $results );
		$this->assertSame( 'suggest@example.com', $results[0]['email'] );
		$this->assertSame( $this->author->user_nicename, $results[0]['nicename'] );
	}

	/**
	 * @dataProvider data_encoded_nicenames
	 *
	 * @param string $nicename Nicename as stored.
	 */
	public function test_nicename_is_returned_as_stored( string $nicename ): void {
		$this->set_stored_nicename( $nicename );

		$results = $this->get_suggestions();

		$this->assertCount( 1, $results );
		$this->assertSame( $nicename, $results[0]['nicename'] );
	}

	/**
	 * @dataProvider data_encoded_nicenames
	 *
	 * @param string $nicename Nicename as stored.
	 */
	public function test_existing_author_with_encoded_nicename_is_left_out( string $nicename ): void {
		$this->set_stored_nicename( $nicename );

		$this->assertSame( array(), $this->get_suggestions( 'someone,' . $nicename ) );
	}

	/**
	 * Store a nicename as is. Core strips octets from a nicename it's given.
	 *
	 * @param string $nicename Nicename to store.
	 */
	private function set_stored_nicename( string $nicename ): void {
		add_filter(
			'pre_user_nicename',
			static function () use ( $nicename ) {
				return $nicename;
			}
		);
		wp_update_user( array( 'ID' => $this->author->ID ) );
	}

	public function data_encoded_nicenames(): array {
		return array(
			'Japanese'       => array( '%e5%b1%b1%e7%94%b0' ),
			'Arabic'         => array( '%d9%85%d8%ad%d9%85%d8%af' ),
			'reserved ASCII' => array( 'q%26a%3d1%2f2%3f3%234%2c5' ),
		);
	}
}
