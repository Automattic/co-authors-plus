<?php
/**
 * Scratch: which site shapes hide an Editor from the block editor's author search.
 *
 * Not for merging.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Tests\Integration\Rest;

use Automattic\CoAuthorsPlus\Tests\Integration\TestCase;
use CoAuthors\API\Endpoints;

class SearchShapesScratchTest extends TestCase {

	private function make_editor(): \WP_User {
		return $this->factory()->user->create_and_get(
			array(
				'role'         => 'editor',
				'user_login'   => 'jsmith',
				'display_name' => 'Jane Smith',
				'first_name'   => 'Jane',
				'last_name'    => 'Smith',
			)
		);
	}

	private function report( string $shape, string $q ): array {
		global $coauthors_plus;

		$api     = new Endpoints( $coauthors_plus );
		$request = new \WP_REST_Request( 'GET' );
		$request->set_url_params( array( 'q' => strtolower( $q ) ) );
		$rest = $api->get_coauthors_search_results( $request )->data;

		$search = $coauthors_plus->search_authors( strtolower( $q ) );

		$out = array(
			'search_authors' => array_map(
				static fn( $a ) => $a->type . ':' . $a->user_login . ':' . $a->display_name,
				array_values( $search )
			),
			'rest'           => array_map(
				static fn( $a ) => $a['userType'] . ':' . $a['login'] . ':' . $a['displayName'],
				$rest
			),
		);
		fwrite( STDERR, "\n[shape {$shape}, q={$q}] " . wp_json_encode( $out ) . "\n" );

		return $out;
	}

	/** A: plain Editor, no author term yet. */
	public function test_a_plain_editor(): void {
		$this->make_editor();
		$out = $this->report( 'A', 'Jane Smith' );
		$this->assertContains( 'wpuser:jsmith:Jane Smith', $out['rest'] );
	}

	/** B: Editor, plus an unlinked guest author with the same nicename created first. */
	public function test_b_unlinked_guest_same_nicename_first(): void {
		global $coauthors_plus;
		$coauthors_plus->guest_authors->create(
			array(
				'display_name' => 'J Smith Guest',
				'user_login'   => 'jsmith',
			)
		);
		$this->make_editor();
		$out = $this->report( 'B', 'Jane Smith' );
		$this->assertContains( 'wpuser:jsmith:Jane Smith', $out['rest'] );
	}

	/** C: Editor with a term, then an unlinked guest author with the same nicename. */
	public function test_c_unlinked_guest_same_nicename_after_term(): void {
		global $coauthors_plus;
		$editor = $this->make_editor();
		$coauthors_plus->update_author_term( $editor );
		$coauthors_plus->guest_authors->create(
			array(
				'display_name' => 'J Smith Guest',
				'user_login'   => 'jsmith',
			)
		);
		$out = $this->report( 'C', 'Jane Smith' );
		$this->assertContains( 'wpuser:jsmith:Jane Smith', $out['rest'] );
	}

	/** D: Editor with a linked guest author made from their account. */
	public function test_d_linked_guest(): void {
		global $coauthors_plus;
		$editor = $this->make_editor();
		$coauthors_plus->update_author_term( $editor );
		$coauthors_plus->guest_authors->create_guest_author_from_user_id( $editor->ID );
		$out = $this->report( 'D', 'Jane Smith' );
		$this->assertNotEmpty( $out['rest'] );
	}

	/** E: Editor with an old-style unprefixed author term. */
	public function test_e_unprefixed_term(): void {
		$editor = $this->make_editor();
		wp_insert_term(
			'jsmith',
			'author',
			array(
				'slug'        => 'jsmith',
				'description' => 'Jane Smith Jane Smith jsmith ' . $editor->ID . ' ' . $editor->user_email,
			)
		);
		$out = $this->report( 'E', 'Jane Smith' );
		$this->assertContains( 'wpuser:jsmith:Jane Smith', $out['rest'] );
	}

	/** F: Editor whose term description is empty. */
	public function test_f_empty_description(): void {
		$editor = $this->make_editor();
		wp_insert_term( 'jsmith', 'author', array( 'slug' => 'cap-jsmith' ) );
		$out = $this->report( 'F', 'Jane Smith' );
		$this->assertContains( 'wpuser:jsmith:Jane Smith', $out['rest'] );
	}

	/** G: Editor with a linked guest author whose nicename differs. */
	public function test_g_linked_guest_different_nicename(): void {
		global $coauthors_plus;
		$editor = $this->make_editor();
		$coauthors_plus->update_author_term( $editor );
		$coauthors_plus->guest_authors->create(
			array(
				'display_name'   => 'Jane Smith',
				'user_login'     => 'jane-smith-profile',
				'linked_account' => 'jsmith',
			)
		);
		$out = $this->report( 'G', 'Jane Smith' );
		$this->assertNotEmpty( $out['rest'] );
	}
}
