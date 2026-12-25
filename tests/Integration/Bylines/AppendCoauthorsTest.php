<?php
/**
 * Tests that adding a co-author to a post keeps the co-authors it already has.
 *
 * A login can be the nicename of a different user, so an existing co-author
 * can't be found again by looking their login up as a nicename.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration\Bylines;

use Automattic\CoAuthorsPlus\Tests\Integration\TestCase;
use WP_User;

/**
 * @covers \CoAuthors_Plus::add_coauthors
 * @covers \CoAuthors_Plus::delete_user_action
 * @covers \CoAuthors_Plus::remove_user_from_blog_action
 * @covers \CoAuthors_Plus::coauthors_meta_box
 * @covers \CoAuthors_Plus::coauthors_update_post
 * @covers \CoAuthors_Plus::coauthors_set_post_author_field
 */
class AppendCoauthorsTest extends TestCase {

	/**
	 * The post's own author.
	 *
	 * @var WP_User
	 */
	private $first;

	/**
	 * A co-author whose login (jsmith) differs from their nicename (john-smith).
	 *
	 * @var WP_User
	 */
	private $john;

	/**
	 * A user whose nicename is John's login.
	 *
	 * @var WP_User
	 */
	private $namesake;

	/**
	 * A user to add to bylines.
	 *
	 * @var WP_User
	 */
	private $added;

	public function set_up() {
		parent::set_up();

		$this->first    = $this->create_author( 'first' );
		$this->john     = $this->create_user_with_nicename( 'jsmith', 'john-smith' );
		$this->namesake = $this->create_user_with_nicename( 'namesake', 'jsmith' );
		$this->added    = $this->create_author( 'added' );
	}

	public function tear_down() {
		unset( $_REQUEST['coauthors-nonce'], $_POST['coauthors-nonce'], $_POST['coauthors'], $GLOBALS['post'], $GLOBALS['post_ID'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Create a user whose nicename isn't made from their login.
	 *
	 * @param string $user_login The login.
	 * @param string $nicename   The nicename.
	 * @return WP_User
	 */
	private function create_user_with_nicename( string $user_login, string $nicename ): WP_User {
		// Core strips encoded characters from a nicename it's given, but not from one it makes.
		$set_nicename = static function () use ( $nicename ) {
			return $nicename;
		};

		add_filter( 'pre_user_nicename', $set_nicename );
		$user = $this->create_author( $user_login );
		remove_filter( 'pre_user_nicename', $set_nicename );

		return $user;
	}

	/**
	 * Get the slugs of a post's author terms, in byline order.
	 *
	 * @param int $post_id Post ID.
	 * @return string[]
	 */
	private function get_byline( int $post_id ): array {
		return wp_get_object_terms(
			$post_id,
			$this->_cap->coauthor_taxonomy,
			array(
				'fields'  => 'slugs',
				'orderby' => 'term_order',
			)
		);
	}

	/**
	 * Get a post's author from the database.
	 *
	 * @param int $post_id Post ID.
	 * @return int
	 */
	private function get_post_author( int $post_id ): int {
		clean_post_cache( $post_id );

		return (int) get_post( $post_id )->post_author;
	}

	/**
	 * Create a guest author linked to a user, with a different slug.
	 *
	 * @param WP_User $user The user.
	 * @param string  $slug The guest author's slug.
	 * @return object
	 */
	private function link_guest_author( WP_User $user, string $slug = 'linked-guest' ): object {
		$guest_id = $this->create_guest_author( $slug );
		update_post_meta( $guest_id, 'cap-linked_account', $user->user_login );
		$this->_cap->guest_authors->delete_guest_author_cache( $guest_id );

		return $this->_cap->guest_authors->get_guest_author_by( 'ID', $guest_id );
	}

	public function test_appending_keeps_a_coauthor_whose_login_is_another_users_nicename(): void {
		$post_id = $this->create_post( $this->john )->ID;
		$this->_cap->add_coauthors( $post_id, array( 'john-smith', 'first' ) );

		$this->_cap->add_coauthors( $post_id, array( 'added' ), true );

		$this->assertSame( array( 'cap-john-smith', 'cap-first', 'cap-added' ), $this->get_byline( $post_id ) );
		$this->assertSame( $this->john->ID, $this->get_post_author( $post_id ) );
	}

	public function test_appending_to_a_post_with_no_author_terms_keeps_its_author(): void {
		$post_id = $this->create_post( $this->john )->ID;
		wp_set_object_terms( $post_id, array(), $this->_cap->coauthor_taxonomy );

		$this->_cap->add_coauthors( $post_id, array( 'added' ), true );

		$this->assertSame( array( 'cap-john-smith', 'cap-added' ), $this->get_byline( $post_id ) );
		$this->assertSame( $this->john->ID, $this->get_post_author( $post_id ) );
	}

	public function test_appending_to_a_linked_users_post_with_no_author_terms_credits_their_guest_author(): void {
		$this->link_guest_author( $this->first );
		$post_id = $this->create_post( $this->first )->ID;
		wp_set_object_terms( $post_id, array(), $this->_cap->coauthor_taxonomy );

		$this->_cap->add_coauthors( $post_id, array( 'added' ), true );

		$this->assertSame( array( 'cap-linked-guest', 'cap-added' ), $this->get_byline( $post_id ) );
		$this->assertSame( $this->first->ID, $this->get_post_author( $post_id ) );
	}

	public function test_appending_a_linked_pair_already_on_the_byline_keeps_their_one_term(): void {
		$post_id = $this->create_post( $this->first )->ID;
		$this->_cap->add_coauthors( $post_id, array( 'first' ) );
		$this->link_guest_author( $this->first );

		$this->_cap->add_coauthors( $post_id, array( 'linked-guest', 'added' ), true );

		$this->assertSame( array( 'cap-first', 'cap-added' ), $this->get_byline( $post_id ) );
	}

	public function test_appending_a_user_whose_linked_guest_author_is_on_the_byline_keeps_their_one_term(): void {
		$this->link_guest_author( $this->first );
		$post_id = $this->create_post( $this->john )->ID;
		$this->_cap->add_coauthors( $post_id, array( 'linked-guest' ) );

		$this->_cap->add_coauthors( $post_id, array( $this->first, 'added' ), true );

		$this->assertSame( array( 'cap-linked-guest', 'cap-added' ), $this->get_byline( $post_id ) );
	}

	public function test_appending_a_second_guest_author_linked_to_the_same_user_adds_them(): void {
		$this->link_guest_author( $this->first );
		$this->link_guest_author( $this->first, 'second-guest' );
		$post_id = $this->create_post( $this->john )->ID;
		$this->_cap->add_coauthors( $post_id, array( 'linked-guest' ) );

		$this->_cap->add_coauthors( $post_id, array( 'second-guest' ), true );

		$this->assertSame( array( 'cap-linked-guest', 'cap-second-guest' ), $this->get_byline( $post_id ) );
	}

	public function test_appending_keeps_a_term_with_no_coauthor(): void {
		$post_id = $this->create_post( $this->first )->ID;
		wp_insert_term( 'departed', $this->_cap->coauthor_taxonomy, array( 'slug' => 'cap-departed' ) );
		wp_set_object_terms( $post_id, array( 'cap-departed', 'cap-first' ), $this->_cap->coauthor_taxonomy );

		$this->_cap->add_coauthors( $post_id, array( 'added' ), true );

		$this->assertSame( array( 'cap-departed', 'cap-first', 'cap-added' ), $this->get_byline( $post_id ) );
	}

	public function test_a_chosen_field_is_still_used_to_find_existing_coauthors(): void {
		$post_id = $this->create_post( $this->john )->ID;
		$this->_cap->add_coauthors( $post_id, array( 'john-smith' ) );

		$looked_up = array();
		add_filter(
			'coauthors_post_list_pluck_field',
			static function () {
				return 'user_email';
			}
		);
		add_filter(
			'coauthors_post_get_coauthor_by_field',
			static function ( $field, $value ) use ( &$looked_up ) {
				$looked_up[] = $value;
				return 'user_email';
			},
			10,
			2
		);

		$this->_cap->add_coauthors( $post_id, array( $this->added->user_email ), true );

		$this->assertSame( array( $this->john->user_email, $this->added->user_email ), $looked_up );
		$this->assertSame( array( 'cap-john-smith', 'cap-added' ), $this->get_byline( $post_id ) );
	}

	public function test_deleting_a_user_with_reassignment_keeps_the_other_coauthors(): void {
		$post_id = $this->create_post( $this->first )->ID;
		$this->_cap->add_coauthors( $post_id, array( 'first', 'john-smith' ) );

		wp_delete_user( $this->first->ID, $this->added->ID );

		// The reassign user takes the deleted user's place in the byline.
		$this->assertSame( array( 'cap-added', 'cap-john-smith' ), $this->get_byline( $post_id ) );
		$this->assertSame( $this->added->ID, $this->get_post_author( $post_id ) );
	}

	/**
	 * @group ms-required
	 */
	public function test_removing_a_user_from_a_site_with_reassignment_keeps_the_other_coauthors(): void {
		$blog_id = (int) $this->factory()->blog->create();
		foreach ( array( $this->first, $this->john, $this->namesake, $this->added ) as $user ) {
			add_user_to_blog( $blog_id, $user->ID, 'author' );
		}

		switch_to_blog( $blog_id );
		$post_id = $this->create_post( $this->first )->ID;
		$this->_cap->add_coauthors( $post_id, array( 'first', 'john-smith' ) );
		restore_current_blog();

		remove_user_from_blog( $this->first->ID, $blog_id, $this->added->ID );

		switch_to_blog( $blog_id );
		$byline      = $this->get_byline( $post_id );
		$post_author = $this->get_post_author( $post_id );
		restore_current_blog();

		$this->assertSame( array( 'cap-added', 'cap-john-smith' ), $byline );
		$this->assertSame( $this->added->ID, $post_author );
	}

	/**
	 * @dataProvider data_nicenames
	 *
	 * @param string $nicename The first co-author's nicename.
	 */
	public function test_saving_the_meta_box_without_scripts_leaves_the_byline_unchanged( string $nicename ): void {
		$coauthor = $this->create_user_with_nicename( 'anotherlogin', $nicename );
		$other    = $this->create_user_with_nicename( 'other', 'anotherlogin' );
		$post_id  = $this->create_post( $coauthor )->ID;
		$this->_cap->add_coauthors( $post_id, array( $nicename, 'first' ) );
		$byline = $this->get_byline( $post_id );
		$this->assertCount( 2, $byline );

		wp_set_current_user( $this->factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'post' );
		$GLOBALS['post']    = get_post( $post_id );
		$GLOBALS['post_ID'] = $post_id;

		ob_start();
		$this->_cap->coauthors_meta_box( $GLOBALS['post'] );
		preg_match_all( '/name="coauthors\[\]" value="([^"]*)"/', ob_get_clean(), $matches );

		$_REQUEST['coauthors-nonce'] = wp_create_nonce( 'coauthors-edit' );
		$_POST['coauthors-nonce']    = $_REQUEST['coauthors-nonce'];
		$_POST['coauthors']          = wp_slash( array_map( 'wp_specialchars_decode', $matches[1] ) );

		// add_coauthors() sets post_author again afterwards, so check the value first written too.
		$written_author = 0;
		add_filter(
			'wp_insert_post_data',
			static function ( $data ) use ( &$written_author ) {
				if ( 'post' === $data['post_type'] ) {
					$written_author = (int) $data['post_author'];
				}
				return $data;
			},
			100
		);

		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_title'  => 'Saved without scripts',
				'post_author' => $other->ID,
			)
		);

		$this->assertSame( $byline, $this->get_byline( $post_id ) );
		$this->assertSame( $coauthor->ID, $written_author );
		$this->assertSame( $coauthor->ID, $this->get_post_author( $post_id ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function data_nicenames(): array {
		return array(
			'differs from the login' => array( 'someone-else' ),
			'not in Latin script'    => array( '%e5%b1%b1%e7%94%b0' ),
		);
	}
}
