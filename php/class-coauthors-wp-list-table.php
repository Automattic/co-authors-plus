<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Our class extends the WP_List_Table class, so we need to make sure that it's there

require_once ABSPATH . 'wp-admin/includes/screen.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

/**
 * List all the available Co-Authors within the system.
 */
class CoAuthors_WP_List_Table extends WP_List_Table {

	public $is_search     = false;
	public $filters       = array();
	public $active_filter = '';

	public function __construct() {
		if ( ! empty( $_REQUEST['s'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce is verified at the page level.
			$this->is_search = true;
		}

		parent::__construct(
			array(
				'plural'   => __( 'Co-Authors', 'co-authors-plus' ),
				'singular' => __( 'Co-Author', 'co-authors-plus' ),
			)
		);
	}
	/**
	 * Perform Co-Authors Query
	 */
	public function prepare_items() {
		global $coauthors_plus;

		$columns   = $this->get_columns();
		$hidden    = array();
		$sortable  = array(
			'display_name' => array( 'display_name', 'ASC' ),
			'first_name'   => array( 'first_name', 'ASC' ),
			'last_name'    => array( 'last_name', 'ASC' ),
		);
		$_sortable = apply_filters( 'coauthors_guest_author_sortable_columns', $this->get_sortable_columns() );

		foreach ( (array) $_sortable as $id => $data ) {
			if ( empty( $data ) ) {
				continue;
			}

			$data = (array) $data;
			if ( ! isset( $data[1] ) ) {
				$data[1] = false;
			}

			$sortable[ $id ] = $data;
		}

		$this->_column_headers = array( $columns, $hidden, $sortable );

		$paged    = ( isset( $_REQUEST['paged'] ) ) ? (int) $_REQUEST['paged'] : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Pagination parameter, nonce verified at page level.
		$per_page = 20;

		$args = array(
			'paged'          => $paged,
			'posts_per_page' => $per_page,
			'post_type'      => $coauthors_plus->guest_authors->post_type,
			'post_status'    => 'any',
			'orderby'        => 'title',
			'order'          => 'ASC',
		);

		$args = apply_filters( 'coauthors_guest_author_query_args', $args );

		$orderby = isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Sorting parameter, nonce verified at page level.
		switch ( $orderby ) {
			case 'display_name':
				$args['orderby'] = 'title';
				break;
			case 'first_name':
			case 'last_name':
				$args['orderby']  = 'meta_value';
				$args['meta_key'] = $coauthors_plus->guest_authors->get_post_meta_key( $orderby ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Sorting by a name field.
				break;
		}
		$order = isset( $_REQUEST['order'] ) ? strtoupper( sanitize_key( wp_unslash( $_REQUEST['order'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Sort direction, nonce verified at page level.
		if ( in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			$args['order'] = $order;
		}

		$this->filters = array(
			'show-all'               => __( 'Show all', 'co-authors-plus' ),
			'with-linked-account'    => __( 'With linked account', 'co-authors-plus' ),
			'without-linked-account' => __( 'Without linked account', 'co-authors-plus' ),
		);

		$filter = isset( $_REQUEST['filter'] ) ? sanitize_key( wp_unslash( $_REQUEST['filter'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filter parameter, nonce verified at page level.
		if ( array_key_exists( $filter, $this->filters ) ) {
			$this->active_filter = $filter;
		} else {
			$this->active_filter = 'show-all';
		}

		$key = $coauthors_plus->guest_authors->get_post_meta_key( 'linked_account' );
		switch ( $this->active_filter ) {
			case 'with-linked-account':
				$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filtering by linked account.
					array(
						'key'     => $key,
						'compare' => '!=',
						'value'   => '',
					),
				);
				break;
			case 'without-linked-account':
				$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filtering by linked account.
					'relation' => 'OR',
					array(
						'key'     => $key,
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => $key,
						'compare' => '=',
						'value'   => '',
					),
				);
				break;
		}

		if ( $this->is_search ) {
			add_filter( 'posts_where', array( $this, 'filter_query_for_search' ) );
		}

		$author_posts = new WP_Query( $args );
		$items        = array();
		foreach ( $author_posts->get_posts() as $author_post ) {
			$items[] = $coauthors_plus->guest_authors->get_guest_author_by( 'ID', $author_post->ID );
		}

		if ( $this->is_search ) {
			remove_filter( 'posts_where', array( $this, 'filter_query_for_search' ) );
		}

		$this->items = $items;

		$this->set_pagination_args(
			array(
				'total_items' => $author_posts->found_posts,
				'per_page'    => $per_page,
			)
		);
	}

	public function filter_query_for_search( $where ) {
		global $wpdb;
		if ( isset( $_REQUEST['s'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list table search.
			$var    = '%' . sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) . '%'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list table search.
			$where .= $wpdb->prepare( ' AND (post_title LIKE %s OR post_name LIKE %s )', $var, $var );
		}
		return $where;
	}

	/**
	 * Either there are no co-authors, or the search doesn't match any
	 */
	public function no_items() {
		esc_html_e( 'No matching co-authors were found.', 'co-authors-plus' );
	}

	/**
	 * Generate the columns of information to be displayed on our list table
	 */
	public function get_columns() {
		$columns = array(
			'display_name'   => __( 'Display Name', 'co-authors-plus' ),
			'first_name'     => __( 'First Name', 'co-authors-plus' ),
			'last_name'      => __( 'Last Name', 'co-authors-plus' ),
			'user_email'     => __( 'E-mail', 'co-authors-plus' ),
			'linked_account' => __( 'Linked Account', 'co-authors-plus' ),
			'posts'          => __( 'Posts', 'co-authors-plus' ),
		);

		$columns = apply_filters( 'coauthors_guest_author_manage_columns', $columns );
		return $columns;
	}

	/**
	 * Render a single row
	 */
	public function single_row( $item ) {
		static $alternate_class = '';
		$alternate_class        = ( '' === $alternate_class ? ' alternate' : '' );
		$row_class              = 'guest-author-static' . $alternate_class . '"';

		echo '<tr id="' . esc_attr( 'guest-author-' . $item->ID ) . '" class="' . esc_attr( $row_class ) . '">';
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	/**
	 * Render columns, some are overridden below
	 */
	public function column_default( $item, $column_name ) {

		switch ( $column_name ) {
			case 'first_name':
			case 'last_name':
				return esc_html( $item->$column_name );
			case 'user_email':
				return '<a href="' . esc_url( 'mailto:' . $item->user_email ) . '">' . esc_html( $item->user_email ) . '</a>';

			default:
				do_action( 'coauthors_guest_author_custom_columns', $column_name, $item->ID );
				break;
		}
	}

	/**
	 * Render display name, e.g. author name
	 */
	public function column_display_name( $item ): string {

		$item_edit_link   = get_edit_post_link( $item->ID );
		$args             = array(
			'action'   => 'delete',
			'id'       => $item->ID,
			'_wpnonce' => wp_create_nonce( 'guest-author-delete' ),
		);
		$item_delete_link = add_query_arg( array_map( 'rawurlencode', $args ), menu_page_url( 'view-guest-authors', false ) );
		$item_view_link   = get_author_posts_url( $item->ID, $item->user_nicename );

		$output = coauthors_get_avatar( $item );

		if ( current_user_can( 'edit_post', $item->ID ) ) {
			$output .= '<a href="' . esc_url( $item_edit_link ) . '">' . esc_html( $item->display_name ) . '</a>';
		} else {
			$output .= esc_html( $item->display_name );
		}

		$actions = array();
		if ( current_user_can( 'edit_post', $item->ID ) ) {
			$actions['edit'] = '<a href="' . esc_url( $item_edit_link ) . '">' . __( 'Edit', 'co-authors-plus' ) . '</a>';
		}
		if ( current_user_can( 'delete_post', $item->ID ) ) {
			$actions['delete'] = '<a href="' . esc_url( $item_delete_link ) . '">' . __( 'Delete', 'co-authors-plus' ) . '</a>';
		}
		$actions['view'] = '<a href="' . esc_url( $item_view_link ) . '">' . __( 'View Posts', 'co-authors-plus' ) . '</a>';
		$actions         = apply_filters( 'coauthors_guest_author_row_actions', $actions, $item );
		$output         .= $this->row_actions( $actions );

		return $output;
	}

	/**
	 * Render linked account
	 */
	public function column_linked_account( $item ): string {
		if ( $item->linked_account ) {
			$account = get_user_by( 'login', $item->linked_account );
			if ( $account ) {
				if ( current_user_can( 'edit_users' ) ) {
					return '<a href="' . esc_url( admin_url( 'user-edit.php?user_id=' . $account->ID ) ) . '">' . esc_html( $item->linked_account ) . '</a>';
				}
				return esc_html( $item->linked_account );
			}
		}
		return '';
	}

	/**
	 * Render the published post count column
	 */
	public function column_posts( $item ): string {
		global $coauthors_plus;
		$count = $coauthors_plus->get_guest_author_post_count( $item );

		return '<a href="' . esc_url( add_query_arg( 'author_name', rawurlencode( $item->user_login ), admin_url( 'edit.php' ) ) ) . '">' . $count . '</a>';
	}

	/**
	 * Allow users to filter the guest authors by various criteria
	 */
	public function extra_tablenav( $which ) {

		?><div class="alignleft actions">
		<?php
		if ( 'top' == $which ) {
			if ( ! empty( $this->filters ) ) {
				echo '<select name="filter">';
				foreach ( $this->filters as $key => $value ) {
					echo '<option value="' . esc_attr( $key ) . '" ' . selected( $this->active_filter, $key, false ) . '>' . esc_attr( $value ) . '</option>'; // phpcs:ignore
				}
				echo '</select>';
				submit_button( __( 'Filter', 'co-authors-plus' ), 'secondary', false, false );
			}
		}
		?>
		</div>
		<?php
	}

	public function display() {
		global $coauthors_plus;
		$this->search_box( $coauthors_plus->guest_authors->labels['search_items'], 'guest-authors' );
		parent::display();
	}
}
