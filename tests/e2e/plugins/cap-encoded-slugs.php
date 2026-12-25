<?php
/**
 * Plugin Name: CAP Encoded Slugs
 * Description: Creates co-authors whose slug is stored percent-encoded: two guest authors
 *              with non-ASCII slugs, and a user whose nicename is set by a filter.
 *              Deactivating the plugin deletes the guest authors.
 * Version:     1.0.0
 *
 * @package CoAuthorsPlus\Tests
 */

const CAP_E2E_ENCODED_GUEST_AUTHORS = array(
	'%e5%b1%b1%e7%94%b0'       => 'Encoded Yamada',
	'%d9%85%d8%ad%d9%85%d8%af' => 'Encoded Muhammad',
);

register_activation_hook(
	__FILE__,
	function () {
		global $coauthors_plus;

		foreach ( CAP_E2E_ENCODED_GUEST_AUTHORS as $slug => $display_name ) {
			$coauthors_plus->guest_authors->create(
				array(
					'display_name' => $display_name,
					'user_login'   => $slug,
				)
			);
		}

		// Core strips octets from a nicename it's given, so set this one with the filter.
		$set_nicename = function () {
			return 'q%26a%3d1%2f2%3f3%234%2c5';
		};
		add_filter( 'pre_user_nicename', $set_nicename );
		wp_insert_user(
			array(
				'user_login'   => 'e2ereserved',
				'user_email'   => 'e2ereserved@example.com',
				'user_pass'    => wp_generate_password(),
				'display_name' => 'Encoded Reserved',
				'role'         => 'author',
			)
		);
		remove_filter( 'pre_user_nicename', $set_nicename );
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		global $coauthors_plus;

		foreach ( array_keys( CAP_E2E_ENCODED_GUEST_AUTHORS ) as $slug ) {
			$guest_author = $coauthors_plus->guest_authors->get_guest_author_by( 'post_name', $slug );
			if ( $guest_author ) {
				$coauthors_plus->guest_authors->delete( $guest_author->ID );
			}
		}
	}
);
