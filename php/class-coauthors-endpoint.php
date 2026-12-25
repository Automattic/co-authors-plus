<?php

namespace CoAuthors\API;

use WP_REST_Request;
use WP_REST_Response;
use WP_Post;

/**
 * Class Endpoint.
 */
class Endpoints {

	/**
	 * Namespace for our endpoints.
	 */
	const NS = 'coauthors/v1';

	/**
	 * Routes for various endpoints.
	 */
	const SEARCH_ROUTE          = 'search';
	const AUTHORS_ROUTE         = 'authors';
	const AUTHORS_BY_TERMS_ROUTE = 'authors-by-term-ids';
	const GUEST_AUTHORS_ROUTE   = 'guest-authors';

	/**
	 * Link to remove from REST response to manage core author visibility in
	 * admin.
	 */
	const SUPPORT_LINK = 'https://api.w.org/action-assign-author';

	/**
	 * Regex to capture the query in a request.
	 */
	const ENDPOINT_POST_ID_REGEX = '/(?P<post_id>[\d]+)';

	/**
	 * An instance of the Co_Authors_Plus class.
	 */
	public $coauthors;

	/**
	 * WP_REST_API constructor.
	 */
	public function __construct( $coauthors_instance ) {
		$this->coauthors = $coauthors_instance;
	}

	/**
	 * Register the REST API hooks.
	 *
	 * Called from the composition root after construction so that creating an
	 * instance has no global side effects.
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'add_endpoints' ) );
		add_action( 'wp_loaded', array( $this, 'modify_responses' ) );
	}

	/**
	 * Register endpoints.
	 */
	public function add_endpoints(): void {
		register_rest_route(
			static::NS,
			static::SEARCH_ROUTE,
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_coauthors_search_results' ),
					'permission_callback' => array( $this, 'can_edit_coauthors' ),
					'args'                => array(
						'q'                => array(
							'description' => __( 'Text to search.', 'co-authors-plus' ),
							'required'    => false,
							'type'        => 'string',
						),
						'existing_authors' => array(
							'description' => __( 'Names of existing co-authors to exclude from search results.', 'co-authors-plus' ),
							'type'        => 'string',
							'required'    => false,
						),
					),
				),
			)
		);

		register_rest_route(
			static::NS,
			static::AUTHORS_ROUTE . static::ENDPOINT_POST_ID_REGEX,
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_coauthors' ),
					'permission_callback' => array( $this, 'can_edit_post_coauthors' ),
					'args'                => array(
						'post_id' => array(
							'required'          => true,
							'type'              => 'number',
							'validate_callback' => array( $this, 'validate_numeric' ),
						),
					),
				),
			)
		);

		register_rest_route(
			static::NS,
			static::AUTHORS_BY_TERMS_ROUTE,
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_coauthors_by_term_ids' ),
					'permission_callback' => array( $this, 'can_edit_coauthors' ),
					'args'                => array(
						'ids' => array(
							'description' => __( 'Comma-separated list of taxonomy term IDs.', 'co-authors-plus' ),
							'required'    => true,
							'type'        => 'string',
						),
					),
				),
			)
		);

		register_rest_route(
			static::NS,
			static::AUTHORS_ROUTE . static::ENDPOINT_POST_ID_REGEX,
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'update_coauthors' ),
					'permission_callback' => array( $this, 'can_edit_post_coauthors' ),
					'args'                => array(
						'post_id'     => array(
							'required'          => true,
							'type'              => 'number',
							'validate_callback' => array( $this, 'validate_numeric' ),
						),
						'new_authors' => array(
							'description' => __( 'Names of co-authors to save.', 'co-authors-plus' ),
							'type'        => 'string',
							'required'    => false,
						),
					),
				),
			)
		);

		register_rest_route(
			static::NS,
			static::GUEST_AUTHORS_ROUTE,
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'create_guest_author' ),
					'permission_callback' => array( $this, 'can_edit_coauthors' ),
					'args'                => array(
						'display_name' => array(
							'description'       => __( 'Display name for the new guest author.', 'co-authors-plus' ),
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => static function ( $value ) {
								$value = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $value );

								return sanitize_text_field( $value );
							},
						),
						'user_email'   => array(
							'description'       => __( 'Optional email address for the new guest author.', 'co-authors-plus' ),
							'type'              => 'string',
							'required'          => false,
							'sanitize_callback' => 'sanitize_text_field',
							'validate_callback' => static function ( $value ) {
								$email = trim( (string) $value );
								if ( '' === $email ) {
									return true;
								}
								return is_email( $email );
							},
						),
						'user_login'   => array(
							'description'       => __( 'Optional login/slug. Derived from display_name when empty.', 'co-authors-plus' ),
							'type'              => 'string',
							'required'          => false,
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);
	}

	/**
	 * Search and return authors based on a text query.
	 *
	 * @param WP_REST_Request   $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_coauthors_search_results( $request ): WP_REST_Response {
		$response = array();

		$search  = strtolower( $request->get_param( 'q' ) );
		$ignorable = $request->get_param( 'existing_authors' ) ?? '';
		$ignore  = explode( ',', $ignorable );
		$authors = $this->coauthors->search_authors( $search, $ignore );

		if ( ! empty( $authors ) ) {
			foreach ( $authors as $author ) {
				$formatted = $this->_format_author_data( $author );
				if ( null !== $formatted ) {
					$response[] = $formatted;
				}
			}
		}

		return rest_ensure_response( $response );
	}

	/**
	 * Return a single author.
	 *
	 * @param WP_REST_Request   $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_coauthors( $request ): WP_REST_Response {
		$response = array();

		if ( ! $this->request_is_for_wp_block_post_type( $request ) && ! $this->is_pattern_sync_operation() ) {
			$this->_build_authors_response( $response, $request );
		}

		return rest_ensure_response( $response );
	}

	/**
	 * Update co-authors.
	 *
	 * @param WP_REST_Request   $request Request object.
	 * @return WP_REST_Response
	 */
	public function update_coauthors( $request ): WP_REST_Response {

		$response = array();

		if ( ! empty( $request->get_param( 'new_authors' ) ) ) {
			$coauthors = explode( ',', $request->get_param( 'new_authors' ) );

			// Replace all existing authors
			$this->coauthors->add_coauthors( $request->get_param( 'post_id' ), $coauthors );

			$this->_build_authors_response( $response, $request );
		}

		return rest_ensure_response( $response );
	}

	/**
	 * Create a new guest author.
	 *
	 * Thin REST wrapper around CoAuthors_Guest_Authors::create(). Derives
	 * user_login from display_name when not supplied. Returns the formatted
	 * author data on success, or the underlying WP_Error on failure so the
	 * block-editor modal can surface the message.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_guest_author( $request ) {
		if ( ! $this->coauthors->is_guest_authors_enabled() || ! isset( $this->coauthors->guest_authors ) ) {
			return new WP_Error(
				'guest-authors-disabled',
				__( 'Guest authors are disabled.', 'co-authors-plus' ),
				array( 'status' => 404 )
			);
		}

		$display_name = trim( (string) $request->get_param( 'display_name' ) );
		$user_email   = trim( (string) $request->get_param( 'user_email' ) );
		$user_login   = trim( (string) $request->get_param( 'user_login' ) );

		if ( '' === $user_login ) {
			$user_login = sanitize_user( sanitize_title( remove_accents( $display_name ) ) );
			if ( '' === $user_login ) {
				$user_login = 'guest-author';
			}
		}

		$args = array(
			'display_name' => $display_name,
			'user_login'   => $user_login,
		);

		if ( '' !== $user_email ) {
			$args['user_email'] = $user_email;
		}

		$post_id = $this->coauthors->guest_authors->create( $args );

		if ( is_wp_error( $post_id ) ) {
			return $this->map_create_error_status( $post_id );
		}

		$author = $this->coauthors->get_coauthor_by( 'ID', $post_id );

		if ( ! $author ) {
			return new WP_Error(
				'guest-author-not-loaded',
				__( 'Guest author was created but could not be loaded.', 'co-authors-plus' ),
				array( 'status' => 500 )
			);
		}

		$formatted = $this->_format_author_data( $author );

		if ( null === $formatted ) {
			return new WP_Error(
				'guest-author-format-failed',
				__( 'Guest author was created but could not be formatted.', 'co-authors-plus' ),
				array( 'status' => 500 )
			);
		}

		return rest_ensure_response( $formatted );
	}

	/**
	 * Map error codes from CoAuthors_Guest_Authors::create() to REST HTTP statuses.
	 *
	 * Without this, raw WP_Error returns would be served as HTTP 500 by the REST
	 * server, even for client errors like blank names or duplicate logins.
	 *
	 * @param WP_Error $error Error returned from create().
	 * @return WP_Error Error with 'status' data set where appropriate.
	 */
	private function map_create_error_status( \WP_Error $error ): \WP_Error {
		$code = $error->get_error_code();
		$status = 500;

		if ( 'field-required' === $code ) {
			$status = 400;
		} elseif ( 'duplicate-field' === $code ) {
			$status = 409;
		}

		if ( 500 !== $status ) {
			$error->add_data( array( 'status' => $status ), $code );
		}

		return $error;
	}

	/**
	 * Resolve taxonomy term IDs to rich co-author data.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_coauthors_by_term_ids( $request ): WP_REST_Response {
		$response = array();
		$ids      = array_map( 'absint', explode( ',', $request->get_param( 'ids' ) ) );

		foreach ( $ids as $term_id ) {
			$term = get_term( $term_id, $this->coauthors->coauthor_taxonomy );

			if ( ! $term || is_wp_error( $term ) ) {
				continue;
			}

			$author = $this->coauthors->get_coauthor_by_term( $term );

			if ( ! $author ) {
				continue;
			}

			$formatted = $this->_format_author_data( $author );
			if ( null !== $formatted ) {
				$response[] = $formatted;
			}
		}

		return rest_ensure_response( $response );
	}

	/**
	 * Validate input arguments.
	 *
	 * @param mixed $param Value to validate.
	 * @return bool
	 */
	public function validate_numeric( $param ): bool {
		return is_numeric( $param );
	}

	/**
	 * Permissions for the routes that are not about a specific post.
	 *
	 * The user must be able to set authors on at least one supported post type.
	 *
	 * @return bool
	 */
	public function can_edit_coauthors(): bool {
		foreach ( $this->coauthors->supported_post_types() as $post_type ) {
			if ( $this->coauthors->current_user_can_set_authors( $post_type ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Permissions for reading or updating the co-authors of a specific post.
	 *
	 * The user must be able to set authors on the post's type and edit the post in the request.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool
	 */
	public function can_edit_post_coauthors( WP_REST_Request $request ): bool {
		$post_id = (int) $request->get_param( 'post_id' );

		return current_user_can( 'edit_post', $post_id )
			&& $this->coauthors->current_user_can_set_authors( get_post_type( $post_id ) );
	}

	/**
	 * Helper function to consistently format the author data for
	 * the response.
	 *
	 * Returns null if a valid taxonomy term can't be resolved for the author.
	 * Callers should skip null entries: a coauthor row without a term id can't
	 * be persisted by the editor (wp_set_object_terms would silently drop it),
	 * so we exclude it from the response rather than feed the editor data it
	 * can't round-trip.
	 *
	 * This is a pure read: it never creates or refreshes the term. Description
	 * freshness is owned by the profile-update hook, so a description changed
	 * by any other means (a direct wp_update_term(), an import) stays as-is
	 * until the profile is next saved. The one caller that can legitimately
	 * see a term-less author backfills before formatting
	 * (see _build_authors_response()).
	 *
	 * @param object $author The result from co-authors methods.
	 * @return array|null
	 */
	public function _format_author_data( $author ): ?array {
		$term = $this->coauthors->get_author_term( $author );

		if ( ! $term ) {
			return null;
		}

		$user_type = isset( $author->type ) && 'guest-author' === $author->type ? 'guest-user' : 'wp-user';

		// Raw values: the REST layer can't know the consumer's output context
		// (HTML, attribute, JS string...), so escaping is the consumer's job.
		$data = array(
			'id'           => (string) $author->ID,
			'termId'       => (int) $term->term_id,
			'userNicename' => (string) $author->user_nicename,
			'login'        => (string) $author->user_login,
			'email'        => sanitize_email( $author->user_email ),
			'displayName'  => str_replace( '∣', '|', $author->display_name ),
			'avatar'       => sanitize_url( get_avatar_url( $author->ID, array( 'user_type' => $user_type ) ) ),
			'userType'     => (string) $author->type,
		);

		/**
		 * Filters the author data the block editor gets for search results and selected co-authors.
		 *
		 * Use it to add data, like a job title, that the
		 * `coAuthors.formatAuthorData.label` JS filter can show in the author
		 * option. You can also remove values, like the email address. The `id`,
		 * `termId` and `userNicename` keys can't be changed, because the editor
		 * needs them to save the co-authors.
		 *
		 * @since 4.2.0
		 *
		 * @param array  $data   Author data sent to the editor.
		 * @param object $author The author, a WP_User or guest author object.
		 */
		$filtered = apply_filters( 'coauthors_rest_author_data', $data, $author );

		if ( ! is_array( $filtered ) ) {
			return $data;
		}

		return array_merge(
			$filtered,
			array(
				'id'           => $data['id'],
				'termId'       => $data['termId'],
				'userNicename' => $data['userNicename'],
			)
		);
	}

	/**
	 * Get authors' data and add it to the response.
	 *
	 * @param array The response array.
	 * @param int   The post ID from the request.
	 */
	public function _build_authors_response( &$response, $request ): void {
		$authors = get_coauthors( $request->get_param( 'post_id' ) );

		if ( ! empty( $authors ) ) {
			foreach ( $authors as $author ) {
				// Self-heal the one term-less case that can reach this response:
				// the post_author fallback in get_coauthors() on a pre-CAP post.
				// The editor persists selections by term id, so without a term
				// the author would be omitted and silently dropped on the next
				// save. A one-time write per author; the formatter stays pure.
				// On the POST path terms already exist via add_coauthors(), so
				// this guard is a cached no-op there.
				if ( ! $this->coauthors->get_author_term( $author ) ) {
					$this->coauthors->update_author_term( $author );
				}

				$formatted = $this->_format_author_data( $author );
				if ( null !== $formatted ) {
					$response[] = $formatted;
				}
			}
		}
	}

	/**
	 * Check if the request is for a wp_block post type.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool
	 */
	private function request_is_for_wp_block_post_type( WP_REST_Request $request ): bool {
		return 'wp_block' === get_post_type( $request->get_param( 'post_id' ) );
	}

	/**
	 * Check if this is a pattern sync operation.
	 *
	 * @return bool
	 */
	private function is_pattern_sync_operation(): bool {
		$referer = wp_get_referer();
		if ( ! $referer ) {
			return false;
		}

		$query_string = wp_parse_url( $referer, PHP_URL_QUERY );
		if ( ! $query_string ) {
			return false;
		}

		parse_str( $query_string, $query_vars );
		return ! empty( $query_vars['post'] ) && 'wp_block' === get_post_type( $query_vars['post'] );
	}

	/**
	 * Add filters to REST endpoints for each post that
	 * supports co-authors.
	 */
	public function modify_responses(): void {

		$post_types = $this->coauthors->supported_post_types();

		if ( empty( $post_types ) || ! is_array( $post_types ) ) {
			return;
		}

		foreach ( $post_types as $post_type ) {
			add_filter(
				'rest_prepare_' . $post_type,
				array( $this, 'remove_author_link' ),
				10,
				3
			);
		}
	}

	/**
	 * Remove the link for wp:action-assign-author to remove the author
	 * select from the document sidebar.
	 *
	 * @see https://github.com/WordPress/gutenberg/pull/6630
	 *
	 * @param WP_REST_Response  $response Response object.
	 * @param WP_Post           $post     The current post object.
	 * @param WP_REST_Request   $request  Request object.
	 * @return WP_REST_Response
	 */
	public function remove_author_link( $response, $post, $request ): WP_REST_Response {
		if (
			! isset( $request['context'] )
			|| 'edit' !== $request['context']
		) {
			return $response;
		}

		require_once ABSPATH . '/wp-admin/includes/post.php';

		if ( ! \use_block_editor_for_post( $post ) ) {
			return $response;
		}

		$links = $response->get_links();

		if ( ! isset( $links[ static::SUPPORT_LINK ] ) ) {
			return $response;
		}

		$response->remove_link( static::SUPPORT_LINK );

		return $response;
	}
}
