<?php
/**
 * Tests that a user's default byline is their own, whatever their nicename is.
 *
 * Nicenames are only unique among users, so one can match a guest author's slug.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration\Bylines;

use Automattic\CoAuthorsPlus\Tests\Integration\TestCase;
use WP_REST_Request;
use WP_Term;
use WP_User;
use wp_xmlrpc_server;

/**
 * @covers \CoAuthors_Plus::coauthors_update_post
 * @covers \CoAuthors_Plus::sync_coauthors_on_rest_save
 * @covers \CoAuthors_Plus::delete_user_action
 * @covers \CoAuthors_Plus::add_coauthors
 * @covers \CoAuthors_Plus::get_author_term
 * @covers \CoAuthors_Plus::get_coauthor_by_term
 * @covers \CoAuthors_Plus::update_author_term
 */
class DefaultBylineTest extends TestCase {

	/**
	 * The guest author's term, before anything else happens.
	 *
	 * @var WP_Term
	 */
	private $guest_term;

	/**
	 * Create a guest author called staff-writer, and a user whose nicename reads the same.
	 *
	 * @param string $user_login    The user's login.
	 * @param string $user_nicename The user's nicename.
	 * @param bool   $linked        Whether the guest author is linked to another user.
	 * @return WP_User The user.
	 */
	private function create_user_matching_guest_author( string $user_login, string $user_nicename, bool $linked ): WP_User {
		$guest_id = $this->create_guest_author( 'staff-writer' );
		if ( $linked ) {
			update_post_meta( $guest_id, 'cap-linked_account', $this->create_editor( 'linked-editor' )->user_login );
		}
		$this->guest_term = get_term_by( 'slug', 'cap-staff-writer', $this->_cap->coauthor_taxonomy );

		return $this->create_author_with_nicename( $user_login, $user_nicename );
	}

	/**
	 * Create an author with a login and nicename of their own.
	 *
	 * @param string $user_login    The user's login.
	 * @param string $user_nicename The user's nicename.
	 * @return WP_User The user.
	 */
	private function create_author_with_nicename( string $user_login, string $user_nicename ): WP_User {
		$user_id = $this->create_author( $user_login )->ID;
		wp_update_user(
			array(
				'ID'            => $user_id,
				'user_nicename' => $user_nicename,
				'user_pass'     => 'password',
			)
		);

		$user = get_userdata( $user_id );
		$this->assertSame( $user_nicename, $user->user_nicename );

		return $user;
	}

	/**
	 * Assert that a post is the user's, and that the guest author's term is untouched.
	 *
	 * @param WP_User $user    The user.
	 * @param int     $post_id Post ID.
	 */
	private function assertOwnByline( WP_User $user, int $post_id ): void {
		$terms = wp_get_object_terms( $post_id, $this->_cap->coauthor_taxonomy );
		$this->assertCount( 1, $terms );
		$this->assertNotSame( $this->guest_term->term_id, $terms[0]->term_id );
		$this->assertSame( $user->user_login, $terms[0]->name );

		$this->assertSame( $user->ID, (int) get_post( $post_id )->post_author );
		$this->assertEquals( array( $user->ID ), wp_list_pluck( get_coauthors( $post_id ), 'ID' ) );
		$this->assertTrue( is_coauthor_for_post( $user->ID, $post_id ) );
		$this->assertGuestAuthorTermUnchanged();
	}

	private function assertGuestAuthorTermUnchanged(): void {
		$term = get_term( $this->guest_term->term_id );
		foreach ( array( 'name', 'slug', 'description' ) as $field ) {
			$this->assertSame( $this->guest_term->$field, $term->$field );
		}
		$this->assertSame( 'guest-author', $this->_cap->get_coauthor_by_term( $term )->type );
	}

	/**
	 * @return array<string, array{string, string, bool}>
	 */
	public static function data_users_matching_a_guest_author(): array {
		return array(
			'unlinked'                         => array( 'jordan', 'staff-writer', false ),
			'unlinked, same login'             => array( 'staff-writer', 'staff-writer', false ),
			'unlinked, prefixed'               => array( 'jordan', 'cap-staff-writer', false ),
			'unlinked, prefixed, same login'   => array( 'staff-writer', 'cap-staff-writer', false ),
			'linked to another user'           => array( 'jordan', 'staff-writer', true ),
			'linked to another user, prefixed' => array( 'jordan', 'cap-staff-writer', true ),
		);
	}

	/**
	 * @dataProvider data_users_matching_a_guest_author
	 *
	 * @param string $user_login    The user's login.
	 * @param string $user_nicename The user's nicename.
	 * @param bool   $linked        Whether the guest author is linked to another user.
	 */
	public function test_a_new_post_has_its_authors_byline( string $user_login, string $user_nicename, bool $linked ): void {
		$user = $this->create_user_matching_guest_author( $user_login, $user_nicename, $linked );
		wp_set_current_user( $user->ID );

		$post_id = wp_insert_post(
			array(
				'post_title'  => 'Title',
				'post_status' => 'publish',
			)
		);
		$this->assertOwnByline( $user, $post_id );

		// Saving again works from the term instead.
		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'New title',
			)
		);
		$this->assertOwnByline( $user, $post_id );
	}

	/**
	 * @dataProvider data_users_matching_a_guest_author
	 *
	 * @param string $user_login    The user's login.
	 * @param string $user_nicename The user's nicename.
	 * @param bool   $linked        Whether the guest author is linked to another user.
	 */
	public function test_a_rest_post_has_its_authors_byline( string $user_login, string $user_nicename, bool $linked ): void {
		$user = $this->create_user_matching_guest_author( $user_login, $user_nicename, $linked );
		wp_set_current_user( $user->ID );

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts' );
		$request->set_param( 'title', 'Title' );
		$request->set_param( 'status', 'publish' );
		$post_id = rest_do_request( $request )->get_data()['id'];
		$this->assertOwnByline( $user, $post_id );

		wp_set_current_user( $this->factory()->user->create( array( 'role' => 'administrator' ) ) );
		$term_ids = wp_get_object_terms( $post_id, $this->_cap->coauthor_taxonomy, array( 'fields' => 'ids' ) );

		// Once with its byline, as the block editor does, and once with none left.
		foreach ( array( $term_ids, array() ) as $coauthors ) {
			$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
			$request->set_param( 'coauthors', $coauthors );
			$this->assertSame( 200, rest_do_request( $request )->get_status() );
			$this->assertOwnByline( $user, $post_id );
		}
	}

	/**
	 * @dataProvider data_users_matching_a_guest_author
	 *
	 * @param string $user_login    The user's login.
	 * @param string $user_nicename The user's nicename.
	 * @param bool   $linked        Whether the guest author is linked to another user.
	 */
	public function test_an_xml_rpc_post_has_its_authors_byline( string $user_login, string $user_nicename, bool $linked ): void {
		require_once ABSPATH . WPINC . '/class-IXR.php';
		require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';
		add_filter( 'xmlrpc_enabled', '__return_true' );

		$user    = $this->create_user_matching_guest_author( $user_login, $user_nicename, $linked );
		$post_id = ( new wp_xmlrpc_server() )->wp_newPost(
			array(
				1,
				$user->user_login,
				'password',
				array(
					'post_title'  => 'Title',
					'post_status' => 'publish',
				),
			)
		);

		$this->assertIsNumeric( $post_id );
		$this->assertOwnByline( $user, (int) $post_id );
	}

	/**
	 * @dataProvider data_users_matching_a_guest_author
	 *
	 * @param string $user_login    The user's login.
	 * @param string $user_nicename The user's nicename.
	 * @param bool   $linked        Whether the guest author is linked to another user.
	 */
	public function test_reassigning_a_deleted_users_posts_uses_the_new_users_byline( string $user_login, string $user_nicename, bool $linked ): void {
		$deleted = $this->create_author( 'leaver' );
		$post_id = $this->create_post( $deleted )->ID;
		$user    = $this->create_user_matching_guest_author( $user_login, $user_nicename, $linked );

		wp_delete_user( $deleted->ID, $user->ID );

		$this->assertOwnByline( $user, $post_id );
	}

	/**
	 * @dataProvider data_users_matching_a_guest_author
	 *
	 * @param string $user_login    The user's login.
	 * @param string $user_nicename The user's nicename.
	 * @param bool   $linked        Whether the guest author is linked to another user.
	 */
	public function test_an_empty_byline_becomes_the_current_users( string $user_login, string $user_nicename, bool $linked ): void {
		$user    = $this->create_user_matching_guest_author( $user_login, $user_nicename, $linked );
		$post_id = $this->create_post( $this->create_author( 'other' ) )->ID;
		wp_set_current_user( $user->ID );

		$this->_cap->add_coauthors( $post_id, array() );

		$this->assertOwnByline( $user, $post_id );
	}

	/**
	 * @dataProvider data_users_matching_a_guest_author
	 *
	 * @param string $user_login    The user's login.
	 * @param string $user_nicename The user's nicename.
	 * @param bool   $linked        Whether the guest author is linked to another user.
	 */
	public function test_deleting_the_user_removes_only_their_own_term( string $user_login, string $user_nicename, bool $linked ): void {
		$user = $this->create_user_matching_guest_author( $user_login, $user_nicename, $linked );
		$term = $this->_cap->update_author_term( $user );
		$this->assertNotSame( $this->guest_term->term_id, $term->term_id );

		wp_delete_user( $user->ID );

		$this->assertNull( get_term( $term->term_id ) );
		$this->assertGuestAuthorTermUnchanged();
	}

	/**
	 * @dataProvider data_users_matching_a_guest_author
	 *
	 * @param string $user_login    The user's login.
	 * @param string $user_nicename The user's nicename.
	 * @param bool   $linked        Whether the guest author is linked to another user.
	 */
	public function test_a_users_posts_are_found_by_their_id( string $user_login, string $user_nicename, bool $linked ): void {
		$user    = $this->create_user_matching_guest_author( $user_login, $user_nicename, $linked );
		$post_id = $this->create_post( $user )->ID;
		// Second in the byline, so only the term says it's theirs.
		$shared_id = $this->create_post( $this->create_author( 'first' ) )->ID;
		$this->_cap->add_coauthors( $shared_id, array( $this->_cap->update_author_term( $user ) ), true );

		foreach ( array( 'author', 'author__in' ) as $query_var ) {
			$found = get_posts(
				array(
					$query_var         => 'author' === $query_var ? $user->ID : array( $user->ID ),
					'fields'           => 'ids',
					'suppress_filters' => false,
				)
			);
			$this->assertEqualSets( array( $post_id, $shared_id ), $found );
		}
		$this->assertSame( 2, (int) count_user_posts( $user->ID ) );
	}

	/**
	 * @dataProvider data_users_matching_a_guest_author
	 *
	 * @param string $user_login    The user's login.
	 * @param string $user_nicename The user's nicename.
	 * @param bool   $linked        Whether the guest author is linked to another user.
	 */
	public function test_searching_applies_the_users_own_capabilities( string $user_login, string $user_nicename, bool $linked ): void {
		$user = $this->create_user_matching_guest_author( $user_login, $user_nicename, $linked );
		$this->_cap->update_author_term( $user );

		$coauthor = $this->_cap->get_coauthor_by_term( $this->_cap->get_author_term( $user ) );
		$this->assertSame( 'wpuser', $coauthor->type );
		$this->assertSame( $user->ID, $coauthor->ID );

		$user->set_role( 'subscriber' );
		$found = wp_list_pluck( $this->_cap->search_authors( $user_login ), 'type' );
		$this->assertNotContains( 'wpuser', $found );
	}

	/**
	 * @dataProvider data_own_guest_author_slugs
	 *
	 * @param string $slug The slug of the guest author linked to the user.
	 */
	public function test_a_linked_user_keeps_their_guest_authors_byline( string $slug ): void {
		$user = $this->create_author_with_nicename( 'jordan', 'staff-writer' );
		$id   = $this->_cap->guest_authors->create(
			array(
				'display_name'   => 'Jordan',
				'user_login'     => $slug,
				'linked_account' => $user->user_login,
			)
		);
		if ( 'staff-writer' !== $slug ) {
			$this->give_nicename_to_a_guest_author( $user );
		}

		$post_id = $this->create_post( $user )->ID;

		$this->assertSame( $id, (int) get_coauthors( $post_id )[0]->ID );
		$this->assertSame( array( 'cap-' . $slug ), wp_get_object_terms( $post_id, $this->_cap->coauthor_taxonomy, array( 'fields' => 'slugs' ) ) );
		$this->assertSame( $user->ID, (int) get_post( $post_id )->post_author );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function data_own_guest_author_slugs(): array {
		return array(
			'slug matches their nicename'               => array( 'staff-writer' ),
			'someone else has the slug that matches it' => array( 'jordan-pen' ),
		);
	}

	/**
	 * Create a guest author whose slug is an existing user's nicename.
	 *
	 * A new guest author can't take a user's nicename, so the nicename changes afterwards.
	 *
	 * @param WP_User $user The user.
	 */
	private function give_nicename_to_a_guest_author( WP_User $user ): void {
		$nicename = $user->user_nicename;
		wp_update_user(
			array(
				'ID'            => $user->ID,
				'user_nicename' => 'temporary',
			)
		);
		$this->create_guest_author( $nicename );
		wp_update_user(
			array(
				'ID'            => $user->ID,
				'user_nicename' => $nicename,
			)
		);
	}

	/**
	 * @dataProvider data_users_matching_a_guest_author
	 *
	 * @param string $user_login    The user's login.
	 * @param string $user_nicename The user's nicename.
	 * @param bool   $linked        Whether the guest author is linked to another user.
	 */
	public function test_a_post_is_not_the_guest_authors_after_its_authors_nicename_changes( string $user_login, string $user_nicename, bool $linked ): void {
		$user    = $this->create_user_matching_guest_author( $user_login, $user_nicename, $linked );
		$post_id = $this->create_post( $user )->ID;
		wp_update_user(
			array(
				'ID'            => $user->ID,
				'user_nicename' => 'renamed',
			)
		);

		$this->assertNotContains( 'guest-author', wp_list_pluck( get_coauthors( $post_id ), 'type' ) );
		wp_update_post( array( 'ID' => $post_id ) );
		$this->assertSame( $user->ID, (int) get_post( $post_id )->post_author );
		$this->assertGuestAuthorTermUnchanged();
	}

	/**
	 * @dataProvider data_duplicate_term_names
	 *
	 * @param string $name The term's name.
	 */
	public function test_a_guest_author_keeps_an_unprefixed_term_as_well_as_their_own( string $name ): void {
		$this->create_user_matching_guest_author( 'jordan', 'staff-writer', false );
		$term = wp_insert_term( $name, $this->_cap->coauthor_taxonomy, array( 'slug' => 'staff-writer' ) );

		$this->assertSame( 'guest-author', $this->_cap->get_coauthor_by_term( get_term( $term['term_id'] ) )->type );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function data_duplicate_term_names(): array {
		return array(
			'same as the slug' => array( 'staff-writer' ),
			'differs'          => array( 'Staff Writer' ),
		);
	}

	/**
	 * Create a post whose byline is the guest author's kept term, and whose post_author is someone else.
	 *
	 * @param WP_User $post_author The post author.
	 * @return int Post ID.
	 */
	private function create_post_by_guest_author( WP_User $post_author ): int {
		$post_id = $this->create_post( $post_author )->ID;
		wp_set_object_terms( $post_id, array( $this->guest_term->term_id ), $this->_cap->coauthor_taxonomy );

		return $post_id;
	}

	/**
	 * Assert that a post is bylined to the guest author and the user, in the order given.
	 *
	 * @param WP_User $user    The user.
	 * @param int     $post_id Post ID.
	 * @param array   $types   Co-author types, in byline order.
	 */
	private function assertSharedByline( WP_User $user, int $post_id, array $types ): void {
		$coauthors = get_coauthors( $post_id );
		$this->assertSame( $types, wp_list_pluck( $coauthors, 'type' ) );
		$this->assertContains( $user->ID, wp_list_pluck( $coauthors, 'ID' ) );
		$this->assertContains( $this->guest_term->term_id, wp_get_object_terms( $post_id, $this->_cap->coauthor_taxonomy, array( 'fields' => 'ids' ) ) );
		$this->assertSame( $user->ID, (int) get_post( $post_id )->post_author );
		$this->assertGuestAuthorTermUnchanged();
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function data_logins_of_users_sharing_the_nicename(): array {
		return array(
			'login differs' => array( 'jordan' ),
			'same login'    => array( 'staff-writer' ),
		);
	}

	/**
	 * @dataProvider data_logins_of_users_sharing_the_nicename
	 *
	 * @param string $user_login The user's login.
	 */
	public function test_reassigning_a_guest_authors_post_to_a_user_sharing_the_nicename_credits_both( string $user_login ): void {
		$user    = $this->create_user_matching_guest_author( $user_login, 'staff-writer', false );
		$deleted = $this->create_author( 'leaver' );
		$post_id = $this->create_post_by_guest_author( $deleted );

		wp_delete_user( $deleted->ID, $user->ID );

		$this->assertSharedByline( $user, $post_id, array( 'guest-author', 'wpuser' ) );
	}

	/**
	 * @group ms-required
	 * @covers \CoAuthors_Plus::remove_user_from_blog_action
	 * @dataProvider data_logins_of_users_sharing_the_nicename
	 *
	 * @param string $user_login The user's login.
	 */
	public function test_removing_a_user_from_a_site_reassigns_a_guest_authors_post_to_a_user_sharing_the_nicename( string $user_login ): void {
		$user    = $this->create_user_matching_guest_author( $user_login, 'staff-writer', false );
		$removed = $this->create_author( 'leaver' );
		$post_id = $this->create_post_by_guest_author( $removed );

		remove_user_from_blog( $removed->ID, get_current_blog_id(), $user->ID );

		$this->assertSharedByline( $user, $post_id, array( 'guest-author', 'wpuser' ) );
	}

	/**
	 * @dataProvider data_logins_of_users_sharing_the_nicename
	 *
	 * @param string $user_login The user's login.
	 */
	public function test_appending_a_guest_author_to_the_post_of_a_user_sharing_the_nicename_credits_both( string $user_login ): void {
		$user     = $this->create_user_matching_guest_author( $user_login, 'staff-writer', false );
		$by_name  = $this->create_post( $user )->ID;
		$as_found = $this->create_post( $user )->ID;

		$this->_cap->add_coauthors( $by_name, array( 'staff-writer' ), true );
		$this->_cap->add_coauthors( $as_found, array( $this->_cap->get_coauthor_by( 'user_nicename', 'staff-writer' ) ), true );

		$this->assertSharedByline( $user, $by_name, array( 'wpuser', 'guest-author' ) );
		$this->assertSharedByline( $user, $as_found, array( 'wpuser', 'guest-author' ) );
	}

	/**
	 * With no slug left to use, the post keeps its post_author and shows them.
	 */
	public function test_a_user_matching_a_guest_author_starting_cap_is_not_given_anyone_elses_term(): void {
		$ri = $this->create_author( 'ri' );
		$this->create_post( $ri );
		$this->_cap->guest_authors->create(
			array(
				'display_name'   => 'Cap Ri',
				'user_login'     => 'cap-ri',
				'linked_account' => $ri->user_login,
			)
		);
		$user    = $this->create_author_with_nicename( 'sam', 'cap-ri' );
		$post_id = $this->create_post( $user )->ID;

		$this->assertSame( array(), wp_get_object_terms( $post_id, $this->_cap->coauthor_taxonomy ) );
		$this->assertSame( $user->ID, (int) get_post( $post_id )->post_author );
		$this->assertSame( array( $user->ID ), wp_list_pluck( get_coauthors( $post_id ), 'ID' ) );
	}

	/**
	 * Create a guest author and a user who both have the nicename cap-ri.
	 *
	 * @return WP_User The user.
	 */
	private function create_user_matching_guest_author_starting_cap(): WP_User {
		$this->_cap->guest_authors->create(
			array(
				'display_name' => 'Cap Ri',
				'user_login'   => 'Cap Ri',
			)
		);
		$this->guest_term = get_term_by( 'slug', 'cap-cap-ri', $this->_cap->coauthor_taxonomy );

		return $this->create_author_with_nicename( 'sam', 'cap-ri' );
	}

	public function test_finding_a_users_term_does_not_change_who_their_nicename_finds(): void {
		$user = $this->create_user_matching_guest_author_starting_cap();
		wp_cache_flush();
		$before = $this->_cap->get_coauthor_by( 'user_nicename', 'cap-ri' );
		$this->assertSame( $user->ID, $before->ID );

		$this->assertFalse( $this->_cap->get_author_term( $user ) );

		$this->assertInstanceOf( WP_User::class, $this->_cap->get_coauthor_by( 'user_nicename', 'cap-ri' ) );
	}

	public function test_a_guest_author_starting_cap_keeps_their_term_whatever_is_cached(): void {
		$guest_id = $this->create_guest_author( 'cap-ri' );
		$this->assertSame( 'cap-ri', get_post( $guest_id )->post_name );
		$user = $this->create_author_with_nicename( 'sam', 'cap-ri' );
		wp_cache_flush();
		$this->_cap->guest_authors->get_guest_author_by( 'post_name', 'cap-cap-ri' );

		$this->assertFalse( $this->_cap->get_author_term( $user ) );
	}

	public function test_a_guest_author_starting_cap_keeps_an_unprefixed_term_named_after_the_users_login(): void {
		$user = $this->create_user_matching_guest_author_starting_cap();
		wp_update_term(
			$this->guest_term->term_id,
			$this->_cap->coauthor_taxonomy,
			array(
				'name' => 'sam',
				'slug' => 'cap-ri',
			)
		);
		wp_cache_delete( 'author-term-cap-ri', 'co-authors-plus' );
		$description = get_term( $this->guest_term->term_id )->description;

		wp_update_user(
			array(
				'ID'           => $user->ID,
				'display_name' => 'Someone Else',
			)
		);
		$this->assertSame( $description, get_term( $this->guest_term->term_id )->description );

		wp_delete_user( $user->ID );
		$this->assertInstanceOf( WP_Term::class, get_term( $this->guest_term->term_id ) );
	}

	public function test_an_unprefixed_term_still_belongs_to_a_guest_author(): void {
		$user = $this->create_user_matching_guest_author( 'jordan', 'staff-writer', false );
		wp_update_term( $this->guest_term->term_id, $this->_cap->coauthor_taxonomy, array( 'slug' => 'staff-writer' ) );
		wp_cache_delete( 'author-term-staff-writer', 'co-authors-plus' );
		$term = get_term( $this->guest_term->term_id );

		$this->assertSame( 'guest-author', $this->_cap->get_coauthor_by_term( $term )->type );
		$this->assertFalse( $this->_cap->get_author_term( $user ) );
		$this->assertFalse( $this->_cap->update_author_term( $user ) );
	}
}
