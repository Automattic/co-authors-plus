<?php
/**
 * Who can see an author term's description through XML-RPC.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration;

/**
 * XML-RPC follows the same rule as the REST API: only users who can list users
 * see an author term's description, or order terms by it.
 *
 * @covers \CoAuthors_Plus::conditionally_hide_xmlrpc_author_term_description
 * @covers \CoAuthors_Plus::filter_author_terms_orderby
 * @covers \CoAuthors_Plus::filter_xmlrpc_author_terms_orderby
 */
class XmlRpcAuthorTermDescriptionTest extends TestCase {

	/** @var \wp_xmlrpc_server */
	private $server;

	/** @var \WP_User[] */
	private $coauthors;

	public function set_up() {
		parent::set_up();

		require_once ABSPATH . WPINC . '/class-IXR.php';
		require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';
		add_filter( 'xmlrpc_enabled', '__return_true' );
		$this->server = new \wp_xmlrpc_server();

		// The name and description orders differ.
		$display_names = array(
			'name_z' => 'Aardvark',
			'name_a' => 'Zebra',
		);
		foreach ( $display_names as $login => $display_name ) {
			$user = self::factory()->user->create_and_get(
				array(
					'role'         => 'author',
					'user_login'   => $login,
					'user_pass'    => 'password',
					'display_name' => $display_name,
				)
			);
			$this->_cap->update_author_term( $user );
			$this->coauthors[] = $user;
		}
	}

	private function create_user( string $role ): \WP_User {
		return self::factory()->user->create_and_get(
			array(
				'role'       => $role,
				'user_login' => 'reader',
				'user_pass'  => 'password',
			)
		);
	}

	private function create_shared_post(): int {
		$post = $this->create_post( $this->coauthors[0] );
		$this->_cap->add_coauthors( $post->ID, array( 'name_z', 'name_a' ) );

		return $post->ID;
	}

	private function get_terms_by_description( string $login, string $orderby = 'description' ): array {
		$terms = $this->server->wp_getTerms( array( 1, $login, 'password', 'author', array( 'orderby' => $orderby ) ) );
		$this->assertIsArray( $terms );

		return array_values(
			array_filter(
				$terms,
				static function ( array $term ): bool {
					return in_array( $term['name'], array( 'name_a', 'name_z' ), true );
				}
			)
		);
	}

	public function test_post_terms_have_no_description_for_coauthor_who_cannot_list_users(): void {
		$post = $this->server->wp_getPost( array( 1, 'name_z', 'password', $this->create_shared_post() ) );

		$this->assertIsArray( $post );
		$terms = wp_list_filter( $post['terms'], array( 'taxonomy' => 'author' ) );
		$this->assertCount( 2, $terms );
		foreach ( $terms as $term ) {
			$this->assertArrayNotHasKey( 'description', $term );
		}
	}

	public function test_posts_terms_have_no_description_for_coauthor_who_cannot_list_users(): void {
		$this->create_shared_post();
		$posts = $this->server->wp_getPosts( array( 1, 'name_z', 'password' ) );

		$this->assertIsArray( $posts );
		$this->assertCount( 1, $posts );
		$terms = wp_list_filter( $posts[0]['terms'], array( 'taxonomy' => 'author' ) );
		$this->assertCount( 2, $terms );
		foreach ( $terms as $term ) {
			$this->assertArrayNotHasKey( 'description', $term );
		}
	}

	public function test_post_terms_of_other_taxonomies_keep_their_description(): void {
		$post_id = $this->create_shared_post();
		$tag     = self::factory()->tag->create( array( 'description' => 'About this tag' ) );
		wp_set_object_terms( $post_id, array( $tag ), 'post_tag' );

		$post = $this->server->wp_getPost( array( 1, 'name_z', 'password', $post_id ) );
		$tags = array_values( wp_list_filter( $post['terms'], array( 'taxonomy' => 'post_tag' ) ) );

		$this->assertSame( 'About this tag', $tags[0]['description'] );
	}

	public function test_term_has_no_description_for_user_who_cannot_list_users(): void {
		$this->create_user( 'editor' );
		$term_id = $this->_cap->get_author_term( $this->coauthors[0] )->term_id;

		$term = $this->server->wp_getTerm( array( 1, 'reader', 'password', 'author', $term_id ) );

		$this->assertSame( 'name_z', $term['name'] );
		$this->assertArrayNotHasKey( 'description', $term );
	}

	public static function data_orderby(): array {
		return array(
			'lowercase' => array( 'description' ),
			'uppercase' => array( 'DESCRIPTION' ),
		);
	}

	/**
	 * @dataProvider data_orderby
	 */
	public function test_terms_are_in_name_order_without_description_for_user_who_cannot_list_users( string $orderby ): void {
		$this->create_user( 'editor' );

		$terms = $this->get_terms_by_description( 'reader', $orderby );

		$this->assertSame( array( 'name_a', 'name_z' ), wp_list_pluck( $terms, 'name' ) );
		foreach ( $terms as $term ) {
			$this->assertArrayNotHasKey( 'description', $term );
		}
	}

	public function test_terms_are_in_description_order_with_description_for_user_who_can_list_users(): void {
		$this->create_user( 'administrator' );

		$terms = $this->get_terms_by_description( 'reader' );

		$this->assertSame( array( 'name_z', 'name_a' ), wp_list_pluck( $terms, 'name' ) );
		$this->assertStringContainsString( $this->coauthors[0]->user_email, $terms[0]['description'] );
	}

	public function test_capability_filter_applies(): void {
		$this->create_user( 'editor' );
		add_filter(
			'coauthors_rest_view_description_cap',
			static function (): string {
				return 'edit_posts';
			}
		);

		$terms = $this->get_terms_by_description( 'reader' );

		$this->assertSame( array( 'name_z', 'name_a' ), wp_list_pluck( $terms, 'name' ) );
		$this->assertArrayHasKey( 'description', $terms[0] );
	}
}
