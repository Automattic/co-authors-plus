<?php
/**
 * Who can see an author term's description through core's REST API.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration\Rest;

use Automattic\CoAuthorsPlus\Tests\Integration\TestCase;
use WP_REST_Request;

/**
 * The description is the plugin's search index for a co-author, including their
 * email address, so only users who can list users see it.
 *
 * @covers \CoAuthors_Plus::conditionally_hide_author_term_description
 * @covers \CoAuthors_Plus::filter_author_terms_orderby
 */
class AuthorTermDescriptionTest extends TestCase {

	/** @var \WP_User */
	private $coauthor;

	public function set_up() {
		parent::set_up();
		$this->coauthor = $this->create_editor( 'described' );
		$this->_cap->update_author_term( $this->coauthor );
	}

	private function get_author_term_via_rest(): array {
		$term_id = (int) $this->_cap->get_author_term( $this->coauthor )->term_id;

		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/coauthors/' . $term_id ) );
		$this->assertSame( 200, $response->get_status() );

		return $response->get_data();
	}

	public static function data_users_who_cannot_list_users(): array {
		return array(
			'contributor' => array( 'contributor' ),
			'author'      => array( 'author' ),
			'editor'      => array( 'editor' ),
		);
	}

	/**
	 * @dataProvider data_users_who_cannot_list_users
	 */
	public function test_description_is_hidden_from_user_who_cannot_list_users( string $role ): void {
		wp_set_current_user( $this->factory()->user->create( array( 'role' => $role ) ) );

		$this->assertArrayNotHasKey( 'description', $this->get_author_term_via_rest() );
	}

	public function test_description_is_shown_to_user_who_can_list_users(): void {
		wp_set_current_user( $this->factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertStringContainsString( $this->coauthor->user_email, $this->get_author_term_via_rest()['description'] );
	}

	/**
	 * Request two terms whose name and description orders differ.
	 *
	 * @return string[] Term names, in response order.
	 */
	private function get_names_ordered_by_description(): array {
		$ids = array();
		$display_names = array(
			'name_z' => 'Aardvark',
			'name_a' => 'Zebra',
		);
		foreach ( $display_names as $login => $display_name ) {
			$user = self::factory()->user->create_and_get(
				array(
					'role'         => 'author',
					'user_login'   => $login,
					'display_name' => $display_name,
				)
			);
			$this->_cap->update_author_term( $user );
			$ids[] = (int) $this->_cap->get_author_term( $user )->term_id;
		}

		$request = new WP_REST_Request( 'GET', '/wp/v2/coauthors' );
		$request->set_param( 'include', $ids );
		$request->set_param( 'orderby', 'description' );

		// WordPress 6.8 and later let the taxonomy's own args override the requested order.
		$taxonomy       = get_taxonomy( $this->_cap->coauthor_taxonomy );
		$args           = $taxonomy->args;
		$taxonomy->args = null;
		$response       = rest_do_request( $request );
		$taxonomy->args = $args;

		$this->assertSame( 200, $response->get_status() );

		return wp_list_pluck( $response->get_data(), 'name' );
	}

	/**
	 * @dataProvider data_users_who_cannot_list_users
	 */
	public function test_description_order_is_name_order_for_user_who_cannot_list_users( string $role ): void {
		wp_set_current_user( $this->factory()->user->create( array( 'role' => $role ) ) );

		$this->assertSame( array( 'name_a', 'name_z' ), $this->get_names_ordered_by_description() );
	}

	public function test_description_order_is_kept_for_user_who_can_list_users(): void {
		wp_set_current_user( $this->factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertSame( array( 'name_z', 'name_a' ), $this->get_names_ordered_by_description() );
	}
}
