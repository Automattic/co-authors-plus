<?php
/**
 * Tests for who can create, edit and delete author terms directly.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration\Rest;

use Automattic\CoAuthorsPlus\Tests\Integration\TestCase;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;

/**
 * An author term's slug decides who a byline resolves to, and so who gets
 * co-author rights on every post that carries it. The plugin writes these
 * terms itself, so nobody may create, edit or delete them through core's
 * term routes, admin-ajax or XML-RPC.
 *
 * @covers \CoAuthors_Plus::action_init_late
 * @covers \CoAuthors\API\Endpoints\Author_Terms_Controller
 */
class AuthorTermWritesTest extends TestCase {

	private function request( string $method, string $path, array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, $path );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_do_request( $request );
	}

	/**
	 * A user who can manage categories but can't edit other people's posts.
	 */
	private function create_term_manager(): WP_User {
		$user = $this->create_contributor( 'term_manager' );
		$user->add_cap( 'manage_categories' );

		return $user;
	}

	/**
	 * @return array{0: \WP_Post, 1: \WP_Term}
	 */
	private function create_victim_post(): array {
		$victim = $this->create_editor( 'victim' );
		$post   = $this->create_post( $victim );
		$this->_cap->add_coauthors( $post->ID, array( $victim->user_nicename ) );

		return array( $post, $this->_cap->get_author_term( $victim ) );
	}

	public function test_term_manager_cannot_retarget_an_author_term_over_rest(): void {
		list( $post, $term ) = $this->create_victim_post();
		$attacker            = $this->create_term_manager();
		wp_set_current_user( $attacker->ID );

		$response = $this->request( 'POST', '/wp/v2/coauthors/' . $term->term_id, array( 'slug' => $attacker->user_nicename ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'cap-victim', get_term( $term->term_id )->slug );
		$this->assertSame( array( 'victim' ), wp_list_pluck( get_coauthors( $post->ID ), 'user_login' ) );
		$this->assertFalse( current_user_can( 'edit_post', $post->ID ) );
	}

	public function test_term_manager_cannot_delete_an_author_term_over_rest(): void {
		list( $post, $term ) = $this->create_victim_post();
		wp_set_current_user( $this->create_term_manager()->ID );

		$response = $this->request( 'DELETE', '/wp/v2/coauthors/' . $term->term_id, array( 'force' => true ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertInstanceOf( \WP_Term::class, get_term( $term->term_id ) );
	}

	public function test_editor_cannot_create_an_author_term_over_rest(): void {
		wp_set_current_user( $this->create_editor()->ID );

		$response = $this->request(
			'POST',
			'/wp/v2/coauthors',
			array(
				'name' => 'someone',
				'slug' => 'cap-someone',
			)
		);

		$this->assertSame( 403, $response->get_status() );
		$this->assertFalse( get_term_by( 'slug', 'cap-someone', $this->_cap->coauthor_taxonomy ) );
	}

	/**
	 * Admin-ajax (`add-tag`, `inline-save-tax`, `delete-tag`) and XML-RPC
	 * (`wp.newTerm`, `wp.editTerm`, `wp.deleteTerm`) check these capabilities.
	 */
	public function test_no_role_can_manage_author_terms(): void {
		list( , $term ) = $this->create_victim_post();
		$taxonomy       = get_taxonomy( $this->_cap->coauthor_taxonomy );
		$administrator  = $this->factory()->user->create( array( 'role' => 'administrator' ) );

		foreach ( array( $administrator, $this->create_editor()->ID, $this->create_term_manager()->ID ) as $user_id ) {
			wp_set_current_user( $user_id );

			$this->assertFalse( current_user_can( $taxonomy->cap->manage_terms ), 'manage_terms' );
			$this->assertFalse( current_user_can( $taxonomy->cap->edit_terms ), 'edit_terms' );
			$this->assertFalse( current_user_can( $taxonomy->cap->delete_terms ), 'delete_terms' );
			$this->assertFalse( current_user_can( 'edit_term', $term->term_id ), 'edit_term' );
			$this->assertFalse( current_user_can( 'delete_term', $term->term_id ), 'delete_term' );
		}
	}

	public function test_editor_can_still_set_authors_through_the_posts_route(): void {
		list( $post ) = $this->create_victim_post();
		$editor       = $this->create_editor();
		$author_term  = $this->_cap->update_author_term( $editor );
		wp_set_current_user( $editor->ID );

		$response = $this->request( 'POST', '/wp/v2/posts/' . $post->ID, array( 'coauthors' => array( $author_term->term_id ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'editor' ), wp_list_pluck( get_coauthors( $post->ID ), 'user_login' ) );
	}
}
