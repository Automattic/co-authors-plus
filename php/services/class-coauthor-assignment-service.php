<?php
/**
 * Reads and writes which co-authors are assigned to a post.
 *
 * @package Automattic\CoAuthorsPlus
 */

declare( strict_types=1 );

namespace Automattic\CoAuthorsPlus\Services;

use CoAuthors\Prefix;
use CoAuthors_Plus;
use WP_Term;

/**
 * Reads and writes a post's co-author assignments.
 *
 * Every write path in the plugin — the classic metabox, both block editor
 * routes, bulk edit, user-deletion reassignment and the CLI — already funnels
 * into CoAuthors_Plus::add_coauthors(), so this wraps that rather than
 * reimplementing any of it.
 *
 * The reads deliberately do not use get_coauthors(), which falls back to the
 * post_author user when a post carries no author terms. That fallback is right
 * for display but wrong when rebuilding an assignment: it splices a user into
 * the list who was never assigned. This reads the taxonomy directly instead.
 */
class Coauthor_Assignment_Service {

	/**
	 * The plugin instance the assignments are read from and written through.
	 *
	 * @var CoAuthors_Plus
	 */
	private $coauthors_plus;

	/**
	 * Constructor.
	 *
	 * @param CoAuthors_Plus $coauthors_plus Plugin instance.
	 */
	public function __construct( CoAuthors_Plus $coauthors_plus ) {
		$this->coauthors_plus = $coauthors_plus;
	}

	/**
	 * Get a post's assigned co-authors, in byline order.
	 *
	 * Use these to check who is on a byline, not to write it back: a term slug
	 * isn't a nicename, so looking one up can find someone else. Mixing them
	 * with user_login values is the mistake this naming exists to prevent: the
	 * two differ whenever a login contains characters sanitize_title() rewrites.
	 *
	 * @param int $post_id Post ID.
	 * @return string[] user_nicename values, in byline order.
	 */
	public function nicenames_for_post( int $post_id ): array {
		return $this->nicenames_for_terms( $this->terms_for_post( $post_id ) );
	}

	/**
	 * Get a post's author terms, in byline order.
	 *
	 * @param int $post_id Post ID.
	 * @return WP_Term[]
	 */
	private function terms_for_post( int $post_id ): array {
		$terms = wp_get_object_terms(
			$post_id,
			$this->coauthors_plus->coauthor_taxonomy,
			array( 'orderby' => 'term_order' )
		);

		return is_wp_error( $terms ) ? array() : $terms;
	}

	/**
	 * Get the nicename of each term's co-author.
	 *
	 * @param WP_Term[] $terms Author terms.
	 * @return string[]
	 */
	private function nicenames_for_terms( array $terms ): array {
		$nicenames = array();

		foreach ( $terms as $term ) {
			$coauthor = $this->coauthors_plus->get_coauthor_by_term( $term );

			$nicenames[] = $coauthor ? $coauthor->user_nicename : Prefix::strip_slug_prefix( $term->slug );
		}

		return $nicenames;
	}

	/**
	 * Replace a post's co-authors with the given ordered list.
	 *
	 * @param int                   $post_id   Post ID.
	 * @param array<string|WP_Term> $coauthors user_nicename values, or author terms to keep, in the desired order.
	 * @return bool Whether the assignment succeeded.
	 */
	public function assign( int $post_id, array $coauthors ): bool {
		return $this->coauthors_plus->add_coauthors( $post_id, $coauthors, false );
	}

	/**
	 * Add a co-author to a post at a given byline position.
	 *
	 * Positions beyond the end of the current byline append. Re-adding a
	 * co-author already on the post is a no-op, which is what makes an import
	 * safe to run twice.
	 *
	 * Whether the byline changed is decided here rather than taken from
	 * add_coauthors(), whose return value does not mean what it appears to: it
	 * returns false when replacing a byline that resolves to no WordPress user,
	 * which is every byline made up only of guest authors without linked
	 * accounts, having written the terms perfectly well. A false is therefore
	 * ambiguous, so it is settled by re-reading the terms: if the co-author is
	 * now on the post the write landed, and if not it genuinely failed.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $nicename user_nicename to add.
	 * @param int    $position Zero-based byline position.
	 * @return bool Whether the byline was changed.
	 */
	public function add_at_position( int $post_id, string $nicename, int $position ): bool {
		$coauthors = $this->terms_for_post( $post_id );

		if ( in_array( $nicename, $this->nicenames_for_terms( $coauthors ), true ) ) {
			return false;
		}

		array_splice( $coauthors, min( $position, count( $coauthors ) ), 0, array( $nicename ) );

		if ( $this->assign( $post_id, $coauthors ) ) {
			return true;
		}

		return in_array( $nicename, $this->nicenames_for_post( $post_id ), true );
	}
}
