<?php
/**
 * Tests for the CoAuthors REST API endpoints.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration\Rest;

use Automattic\CoAuthorsPlus\Tests\Integration\TestCase;
use CoAuthors\API\Endpoints;
use DMS\PHPUnitExtensions\ArraySubset\ArraySubsetAsserts;

/**
 * @coversDefaultClass \CoAuthors\API\Endpoints
 */
class EndpointsTest extends TestCase {

	use ArraySubsetAsserts;

	/**
	 * @var Endpoints
	 */
	private $_api;

	public function set_up() {

		parent::set_up();

		global $coauthors_plus;

		$this->_api = new Endpoints( $coauthors_plus );
	}

	/**
	 * @covers \CoAuthors\API\Endpoints::register_hooks
	 */
	public function test_register_hooks(): void {

		$this->_api->register_hooks();

		$this->assertEquals(
			10,
			has_action(
				'rest_api_init',
				array(
					$this->_api,
					'add_endpoints',
				)
			)
		);

		$this->assertEquals(
			10,
			has_action(
				'wp_loaded',
				array(
					$this->_api,
					'modify_responses',
				)
			)
		);
	}

	/**
	 * @covers \CoAuthors\API\Endpoints::add_endpoints
	 */
	public function test_add_endpoints(): void {

		$rest_server = rest_get_server();

		$this->assertContains(
			Endpoints::NS,
			$rest_server->get_namespaces()
		);

		$routes = $rest_server->get_routes( Endpoints::NS );

		$authors_route = sprintf(
			'/%1$s/%2$s%3$s',
			Endpoints::NS,
			Endpoints::AUTHORS_ROUTE,
			'/(?P<post_id>[\d]+)'
		);

		$search_route = sprintf(
			'/%1$s/%2$s',
			Endpoints::NS,
			Endpoints::SEARCH_ROUTE
		);

		$guest_authors_route = sprintf(
			'/%1$s/%2$s',
			Endpoints::NS,
			Endpoints::GUEST_AUTHORS_ROUTE
		);

		$this->assertArrayHasKey(
			$authors_route,
			$routes,
			'Failed to assert that authors endpoint is registered'
		);

		$this->assertArrayHasKey(
			$search_route,
			$routes,
			'Failed to assert that search endpoint is registered'
		);

		$this->assertArrayHasKey(
			$guest_authors_route,
			$routes,
			'Failed to assert that guest-authors endpoint is registered'
		);

		$this->assertArrayHasKey(
			'GET',
			$routes[ $search_route ][0]['methods'],
			'Failed to assert that search endpoint has GET method.'
		);

		$this->assertArrayHasKey(
			'GET',
			$routes[ $authors_route ][0]['methods'],
			'Failed to assert that authors endpoint has GET method.'
		);

		$this->assertArrayHasKey(
			'POST',
			$routes[ $authors_route ][1]['methods'],
			'Failed to assert that authors endpoint has POST method.'
		);

		$this->assertArrayHasKey(
			'POST',
			$routes[ $guest_authors_route ][0]['methods'],
			'Failed to assert that guest-authors endpoint has POST method.'
		);
	}

	/**
	 * @covers \CoAuthors\API\Endpoints::get_coauthors_search_results
	 */
	public function test_get_coauthors_search_results(): void {
		$author1 = $this->create_author( 'author1' );
		$author2 = $this->create_author( 'author2' );
		$guest_author1 = $this->create_guest_author( 'guest_author1' );
		$guest_author2 = $this->create_guest_author( 'guest_author2' );

		$get_request = new \WP_REST_Request( 'GET' );
		$get_request->set_url_params(
			array(
				'q'                => 'auth',
				'existing_authors' => 'author1,guest_author2',
			)
		);

		$get_response = $this->_api->get_coauthors_search_results( $get_request );

		$this->assertArraySubset(
			array(
				array(
					'displayName' => 'author2',
				),
				array(
					'displayName' => 'guest_author1',
				),
			),
			$get_response->data,
			false,
			'Failed to assert that coauthors search returns results matching the query.'
		);

		$not_found_get_request = new \WP_REST_Request( 'GET' );
		$not_found_get_request->set_url_params(
			array(
				'q' => 'nonexistent',
			)
		);

		$not_found_get_response = $this->_api->get_coauthors_search_results( $not_found_get_request );

		$this->assertEmpty(
			$not_found_get_response->data,
			'Failed to assert that coauthors search returns an empty array when no coauthors match query.'
		);
	}

	/**
	 * A nicename taken from a search result can be sent back to leave that author out.
	 *
	 * @covers \CoAuthors\API\Endpoints::get_coauthors_search_results
	 * @covers \CoAuthors\API\Endpoints::_format_author_data
	 *
	 * @dataProvider data_encoded_nicenames
	 *
	 * @param string $nicename Nicename as stored.
	 * @param string $type     Kind of co-author to create.
	 */
	public function test_search_results_round_trip_encoded_nicename( string $nicename, string $type ): void {
		global $coauthors_plus;

		if ( 'guest-author' === $type ) {
			$guest_author_id = $coauthors_plus->guest_authors->create(
				array(
					'display_name' => 'Searchable Person',
					'user_login'   => urldecode( $nicename ),
				)
			);
			$this->assertIsInt( $guest_author_id );
		} else {
			// Core strips octets from a nicename it's given, so store it with the filter.
			add_filter(
				'pre_user_nicename',
				static function () use ( $nicename ) {
					return $nicename;
				}
			);
			$user_id = self::factory()->user->create(
				array(
					'role'         => 'author',
					'display_name' => 'Searchable Person',
				)
			);
			$coauthors_plus->update_author_term( get_userdata( $user_id ) );
		}

		$request = new \WP_REST_Request( 'GET' );
		$request->set_url_params( array( 'q' => 'searchable' ) );
		$results = $this->_api->get_coauthors_search_results( $request )->data;

		$this->assertCount( 1, $results );
		$this->assertSame( $nicename, $results[0]['userNicename'] );

		$request->set_url_params(
			array(
				'q'                => 'searchable',
				'existing_authors' => 'someone,' . $results[0]['userNicename'],
			)
		);

		$this->assertSame( array(), $this->_api->get_coauthors_search_results( $request )->data );
	}

	public function data_encoded_nicenames(): array {
		return array(
			'user, Japanese'         => array( '%e5%b1%b1%e7%94%b0', 'wpuser' ),
			'user, Arabic'           => array( '%d9%85%d8%ad%d9%85%d8%af', 'wpuser' ),
			'user, reserved ASCII'   => array( 'q%26a%3d1%2f2%3f3%234%2c5', 'wpuser' ),
			'guest author, Japanese' => array( '%e5%b1%b1%e7%94%b0', 'guest-author' ),
			'guest author, Arabic'   => array( '%d9%85%d8%ad%d9%85%d8%af', 'guest-author' ),
		);
	}

	/**
	 * @covers \CoAuthors\API\Endpoints::get_coauthors
	 */
	public function test_authors_get_coauthors(): void {
		$author = $this->create_author();
		$post   = $this->create_post( $author );

		$get_request = new \WP_REST_Request( 'GET' );
		$get_request->set_url_params(
			array(
				'post_id' => $post->ID,
			)
		);

		$get_response = $this->_api->get_coauthors( $get_request );
		$this->assertEquals( 'author', $get_response->data[0]['userNicename'] );
	}

	/**
	 * @covers CoAuthors\API\Endpoints::get_coauthors
	 */
	public function test_get_coauthors_wp_block_post_type(): void {
		$post_id = self::factory()->post->create( array( 'post_type' => 'wp_block' ) );
		$request = new \WP_REST_Request( 'GET', '/coauthors/v1/authors/' . $post_id );
		$request->set_param( 'post_id', $post_id );

		$response = $this->_api->get_coauthors( $request );
		$this->assertEmpty( $response->get_data() );
	}

	/**
	 * @covers CoAuthors\API\Endpoints::get_coauthors
	 */
	public function test_get_coauthors_pattern_sync(): void {
		$post_id = self::factory()->post->create();
		$block_id = self::factory()->post->create( array( 'post_type' => 'wp_block' ) );
		$_SERVER['HTTP_REFERER'] = admin_url( sprintf( 'post.php?post=%d&action=edit', $block_id ) );

		$request = new \WP_REST_Request( 'GET', '/coauthors/v1/authors/' . $post_id );
		$request->set_param( 'post_id', $post_id );

		$response = $this->_api->get_coauthors( $request );
		$this->assertEmpty( $response->get_data() );

		unset( $_SERVER['HTTP_REFERER'] );
	}

	/**
	 * @covers \CoAuthors\API\Endpoints::update_coauthors
	 */
	public function test_update_coauthors(): void {
		$author       = $this->create_author();
		$editor       = $this->create_editor();
		$guest_author = $this->create_guest_author();
		$post   = $this->create_post( $author );
		wp_set_current_user( $editor->ID );

		$post_request = new \WP_REST_Request( 'POST' );
		$post_request->set_url_params(
			array(
				'post_id'     => $post->ID,
				'new_authors' => $author->user_nicename . ',guest_author',
			)
		);

		$update_response = $this->_api->update_coauthors( $post_request );

		$this->assertCount( 2, $update_response->data );
	}

	/**
	 * Formatting an author with an existing term must not write to it: term
	 * description refreshes belong to the profile-update hook, not to GET
	 * routes.
	 *
	 * @covers \CoAuthors\API\Endpoints::_format_author_data
	 */
	public function test_format_author_data_does_not_refresh_existing_term(): void {
		global $coauthors_plus;

		$author = $this->create_author();
		$term   = $coauthors_plus->update_author_term( $author );

		wp_update_term(
			$term->term_id,
			$coauthors_plus->coauthor_taxonomy,
			array( 'description' => 'stale description' )
		);
		wp_cache_delete( 'author-term-' . $author->user_nicename, 'co-authors-plus' );

		$formatted = $this->_api->_format_author_data( $author );

		$this->assertSame( $term->term_id, $formatted['termId'] );
		$this->assertSame(
			'stale description',
			get_term( $term->term_id, $coauthors_plus->coauthor_taxonomy )->description,
			'Failed to assert that formatting an author for a GET response leaves the term description untouched.'
		);
	}

	/**
	 * Sites can hide values like the email address from the editor with the
	 * coauthors_rest_author_data filter.
	 *
	 * @covers \CoAuthors\API\Endpoints::_format_author_data
	 */
	public function test_format_author_data_filter_can_remove_email(): void {
		global $coauthors_plus;

		$author = $this->create_author();
		$coauthors_plus->update_author_term( $author );

		$callback = static function ( $data ) {
			unset( $data['email'] );
			return $data;
		};
		add_filter( 'coauthors_rest_author_data', $callback );
		$formatted = $this->_api->_format_author_data( $author );
		remove_filter( 'coauthors_rest_author_data', $callback );

		$this->assertArrayNotHasKey( 'email', $formatted );
		$this->assertSame( $author->display_name, $formatted['displayName'] );
	}

	/**
	 * The editor needs id, termId and userNicename to save co-authors, so a
	 * callback can't change or remove them, and a non-array return is ignored.
	 *
	 * @covers \CoAuthors\API\Endpoints::_format_author_data
	 */
	public function test_format_author_data_filter_keeps_keys_needed_to_save(): void {
		global $coauthors_plus;

		$author = $this->create_author();
		$term   = $coauthors_plus->update_author_term( $author );

		$expected = array(
			'id'           => (string) $author->ID,
			'termId'       => $term->term_id,
			'userNicename' => $author->user_nicename,
		);

		$callback = static function () {
			return array( 'termId' => 0 );
		};
		add_filter( 'coauthors_rest_author_data', $callback );
		$formatted = $this->_api->_format_author_data( $author );
		remove_filter( 'coauthors_rest_author_data', $callback );

		foreach ( $expected as $key => $value ) {
			$this->assertSame( $value, $formatted[ $key ] );
		}
		$this->assertArrayNotHasKey( 'email', $formatted );

		add_filter( 'coauthors_rest_author_data', '__return_false' );
		$formatted = $this->_api->_format_author_data( $author );
		remove_filter( 'coauthors_rest_author_data', '__return_false' );

		$this->assertSame( $author->user_email, $formatted['email'] );
	}

	/**
	 * The formatter is a pure read: an author with no term is returned as
	 * null, and no term is created as a side effect of formatting.
	 *
	 * @covers \CoAuthors\API\Endpoints::_format_author_data
	 */
	public function test_format_author_data_is_a_pure_read(): void {
		global $coauthors_plus;

		$author = $this->create_author();

		$this->assertFalse( $coauthors_plus->get_author_term( $author ) );

		$this->assertNull( $this->_api->_format_author_data( $author ) );

		$this->assertFalse(
			$coauthors_plus->get_author_term( $author ),
			'Failed to assert that formatting an author does not create a term.'
		);
	}

	/**
	 * The authors route must backfill a term for the post_author fallback on a
	 * pre-CAP post (no author terms, term-less author), or the author would be
	 * omitted from the response and silently dropped on the next editor save.
	 *
	 * @covers \CoAuthors\API\Endpoints::_build_authors_response
	 */
	public function test_get_coauthors_backfills_term_for_legacy_post_author(): void {
		global $coauthors_plus;

		$author  = $this->create_author();
		$post_id = self::factory()->post->create( array( 'post_author' => $author->ID ) );

		// Recreate the legacy state: no author terms on the post, no term for the author.
		wp_delete_object_term_relationships( $post_id, $coauthors_plus->coauthor_taxonomy );
		$term = $coauthors_plus->get_author_term( $author );
		if ( $term ) {
			wp_delete_term( $term->term_id, $coauthors_plus->coauthor_taxonomy );
			wp_cache_delete( 'author-term-' . $author->user_nicename, 'co-authors-plus' );
		}
		$this->assertFalse( $coauthors_plus->get_author_term( $author ) );

		$get_request = new \WP_REST_Request( 'GET' );
		$get_request->set_url_params( array( 'post_id' => $post_id ) );

		$get_response = $this->_api->get_coauthors( $get_request );

		$term = $coauthors_plus->get_author_term( $author );
		$this->assertNotEmpty( $term, 'Failed to assert that the authors route backfills a missing author term.' );
		$this->assertSame( $author->user_nicename, $get_response->data[0]['userNicename'] );
		$this->assertSame( $term->term_id, $get_response->data[0]['termId'] );
	}

	/**
	 * Pins the remaining write-on-GET: the search route still creates a term
	 * for any matching user who lacks one (see #1434 for the plan to move this
	 * to selection time). If this fails because no term was created, search
	 * has gone read-only and the remaining-scope notes on #1434 need updating.
	 *
	 * @covers \CoAuthors\API\Endpoints::get_coauthors_search_results
	 */
	public function test_search_still_backfills_term_for_term_less_user(): void {
		global $coauthors_plus;

		$author = $this->create_author( 'termless_searchable' );
		$this->assertFalse( $coauthors_plus->get_author_term( $author ) );

		$get_request = new \WP_REST_Request( 'GET' );
		$get_request->set_url_params( array( 'q' => 'termless' ) );

		$get_response = $this->_api->get_coauthors_search_results( $get_request );

		$term = $coauthors_plus->get_author_term( $author );
		$this->assertNotEmpty( $term, 'Failed to assert that the search route backfills a missing author term.' );
		$this->assertSame( $author->user_nicename, $get_response->data[0]['userNicename'] );
		$this->assertSame( $term->term_id, $get_response->data[0]['termId'] );
	}

	/**
	 * Values are returned raw, not HTML-escaped, so apostrophes reach the
	 * editor intact (#937).
	 *
	 * @covers \CoAuthors\API\Endpoints::_format_author_data
	 */
	public function test_format_author_data_does_not_html_escape_values(): void {
		global $coauthors_plus;

		$user = $this->factory()->user->create_and_get(
			array(
				'user_login'   => 'oreily',
				'user_email'   => 'oreily@example.com',
				'display_name' => "Jonathan O'Reily",
			)
		);
		$guest_id = $this->create_guest_author( "Siobhan O'Neill" );
		$guest    = $coauthors_plus->guest_authors->get_guest_author_by( 'ID', $guest_id );

		// The formatter is a pure read, so both authors need a term first.
		$coauthors_plus->update_author_term( $user );
		$coauthors_plus->update_author_term( $guest );

		$user_data  = $this->_api->_format_author_data( $user );
		$guest_data = $this->_api->_format_author_data( $guest );

		$this->assertSame( "Jonathan O'Reily", $user_data['displayName'] );
		$this->assertSame( "Siobhan O'Neill", $guest_data['displayName'] );
		$this->assertSame( (string) $user->ID, $user_data['id'] );

		// Gravatar URLs carry several query args; they must not become &#038;.
		$this->assertStringContainsString( '&', $user_data['avatar'] );
		$this->assertStringNotContainsString( '&#038;', $user_data['avatar'] );
	}

	/**
	 * @covers \CoAuthors\API\Endpoints::create_guest_author
	 */
	public function test_create_guest_author_rest_route_succeeds(): void {
		$editor = $this->create_editor();
		wp_set_current_user( $editor->ID );

		$request = new \WP_REST_Request( 'POST', '/coauthors/v1/guest-authors' );
		$request->set_body_params(
			array(
				'display_name' => "Evil \nName\tWith\0Control",
				'user_email'   => 'newbyline@example.com',
			)
		);

		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();

		$this->assertSame( 'Evil Name WithControl', $data['displayName'] );
		$this->assertSame( 'evil-name-withcontrol', $data['userNicename'] );
		$this->assertSame( 'newbyline@example.com', $data['email'] );
		$this->assertSame( 'guest-author', $data['userType'] );
		$this->assertIsInt( $data['termId'] );
		$this->assertGreaterThan( 0, $data['termId'] );
	}

	/**
	 * @covers \CoAuthors\API\Endpoints::create_guest_author
	 */
	public function test_create_guest_author_rest_route_rejects_invalid_email(): void {
		$editor = $this->create_editor();
		wp_set_current_user( $editor->ID );

		$request = new \WP_REST_Request( 'POST', '/coauthors/v1/guest-authors' );
		$request->set_body_params(
			array(
				'display_name' => 'Invalid Email Author',
				'user_email'   => 'not-an-email',
			)
		);

		$response = rest_do_request( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $response->get_data()['code'] );
	}

	/**
	 * @covers \CoAuthors\API\Endpoints::create_guest_author
	 */
	public function test_create_guest_author_rest_route_returns_error_on_blank_display_name(): void {
		$editor = $this->create_editor();
		wp_set_current_user( $editor->ID );

		$request = new \WP_REST_Request( 'POST', '/coauthors/v1/guest-authors' );
		$request->set_body_params( array( 'display_name' => '   ' ) );

		$response = rest_do_request( $request );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'field-required', $response->get_data()['code'] );
	}

	/**
	 * @covers \CoAuthors\API\Endpoints::create_guest_author
	 */
	public function test_create_guest_author_rest_route_returns_duplicate_error_on_existing_login(): void {
		$editor = $this->create_editor();
		wp_set_current_user( $editor->ID );

		$this->create_guest_author( 'existing_guest' );

		$request = new \WP_REST_Request( 'POST', '/coauthors/v1/guest-authors' );
		$request->set_body_params(
			array(
				'display_name' => 'Existing Guest',
				'user_login'   => 'existing_guest',
			)
		);

		$response = rest_do_request( $request );

		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'duplicate-field', $response->get_data()['code'] );
	}

	public function data_only_editor_role_can_edit_coauthors(): array {
		return array(
			'Subscriber' => array(
				'subscriber',
				false,
			),
			'Contributor' => array(
				'contributor',
				false,
			),
			'Author' => array(
				'author',
				false,
			),
			'Editor' => array(
				'editor',
				true,
			),
		);
	}

	/**
	 * @dataProvider data_only_editor_role_can_edit_coauthors
	 * @param $role_name
	 * @param $outcome
	 *
	 * @return void
	 */
	public function test_which_role_can_edit_coauthors( $role_name, $outcome ): void {
		$role = $this->{"create_$role_name"}();
		wp_set_current_user( $role->ID );
		$this->assertEquals( $outcome, $this->_api->can_edit_coauthors() );
	}

	/**
	 * Let every user who can publish posts set co-authors, as the
	 * coauthors_plus_edit_authors filter documentation suggests.
	 */
	private function allow_publishers_to_set_authors(): void {
		add_filter(
			'coauthors_plus_edit_authors',
			static function ( $can_set_authors ) {
				return $can_set_authors || current_user_can( 'publish_posts' );
			}
		);
	}

	/**
	 * @covers \CoAuthors\API\Endpoints::can_edit_post_coauthors
	 */
	public function test_user_who_can_set_authors_cannot_update_coauthors_on_a_post_they_cannot_edit(): void {
		$this->allow_publishers_to_set_authors();
		$owner = $this->create_author( 'owner' );
		$user  = $this->create_author( 'other_author' );
		$post  = $this->create_post( $owner );
		wp_set_current_user( $user->ID );

		$request = new \WP_REST_Request( 'POST', '/coauthors/v1/authors/' . $post->ID );
		$request->set_param( 'new_authors', 'other_author' );
		$response = rest_do_request( $request );

		$this->assertSame( 403, $response->get_status() );
		$this->assertPostHasCoAuthors( $post->ID, array( $owner ) );
		$this->assertFalse( current_user_can( 'edit_post', $post->ID ) );
	}

	/**
	 * @covers \CoAuthors\API\Endpoints::can_edit_post_coauthors
	 */
	public function test_user_who_can_set_authors_can_update_coauthors_on_their_own_post(): void {
		$this->allow_publishers_to_set_authors();
		$author = $this->create_author();
		$other  = $this->create_author( 'other' );
		$post   = $this->create_post( $author );
		wp_set_current_user( $author->ID );

		$request = new \WP_REST_Request( 'POST', '/coauthors/v1/authors/' . $post->ID );
		$request->set_param( 'new_authors', 'author,other' );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertPostHasCoAuthors( $post->ID, array( $author, $other ) );
	}

	/**
	 * @covers \CoAuthors\API\Endpoints::can_edit_post_coauthors
	 */
	public function test_user_who_can_set_authors_cannot_read_coauthors_of_a_draft_they_cannot_edit(): void {
		$this->allow_publishers_to_set_authors();
		$owner = $this->create_author( 'owner' );
		$draft  = self::factory()->post->create(
			array(
				'post_author' => $owner->ID,
				'post_status' => 'draft',
			)
		);
		$own_draft = self::factory()->post->create(
			array(
				'post_author' => $this->create_author( 'other_author' )->ID,
				'post_status' => 'draft',
			)
		);
		wp_set_current_user( get_post( $own_draft )->post_author );

		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/coauthors/v1/authors/' . $draft ) )->get_status() );
		$this->assertSame( 200, rest_do_request( new \WP_REST_Request( 'GET', '/coauthors/v1/authors/' . $own_draft ) )->get_status() );
	}

	/**
	 * An Editor has edit_others_posts, but that says nothing about post types
	 * with their own capability type.
	 *
	 * @covers \CoAuthors\API\Endpoints::can_edit_post_coauthors
	 */
	public function test_editor_cannot_update_coauthors_on_a_post_type_they_cannot_edit(): void {
		register_post_type(
			'cap_restricted',
			array(
				'capability_type' => 'cap_restricted',
				'map_meta_cap'    => true,
			)
		);
		$author = $this->create_author();
		$post   = self::factory()->post->create(
			array(
				'post_author' => $author->ID,
				'post_type'   => 'cap_restricted',
			)
		);
		$this->_cap->add_coauthors( $post, array( $author->user_nicename ) );
		wp_set_current_user( $this->create_editor()->ID );

		$request = new \WP_REST_Request( 'POST', '/coauthors/v1/authors/' . $post );
		$request->set_param( 'new_authors', 'editor' );
		$response = rest_do_request( $request );

		unregister_post_type( 'cap_restricted' );

		$this->assertSame( 403, $response->get_status() );
		$this->assertPostHasCoAuthors( $post, array( $author ) );
	}

	/**
	 * @covers \CoAuthors\API\Endpoints::can_edit_post_coauthors
	 */
	public function test_editor_can_update_coauthors_on_another_users_post(): void {
		$author = $this->create_author();
		$editor = $this->create_editor();
		$post   = $this->create_post( $author );
		wp_set_current_user( $editor->ID );

		$request = new \WP_REST_Request( 'POST', '/coauthors/v1/authors/' . $post->ID );
		$request->set_param( 'new_authors', 'author,editor' );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertPostHasCoAuthors( $post->ID, array( $author, $editor ) );
	}

	/**
	 * An Editor can use the routes without a post.
	 *
	 * @covers \CoAuthors\API\Endpoints::can_edit_coauthors
	 */
	public function test_editor_can_use_the_routes_without_a_post(): void {
		$author = $this->create_author();
		$this->create_post( $author );
		wp_set_current_user( $this->create_editor()->ID );
		$term = $this->_cap->get_author_term( $author );

		$search = new \WP_REST_Request( 'GET', '/coauthors/v1/search' );
		$search->set_param( 'q', 'auth' );
		$by_terms = new \WP_REST_Request( 'GET', '/coauthors/v1/authors-by-term-ids' );
		$by_terms->set_param( 'ids', (string) $term->term_id );

		$this->assertSame( 200, rest_do_request( $search )->get_status() );
		$this->assertSame( 200, rest_do_request( $by_terms )->get_status() );
	}

	/**
	 * A user who can edit others' pages but not others' posts.
	 */
	private function create_pages_only_editor(): \WP_User {
		$user = $this->create_editor( 'pages_only' );
		$user->add_cap( 'edit_others_posts', false );

		return $user;
	}

	/**
	 * Setting co-authors on a post checks that post's type.
	 *
	 * @covers \CoAuthors\API\Endpoints::can_edit_post_coauthors
	 */
	public function test_pages_only_editor_can_update_coauthors_on_a_page_but_not_a_post(): void {
		$author = $this->create_author();
		$page   = self::factory()->post->create(
			array(
				'post_author' => $author->ID,
				'post_type'   => 'page',
			)
		);
		$post   = $this->create_post( $author );
		$this->_cap->add_coauthors( $page, array( $author->user_nicename ) );
		wp_set_current_user( $this->create_pages_only_editor()->ID );

		$page_request = new \WP_REST_Request( 'POST', '/coauthors/v1/authors/' . $page );
		$page_request->set_param( 'new_authors', 'author,pages_only' );
		$post_request = new \WP_REST_Request( 'POST', '/coauthors/v1/authors/' . $post->ID );
		$post_request->set_param( 'new_authors', 'author,pages_only' );

		$this->assertSame( 200, rest_do_request( $page_request )->get_status() );
		$this->assertSame( 403, rest_do_request( $post_request )->get_status() );
		$this->assertPostHasCoAuthors( $post->ID, array( $author ) );
	}

	/**
	 * The routes without a post let in anyone who can set authors on a
	 * supported post type, so the block editor can search on pages.
	 *
	 * @covers \CoAuthors\API\Endpoints::can_edit_coauthors
	 */
	public function test_pages_only_editor_can_use_the_routes_without_a_post(): void {
		wp_set_current_user( $this->create_pages_only_editor()->ID );
		$this->assertTrue( $this->_api->can_edit_coauthors() );

		$posts_only = static function () {
			return array( 'post' );
		};
		add_filter( 'coauthors_supported_post_types', $posts_only );
		$this->_cap->supported_post_types = array();

		try {
			$can_edit_without_pages = $this->_api->can_edit_coauthors();
		} finally {
			remove_filter( 'coauthors_supported_post_types', $posts_only );
			$this->_cap->supported_post_types = array();
		}

		$this->assertFalse( $can_edit_without_pages, 'Pages are not a supported post type here.' );
	}

	/**
	 * @covers \CoAuthors\API\Endpoints::remove_author_link
	 */
	public function test_remove_author_link(): void {
		$editor = $this->create_editor();
		$post   = $this->create_post( $editor );

		$request = new \WP_REST_Request( 'GET', '/wp/v2/posts/' . $post->ID );

		wp_set_current_user( $editor->ID );

		$request->set_param( 'context', 'edit' );

		$response = rest_do_request( $request );

		$this->_api->remove_author_link( $response, $post, $request );

		$this->assertArrayNotHasKey(
			Endpoints::SUPPORT_LINK,
			$response->get_links(),
			'Failed to assert that link is removed when the block editor is loaded.'
		);

		add_filter( 'use_block_editor_for_post', '__return_false' );

		$response = rest_do_request( $request );

		$this->_api->remove_author_link( $response, $post, $request );

		$this->assertArrayHasKey(
			Endpoints::SUPPORT_LINK,
			$response->get_links(),
			'Failed to assert that links are unchanged when block editor is disabled.'
		);
	}

	/**
	 * @covers \CoAuthors\API\Endpoints::modify_responses
	 */
	public function test_modify_response(): void {
		$this->_api->modify_responses();

		foreach ( $this->_cap->supported_post_types() as $post_type ) {
			$this->assertEquals(
				10,
				has_filter(
					'rest_prepare_' . $post_type,
					array(
						$this->_api,
						'remove_author_link',
					)
				)
			);
		}
	}
}
