<?php
/**
 * @package Automattic\CoAuthorsPlus
 */

use CoAuthors\Prefix;

class CoAuthors_Plus {

	// Name for the taxonomy we're using to store relationships
	// and the post type we're using to store guest authors
	public $coauthor_taxonomy = 'author';

	public $coreauthors_meta_box_name = 'authordiv';
	public $coauthors_meta_box_name   = 'coauthorsdiv';
	public $force_guest_authors       = false;

	public $_pages_whitelist = array( 'post.php', 'post-new.php', 'edit.php' );

	public $supported_post_types = array();

	public $ajax_search_fields = array( 'display_name', 'first_name', 'last_name', 'user_login', 'ID', 'user_email' );

	public $having_terms = '';

	public $to_be_filtered_caps = array();

	/**
	 * Whether co-authors have been processed via the REST API bridge
	 * for the current request. Prevents double-processing in save_post.
	 *
	 * @var bool
	 */
	private $rest_coauthors_processed = false;

	/**
	 * Whether we are currently inside a REST save bridge call.
	 * Used to fire deprecation notices for legacy filters.
	 *
	 * @var bool
	 */
	private $is_rest_save = false;

	/**
	 * Whether a REST API save is in flight for the current request.
	 *
	 * Set at rest_pre_insert_{post_type} (before the post is written) and reset
	 * at rest_after_insert_{post_type}. While true, coauthors_set_post_author_field()
	 * must not re-derive post_author from the existing author terms, because the
	 * REST flow updates those terms only after the post is written — at this point
	 * they still hold the previous order. The REST path sets post_author itself via
	 * set_post_author_for_rest_save(), so it needs no help here.
	 *
	 * @var bool
	 */
	private $processing_rest_save = false;

	/**
	 * Post a co-author may save as the post author, set once core has verified the save nonce.
	 *
	 * @var int
	 */
	private $coauthor_save_post_id = 0;

	/**
	 * Post type of the post being written, while wp_insert_post() runs.
	 *
	 * Core checks the author taxonomy's assign_terms cap for `tax_input` without
	 * saying which post the terms are for, so filter_assign_author_terms_cap()
	 * reads the post type from here. Set at wp_insert_post_data, cleared at wp_insert_post.
	 *
	 * @var string|null
	 */
	private $saving_post_type = null;

	/**
	 * Users being deleted from the network in this request, keyed by ID.
	 *
	 * @var array<int, true>
	 */
	private $network_deleted_user_ids = array();

	/**
	 * Sites each user was removed from without a reassignment in this request.
	 *
	 * @var array<int, int[]>
	 */
	private $sites_removed_from_without_reassign = array();

	/**
	 * @var CoAuthors_Guest_Authors
	 */
	public $guest_authors;

	/**
	 * Register the plugin's WordPress hooks.
	 *
	 * Called from the composition root after construction so that creating an
	 * instance has no global side effects.
	 */
	public function register_hooks(): void {

		add_action( 'init', array( $this, 'register_react_jsx_runtime_fallback' ), 0 );

		// Register our models
		add_action( 'init', array( $this, 'action_init' ) );
		add_action( 'init', array( $this, 'action_init_late' ), 100 );

		// Load admin_init function
		add_action( 'admin_init', array( $this, 'admin_init' ) );

		// Modify SQL queries to include guest authors
		add_filter( 'posts_where', array( $this, 'posts_where_filter' ), 10, 2 );
		add_filter( 'posts_join', array( $this, 'posts_join_filter' ), 10, 2 );
		add_filter( 'posts_groupby', array( $this, 'posts_groupby_filter' ), 10, 2 );

		// Action to set co-authors when a post is saved
		add_action( 'save_post', array( $this, 'coauthors_update_post' ), 10, 2 );
		// Filter to set the post_author field when wp_insert_post is called
		add_filter( 'wp_insert_post_data', array( $this, 'coauthors_set_post_author_field' ), 10, 2 );
		add_action( 'wp_insert_post', array( $this, 'clear_saving_post_type' ) );

		// Action to reassign posts when a guest author is deleted
		add_action( 'delete_user', array( $this, 'delete_user_action' ), 10, 2 );
		add_action( 'remove_user_from_blog', array( $this, 'remove_user_from_blog_action' ), 10, 3 );
		add_action( 'wpmu_delete_user', array( $this, 'action_wpmu_delete_user' ) );

		// Keep an existing co-author's search term (and its cache) in step when the user's profile changes.
		add_action( 'profile_update', array( $this, 'update_author_term_on_profile_update' ) );

		add_filter( 'get_usernumposts', array( $this, 'filter_count_user_posts' ), 10, 4 );

		// Action to set up co-author auto-suggest
		add_action( 'wp_ajax_coauthors_ajax_suggest', array( $this, 'ajax_suggest' ) );

		// Filter to allow co-authors to edit posts
		add_filter( 'map_meta_cap', array( $this, 'filter_map_meta_cap' ), 10, 4 );
		add_action( 'check_admin_referer', array( $this, 'allow_coauthor_save' ), 10, 2 );

		// Handle the custom co-author meta box
		add_action( 'add_meta_boxes', array( $this, 'add_coauthors_box' ) );
		add_action( 'add_meta_boxes', array( $this, 'remove_authors_box' ) );

		// Refresh the nonce after the user re-authenticates due to a wp_auth_check() to avoid failing check_admin_referrer()
		add_action( 'wp_refresh_nonces', array( $this, 'refresh_coauthors_nonce' ), 20 );

		// Removes the co-author dropdown from the post quick edit
		add_action( 'admin_head', array( $this, 'remove_quick_edit_authors_box' ) );

		// Restricts WordPress from blowing away term order on bulk edit
		add_filter( 'wp_get_object_terms', array( $this, 'filter_wp_get_object_terms' ), 10, 4 );

		// Make sure we've correctly set data on guest author pages
		add_action( 'posts_selection', array( $this, 'fix_author_page' ) ); // Use posts_selection since it's after WP_Query has built the request, and before it's queried any posts.
		add_action( 'the_post', array( $this, 'fix_author_page_for_main_query_post' ), 10, 2 );

		// Support for Edit Flow's calendar and story budget
		add_filter( 'ef_calendar_item_information_fields', array( $this, 'filter_ef_calendar_item_information_fields' ), 10, 2 );
		add_filter( 'ef_story_budget_term_column_value', array( $this, 'filter_ef_story_budget_term_column_value' ), 10, 3 );

		// Support Jetpack Open Graph Tags
		add_filter( 'jetpack_open_graph_tags', array( $this, 'filter_jetpack_open_graph_tags' ), 10, 2 );

		// Filter to send comment moderation notification e-mail to multiple co-authors
		add_filter( 'comment_moderation_recipients', 'cap_filter_comment_moderation_email_recipients', 10, 2 );

		// Support infinite scroll for Guest Authors on author pages
		add_filter( 'infinite_scroll_js_settings', array( $this, 'filter_infinite_scroll_js_settings' ), 10, 2 );

		// Delete Co-Author Cache on Post Save & Post Delete
		add_action( 'save_post', array( $this, 'clear_cache' ) );
		add_action( 'delete_post', array( $this, 'clear_cache' ) );
		add_action( 'set_object_terms', array( $this, 'clear_cache_on_terms_set' ), 10, 6 );
		add_action( 'deleted_term_relationships', array( $this, 'clear_cache_on_terms_removed' ), 10, 3 );

		// Filter to correct author on author archive page
		add_filter( 'get_the_archive_title', array( $this, 'filter_author_archive_title' ), 10, 3 );

		// Filter to display author image if exists instead of avatar
		add_filter( 'pre_get_avatar_data', array( $this, 'filter_pre_get_avatar_data_url' ), 10, 2 );

		// Block editor assets for the sidebar plugin.
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_sidebar_plugin_assets' ) );

		// The asset loaders skip a missing build/ silently, so say so instead.
		if ( ! file_exists( dirname( COAUTHORS_PLUS_FILE ) . '/build/index.asset.php' ) ) {
			add_action( 'admin_notices', array( $this, 'missing_build_notice' ) );
		}

		// REST API: Depending on user capabilities, hide author term description.
		add_action( 'rest_prepare_author', array( $this, 'conditionally_hide_author_term_description' ) );
		add_filter( 'rest_author_query', array( $this, 'filter_author_terms_orderby' ) );

		// XML-RPC: Apply the same rule to author terms.
		add_filter( 'xmlrpc_prepare_term', array( $this, 'conditionally_hide_xmlrpc_author_term_description' ) );
		add_action( 'xmlrpc_call', array( $this, 'filter_xmlrpc_author_terms_orderby' ) );

		// Add Co-Author select field to the Bulk Edit actions form.
		add_action( 'bulk_edit_custom_box', array( $this, '_action_bulk_edit_custom_box' ), 10, 2 );

		// Update Co-Authors when bulk editing posts.
		add_action( 'bulk_edit_posts', array( $this, 'action_bulk_edit_update_coauthors' ), 10, 2 );
	}

	/**
	 * Register the react-jsx-runtime script on WordPress versions without it.
	 *
	 * The built block editor scripts depend on this handle, which core registers
	 * from WordPress 6.6. A script with an unregistered dependency is never printed,
	 * so on older versions the Authors panel and the blocks would not load.
	 *
	 * Remove this once the plugin requires WordPress 6.6 or later.
	 */
	public function register_react_jsx_runtime_fallback(): void {
		if ( wp_script_is( 'react-jsx-runtime', 'registered' ) ) {
			return;
		}

		wp_register_script( 'react-jsx-runtime', false, array( 'react' ), COAUTHORS_PLUS_VERSION, true );
		wp_add_inline_script(
			'react-jsx-runtime',
			'window.ReactJSXRuntime = ( function ( React ) {
				function withKey( props, key ) {
					return undefined === key ? props : Object.assign( {}, props, { key: key } );
				}
				return {
					Fragment: React.Fragment,
					jsx: function ( type, props, key ) {
						return React.createElement( type, withKey( props, key ) );
					},
					jsxs: function ( type, props, key ) {
						return React.createElement.apply( null, [ type, withKey( props, key ) ].concat( props.children ) );
					},
				};
			}( window.React ) );'
		);
	}

	/**
	 * Register the taxonomy used to managing relationships,
	 * and the custom post type to store our author data
	 */
	public function action_init(): void {

		// Load the Guest Authors functionality if needed
		if ( $this->is_guest_authors_enabled() ) {
			require_once dirname( COAUTHORS_PLUS_FILE ) . '/php/class-coauthors-guest-authors.php';
			$this->guest_authors = new CoAuthors_Guest_Authors();
			$this->guest_authors->register_hooks();
			if ( apply_filters( 'coauthors_guest_authors_force', false ) ) {
				$this->force_guest_authors = true;
			}
		}

		// Maybe automatically apply our template tags
		if ( apply_filters( 'coauthors_auto_apply_template_tags', false ) ) {
			global $coauthors_plus_template_filters;
			$coauthors_plus_template_filters = new CoAuthors_Template_Filters();
			$coauthors_plus_template_filters->register_hooks();
		}

		$this->maybe_register_feed_filters();
	}

	/**
	 * Apply co-author bylines to feeds, unless a site opts out.
	 *
	 * Split out of self::action_init() so that the registration can be exercised on
	 * its own without re-running every other hook that method wires up.
	 *
	 * @return void
	 */
	public function maybe_register_feed_filters(): void {
		/**
		 * Filter whether co-author bylines are applied to feeds.
		 *
		 * Feed markup is generated by WordPress core rather than the theme, so unlike
		 * `coauthors_auto_apply_template_tags` this defaults to true. Return false to
		 * leave feed bylines resolving from `post_author`.
		 *
		 * @param bool $filter_feed_authors Whether to filter feed authors. Default true.
		 */
		if ( ! apply_filters( 'coauthors_filter_feed_authors', true ) ) {
			return;
		}

		global $coauthors_plus_feed_filters;
		$coauthors_plus_feed_filters = new CoAuthors_Feed_Filters();
		$coauthors_plus_feed_filters->register_hooks();
	}

	/**
	 * Determine if block editor sidebar integration should be loaded.
	 *
	 * @param WP_Post|int|null $post Post ID or object, null to use global.
	 * @return bool
	 */
	public function is_block_editor( $post = null ): bool {
		// get_current_screen() is only available after the screen is set up.
		// Guard against contexts where it has not been loaded yet (e.g. REST saves,
		// or save_post firing during plugins_loaded). The function may exist but
		// still return null if called before the screen is initialised.
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen ) {
			return false;
		}

		// Pre-5.0 compatibility
		if ( method_exists( $screen, 'is_block_editor' ) ) {
			return $screen->is_block_editor();
		}

		return false;
	}

	/**
	 * When filter is set to enable block editor integration, enqueue assets
	 * for posts and users where Co Authors is enabled
	 */
	public function enqueue_sidebar_plugin_assets(): void {
		$post_type = $this->get_current_post_type();
		if ( $this->is_post_type_enabled( $post_type ) && $this->current_user_can_set_authors( $post_type ) ) {
			$asset_file = dirname( COAUTHORS_PLUS_FILE ) . '/build/index.asset.php';

			if ( ! file_exists( $asset_file ) ) {
				return;
			}

			$asset = require $asset_file;

			// Add wp-editor dependency for PluginDocumentSettingPanel (accessed via global wp object for WP 6.4+ compatibility).
			$dependencies = array_merge( $asset['dependencies'], array( 'wp-editor' ) );

			wp_register_script(
				'coauthors-sidebar-js',
				plugins_url( 'build/index.js', COAUTHORS_PLUS_FILE ),
				$dependencies,
				$asset['version'],
				true
			);

			wp_register_style(
				'coauthors-sidebar-css',
				plugins_url( 'build/style-index.css', COAUTHORS_PLUS_FILE ),
				'',
				$asset['version']
			);

			wp_set_script_translations(
				'coauthors-sidebar-js',
				'co-authors-plus',
				dirname( COAUTHORS_PLUS_FILE ) . '/languages'
			);

			wp_enqueue_script( 'coauthors-sidebar-js' );
			wp_enqueue_style( 'coauthors-sidebar-css' );
		}
	}

	/**
	 * Tell administrators that the build directory is missing.
	 *
	 * Without build/, the blocks aren't registered and the block editor's Authors
	 * panel doesn't load, and nothing says why. The Packagist package and Git
	 * checkouts don't include build/.
	 *
	 * @since 4.2.0
	 */
	public function missing_build_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$message = sprintf(
			/* translators: %s: URL of the "Installing with Composer" documentation. */
			__( 'Co-Authors Plus is missing its build directory, so its blocks and the block editor\'s Authors panel will not work. Install the WordPress.org release, or see <a href="%s">Installing with Composer</a>.', 'co-authors-plus' ),
			esc_url( 'https://github.com/Automattic/co-authors-plus/blob/main/docs/upgrading-to-4.0.md#installing-with-composer' )
		);

		echo '<div class="notice notice-error"><p>' . wp_kses( $message, array( 'a' => array( 'href' => array() ) ) ) . '</p></div>';
	}

	/**
	 * Register the 'author' taxonomy and add post type support
	 */
	public function action_init_late(): void {

		// Register new taxonomy so that we can store all the relationships.
		$args = array(
			'hierarchical' => false,
			'labels'       => array(
				'name'      => __( 'Authors', 'co-authors-plus' ),
				'all_items' => __( 'All Authors', 'co-authors-plus' ),
			),
			'query_var'    => false,
			'rewrite'      => false,
			'public'       => false,

			/*
			 * 'sort' and the 'term_order' args are what make byline order work, so
			 * do not drop them. 'sort' => true makes wp_set_object_terms() write
			 * wp_term_relationships.term_order in the order the slugs are passed,
			 * and 'args' forces every wp_get_object_terms() call for this taxonomy
			 * to read back in that order. Without the pair, bylines come back in an
			 * arbitrary order. See AddCoauthorsTest for the round-trip coverage.
			 */
			'sort'                  => true,
			'args'                  => array( 'orderby' => 'term_order' ),
			'show_ui'               => false,
			'show_in_rest'          => true,
			'rest_base'             => 'coauthors',
			'rest_controller_class' => \CoAuthors\API\Endpoints\Author_Terms_Controller::class,
		);

		// Core checks this cap before writing terms from REST `coauthors` or `tax_input`.
		// filter_assign_author_terms_cap() grants it only to users who can set authors.
		// A term's slug decides who its bylines resolve to, so only the plugin writes
		// terms (through wp_insert_term() and wp_update_term(), which check no caps).
		// Without this, core falls back to `manage_categories` for its term screens,
		// admin-ajax, XML-RPC and REST routes.
		$args['capabilities'] = array(
			'manage_terms' => 'do_not_allow',
			'edit_terms'   => 'do_not_allow',
			'delete_terms' => 'do_not_allow',
			'assign_terms' => 'coauthors_assign_author_terms',
		);

		// If we use the nasty SQL query, we need our custom callback. Otherwise, we still need to flush cache.
		if ( apply_filters( 'coauthors_plus_should_query_post_author', true ) ) {
			$args['update_count_callback'] = array( $this, '_update_users_posts_count' );
		} else {
			add_action( 'edited_term_taxonomy', array( $this, 'action_edited_term_taxonomy_flush_cache' ), 10, 2 );
		}

		register_taxonomy( $this->coauthor_taxonomy, $this->supported_post_types(), $args );
		add_filter( 'map_meta_cap', array( $this, 'filter_assign_author_terms_cap' ), 10, 3 );

		// Bridge REST API saves to add_coauthors() for post_author sync and legacy filter compatibility.
		foreach ( $this->supported_post_types() as $post_type ) {
			add_filter( "rest_pre_insert_{$post_type}", array( $this, 'set_post_author_for_rest_save' ), 10, 2 );
			add_action( "rest_after_insert_{$post_type}", array( $this, 'sync_coauthors_on_rest_save' ), 10, 2 );
		}
	}

	/**
	 * Initialize the plugin for the admin
	 */
	public function admin_init(): void {
		global $pagenow;

		// Add the main JS script and CSS file
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		// Add necessary JS variables
		add_action( 'admin_head', array( $this, 'js_vars' ) );

		// Hooks to add additional co-authors to 'authors' column to edit page
		add_filter( 'manage_posts_columns', array( $this, '_filter_manage_posts_columns' ) );
		add_filter( 'manage_pages_columns', array( $this, '_filter_manage_posts_columns' ) );
		add_action( 'manage_posts_custom_column', array( $this, '_filter_manage_posts_custom_column' ), 10, 2 );
		add_action( 'manage_pages_custom_column', array( $this, '_filter_manage_posts_custom_column' ), 10, 2 );

		// Add quick-edit co-author select field
		add_action( 'quick_edit_custom_box', array( $this, '_action_quick_edit_custom_box' ), 10, 2 );

		// Hooks to modify the published post count and surface the linked guest author on the Users WP List Table.
		add_filter( 'manage_users_columns', array( $this, '_filter_manage_users_columns' ) );
		add_filter( 'manage_users_custom_column', array( $this, '_filter_manage_users_custom_column' ), 10, 3 );

		// Apply some targeted filters
		add_action( 'load-edit.php', array( $this, 'load_edit' ) );
		add_action( 'load-users.php', array( $this, 'load_users_screen' ) );
	}

	/**
	 * Get the list of supported post types.
	 *
	 * By default, this is the built-in and custom post types that have authors.
	 *
	 * @since 3.6.0
	 *
	 * @return array Supported post types.
	 */
	public function supported_post_types(): array {
		if ( ! empty( $this->supported_post_types ) ) {
			return $this->supported_post_types;
		}

		$post_types = array_values( get_post_types() );

		$excluded_built_in = array(
			'revision',
			'attachment',
			'customize_changeset',
			'wp_template',
			'wp_template_part',
			// Synced patterns gained 'author' support in WordPress 7.2 (core ticket #66307), but bylines do not apply to them.
			'wp_block',
		);

		foreach ( $post_types as $key => $name ) {
			if ( ! post_type_supports( $name, 'author' ) || in_array( $name, $excluded_built_in, true ) ) {
				unset( $post_types[ $key ] );
			}
		}

		/**
		 * Filter the list of supported post types.
		 *
		 * @param array $post_types Post types.
		 */
		$supported_post_types = (array) apply_filters( 'coauthors_supported_post_types', $post_types );

		// Only memoise once every post type has had a chance to register. The first
		// call can arrive before `init` — a capability check during bootstrap (e.g.
		// kses_init() on set_current_user calling current_user_can()) used to reach this
		// method via filter_user_has_cap() → get_to_be_filtered_caps(). Caching then
		// would freeze a list containing only the built-in post types, permanently
		// excluding every custom post type registered on `init` and hiding the
		// Authors box on those screens. Compute fresh until `wp_loaded` (which fires
		// after `init`), by which point the list is stable, then memoise it for the
		// admin and REST requests where this method is called many times per request.
		if ( did_action( 'wp_loaded' ) ) {
			$this->supported_post_types = $supported_post_types;
		}

		return $supported_post_types;
	}

	/**
	 * Check whether the guest authors functionality is enabled or not
	 * Guest authors can be disabled entirely with:
	 *     add_filter( 'coauthors_guest_authors_enabled', '__return_false' )
	 *
	 * @since 3.0
	 *
	 * @return bool
	 */
	public function is_guest_authors_enabled(): bool {
		return apply_filters( 'coauthors_guest_authors_enabled', true );
	}

	/**
	 * Get a guest author object by a specific type of key
	 *
	 * @param string $key Key to search by (slug,email)
	 * @param string|int $value Value to search for
	 * @return object|false The co-author on success, false on failure
	 */
	public function get_coauthor_by( $key, $value, $force = false ) {

		// Request data can be an array, e.g. ?user_nicename[]=x, and the lookups below need a string.
		if ( ! is_scalar( $value ) ) {
			return false;
		}

		// If Guest Authors are enabled, prioritize those profiles
		if ( $this->is_guest_authors_enabled() && isset( $this->guest_authors ) ) {
			$guest_author = $this->guest_authors->get_guest_author_by( $key, $value, $force );
			if ( is_object( $guest_author ) ) {
				if ( isset( $guest_author->linked_account ) ) {
					$user = $this->get_user_by( 'login', $guest_author->linked_account );

					if ( null !== $user ) {
						$guest_author->wp_user = $user;
					}
				}

				return $guest_author;
			} else {
				// Guest Author was not found, so let's see if we are searching for a WP_User.
				$user = $this->get_user_by( $key, $value );

				if ( null === $user ) {
					return false;
				}

				// At this point we have a valid $user.
				$user->type = 'wpuser';

				$guest_author = $this->guest_authors->get_guest_author_by( 'linked_account', $user->user_login );
				if ( is_object( $guest_author ) ) {
					$guest_author->wp_user = $user;
					$user                  = $guest_author;
				}

				return $user;
			}
		} else {
			$user = $this->get_user_by( $key, $value );

			if ( null === $user ) {
				return false;
			}

			$user->type = 'wpuser';

			return $user;
		}
	}

	/**
	 * Searches for authors by way of the WP_User table using a specific list of data points. If login or slug
	 * are provided as search parameters, this function will remove `cap-` from the search value, if present.
	 *
	 * @param string $key Key to search by, i.e. 'id', 'login', 'user_login', 'email', 'user_email', 'user_nicename'.
	 * @param string $value Value to search for.
	 *
	 * @return WP_User|null
	 */
	protected function get_user_by( $key, $value ) {
		$acceptable_keys = [
			'id'            => 'id',
			'login'         => 'login',
			'user_login'    => 'login',
			'email'         => 'email',
			'user_email'    => 'email',
			'user_nicename' => 'slug',
		];

		if ( ! array_key_exists( $key, $acceptable_keys ) ) {
			return null;
		}

		$key = $acceptable_keys[ $key ];

		$user = get_user_by( $key, $value );

		if ( ! $user && ( 'login' === $key || 'slug' === $key ) ) {
			// Re-try lookup without prefixed value if no results found.
			$value = preg_replace( '#^cap\-#', '', $value );
			$user  = get_user_by( $key, $value );
		}

		if ( ! $user && 'slug' === $key ) {
			$user = $this->get_user_by_author_term_name( $value );
		}

		if ( false === $user ) {
			return null;
		}

		return $user;
	}

	/**
	 * Find a WP user through the name of their author term.
	 *
	 * The term slug is a sanitize_title() copy of the user_nicename, so a
	 * nicename that sanitize_title() changes (e.g. "john doe" from a direct
	 * DB write or the pre_user_nicename filter) can't be found by slug. The
	 * term name holds the user_login, so use that instead.
	 *
	 * @since 4.2.1
	 * @see https://github.com/Automattic/co-authors-plus/issues/142
	 *
	 * @param string $slug Unprefixed author term slug.
	 * @return WP_User|false
	 */
	private function get_user_by_author_term_name( string $slug ) {
		if ( sanitize_title( $slug ) !== $slug ) {
			return false;
		}

		$term = get_term_by( 'slug', Prefix::prefix_slug( $slug ), $this->coauthor_taxonomy );
		if ( ! $term ) {
			$term = get_term_by( 'slug', $slug, $this->coauthor_taxonomy );
		}
		if ( ! $term ) {
			return false;
		}

		$user = get_user_by( 'login', $term->name );

		// The login could belong to someone else, so the nicename must match too.
		if ( ! $user || sanitize_title( $user->user_nicename ) !== $slug ) {
			return false;
		}

		return $user;
	}

	/**
	 * Whether Co-Authors Plus is enabled for this post type.
	 * Must be called after init
	 *
	 * @since 3.0
	 *
	 * @param string $post_type The name of the post type we're considering
	 * @return bool Whether co-authors are enabled for the post type.
	 */
	public function is_post_type_enabled( $post_type = null ): bool {

		if ( ! $post_type ) {
			$post_type = $this->get_current_post_type();
		}

		return in_array( $post_type, $this->supported_post_types() );
	}

	/**
	 * Get the post type of the current post, or of the current admin screen.
	 *
	 * @return string Post type, or an empty string when there is none.
	 */
	private function get_current_post_type(): string {
		$post_type = get_post_type();
		// get_current_screen() is only available once the admin screen is initialised.
		// Bail out of the screen look-up when the function does not exist yet — e.g.
		// when save_post fires during plugins_loaded from a third-party plugin, or
		// during a REST / WP-CLI request where the admin screen is never set up.
		if ( ! $post_type && is_admin() && function_exists( 'get_current_screen' ) ) {
			$screen    = get_current_screen();
			$post_type = $screen ? $screen->post_type : '';
		}

		return (string) $post_type;
	}

	/**
	 * Removes the standard WordPress 'Author' box.
	 * We don't need it because the Co-Authors Plus one is way cooler.
	 */
	public function remove_authors_box(): void {

		if ( $this->is_post_type_enabled() ) {
			remove_meta_box( $this->coreauthors_meta_box_name, get_post_type(), 'normal' );
		}
	}

	/**
	 * Adds a custom 'Authors' box
	 */
	public function add_coauthors_box(): void {
		$post_type = $this->get_current_post_type();
		if ( $this->is_post_type_enabled( $post_type ) && $this->current_user_can_set_authors( $post_type ) ) {
			if ( false === $this->is_block_editor() ) {
				add_meta_box( $this->coauthors_meta_box_name, apply_filters( 'coauthors_meta_box_title', __( 'Authors', 'co-authors-plus' ) ), array( $this, 'coauthors_meta_box' ), get_post_type(), apply_filters( 'coauthors_meta_box_context', 'side' ), apply_filters( 'coauthors_meta_box_priority', 'high' ) );
			}
		}
	}

	/**
	 * Callback for adding the custom 'Authors' box
	 */
	public function coauthors_meta_box( $post ): void {
		global $post, $coauthors_plus, $current_screen;

		$post_id = $post->ID;

		$default_user = apply_filters( 'coauthors_default_author', wp_get_current_user() );

		// @daniel, $post_id and $post->post_author are always set when a new post is created due to auto draft,
		// and the else case below was always able to properly assign users based on wp_posts.post_author,
		// but that's not possible with force_guest_authors = true.
		if ( ! $post_id || ( ! $post->post_author && ! $coauthors_plus->force_guest_authors ) || ( 'post' === $current_screen->base && 'add' === $current_screen->action ) ) {
			$coauthors = array();
			// If guest authors is enabled, try to find a guest author attached to this user ID
			if ( $this->is_guest_authors_enabled() ) {
				$coauthor = $coauthors_plus->guest_authors->get_guest_author_by( 'linked_account', $default_user->user_login );
				if ( $coauthor ) {
					$coauthors[] = $coauthor;
				}
			}
			// If the above block was skipped, or if it failed to find a guest author, use the current
			// logged-in user, so long as force_guest_authors is false. If force_guest_authors = true, we are
			// OK with having an empty authoring box.
			if ( ! $coauthors_plus->force_guest_authors && empty( $coauthors ) ) {
				if ( is_array( $default_user ) ) {
					$coauthors = $default_user;
				} else {
					$coauthors[] = $default_user;
				}
			}
		} else {
			$coauthors = get_coauthors();
		}

		$count = 0;
		if ( ! empty( $coauthors ) ) :
			?>
			<div id="coauthors-readonly" class="hide-if-js">
				<ul>
				<?php
				foreach ( $coauthors as $coauthor ) :
					$count++;
					$user_type = 'guest-user';
					if ( $coauthor instanceof WP_User ) {
						$user_type = 'wp-user';
					}
					$avatar_url = get_avatar_url( $coauthor->ID, array( 'user_type' => $user_type ) );
					?>
					<li>
						<?php echo get_avatar( $coauthor->ID, 96, '', '', array( 'user_type' => $user_type ) ); ?>
						<span id="<?php echo esc_attr( 'coauthor-readonly-' . $count ); ?>" class="coauthor-tag">
							<input type="text" name="coauthorsinput[]" readonly="readonly" value="<?php echo esc_attr( $coauthor->display_name ); ?>" />
							<input type="text" name="coauthors[]" value="<?php echo esc_attr( rawurldecode( $coauthor->user_nicename ) ); ?>" />
							<input type="text" name="coauthorsemails[]" value="<?php echo esc_attr( $coauthor->user_email ); ?>" />
							<input type="text" name="coauthorsnicenames[]" value="<?php echo esc_attr( $coauthor->user_nicename ); ?>" />
							<input type="hidden" name="coauthorsavatars[]" value="<?php echo esc_url( $avatar_url ); ?>" />
						</span>
					</li>
					<?php
				endforeach;
				?>
				</ul>
				<div class="clear"></div>
				<p><?php echo wp_kses( __( '<strong>Note:</strong> To edit post authors, please enable JavaScript or use a JavaScript-capable browser', 'co-authors-plus' ), array( 'strong' => array() ) ); ?></p>
			</div>
			<?php
		endif;
		?>

		<div id="coauthors-edit" class="hide-if-no-js">
			<p><?php echo wp_kses( __( 'Click on an author to change them. Drag to change their order. Click on <strong>Remove</strong> to remove them.', 'co-authors-plus' ), array( 'strong' => array() ) ); ?></p>
		</div>

		<?php wp_nonce_field( 'coauthors-edit', 'coauthors-nonce' ); ?>

		<?php
	}

	/**
	 * Filters the Heartbeat response to refresh the coauthors-nonce
	 */
	public function refresh_coauthors_nonce( $response ): array {
		$response['wp-refresh-post-nonces']['replace']['coauthors-nonce']  = wp_create_nonce( 'coauthors-edit' );

		return $response;
	}

	/**
	 * Removes the default 'author' dropdown from quick edit.
	 */
	public function remove_quick_edit_authors_box(): void {
		global $pagenow;

		if ( 'edit.php' === $pagenow && $this->is_post_type_enabled() ) {
			/*
			 * The author dropdown isn't displayed if wp_dropdown_users( $args ) returns an empty string.
			 * It will return an empty string if the user query returns an empty array.
			 * We can force it return an empty array by changing $args to include only the user ID 0 which doesn't exist.
			 * We can target the $args specific to Quick Edit using the filter quick_edit_dropdown_authors_args.
			 * See https://github.com/Automattic/Co-Authors-Plus/issues/1033.
			 */
			add_filter(
				'quick_edit_dropdown_authors_args',
				static fn() => [ 'include' => [ 0 ] ]
			);
		}
	}

	/**
	 * Add co-authors to 'authors' column on edit pages
	 *
	 * @param array $post_columns
	 */
	public function _filter_manage_posts_columns( $posts_columns ) {

		$new_columns = array();
		if ( ! $this->is_post_type_enabled() ) {
			return $posts_columns;
		}

		foreach ( $posts_columns as $key => $value ) {
			$new_columns[ $key ] = $value;
			if ( 'title' === $key ) {
				$new_columns['coauthors'] = __( 'Authors', 'co-authors-plus' );
			}

			if ( $this->coauthor_taxonomy === $key ) {
				unset( $new_columns[ $key ] );
			}
		}
		return $new_columns;
	}

	/**
	 * Insert co-authors into post rows on Edit Page
	 *
	 * @param string $column_name The name of the column in the list table.
	 * @param int    $post_id     The ID of the current post in the list table.
	 */
	public function _filter_manage_posts_custom_column( $column_name, $post_id ): void {
		if ( 'coauthors' === $column_name ) {
			$authors   = get_coauthors( $post_id );
			$post_type = get_post_type( $post_id );

			// Only quick edit reads the email and login, and only users who can set authors get it.
			$can_set_authors = $this->current_user_can_set_authors( $post_type );

			$count = 1;
			foreach ( $authors as $author ) :
				$args = array(
					'author_name' => $author->user_nicename,
				);
				if ( 'post' !== $post_type ) {
					$args['post_type'] = $post_type;
				}
				$author_filter_url = add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'edit.php' ) );
				$user_type         = $author instanceof WP_User ? 'wp-user' : 'guest-user';
				?>
				<a href="<?php echo esc_url( $author_filter_url ); ?>"
				data-user_nicename="<?php echo esc_attr( $author->user_nicename ); ?>"
				<?php if ( $can_set_authors ) : ?>
				data-user_email="<?php echo esc_attr( $author->user_email ); ?>"
				data-user_login="<?php echo esc_attr( $author->user_login ); ?>"
				<?php endif; ?>
				data-display_name="<?php echo esc_attr( $author->display_name ); ?>"
				data-avatar="<?php echo esc_attr( get_avatar_url( $author->ID, array( 'user_type' => $user_type ) ) ); ?>"
				><?php echo esc_html( $author->display_name ); ?></a><?php echo ( $count < count( $authors ) ) ? ',' : ''; ?>
				<?php
				$count++;
			endforeach;
		}
	}

	/**
	 * Create custom columns in the Users table:
	 *
	 * - A column listing the linked guest author, when one is set.
	 * - A custom post count column to replace the inaccurate default.
	 *
	 * @since 2.6.1
	 * @since 4.1.0 Added column to display the linked guest author.
	 *
	 * @param array $columns An array of column name => label.
	 */
	public function _filter_manage_users_columns( $columns ): array {

		$new_columns = array();
		// Unset the default post count column and add our own while retaining the order of the columns.
		foreach ( $columns as $column_name => $column_title ) {
			if ( 'posts' === $column_name ) {
				$new_columns['coauthors_linked_author'] = __( 'Linked Guest Author', 'co-authors-plus' );
				$new_columns['coauthors_post_count']    = __( 'Posts', 'co-authors-plus' );
			} else {
				$new_columns[ $column_name ] = $column_title;
			}
		}
		return $new_columns;
	}

	/**
	 * Render the custom Users table columns:
	 *
	 * - `coauthors_post_count` shows an accurate count of published posts for the user.
	 * - `coauthors_linked_author` shows the linked guest author's name, linking to its edit screen.
	 *
	 * @since 2.6.1
	 * @since 4.1.0 Added column to display the linked guest author.
	 *
	 * @param string $value       Custom column output. Default empty.
	 * @param string $column_name Column name.
	 * @param int    $user_id     ID of the currently-listed user.
	 */
	public function _filter_manage_users_custom_column( $value, $column_name, $user_id ) {
		if ( 'coauthors_post_count' === $column_name ) {
			return $value . $this->render_users_post_count_column( $user_id );
		}

		if ( 'coauthors_linked_author' === $column_name ) {
			return $value . $this->render_users_linked_author_column( $user_id );
		}

		return $value;
	}

	/**
	 * Render the post count column for a user, linking to their filtered posts view.
	 *
	 * @param int $user_id ID of the currently-listed user.
	 */
	private function render_users_post_count_column( $user_id ): string {
		// We filter count_user_posts() so it provides an accurate number.
		$numposts = count_user_posts( $user_id ); // phpcs:ignore
		if ( $numposts <= 0 ) {
			return '0';
		}

		$user = get_user_by( 'id', $user_id );

		return sprintf(
			'<a href="edit.php?author_name=%1$s" title="%2$s" class="edit">%3$d</a>',
			esc_attr( $user->user_nicename ),
			esc_attr__( 'View posts by this author', 'co-authors-plus' ),
			absint( $numposts )
		);
	}

	/**
	 * Render the linked guest author column for a user, linking to the guest author's edit screen.
	 *
	 * @param int $user_id ID of the currently-listed user.
	 */
	private function render_users_linked_author_column( $user_id ): string {
		// Not get_coauthor_by( 'id' ): it checks guest author post IDs first, and this is a user ID.
		$user        = get_userdata( $user_id );
		$author_info = $user ? $this->get_coauthor_by( 'linked_account', $user->user_login ) : false;
		if ( ! $author_info ) {
			return '';
		}

		return sprintf(
			'<a href="post.php?post=%1$d&action=edit" title="%2$s" class="edit">%3$s</a>',
			absint( $author_info->ID ),
			esc_attr__( 'Edit Guest Author', 'co-authors-plus' ),
			esc_html( $author_info->display_name )
		);
	}

	/**
	 * Quick Edit co-authors box.
	 */
	public function _action_quick_edit_custom_box( $column_name, $post_type ): void {
		if ( 'coauthors' !== $column_name || ! $this->is_post_type_enabled( $post_type ) || ! $this->current_user_can_set_authors( $post_type ) ) {
			return;
		}
		?>
		<label class="inline-edit-group inline-edit-coauthors">
			<span class="title"><?php esc_html_e( 'Authors', 'co-authors-plus' ); ?></span>
			<div id="coauthors-edit" class="hide-if-no-js">
				<p><?php echo wp_kses( __( 'Click on an author to change them. Drag to change their order. Click on <strong>Remove</strong> to remove them.', 'co-authors-plus' ), array( 'strong' => array() ) ); ?></p>
			</div>
			<?php wp_nonce_field( 'coauthors-edit', 'coauthors-nonce' ); ?>
		</label>
		<?php
	}

	/**
	 * When we update the terms at all, we should update the published post count for each user
	 */
	public function _update_users_posts_count( $tt_ids, $taxonomy ): void {
		global $wpdb;

		$tt_ids   = implode( ', ', array_map( 'intval', $tt_ids ) );
		$term_ids = $wpdb->get_results( "SELECT term_id FROM $wpdb->term_taxonomy WHERE term_taxonomy_id IN ($tt_ids)" ); // phpcs:ignore

		foreach ( (array) $term_ids as $term_id_result ) {
			$term = get_term_by( 'id', $term_id_result->term_id, $this->coauthor_taxonomy );
			$this->update_author_term_post_count( $term );
		}
		$tt_ids = explode( ', ', $tt_ids );
		clean_term_cache( $tt_ids, '', false );

	}

	/**
	 * If we're forcing Co-Authors Plus to just do taxonomy queries, we still
	 * need to flush our special cache after a taxonomy term has been updated
	 *
	 * @since 3.1
	 */
	public function action_edited_term_taxonomy_flush_cache( $tt_id, $taxonomy ) {
		global $wpdb;

		if ( $this->coauthor_taxonomy != $taxonomy ) {
			return;
		}

		$term_id = $wpdb->get_results( $wpdb->prepare( "SELECT term_id FROM $wpdb->term_taxonomy WHERE term_taxonomy_id = %d ", $tt_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Single term lookup for post count update, result changes frequently.

		$term     = get_term_by( 'id', $term_id[0]->term_id, $taxonomy );
		$coauthor = $this->get_coauthor_by_term( $term );
		if ( ! $coauthor ) {
			return new WP_Error( 'missing-coauthor', __( 'No co-author exists for that term', 'co-authors-plus' ) );
		}

		wp_cache_delete( 'author-term-' . $coauthor->user_nicename, 'co-authors-plus' );
	}

	/**
	 * Update the post count associated with an author term
	 *
	 * @since 3.0
	 *
	 * @param object $term The co-author term
	 */
	public function update_author_term_post_count( $term ) {
		global $wpdb;

		$coauthor = $this->get_coauthor_by_term( $term );
		if ( ! $coauthor ) {
			return new WP_Error( 'missing-coauthor', __( 'No co-author exists for that term', 'co-authors-plus' ) );
		}

		$query = "SELECT COUNT({$wpdb->posts}.ID) FROM {$wpdb->posts}";

		$query .= " LEFT JOIN {$wpdb->term_relationships} ON ({$wpdb->posts}.ID = {$wpdb->term_relationships}.object_id)";
		$query .= " LEFT JOIN {$wpdb->term_taxonomy} ON ( {$wpdb->term_relationships}.term_taxonomy_id = {$wpdb->term_taxonomy}.term_taxonomy_id )";

		$having_terms_and_authors = $having_terms = $wpdb->prepare( "{$wpdb->term_taxonomy}.term_id = %d", $term->term_id );
		if ( 'wpuser' === $coauthor->type ) {
			$having_terms_and_authors .= $wpdb->prepare( " OR {$wpdb->posts}.post_author = %d", $coauthor->ID );
		}

		$post_types = apply_filters( 'coauthors_count_published_post_types', array( 'post' ) );
		$post_types = array_map( 'sanitize_key', $post_types );
		$post_types = "'" . implode( "','", $post_types ) . "'";

		$query .= " WHERE ({$having_terms_and_authors}) AND {$wpdb->posts}.post_type IN ({$post_types}) AND {$wpdb->posts}.post_status = 'publish'";

		$query .= $wpdb->prepare( " GROUP BY {$wpdb->posts}.ID HAVING MAX( IF ( {$wpdb->term_taxonomy}.taxonomy = '%s', IF ( {$having_terms},2,1 ),0 ) ) <> 1 ", $this->coauthor_taxonomy ); //phpcs:ignore

		$count = $wpdb->query( $query ); // phpcs:ignore
		$wpdb->update( $wpdb->term_taxonomy, array( 'count' => $count ), array( 'term_taxonomy_id' => $term->term_taxonomy_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Core has no API to set a term count directly.

		wp_cache_delete( 'author-term-' . $coauthor->user_nicename, 'co-authors-plus' );
	}

	/**
	 * Determines whether the given WP_Query is an author-related query that
	 * Co-Authors Plus should modify.
	 *
	 * Returns true for:
	 * - Standard single-author archive queries ($query->is_author()).
	 * - Programmatic queries using `author__in` (array of IDs).
	 *
	 * Returns false when `author__not_in` leaves the query with no author clause.
	 *
	 * Note: WordPress sets is_author = true for any non-empty `author` value,
	 * including comma-separated strings, so the comma-separated case is already
	 * covered by the is_author() check. Multi-author dispatch is handled in
	 * posts_where_filter() by counting the resolved IDs from get_author_ids_from_query().
	 *
	 * @since 4.0.0
	 *
	 * @param WP_Query $query The query to inspect.
	 * @return bool
	 */
	protected function is_author_query( WP_Query $query ): bool {
		// WP_Query drops author__in when author__not_in is set, so unless author_name
		// adds a clause there is no author clause to rewrite, and the first post_author
		// match would belong to a different part of the query. This runs ahead of the
		// filter below so that no callback can opt such a query back in.
		if ( ! empty( $query->get( 'author__not_in' ) ) && '' === $query->get( 'author_name' ) ) {
			return false;
		}

		if ( $query->is_author() ) {
			$is_author = true;
		} else {
			// `author__in` with a non-empty array of IDs.
			$author_in = $query->get( 'author__in' );
			$is_author = is_array( $author_in ) && ! empty( $author_in );
		}

		/**
		 * Allow callers to opt a specific query out of Co-Authors Plus' author SQL rewrite.
		 *
		 * Returning false leaves the query as a standard `post_author` query, so
		 * it avoids the taxonomy JOIN, the per-term OR-chain, and the HAVING clause
		 * that are used to find co-authored posts.
		 *
		 * @param bool     $is_author Whether CAP would otherwise rewrite this query.
		 * @param WP_Query $query     The query being evaluated.
		 */
		return (bool) apply_filters( 'coauthors_plus_is_author_query', $is_author, $query );
	}

	/**
	 * Extracts a flat array of integer author IDs from a multi-author WP_Query.
	 *
	 * Handles both the `author` (comma-separated string or single int) and
	 * `author__in` (array) query vars.
	 *
	 * Note: by the time SQL filters run, WordPress has already expanded a comma
	 * string like '1,2,3' into author__in = [1,2,3], so both vars are checked.
	 * Returns an empty array for a single-author archive (handled by the
	 * existing author_name / single-ID code path).
	 *
	 * @since 4.0.0
	 *
	 * @param WP_Query $query The WP_Query instance to read author vars from.
	 * @return int[] Array of unique positive integer author IDs.
	 */
	protected function get_author_ids_from_query( WP_Query $query ): array {
		$ids = array();

		$author_var = $query->get( 'author' );
		if ( is_string( $author_var ) && str_contains( $author_var, ',' ) ) {
			foreach ( explode( ',', $author_var ) as $id ) {
				$int_id = absint( trim( $id ) );
				if ( $int_id > 0 ) {
					$ids[] = $int_id;
				}
			}
		}

		$author_in = $query->get( 'author__in' );
		if ( is_array( $author_in ) ) {
			foreach ( $author_in as $id ) {
				$int_id = absint( $id );
				if ( $int_id > 0 ) {
					$ids[] = $int_id;
				}
			}
		}

		return array_unique( $ids );
	}

	/**
	 * Whether a query's post type participates in the co-author taxonomy.
	 *
	 * The SQL filters below rewrite author queries to read co-author terms
	 * instead of `post_author`. That rewrite only makes sense for post types
	 * the `author` taxonomy is registered against, so each filter checks this
	 * before touching the clause it was handed.
	 *
	 * An empty post type is treated as participating, because WordPress has
	 * not narrowed the query to anything the taxonomy could exclude.
	 *
	 * @param WP_Query $query The query being filtered.
	 * @return bool Whether the query's post type supports co-authors.
	 */
	protected function query_targets_coauthor_taxonomy( WP_Query $query ): bool {
		$post_type = $query->query_vars['post_type'];

		if ( 'any' === $post_type ) {
			$post_type = get_post_types( array( 'exclude_from_search' => false ) );
		}

		return empty( $post_type ) || is_object_in_taxonomy( $post_type, $this->coauthor_taxonomy );
	}

	/**
	 * Modify the author query posts SQL to include posts co-authored
	 */
	public function posts_join_filter( $join, $query ) {
		global $wpdb;

		if ( $this->is_author_query( $query ) ) {
			if ( ! $this->query_targets_coauthor_taxonomy( $query ) ) {
				return $join;
			}

			// Multi-author path (author__in / comma-separated author).
			$author_ids      = $this->get_author_ids_from_query( $query );
			$is_multi_author = ! empty( $author_ids ) && ( ! $query->is_author() || count( $author_ids ) > 1 );

			if ( $is_multi_author ) {
				$maybe_both = $this->force_guest_authors
					? false
					: apply_filters( 'coauthors_plus_should_query_post_author', true );

				if ( $maybe_both ) {
					// Need post_author fallback -- keep LEFT JOIN.
					$rel_join = " LEFT JOIN {$wpdb->term_relationships} AS tr1 ON ({$wpdb->posts}.ID = tr1.object_id)";
					$tax_join = " LEFT JOIN {$wpdb->term_taxonomy} ON ( tr1.term_taxonomy_id = {$wpdb->term_taxonomy}.term_taxonomy_id )";
				} else {
					// Only co-author terms -- INNER JOIN is sufficient.
					$rel_join = " INNER JOIN {$wpdb->term_relationships} ON ({$wpdb->posts}.ID = {$wpdb->term_relationships}.object_id)";
					$tax_join = " INNER JOIN {$wpdb->term_taxonomy} ON ( {$wpdb->term_relationships}.term_taxonomy_id = {$wpdb->term_taxonomy}.term_taxonomy_id )";
				}

				if ( false === strpos( $join, trim( $rel_join ) ) ) {
					$join .= $rel_join;
				}
				if ( false === strpos( $join, trim( $tax_join ) ) ) {
					$join .= $tax_join;
				}

				return $join;
			}

			// Single-author path: only add ONCE having_terms is populated.
			if ( empty( $this->having_terms ) ) {
				return $join;
			}

			// Check to see that JOIN hasn't already been added. Props michaelingp and nbaxley.
			$term_relationship_inner_join = " INNER JOIN {$wpdb->term_relationships} ON ({$wpdb->posts}.ID = {$wpdb->term_relationships}.object_id)";
			$term_relationship_left_join  = " LEFT JOIN {$wpdb->term_relationships} AS tr1 ON ({$wpdb->posts}.ID = tr1.object_id)";

			$term_taxonomy_join = " INNER JOIN {$wpdb->term_taxonomy} ON ( tr1.term_taxonomy_id = {$wpdb->term_taxonomy}.term_taxonomy_id )";

			// 4.6+ uses a LEFT JOIN for tax queries, so we need to check for both.
			if ( false === strpos( $join, trim( $term_relationship_inner_join ) )
				&& false === strpos( $join, trim( $term_relationship_left_join ) ) ) {
				$join .= $term_relationship_left_join;
			}

			if ( false === strpos( $join, trim( $term_taxonomy_join ) ) ) {
				$join .= str_replace( 'INNER JOIN', 'LEFT JOIN', $term_taxonomy_join );
			}
		}

		return $join;
	}

	/**
	 * Modify the author query posts SQL to include posts co-authored
	 *
	 * @param string   $where
	 * @param WP_Query $query
	 *
	 * @return string
	 */
	public function posts_where_filter( $where, $query ): string {
		global $wpdb;

		if ( $this->is_author_query( $query ) ) {
			/*
			 * Start from a clean slate. having_terms is instance state handed from
			 * this filter to posts_join_filter() and posts_groupby_filter() within a
			 * single query, but nothing reset it between queries: every early return
			 * below left the previous query's terms in place, and the JOIN and
			 * GROUP BY filters then applied them to a query whose WHERE clause had
			 * been left alone. The result was a silent, arbitrary HAVING that dropped
			 * exactly those posts carrying some other co-author's term. See #1371.
			 */
			$this->having_terms = '';

			// Route to the multi-author path when author IDs are explicitly provided:
			//
			// • author__in (any count): WordPress does NOT set is_author for author__in,
			//   so ! is_author() reliably identifies these programmatic queries.
			// • comma-separated `author` string: WordPress sets is_author = true and
			//   expands the comma string into author__in before filters run, so count > 1
			//   catches the resulting multi-ID case.
			//
			// Single-author URL archives (is_author = true, author_ids empty because only
			// `author` or `author_name` is set without a comma) fall through to the
			// existing single-author path below.
			$author_ids = $this->get_author_ids_from_query( $query );
			if ( ! empty( $author_ids ) && ( ! $query->is_author() || count( $author_ids ) > 1 ) ) {
				return $this->posts_where_filter_multi_author( $where, $query );
			}
			if ( ! $this->query_targets_coauthor_taxonomy( $query ) ) {
				return $where;
			}

			$author_name_var = $query->get( 'author_name' );
			if ( $author_name_var && is_string( $author_name_var ) ) {
				$coauthor = $this->get_coauthor_by( 'user_nicename', sanitize_title( $author_name_var ) );
				$terms    = $this->collect_coauthor_terms( $coauthor );
			} else {
				$author_data = get_userdata( $query->get( $this->coauthor_taxonomy ) );
				if ( is_object( $author_data ) ) {
					$terms = $this->collect_user_terms( $author_data );
				} else {
					return $where;
				}
			}

			// Whether to include the original 'post_author' value in the query.
			// Don't include it if we're forcing guest authors, or it's obvious our query is for a guest author's posts
			if ( $this->force_guest_authors || stripos( $where, '.post_author = 0)' ) ) {
				$maybe_both = false;
			} else {
				$maybe_both = apply_filters( 'coauthors_plus_should_query_post_author', true );
			}

			$maybe_both_query = $maybe_both ? '$1 OR' : '';

			if ( ! empty( $terms ) ) {
				$terms_implode = $this->build_terms_clauses( $terms );

				// We need to check the query is the main query as a new query object would result in the wrong ID
				$id = is_author() && $query->is_main_query() ? get_queried_object_id() : '\d+';

				// If we have an ID, but it's not a "real" ID that means that this isn't the first time the filter has fired and the object_id has already been replaced by a previous run of this filter. We therefore need to replace the 0
				// This happens when wp_query::get_posts() is run multiple times.
				// If previous condition resulted in this being a string there's no point wasting a db query looking for a user.
				if ( $id !== '\d+' && false === get_user_by( 'id', $id ) ) {
					$id = '\d+';
				}

				$maybe_both_query = $maybe_both ? '$0 OR' : '';

				// add the taxonomy terms to the where query
				$where = preg_replace( '/\(?\b(?:' . $wpdb->posts . '\.)?post_author\s*(?:=|IN)\s*\(?\d+\)?\)?/', ' (' . $maybe_both_query . ' ' . $terms_implode . ')', $where, 1 );

				// if there is a duplicate post_author query parameter, remove the duplicate
				$where = preg_replace( '/AND\s*\((?:' . $wpdb->posts . '\.)?post_author\s*\=\s*\d+\)/', ' ', $where, 1 );

				// When WordPress generates query as 'post_author IN (id)', and there is a numeric $id, replace the often errant $id with the correct one - related to https://core.trac.wordpress.org/ticket/54268
				if ( '\d+' !== $id ) {
					$where = preg_replace( '/\b(?:' . $wpdb->posts . '\.)?post_author\s*IN\s*\(\d+\)/', ' (' . $wpdb->posts . '.post_author = ' . $id . ')', $where, 1 );
				}

				// the block targets the private posts clause (if it exists)
				if (
					is_user_logged_in() &&
					is_author() &&
					get_queried_object_id() !== get_current_user_id()
				) {
					$current_user     = wp_get_current_user();
					$current_coauthor = $this->get_coauthor_by( 'user_nicename', $current_user->user_nicename );

					// A guest author can match this nicename without being this user's profile.
					$is_other_guest_author = isset( $current_coauthor->type )
						&& 'guest-author' === $current_coauthor->type
						&& ( $current_coauthor->linked_account ?? '' ) !== $current_user->user_login;
					$current_coauthor_term = $is_other_guest_author ? false : $this->get_author_term( $current_coauthor );

					if ( $current_coauthor_term instanceof \WP_Term ) {
						$current_user_query  = $wpdb->term_taxonomy . '.taxonomy = \'' . $this->coauthor_taxonomy . '\' AND ' . $wpdb->term_taxonomy . '.term_id = \'' . $current_coauthor_term->term_id . '\'';
						$this->having_terms .= ' ' . $wpdb->term_taxonomy . '.term_id = \'' . $current_coauthor_term->term_id . '\' OR ';

						$where = preg_replace( '/(\b(?:' . $wpdb->posts . '\.)?post_author\s*=\s*(' . get_current_user_id() . ') )/', $current_user_query . ' ', $where, 1 ); // ' . $wpdb->postmeta . '.meta_id IS NOT NULL AND}
					}
				}

				$this->having_terms = rtrim( $this->having_terms, ' OR' );

			}
		}
		return $where;
	}

	/**
	 * Collect all taxonomy terms for a coauthor, including linked account terms.
	 *
	 * Resolves the primary author term and, if the coauthor has a linked WordPress
	 * account, also resolves the linked account's term. Used by both the single-author
	 * archive path and the multi-author programmatic path to avoid duplicating the
	 * term resolution logic.
	 *
	 * @since 4.0.0
	 *
	 * @param object $coauthor The coauthor object (WP_User or guest author).
	 * @return WP_Term[] Array of taxonomy term objects.
	 */
	protected function collect_coauthor_terms( $coauthor ): array {
		$terms = array();

		$author_term = $this->get_author_term( $coauthor );
		if ( $author_term ) {
			$terms[] = $author_term;
		}

		if ( ! empty( $coauthor->linked_account ) ) {
			$linked_account = get_user_by( 'login', $coauthor->linked_account );
			if ( $linked_account ) {
				$linked_term = $this->get_author_term( $linked_account );
				if ( $linked_term ) {
					$terms[] = $linked_term;
				}
			}
		}

		return $terms;
	}

	/**
	 * Collect the author terms for a user.
	 *
	 * Includes the terms their nicename finds, which can be a guest author's, as
	 * well as those of the co-author they're credited as.
	 *
	 * @param WP_User $user The user.
	 * @return WP_Term[] Array of taxonomy term objects.
	 */
	private function collect_user_terms( WP_User $user ): array {
		$terms = array();
		foreach ( array( $this->get_coauthor_by( 'user_nicename', $user->user_nicename ), $this->get_coauthor_for_user( $user ) ) as $coauthor ) {
			foreach ( $this->collect_coauthor_terms( $coauthor ) as $term ) {
				$terms[ $term->term_id ] = $term;
			}
		}

		return array_values( $terms );
	}

	/**
	 * Build SQL WHERE and HAVING clause fragments from taxonomy terms.
	 *
	 * Constructs the OR-chain of taxonomy conditions for the WHERE clause and
	 * populates $this->having_terms for use by posts_groupby_filter().
	 *
	 * The returned terms_implode string is trimmed of the trailing ' OR'. The
	 * having_terms property is left untrimmed so callers can append additional
	 * terms (e.g. for private post visibility) before doing the final rtrim.
	 *
	 * @since 4.0.0
	 *
	 * @param WP_Term[] $terms Array of taxonomy term objects.
	 * @return string The WHERE clause fragment. Empty string if $terms is empty.
	 */
	protected function build_terms_clauses( array $terms ): string {
		global $wpdb;

		$terms_implode      = '';
		$this->having_terms = '';

		foreach ( $terms as $term ) {
			$terms_implode      .= '(' . $wpdb->term_taxonomy . '.taxonomy = \'' . $this->coauthor_taxonomy . '\' AND ' . $wpdb->term_taxonomy . '.term_id = \'' . $term->term_id . '\') OR ';
			$this->having_terms .= ' ' . $wpdb->term_taxonomy . '.term_id = \'' . $term->term_id . '\' OR ';
		}

		return rtrim( $terms_implode, ' OR' );
	}

	/**
	 * Handles rewriting the WHERE clause for programmatic multi-author queries
	 * using `author__in` or comma-separated `author` IDs.
	 *
	 * For each requested author ID, this method resolves the corresponding
	 * co-author taxonomy term(s) and rewrites the `post_author IN (...)` clause
	 * generated by WordPress so that posts co-authored via the taxonomy are
	 * also included in the results.
	 *
	 * Note: each author ID incurs a get_userdata(), get_coauthor_by(), and
	 * get_author_term() lookup (plus one more set for linked accounts). This is
	 * acceptable because author__in arrays are typically small (single-digit),
	 * and the results are served from WP's object cache after the first call.
	 *
	 * @since 4.0.0
	 *
	 * @param string   $where The current WHERE clause.
	 * @param WP_Query $query The current WP_Query.
	 * @return string Modified WHERE clause.
	 */
	protected function posts_where_filter_multi_author( string $where, WP_Query $query ): string {
		global $wpdb;

		if ( ! $this->query_targets_coauthor_taxonomy( $query ) ) {
			return $where;
		}

		$author_ids = $this->get_author_ids_from_query( $query );
		if ( empty( $author_ids ) ) {
			return $where;
		}

		$all_terms = array();
		foreach ( $author_ids as $author_id ) {
			$author_data = get_userdata( $author_id );
			if ( ! $author_data ) {
				continue;
			}

			$all_terms = array_merge( $all_terms, $this->collect_user_terms( $author_data ) );
		}

		if ( empty( $all_terms ) ) {
			return $where;
		}

		// Build a single IN clause instead of a per-term OR-chain.
		$term_ids = array_unique(
			array_map(
				function ( $t ) {
					return $t->term_id;
				},
				$all_terms
			)
		);
		$placeholders = implode( ', ', array_fill( 0, count( $term_ids ), '%d' ) );
		$terms_implode = $wpdb->prepare(
			"{$wpdb->term_taxonomy}.taxonomy = %s AND {$wpdb->term_taxonomy}.term_id IN ({$placeholders})",  // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			array_merge( array( $this->coauthor_taxonomy ), $term_ids )
		);

		$maybe_both = $this->force_guest_authors
			? false
			: apply_filters( 'coauthors_plus_should_query_post_author', true );

		$maybe_both_query = $maybe_both ? '$0 OR' : '';

		// Replace the WordPress-generated `post_author IN (id,id,...)` or `post_author = id`
		// clause with our taxonomy-aware condition.
		$where = preg_replace(
			'/\(?\b(?:' . $wpdb->posts . '\.)?post_author\s*(?:=\s*\d+|IN\s*\(\d+(?:\s*,\s*\d+)*\))\)?/',
			' (' . $maybe_both_query . ' ' . $terms_implode . ')',
			$where,
			1
		);

		return $where;
	}

	/**
	 * Modify the author query posts SQL to include posts co-authored
	 */
	public function posts_groupby_filter( $groupby, $query ) {
		global $wpdb;

		if ( $this->is_author_query( $query ) ) {
			if ( ! $this->query_targets_coauthor_taxonomy( $query ) ) {
				return $groupby;
			}

			// Multi-author path: GROUP BY to deduplicate rows from the JOIN.
			$author_ids       = $this->get_author_ids_from_query( $query );
			$is_multi_author  = ! empty( $author_ids ) && ( ! $query->is_author() || count( $author_ids ) > 1 );

			if ( $is_multi_author ) {
				if ( empty( $groupby ) ) {
					$groupby = $wpdb->posts . '.ID';
				}
			} elseif ( $this->having_terms ) {
				$having  = 'MAX( IF ( ' . $wpdb->term_taxonomy . '.taxonomy = \'' . $this->coauthor_taxonomy . '\', IF ( ' . $this->having_terms . ',2,1 ),0 ) ) <> 1 ';
				$groupby = $wpdb->posts . '.ID HAVING ' . $having;
			}
		}
		return $groupby;
	}

	/**
	 * Filters post data before saving to db to set post_author
	 */
	public function coauthors_set_post_author_field( $data, $postarr ) {
		$this->saving_post_type = $data['post_type'];

		// Bail on autosave
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return $data;
		}

		// Bail on revisions
		if ( ! $this->is_post_type_enabled( $data['post_type'] ) ) {
			return $data;
		}

		// Consume the REST in-flight guard for this write. While a REST save is in
		// flight, the author terms still hold their previous order, so the
		// re-derivation below would set a stale post_author; the REST path handles
		// post_author itself in set_post_author_for_rest_save().
		$processing_rest_save       = $this->processing_rest_save;
		$this->processing_rest_save = false;

		// Whether this save carries co-author data from the classic meta box form that
		// this user may submit. Form fields that are refused must not stop the
		// re-derivation below, or core's post_author from the request would stand.
		$has_coauthor_form_data = isset( $_REQUEST['coauthors-nonce'], $_POST['coauthors'][0] )
			&& is_array( $_POST['coauthors'] )
			&& wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['coauthors-nonce'] ) ), 'coauthors-edit' )
			&& $this->current_user_can_set_authors( $data['post_type'] );

		/*
		 * Whether to re-derive post_author from the post's first co-author term.
		 *
		 * A non-REST save (e.g. Gutenberg's meta-box-loader request, which runs
		 * after the block editor's REST save) carries no co-author data and would
		 * otherwise let core overwrite post_author with the editing user or a
		 * stale page-load value. Re-deriving here keeps post_author consistent
		 * with the saved author order, whichever request writes last. See #1297.
		 */
		$reassert_from_terms = ! $processing_rest_save
			&& ! $has_coauthor_form_data
			&& ! empty( $postarr['ID'] )
			&& $this->has_author_terms( (int) $postarr['ID'] );

		// This action happens when a post is saved while editing a post
		if ( $has_coauthor_form_data ) {

			// The same as coauthors_update_post(), so both find the same co-author. It keeps the octets of a non-ASCII nicename.
			$author = sanitize_title( wp_unslash( $_POST['coauthors'][0] ) );

			if ( $author ) {
				$author_data = $this->get_coauthor_by( 'user_nicename', $author );
				// If it's a guest author and has a linked account, store that information in post_author
				// because it'll be the valid user ID
				if ( 'guest-author' === $author_data->type && ! empty( $author_data->linked_account ) ) {
					$user = get_user_by( 'login', $author_data->linked_account );
					if ( is_object( $user ) ) {
						$data['post_author'] = $user->ID;
					}
				} elseif ( 'wpuser' === $author_data->type ) {
					$data['post_author'] = $author_data->ID;
				}
			}
		}

		if ( $reassert_from_terms ) {
			$first_author_id = $this->get_first_coauthor_user_id( (int) $postarr['ID'] );
			if ( $first_author_id ) {
				$data['post_author'] = $first_author_id;
			}
		}

		// If for some reason we don't have the co-authors fields set
		if ( ! isset( $data['post_author'] ) ) {
			$user                = wp_get_current_user();
			$data['post_author'] = $user->ID;
		}

		// Allow the 'post_author' to be forced to generic user if it doesn't match any users on the post
		$data['post_author'] = apply_filters( 'coauthors_post_author_value', $data['post_author'], $postarr['ID'] );

		return $data;
	}

	/**
	 * Set post_author from coauthors data before a REST API save writes the post.
	 *
	 * Without this, the REST flow runs as: wp_update_post writes the post and fires
	 * wp_insert_post (where Jetpack Sync queues the post for sync) BEFORE
	 * rest_after_insert_{post_type} fires (where sync_coauthors_on_rest_save would
	 * otherwise update post_author via add_coauthors). The result is that listeners
	 * of wp_insert_post see and ship the stale post_author. The Jetpack Newsletter
	 * preview, which is rendered on WordPress.com from synced post fields, then
	 * displays the wrong author until a second save lands.
	 *
	 * @see https://github.com/Automattic/co-authors-plus/issues/1269
	 *
	 * A request that sends `coauthors` from a user who can't set authors is
	 * rejected. Core's own term check skips an empty list and IDs that aren't
	 * terms, which would otherwise let that user clear the byline.
	 *
	 * @param stdClass        $prepared_post Post object derived from the REST request.
	 * @param WP_REST_Request $request       The REST request.
	 * @return stdClass|WP_Error The (possibly modified) prepared post object, or an error.
	 */
	public function set_post_author_for_rest_save( $prepared_post, $request ) {
		$post_type = is_object( $prepared_post ) && ! empty( $prepared_post->post_type ) ? $prepared_post->post_type : null;
		if ( null !== $request->get_param( 'coauthors' ) && ! $this->current_user_can_set_authors( $post_type ) ) {
			return new WP_Error(
				'rest_cannot_assign_term',
				__( 'Sorry, you are not allowed to change the authors of this post.', 'co-authors-plus' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		// Flag a REST save that sets co-authors, so coauthors_set_post_author_field()
		// does not re-derive post_author from author terms that have not yet been
		// reordered. Any other REST save is re-derived, so an `author` sent by a
		// co-author who can edit the post doesn't make them its owner.
		// Reset in sync_coauthors_on_rest_save() (rest_after_insert_{post_type}).
		$this->processing_rest_save = null !== $request->get_param( 'coauthors' );

		if ( ! is_object( $prepared_post ) || empty( $prepared_post->post_type ) ) {
			return $prepared_post;
		}

		if ( ! $this->is_post_type_enabled( $prepared_post->post_type ) ) {
			return $prepared_post;
		}

		if ( ! $this->current_user_can_set_authors( $prepared_post->post_type ) ) {
			return $prepared_post;
		}

		$coauthor_term_ids = $request->get_param( 'coauthors' );
		if ( ! is_array( $coauthor_term_ids ) || empty( $coauthor_term_ids ) ) {
			return $prepared_post;
		}

		$coauthor_objects = array();
		foreach ( $coauthor_term_ids as $term_id ) {
			$term = get_term( (int) $term_id, $this->coauthor_taxonomy );
			if ( ! $term || is_wp_error( $term ) ) {
				continue;
			}

			$coauthor = $this->get_coauthor_by_term( $term );
			if ( $coauthor ) {
				$coauthor_objects[] = $coauthor;
			}
		}

		if ( empty( $coauthor_objects ) ) {
			return $prepared_post;
		}

		$current_post_author_id = isset( $prepared_post->post_author ) ? (int) $prepared_post->post_author : 0;

		// If the proposed post_author is already among the new coauthors, leave it alone.
		if ( $current_post_author_id ) {
			foreach ( $coauthor_objects as $coauthor ) {
				$coauthor_user_id = $this->extract_wp_user_id( $coauthor );
				if ( $coauthor_user_id && $coauthor_user_id === $current_post_author_id ) {
					return $prepared_post;
				}
			}
		}

		// Otherwise, switch post_author to the first WP_User-backed coauthor we can find.
		foreach ( $coauthor_objects as $coauthor ) {
			$coauthor_user_id = $this->extract_wp_user_id( $coauthor );
			if ( $coauthor_user_id ) {
				$prepared_post->post_author = $coauthor_user_id;
				return $prepared_post;
			}
		}

		return $prepared_post;
	}

	/**
	 * Extract the underlying WP_User ID from a coauthor object, if any.
	 *
	 * Coauthors can be WP_User instances, guest authors with a linked WP user
	 * exposed via $coauthor->wp_user, or guest authors with no linked user
	 * (in which case there is no WP_User ID and we return 0).
	 *
	 * @internal
	 *
	 * @param object $coauthor A coauthor object as returned by get_coauthor_by().
	 * @return int A WP_User ID, or 0 if the coauthor has no underlying user.
	 */
	public function extract_wp_user_id( $coauthor ): int {
		if ( $coauthor instanceof WP_User ) {
			return (int) $coauthor->ID;
		}

		if ( isset( $coauthor->wp_user ) && $coauthor->wp_user instanceof WP_User ) {
			return (int) $coauthor->wp_user->ID;
		}

		return 0;
	}

	/**
	 * Get the WP_User ID of a post's first co-author term.
	 *
	 * Walks the author terms in their stored order and returns the underlying
	 * WP_User ID of the first co-author that has one. Guest authors with no
	 * linked WP user are skipped, since they cannot be a valid post_author.
	 *
	 * @param int $post_id Post to inspect.
	 * @return int The first co-author's WP_User ID, or 0 if none can be found.
	 */
	private function get_first_coauthor_user_id( int $post_id ): int {
		$terms = wp_get_object_terms(
			$post_id,
			$this->coauthor_taxonomy,
			array(
				'orderby' => 'term_order',
				'order'   => 'ASC',
			)
		);

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return 0;
		}

		foreach ( $terms as $term ) {
			$coauthor = $this->get_coauthor_by_term( $term );
			if ( $coauthor ) {
				$user_id = $this->extract_wp_user_id( $coauthor );
				if ( $user_id ) {
					return $user_id;
				}
			}
		}

		return 0;
	}

	/**
	 * Sync co-authors when a post is saved via the REST API.
	 *
	 * Bridges the REST API save flow to add_coauthors() so that post_author
	 * stays in sync and legacy filters continue to fire (with deprecation notices).
	 *
	 * If the request set `coauthors` to a list that left the post with no
	 * valid terms (e.g. all term IDs were invalid and silently dropped by
	 * wp_set_object_terms), fall back to the post_author so the post is
	 * never termless. Without this guard, get_coauthors() would fall back
	 * to post_author at read time on every front-end request, masking the
	 * fact that the editor's save dropped data.
	 *
	 * @param WP_Post         $post    Inserted or updated post object.
	 * @param WP_REST_Request $request Request object.
	 */
	public function sync_coauthors_on_rest_save( $post, $request ): void {
		// The REST write has completed, so the in-flight guard can be cleared.
		$this->processing_rest_save = false;

		$params = $request->get_params();

		// Only process if coauthors taxonomy data was included in the request.
		if ( ! isset( $params['coauthors'] ) ) {
			return;
		}

		$terms = wp_get_object_terms(
			$post->ID,
			$this->coauthor_taxonomy,
			array(
				'orderby' => 'term_order',
				'order'   => 'ASC',
			)
		);

		if ( is_wp_error( $terms ) ) {
			return;
		}

		$this->is_rest_save             = true;
		$this->rest_coauthors_processed = true;

		try {
			if ( empty( $terms ) ) {
				// Post ended up with no coauthor terms after handle_terms ran.
				// Restore from post_author so we never persist a termless post.
				$user = get_userdata( $post->post_author );
				if ( $user ) {
					$this->add_coauthors( $post->ID, array( $this->get_coauthor_for_user( $user ) ) );
				}
			} else {
				$this->add_coauthors( $post->ID, $terms );
			}
		} finally {
			// Always reset the flags. rest_coauthors_processed in particular
			// must not leak across REST requests (or, in the test suite, across
			// tests that share the global $coauthors_plus instance) — otherwise
			// the next coauthors_update_post() call short-circuits and posts
			// created via wp_insert_post() never receive their author term.
			$this->is_rest_save             = false;
			$this->rest_coauthors_processed = false;
		}
	}

	/**
	 * Update a post's co-authors on the 'save_post' hook
	 *
	 * @param $post_ID
	 */
	public function coauthors_update_post( $post_id, $post ): void {

		if ( $this->rest_coauthors_processed ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! $this->is_post_type_enabled( $post->post_type ) ) {
			return;
		}

		if ( isset( $_POST['coauthors-nonce'], $_POST['coauthors'] ) && $this->current_user_can_set_authors( $post->post_type ) ) {
			// if current_user_can_set_authors and nonce valid
			check_admin_referer( 'coauthors-edit', 'coauthors-nonce' );

			$coauthors = array_map( 'sanitize_title', (array) wp_unslash( $_POST['coauthors'] ) );
			$this->add_coauthors( $post_id, $coauthors );
		} else {
			// If a co-author isn't currently set, we need to explicitly set one.
			// This covers both classic and REST-created posts (e.g. auto-drafts).
			// Trashed posts are skipped: deleting a user without reassignment
			// trashes their posts after their term is deleted, and this would
			// recreate it. Restoring a post saves it again, which backfills then.
			if ( 'trash' !== $post->post_status && ! $this->has_author_terms( $post_id ) ) {
				$user = get_userdata( $post->post_author );
				if ( $user ) {
					$this->add_coauthors( $post_id, array( $this->get_coauthor_for_user( $user ) ) );
				}
			}
		}
	}

	public function has_author_terms( $post_id ): bool {
		$terms = wp_get_object_terms( $post_id, $this->coauthor_taxonomy, array( 'fields' => 'ids' ) );
		return ! empty( $terms ) && ! is_wp_error( $terms );
	}

	/**
	 * Add one or more co-authors as bylines for a post
	 *
	 * @param int
	 * @param array
	 * @param bool
	 * @param string
	 */
	public function add_coauthors( $post_id, $coauthors, $append = false, $query_type = 'user_nicename' ): bool {
		global $wpdb;

		$post_id = (int) $post_id;
		$insert  = false;

		// A stale or deleted ID would get orphaned author terms.
		if ( ! get_post( $post_id ) ) {
			return false;
		}

		// Best way to persist order
		if ( $append ) {
			if ( $this->is_rest_save && has_filter( 'coauthors_post_list_pluck_field' ) ) {
				_deprecated_hook(
					'coauthors_post_list_pluck_field',
					'Co-Authors Plus 4.0',
					'set_object_terms',
					esc_html__( 'This filter is deprecated when saving via the REST API and will be removed in a future version. Use the set_object_terms action for the author taxonomy instead.', 'co-authors-plus' )
				);
			}
			$field = apply_filters( 'coauthors_post_list_pluck_field', 'user_login' );

			if ( 'user_login' !== $field ) {
				// A site that chose a field has its existing co-authors looked up again.
				$existing_coauthors = wp_list_pluck( get_coauthors( $post_id ), $field );
			} else {
				$existing_coauthors = $this->get_coauthor_terms_for_post( $post_id );

				if ( ! $existing_coauthors ) {
					// With no terms, the byline is the post_author user, or their linked guest author.
					foreach ( get_coauthors( $post_id ) as $coauthor ) {
						$linked               = $coauthor instanceof WP_User ? $this->get_coauthor_by( 'linked_account', $coauthor->user_login ) : false;
						$existing_coauthors[] = $linked ? $linked : $coauthor;
					}
				}
			}
		} else {
			$existing_coauthors = array();
		}//end if

		// A co-author is always required
		// If no co-author is provided AND no co-authors are currently set, assign to current user - retain old ones otherwise.
		if ( empty( $coauthors ) ) {
			if ( empty( $existing_coauthors ) ) {
				$user      = wp_get_current_user();
				$coauthors = array( $user->exists() ? $this->get_coauthor_for_user( $user ) : '' );
			} else {
				$coauthors = $existing_coauthors;
			}
		}

		// Set the co-authors
		$coauthors        = array_merge( $existing_coauthors, $coauthors );
		$has_objects      = (bool) array_filter( $coauthors, 'is_object' );
		$coauthors        = $has_objects ? $coauthors : array_unique( $coauthors );
		$coauthor_objects = array();
		$kept_slugs       = array();
		foreach ( $coauthors as &$author_name ) {
			// Internal callers can pass an author term to keep, or a resolved co-author. Neither is looked up again.
			$kept_term = null;
			$author    = null;
			if ( $author_name instanceof WP_Term ) {
				$kept_term   = $author_name;
				$author      = $this->get_coauthor_by_term( $kept_term );
				$author_name = $kept_term->slug;
			} elseif ( is_object( $author_name ) ) {
				$author      = $author_name;
				$author_name = $author->user_nicename;
			}

			if ( $this->is_rest_save && has_filter( 'coauthors_post_get_coauthor_by_field' ) ) {
				_deprecated_hook(
					'coauthors_post_get_coauthor_by_field',
					'Co-Authors Plus 4.0',
					'set_object_terms',
					esc_html__( 'This filter is deprecated when saving via the REST API and will be removed in a future version. Use the set_object_terms action for the author taxonomy instead.', 'co-authors-plus' )
				);
			}
			$field = apply_filters( 'coauthors_post_get_coauthor_by_field', $query_type, $author_name );

			if ( null === $author ) {
				$author = $this->get_coauthor_by( $field, $author_name );
			}

			$coauthor_objects[] = $author;
			$term               = $this->update_author_term( $author );

			// A WP_Error is an object too, and its ->slug would blank the author.
			if ( ! $kept_term && is_object( $term ) && ! is_wp_error( $term ) ) {
				$author_name = $term->slug;
			} elseif ( ! $kept_term && $author && ! $term ) {
				// Their nicename could match another co-author's term.
				$author_name = '';
			}

			// A co-author whose term is being kept isn't given a second one. A nicename doesn't identify
			// them, as a user and a guest author can share one without being linked.
			if ( is_object( $author ) ) {
				$identity = $author instanceof WP_User ? 'user-' . $author->ID : 'guest-' . $author->ID;

				if ( $kept_term ) {
					// A linked guest author's term is also their user's. Other guest authors linked to that user keep their own.
					$kept_slugs[ $identity ] = $kept_term->slug;
					$kept_slugs[ 'user-' . $this->extract_wp_user_id( $author ) ] = $kept_term->slug;
				} elseif ( isset( $kept_slugs[ $identity ] ) ) {
					$author_name = $kept_slugs[ $identity ];
				}
			}
		}//end foreach

		// Break the reference, so later writes cannot alias the last element.
		unset( $author_name );

		// Objects can only be compared once they're slugs. A repeat keeps its first position.
		if ( $has_objects ) {
			$coauthors = array_unique( $coauthors );
		}

		/*
		 * The author taxonomy is registered with 'sort' => true (see
		 * action_init_late()), and this is a non-append call, so
		 * wp_set_object_terms() writes wp_term_relationships.term_order in the
		 * order the slugs are passed here. That is what makes the byline order
		 * round-trip: the read path orders by term_order ASC.
		 */
		wp_set_post_terms( $post_id, $coauthors, $this->coauthor_taxonomy );

		// post_author is the first co-author with a WordPress account, the same
		// rule the editors follow, so reordering the byline moves it.
		foreach ( $coauthor_objects as $coauthor_object ) {
			if ( $coauthor_object instanceof WP_User ) {
				$new_author = $coauthor_object;
				break;
			} elseif ( isset( $coauthor_object->wp_user ) && $coauthor_object->wp_user instanceof WP_User ) {
				$new_author = $coauthor_object->wp_user;
				break;
			}
		}

		/*
		 * If setting a fresh group of authors for a post, (i.e. $append === false),
		 * then perhaps one of those authors should be a WP_USER. However,
		 * if $append === true, and we are perhaps unable to find a
		 * WP_USER (perhaps none was given), we don't really
		 * care whether post_author should be updated.
		 * */
		if ( false === $append && empty( $new_author ) ) {
			return false;
		}

		if ( ! empty( $new_author ) ) {
			$update = $wpdb->update( $wpdb->posts, array( 'post_author' => $new_author->ID ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Runs inside save_post, where wp_update_post() would recurse.
			clean_post_cache( $post_id );

			if ( is_bool( $update ) ) {
				return $update;
			}
		}
		return true;

	}

	/**
	 * Action taken when co-author is deleted.
	 * - With a reassignment, the reassign user takes the deleted user's place on each byline
	 * - Without one, a post shared with another co-author with an account is handed to them,
	 *   so WordPress doesn't delete it
	 * - Co-Author term is removed from all associated posts
	 *
	 * @param int      $delete_id ID of the user being deleted.
	 * @param int|null $reassign  ID of the user to reassign posts to, as passed to the
	 *                            delete_user hook. Null when the content is deleted.
	 */
	public function delete_user_action( $delete_id, $reassign = null ): void {
		$reassign_id = absint( $reassign );
		$delete_user = get_user_by( 'id', $delete_id );

		$associated_user = null;
		if ( is_object( $delete_user ) && $this->is_guest_authors_enabled() ) {
			$associated_user = $this->guest_authors->get_guest_author_by( 'linked_account', $delete_user->user_login );
		}

		if ( is_object( $delete_user ) ) {
			if ( $reassign_id ) {
				$reassign_user = get_user_by( 'id', $reassign_id );
				if ( is_object( $reassign_user ) ) {
					$this->reassign_bylines_of_deleted_user( $delete_user, $reassign_user, $associated_user );
				}
			} else {
				$this->hand_shared_posts_to_other_coauthors( $delete_user );
			}
		}

		if ( is_object( $delete_user ) ) {
			// Delete term
			$term = $this->get_author_term( $delete_user );
			if ( $term ) {
				wp_delete_term( $term->term_id, $this->coauthor_taxonomy );
			}
		}

		if ( isset( $associated_user->ID ) ) {
			// Delete associated guest user.
			$this->guest_authors->delete( $associated_user->ID );
		}
	}

	/**
	 * Get the IDs of the posts, other than revisions, whose post_author is a user.
	 *
	 * @param WP_User $user The user.
	 * @return int[] Post IDs.
	 */
	private function get_post_ids_by_post_author( WP_User $user ): array {
		global $wpdb;

		$post_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_author = %d AND post_type != %s", $user->ID, 'revision' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk reassignment during user deletion, result changes on each call.

		return array_map( 'intval', $post_ids );
	}

	/**
	 * Put the reassign user in place of a deleted user on every byline the deleted user is on.
	 *
	 * The reassign user takes the deleted user's position, so post_author stays the
	 * first co-author with an account. If the reassign user is already on the byline,
	 * the deleted user is just removed. The guest author linked to the deleted user is
	 * deleted with them, so it's replaced in the same way.
	 *
	 * @param WP_User     $delete_user     The user being deleted.
	 * @param WP_User     $reassign_user   The user to reassign posts to.
	 * @param object|null $associated_user The guest author linked to the deleted user, if any.
	 */
	private function reassign_bylines_of_deleted_user( WP_User $delete_user, WP_User $reassign_user, $associated_user ): void {
		$post_ids = $this->get_post_ids_by_post_author( $delete_user );

		$term_ids = array();
		foreach ( array( $delete_user, $associated_user ) as $coauthor ) {
			$term = is_object( $coauthor ) ? $this->get_author_term( $coauthor ) : false;
			if ( $term ) {
				$term_ids[] = (int) $term->term_id;
			}
		}

		if ( $term_ids ) {
			$term_post_ids = get_objects_in_term( $term_ids, $this->coauthor_taxonomy );
			if ( is_array( $term_post_ids ) ) {
				$post_ids = array_merge( $post_ids, array_map( 'intval', $term_post_ids ) );
			}
		}

		foreach ( array_unique( $post_ids ) as $post_id ) {
			$post = get_post( $post_id );
			// Bylines only exist on enabled post types, which never include revisions.
			if ( ! $post || ! $this->is_post_type_enabled( $post->post_type ) ) {
				continue;
			}

			$byline = $this->get_byline_with_user_replaced( $post, $delete_user, $reassign_user );
			if ( null !== $byline ) {
				$this->add_coauthors( $post_id, $byline );
			}
		}
	}

	/**
	 * Get a post's byline with a deleted user replaced by the reassign user.
	 *
	 * @param WP_Post $post          The post.
	 * @param WP_User $delete_user   The user being deleted.
	 * @param WP_User $reassign_user The user to reassign posts to.
	 * @return object[]|null Co-authors in byline order, or null to leave the post alone.
	 */
	private function get_byline_with_user_replaced( WP_Post $post, WP_User $delete_user, WP_User $reassign_user ): ?array {
		$coauthors         = get_coauthors( $post->ID );
		$reassign_coauthor = $this->get_coauthor_for_user( $reassign_user );
		$reassign_present  = false;
		foreach ( $coauthors as $coauthor ) {
			if ( $this->extract_wp_user_id( $coauthor ) === $reassign_user->ID ) {
				$reassign_present = true;
				break;
			}
		}

		$byline       = array();
		$was_replaced = false;
		foreach ( $coauthors as $coauthor ) {
			if ( $this->extract_wp_user_id( $coauthor ) !== $delete_user->ID ) {
				$byline[] = $coauthor;
			} elseif ( ! $was_replaced ) {
				if ( ! $reassign_present ) {
					$byline[] = $reassign_coauthor;
				}
				$was_replaced = true;
			}
		}

		if ( $was_replaced ) {
			return $byline;
		}

		// A term shared with an unlinked guest author belongs to that guest author.
		if ( (int) $post->post_author !== $delete_user->ID ) {
			return null;
		}

		// The byline doesn't name the deleted user, but WordPress hands the post over.
		if ( ! $reassign_present ) {
			$byline[] = $reassign_coauthor;
		}

		return $byline;
	}

	/**
	 * Hand each post of a user being deleted to the post's next co-author with an account.
	 *
	 * WordPress deletes the posts whose post_author is the deleted user, so a post they
	 * share with someone else would be deleted with them. A guest author linked to an
	 * account counts as that account. Posts with no other such co-author are left alone.
	 *
	 * @param WP_User $delete_user The user being deleted.
	 */
	private function hand_shared_posts_to_other_coauthors( WP_User $delete_user ): void {
		global $wpdb;

		foreach ( $this->get_post_ids_by_post_author( $delete_user ) as $post_id ) {
			foreach ( get_coauthors( $post_id ) as $coauthor ) {
				$user_id = $this->extract_wp_user_id( $coauthor );
				if ( $user_id && $user_id !== $delete_user->ID ) {
					$wpdb->update( $wpdb->posts, array( 'post_author' => $user_id ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Must land before WordPress selects the user's posts.
					clean_post_cache( $post_id );
					break;
				}
			}
		}
	}

	/**
	 * Get the co-author a user is credited as: their linked guest author, or else the user.
	 *
	 * A nicename is only unique among users, so looking it up can find a guest
	 * author who isn't this user.
	 *
	 * @param WP_User $user The user.
	 * @return object The co-author.
	 */
	private function get_coauthor_for_user( WP_User $user ) {
		$coauthor = $this->get_coauthor_by( 'user_nicename', $user->user_nicename );
		if ( $coauthor && $this->extract_wp_user_id( $coauthor ) === $user->ID ) {
			return $coauthor;
		}

		$guest_author = $this->get_coauthor_by( 'linked_account', $user->user_login );

		if ( $guest_author ) {
			return $guest_author;
		}

		$user->type = 'wpuser';

		return $user;
	}

	/**
	 * Whether a nicename belongs to a guest author who isn't linked to a user.
	 *
	 * @param string  $nicename The nicename.
	 * @param WP_User $user     The user.
	 * @return bool
	 */
	private function is_other_guest_authors_nicename( string $nicename, WP_User $user ): bool {
		// Guest authors load on init, but other code can query authors earlier.
		if ( ! $this->is_guest_authors_enabled() || ! isset( $this->guest_authors ) ) {
			return false;
		}

		$guest_authors = array();

		if ( Prefix::slug_has_prefix( $nicename ) ) {
			// The guest author can have either post_name. Their cached lookups share a key, so find the posts instead.
			foreach ( array( Prefix::prefix_slug( $nicename ), $nicename ) as $post_name ) {
				$post = get_page_by_path( $post_name, OBJECT, $this->guest_authors->post_type );
				if ( $post ) {
					$guest_authors[] = $this->guest_authors->get_guest_author_by( 'ID', $post->ID );
				}
			}
		} else {
			$guest_authors[] = $this->guest_authors->get_guest_author_by( 'user_nicename', $nicename );
		}

		foreach ( $guest_authors as $guest_author ) {
			if (
				is_object( $guest_author )
				&& $guest_author->user_nicename === $nicename
				&& ( $guest_author->linked_account ?? '' ) !== $user->user_login
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Action taken when a user is removed from a site on multisite.
	 *
	 * When the user's posts are reassigned, the user's bylines on that site are
	 * moved and cleaned up as they are when a user is deleted. Without a
	 * reassignment, WordPress leaves the posts attributed to the user, so their
	 * bylines are left alone too.
	 *
	 * Core has already switched to the site the user is being removed from.
	 *
	 * @since 4.2.1
	 *
	 * @param int $user_id  ID of the user being removed.
	 * @param int $blog_id  ID of the site the user is being removed from.
	 * @param int $reassign ID of the user to reassign posts to, or 0.
	 */
	public function remove_user_from_blog_action( $user_id, $blog_id, $reassign = 0 ): void {
		$user_id = (int) $user_id;
		if ( $reassign || isset( $this->network_deleted_user_ids[ $user_id ] ) ) {
			$this->delete_user_action( $user_id, $reassign );
			return;
		}

		// Kept in case the user is deleted from the network next, as the Network Admin screen does.
		$this->sites_removed_from_without_reassign[ $user_id ][] = (int) $blog_id;
	}

	/**
	 * Note a user being deleted from the network.
	 *
	 * On multisite, wpmu_delete_user() removes the user from each site without a
	 * reassignment and never fires `delete_user`, so remove_user_from_blog_action()
	 * needs to know the removal is a deletion.
	 *
	 * The Network Admin screen removes the user from each site first, before
	 * calling wpmu_delete_user(). Sites they were removed from without a
	 * reassignment in this request are cleaned up here.
	 *
	 * @since 4.2.3
	 *
	 * @param int $user_id ID of the user being deleted.
	 */
	public function action_wpmu_delete_user( $user_id ): void {
		$user_id = (int) $user_id;

		$this->network_deleted_user_ids[ $user_id ] = true;

		foreach ( $this->sites_removed_from_without_reassign[ $user_id ] ?? array() as $blog_id ) {
			switch_to_blog( $blog_id );
			$this->delete_user_action( $user_id );
			restore_current_blog();
		}
		unset( $this->sites_removed_from_without_reassign[ $user_id ] );
	}

	/**
	 * Restrict WordPress from blowing away co-author order when bulk editing terms
	 *
	 * @since 2.6
	 * @props kingkool68, http://wordpress.org/support/topic/plugin-co-authors-plus-making-authors-sortable
	 * @props kingkool68, http://wordpress.org/support/topic/plugin-co-authors-plus-making-authors-sortable
	 */
	public function filter_wp_get_object_terms( $terms, $object_ids, $taxonomies, $args ) {
		if ( ! isset( $_REQUEST['bulk_edit'] ) || $this->coauthor_taxonomy !== $taxonomies ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only detects a bulk edit; core verifies its nonce.
			return $terms;
		}

		global $wpdb;
		$orderby       = 'ORDER BY tr.term_order';
		$order         = 'ASC';
		$object_ids    = (int) $object_ids;
		$query         = $wpdb->prepare( "SELECT t.name, t.term_id, tt.term_taxonomy_id FROM $wpdb->terms AS t INNER JOIN $wpdb->term_taxonomy AS tt ON tt.term_id = t.term_id INNER JOIN $wpdb->term_relationships AS tr ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tt.taxonomy IN (%s) AND tr.object_id IN (%s) $orderby $order", $this->coauthor_taxonomy, $object_ids ); //phpcs:ignore
		$raw_coauthors = $wpdb->get_results( $query ); //phpcs:ignore
		$terms         = array();
		foreach ( $raw_coauthors as $author ) {
			if ( is_array( $args ) && isset( $args['fields'] ) ) {
				switch ( $args['fields'] ) {
					case 'names':
						$terms[] = $author->name;
						break;
					case 'tt_ids':
						$terms[] = $author->term_taxonomy_id;
						break;
					case 'ids':
						$terms[] = (int) $author->term_id;
						break;
					case 'all':
					default:
						$terms[] = get_term( $author->term_id, $this->coauthor_taxonomy );
						break;
				}
			} else {
				$terms[] = get_term( $author->term_id, $this->coauthor_taxonomy );
			}
		}

		return $terms;

	}

	/**
	 * Filter the count_user_posts() core function to include correct count for co-authors.
	 *
	 * @since 2.6.4
	 * @since 3.6.3 Added support for custom post types via $post_type parameter.
	 * @since 4.2.1 Counts a linked user and guest author's posts once each.
	 *
	 * @param int          $count       Post count.
	 * @param int          $user_id     WP user ID.
	 * @param string|array $post_type   Post type(s) to count. Default 'post'.
	 * @param bool         $public_only Whether to only count public posts. Default false.
	 * @return int Post count.
	 */
	public function filter_count_user_posts( $count, $user_id, $post_type = 'post', $public_only = false ): int {
		$user = get_userdata( $user_id );

		if ( ! $user ) {
			return $count;
		}

		// A linked user and guest author are one person, who may have one term or two.
		$terms = $this->collect_user_terms( $user );

		if ( ! $terms ) {
			return $count;
		}

		// For backwards compatibility: when WordPress passes the default 'post' type,
		// apply the coauthors_count_published_post_types filter to allow overriding.
		// WordPress may pass as string 'post' or array ['post'] depending on version.
		$is_default_post_type = ( 'post' === $post_type || ( is_array( $post_type ) && array( 'post' ) === $post_type ) );
		if ( $is_default_post_type ) {
			$post_type = apply_filters( 'coauthors_count_published_post_types', array( 'post' ) );
		}

		// Query actual post count for the specified post types.
		return $this->get_post_count_for_author_term( $terms, $post_type, $public_only, $user_id );
	}

	/**
	 * Get the post count for one or more author terms with specific post types.
	 *
	 * A post on more than one of the terms counts once.
	 *
	 * @since 3.6.3
	 *
	 * @param WP_Term|WP_Term[] $term        Author term object or objects.
	 * @param string|array      $post_type   Post type(s) to count.
	 * @param bool              $public_only Whether to only count public posts.
	 * @param int               $user_id     User whose posts are counted, if any.
	 * @return int Post count.
	 */
	private function get_post_count_for_author_term( $term, $post_type = 'post', $public_only = false, $user_id = 0 ): int {
		$post_types = (array) $post_type;

		$args = array(
			'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Co-authors are stored as taxonomy terms.
				array(
					'taxonomy' => $this->coauthor_taxonomy,
					'field'    => 'term_id',
					'terms'    => wp_list_pluck( is_array( $term ) ? $term : array( $term ), 'term_id' ),
				),
			),
			'post_type'              => $post_types,
			'posts_per_page'         => -1,
			'fields'                 => 'ids',
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		);

		// Like core, count private posts only for the user themselves or a viewer who can
		// read them: core's REST users route lets anyone read a user with a non-zero count.
		$private_types = array();
		if ( ! $public_only ) {
			$private_types = ( $user_id && get_current_user_id() === (int) $user_id )
				? $post_types
				: array_values(
					array_filter(
						$post_types,
						function ( $type ) {
							$post_type_object = get_post_type_object( $type );
							return $post_type_object && current_user_can( $post_type_object->cap->read_private_posts );
						}
					)
				);
		}

		if ( $private_types === $post_types ) {
			$args['post_status'] = array( 'publish', 'private' );

			return ( new \WP_Query( $args ) )->found_posts;
		}

		$args['post_status'] = 'publish';
		$count               = ( new \WP_Query( $args ) )->found_posts;

		if ( $private_types ) {
			$args['post_type']   = $private_types;
			$args['post_status'] = 'private';
			$count              += ( new \WP_Query( $args ) )->found_posts;
		}

		return $count;
	}

	/**
	 * Checks to see if the current user can set co-authors or not.
	 *
	 * The user needs the post type's edit_others_posts cap, such as
	 * edit_others_pages for pages. Without a known post type, edit_others_posts
	 * is checked.
	 *
	 * @param string|null $post_type Optional. Post type the co-authors are set on.
	 * @return bool
	 */
	public function current_user_can_set_authors( $post_type = null ) {
		$current_user = wp_get_current_user();
		if ( ! $current_user ) {
			return false;
		}
		// Super admins can do anything
		if ( function_exists( 'is_super_admin' ) && is_super_admin() ) {
			return true;
		}

		$post_type_object = $post_type ? get_post_type_object( $post_type ) : null;
		$cap              = $post_type_object ? $post_type_object->cap->edit_others_posts : 'edit_others_posts';

		// Check the user's own caps, not current_user_can(), so cap filters can't change
		// who sets authors. For one, filter_map_meta_cap() grants a co-author this cap
		// while they save a post, which must not let them change the authors.
		$can_set_authors = isset( $current_user->allcaps[ $cap ] ) && $current_user->allcaps[ $cap ];

		/**
		 * Filters whether the current user can set co-authors.
		 *
		 * @param bool        $can_set_authors Whether the current user can set co-authors.
		 * @param string|null $post_type       Post type the co-authors are set on, or null when not known.
		 */
		return apply_filters( 'coauthors_plus_edit_authors', $can_set_authors, $post_type );
	}

	/**
	 * Map the author taxonomy's assign_terms cap to whether the user can set authors.
	 *
	 * @param string[] $caps    Primitive caps the user needs.
	 * @param string   $cap     Cap being checked.
	 * @param int      $user_id User being checked.
	 * @return string[] Primitive caps the user needs.
	 */
	public function filter_assign_author_terms_cap( $caps, $cap, $user_id ) {
		if ( 'coauthors_assign_author_terms' !== $cap ) {
			return $caps;
		}

		$post_type_object = $this->saving_post_type ? get_post_type_object( $this->saving_post_type ) : null;

		// current_user_can_set_authors() only answers for the current user, so check
		// anyone else against its unfiltered default.
		if ( get_current_user_id() !== (int) $user_id ) {
			return array( $post_type_object ? $post_type_object->cap->edit_others_posts : 'edit_others_posts' );
		}

		return $this->current_user_can_set_authors( $post_type_object ? $post_type_object->name : null ) ? array( 'exist' ) : array( 'do_not_allow' );
	}

	/**
	 * Forget the post type of the post being written, once wp_insert_post() has set its terms.
	 */
	public function clear_saving_post_type(): void {
		$this->saving_post_type = null;
	}

	/**
	 * Fix for author pages 404ing or not properly displaying on author pages
	 *
	 * If a guest author has no posts, we only want to force the queried object to be
	 * the author if they're a user.
	 *
	 * If the guest author does have posts, it doesn't matter that they're not an author.
	 *
	 * Alternatively, on an author archive, if the first story has co-authors and
	 * the first author is NOT the same as the author for the archive,
	 * the query_var is changed.
	 *
	 * Also, we have to do some hacky WP_Query modification for guest authors
	 *
	 * @param string $selection The assembled selection query
	 * @void
	 */
	public function fix_author_page( $selection ): void {

		global $wp_query, $authordata;

		if ( ! isset( $wp_query ) ) {
			return;
		}

		if ( ! is_author() ) {
			return;
		}

		$author_name_var = get_query_var( 'author_name' );
		if ( ! $author_name_var || ! is_string( $author_name_var ) ) {
			return;
		}
		$author_name = sanitize_title( $author_name_var );

		$author = $this->get_coauthor_by( 'user_nicename', $author_name );
		if ( is_object( $author ) ) {
			$authordata = $author; //phpcs:ignore
			$term       = $this->get_author_term( $authordata );
		}

		if ( is_object( $authordata ) || ! empty( $term ) ) {
			$wp_query->queried_object    = $authordata;
			$wp_query->queried_object_id = (int) $authordata->ID;

			// Once fix_author_page() takes ownership of queried_object, this request
			// is definitively an author archive. Reset all query flags to a clean
			// state — mirroring how core handles flag transitions internally — then
			// re-assert only the flags that should remain true. Preserve is_paged so
			// that paginated author archives can still trigger 404 when out of range,
			// and preserve feed flags so author RSS/Atom feeds are still served.
			// See https://github.com/Automattic/co-authors-plus/issues/1109.
			$is_feed         = $wp_query->is_feed;
			$is_comment_feed = $wp_query->is_comment_feed;
			$is_trackback    = $wp_query->is_trackback;
			$is_paged        = $wp_query->is_paged;
			$wp_query->init_query_flags();
			$wp_query->is_author        = true;
			$wp_query->is_archive       = true;
			$wp_query->is_feed          = $is_feed;
			$wp_query->is_comment_feed  = $is_comment_feed;
			$wp_query->is_trackback     = $is_trackback;
			$wp_query->is_paged         = $is_paged;

			if ( ! is_paged() ) {
				add_filter( 'pre_handle_404', '__return_true' );
			}
		} else {
			$wp_query->queried_object = $wp_query->queried_object_id = null;
			$wp_query->is_author      = $wp_query->is_archive = false;

			// Core queries an unknown author_name as post_author = 0, which matches
			// posts bylined only by guest authors. Without this, every slug renders
			// those posts as a paginated archive and feed. With no posts, core sends
			// the 404 itself. Leave wp-admin, where author_name filters the posts list.
			if ( ! is_admin() ) {
				add_filter( 'posts_pre_query', array( $this, 'empty_unknown_author_query' ), 10, 2 );
			}
		}
	}

	/**
	 * Keep the archive's author current while the main query sets up its posts.
	 *
	 * Other loops on the page, such as a Latest Posts block in a sidebar, need
	 * $authordata to stay on each post's own author. setup_postdata() passes the
	 * main query whichever post it's given, so also check the post belongs to it.
	 * That still matches a post on the archive that another loop sets up with
	 * setup_postdata(), which restoring the global post after a loop relies on.
	 *
	 * A clone of the main query, as an inheriting Query Loop block makes when
	 * it renders inside the loop, isn't the main query, so it's left alone.
	 *
	 * @param WP_Post       $post  The post being set up.
	 * @param WP_Query|null $query The query setting up the post.
	 */
	public function fix_author_page_for_main_query_post( $post, $query = null ): void {
		if ( ! $query instanceof WP_Query || ! $query->is_main_query() || ! isset( $post->ID ) ) {
			return;
		}

		if ( in_array( $post->ID, wp_list_pluck( (array) $query->posts, 'ID' ), true ) ) {
			$this->fix_author_page( '' );
		}
	}

	/**
	 * Return no posts for an author archive whose slug matches no user or guest author.
	 *
	 * Hooked to `posts_pre_query` by fix_author_page(), and removed once it has run
	 * for the main query.
	 *
	 * @param WP_Post[]|int[]|null $posts Posts to return instead of querying, or null to query.
	 * @param WP_Query             $query The query.
	 * @return WP_Post[]|int[]|null
	 */
	public function empty_unknown_author_query( $posts, $query ): ?array {
		if ( ! $query->is_main_query() ) {
			return $posts;
		}

		remove_filter( 'posts_pre_query', array( $this, 'empty_unknown_author_query' ), 10 );

		return array();
	}

	/**
	 * Filters the Infinite Scroll settings to remove `author` from the query_args
	 * when we are dealing with a Guest Author
	 *
	 * If this isn't removed, the author id can be sent in place of author_name, and the
	 * normal query interception doesn't work, resulting in incorrect results
	 *
	 * @param  array $settings The existing IS settings to filter
	 * @return array           The filtered IS settings
	 */
	public function filter_infinite_scroll_js_settings( $settings ): array {
		if ( ! is_author() ) {
			return $settings;
		}

		$author = get_queried_object();

		if ( $author && 'guest-author' === $author->type ) {
			unset( $settings['query_args'][ $this->coauthor_taxonomy ] );

			$settings['query_args']['author_name'] = $author->user_nicename;
		}

		return $settings;
	}

	/**
	 * Main function that handles search-as-you-type for adding co-authors
	 */
	public function ajax_suggest(): void {

		if ( ! isset( $_REQUEST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_REQUEST['_wpnonce'] ) ), 'coauthors-search' ) ) {
			wp_send_json( array() );
		}

		// jQuery UI autocomplete uses 'term' parameter.
		$search = isset( $_REQUEST['term'] ) ? strtolower( sanitize_text_field( wp_unslash( $_REQUEST['term'] ) ) ) : '';
		if ( empty( $search ) ) {
			wp_send_json( array() );
		}

		$ignore = array();
		if ( ! empty( $_REQUEST['existing_authors'] ) ) {
			// Not sanitize_text_field(), which strips the octets of a non-ASCII nicename.
			$ignore = array_map( 'wp_strip_all_tags', explode( ',', wp_unslash( $_REQUEST['existing_authors'] ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each item is sanitized by array_map().
		}

		$authors = $this->search_authors( $search, $ignore );
		$results = array();

		foreach ( $authors as $author ) {
			$user_type = 'guest-user';
			if ( $author instanceof WP_User ) {
				$user_type = 'wp-user';
			}

			$result = array(
				'id'       => $author->ID,
				'login'    => $author->user_login,
				'label'    => $author->display_name,
				'value'    => $author->display_name,
				'email'    => $author->user_email,
				'nicename' => $author->user_nicename,
				'avatar'   => get_avatar_url( $author->ID, array( 'user_type' => $user_type ) ),
			);

			/**
			 * Filters one author result in the classic editor search-as-you-type list.
			 *
			 * Use it to change what the list shows, for example the `label`, or to
			 * remove values like the email address. The `nicename` key can't be
			 * changed, because it is the value saved with the post.
			 *
			 * @since 4.2.0
			 *
			 * @param array  $result Author result sent to the browser.
			 * @param object $author The author, a WP_User or guest author object.
			 */
			$filtered = apply_filters( 'coauthors_ajax_suggest_author_data', $result, $author );

			if ( is_array( $filtered ) ) {
				$result = array_merge( $filtered, array( 'nicename' => $result['nicename'] ) );
			}

			$results[] = $result;
		}

		wp_send_json( $results );

	}

	/**
	 * Get matching co-authors based on a search value
	 */
	public function search_authors( $search = '', $ignored_authors = array() ): array {

		// Since 2.7, we're searching against the term description for the fields
		// instead of the user details. If the term is missing, we probably need to
		// back-fill with user details. Let's do this first... easier than running
		// an upgrade script that could break on a lot of users
		$args        = array(
			'count_total'    => false,
			'search'         => sprintf( '*%s*', $search ),
			'search_columns' => array(
				'ID',
				'display_name',
				'user_email',
				'user_login',
			),
			'capability'     => array( apply_filters( 'coauthors_edit_author_cap', 'edit_posts' ) ),
			'fields'         => 'all_with_meta',
		);
		$found_users = get_users( $args );

		foreach ( $found_users as $found_user ) {
			$term = $this->get_author_term( $found_user );
			if ( empty( $term ) || empty( $term->description ) ) {
				$this->update_author_term( $found_user );
			}
		}

		$args = array(
			'search' => $search,
			'get'    => 'all',
			'number' => 10,
		);
		$args = apply_filters( 'coauthors_search_authors_get_terms_args', $args );
		add_filter( 'terms_clauses', array( $this, 'filter_terms_clauses' ) );
		$found_terms = get_terms( array_merge( array( 'taxonomy' => $this->coauthor_taxonomy ), $args ) );
		remove_filter( 'terms_clauses', array( $this, 'filter_terms_clauses' ) );

		if ( empty( $found_terms ) ) {
			return array();
		}

		// Get the guest author objects
		$found_users = array();
		foreach ( $found_terms as $found_term ) {
			$found_user = $this->get_coauthor_by_term( $found_term );
			if ( ! empty( $found_user ) ) {
				$found_users[ $found_user->user_login ] = $found_user;
			}
		}

		// Allow users to always filter out certain users if needed (e.g. administrators)
		$ignored_authors = apply_filters( 'coauthors_edit_ignored_authors', $ignored_authors );
		foreach ( $found_users as $key => $found_user ) {
			// Make sure the user is contributor and above (or a custom cap)
			if ( in_array( $found_user->user_nicename, $ignored_authors, true ) ) { // AJAX sends a list of already present *users_nicenames*
				unset( $found_users[ $key ] );
			} elseif ( 'wpuser' === $found_user->type && false === $found_user->has_cap( apply_filters( 'coauthors_edit_author_cap', 'edit_posts' ) ) ) {
				unset( $found_users[ $key ] );
			}
		}
		return $found_users;
	}

	/**
	 * Modify get_terms() to LIKE against the term description instead of the term name
	 *
	 * @since 3.0
	 */
	public function filter_terms_clauses( $pieces ) {

		$pieces['where'] = str_replace( 't.name LIKE', 'tt.description LIKE', $pieces['where'] );
		return $pieces;
	}

	/**
	 * Functions to add scripts and css
	 */
	public function enqueue_scripts( $hook_suffix ): void {
		global $pagenow, $post;

		$post_type = $this->get_current_post_type();
		if ( ! $this->is_valid_page() || ! $this->is_post_type_enabled( $post_type ) || ! $this->current_user_can_set_authors( $post_type ) ) {
			return;
		}

		// jquery-ui-sortable depends on jquery, and is enqueued without a group,
		// so jQuery is still resolved into the head. Enqueuing it here as well
		// added nothing.
		wp_enqueue_script( 'jquery-ui-sortable' );
		wp_enqueue_style( 'co-authors-plus-css', plugins_url( 'css/co-authors-plus.css', COAUTHORS_PLUS_FILE ), false, COAUTHORS_PLUS_VERSION );
		wp_enqueue_script( 'co-authors-plus-js', plugins_url( 'js/co-authors-plus.js', COAUTHORS_PLUS_FILE ), array( 'jquery', 'jquery-ui-autocomplete' ), COAUTHORS_PLUS_VERSION, true );

		$js_strings = array(
			'edit_label'      => __( 'Edit', 'co-authors-plus' ),
			'delete_label'    => __( 'Remove', 'co-authors-plus' ),
			'confirm_delete'  => __( 'Are you sure you want to remove this author?', 'co-authors-plus' ),
			'input_box_title' => __( 'Click to change this author, or drag to change their position', 'co-authors-plus' ),
			'search_box_text' => __( 'Search for an author', 'co-authors-plus' ),
			'help_text'       => __( 'Click on an author to change them. Drag to change their order. Click on <strong>Remove</strong> to remove them.', 'co-authors-plus' ),
		);
		wp_localize_script( 'co-authors-plus-js', 'coAuthorsPlusStrings', $js_strings );

	}

	/**
	 * load-edit.php is when the screen has been set up
	 */
	public function load_edit(): void {

		$screen = get_current_screen();
		if ( in_array( $screen->post_type, $this->supported_post_types() ) ) {
			add_filter( 'views_' . $screen->id, array( $this, 'filter_views' ) );
		}
	}

	/**
	 * Filter the view links that appear at the top of the Manage Posts view
	 *
	 * @since 3.0
	 */
	public function filter_views( $views ) {

		if ( array_key_exists( 'mine', $views ) ) {
			return $views;
		}

		$views     = array_reverse( $views );
		$all_view  = array_pop( $views );
		$mine_args = array(
			'author_name' => wp_get_current_user()->user_nicename,
		);
		if ( 'post' !== get_post_type() ) {
			$mine_args['post_type'] = get_current_screen()->post_type;
		}
		if ( ! empty( $_REQUEST['author_name'] ) && wp_get_current_user()->user_nicename == $_REQUEST['author_name'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only highlights the current view.
			$class = ' class="current"';
		} else {
			$class = '';
		}
		$views['mine'] = '<a' . $class . ' href="' . esc_url( add_query_arg( array_map( 'rawurlencode', $mine_args ), admin_url( 'edit.php' ) ) ) . '">' . __( 'Mine', 'co-authors-plus' ) . '</a>';

		$views['all'] = str_replace( $class, '', $all_view );
		$views        = array_reverse( $views );

		return $views;
	}

	/**
	 * Prevent WordPress from counting users' posts for Users table column that
	 * is removed by the `_filter_manage_users_columns` method.
	 *
	 * @return void
	 */
	public function load_users_screen(): void {
		add_filter( 'pre_count_many_users_posts', array( $this, 'bypass_user_post_count' ), 10, 2 );
		add_filter( 'users_have_additional_content', array( $this, 'filter_users_have_additional_content' ), 10, 2 );
		add_action( 'delete_user_form', array( $this, 'delete_user_form_note' ), 10, 2 );
	}

	/**
	 * Count a user's bylines as content on the Delete Users screen.
	 *
	 * WordPress only checks post_author, so a user who is only a later co-author
	 * would get no choice to reassign their bylines. The byline of a linked guest
	 * author counts too, since it's deleted with the user.
	 *
	 * @param bool  $has_content Whether the users have additional content.
	 * @param int[] $user_ids    IDs of the users being deleted.
	 * @return bool
	 */
	public function filter_users_have_additional_content( $has_content, $user_ids ) {
		if ( $has_content ) {
			return $has_content;
		}

		$term_ids = array();
		foreach ( (array) $user_ids as $user_id ) {
			$user = get_user_by( 'id', $user_id );
			if ( ! $user ) {
				continue;
			}

			$user_term  = $this->shares_term_with_unlinked_guest_author( $user ) ? false : $this->get_author_term( $user );
			$guest_term = $this->get_author_term( $this->get_linked_guest_author( $user ) );
			$term_ids   = array_merge( $term_ids, wp_list_pluck( array_filter( array( $user_term, $guest_term ) ), 'term_id' ) );
		}

		if ( ! $term_ids ) {
			return $has_content;
		}

		// Term counts can include revisions, so look for a real post.
		$query = new WP_Query(
			array(
				'post_type'      => $this->supported_post_types(),
				// Reassigning reaches trashed posts too, so count them.
				'post_status'    => array_values( array_diff( get_post_stati(), array( 'auto-draft' ) ) ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Runs once per user on the Delete Users screen.
					array(
						'taxonomy' => $this->coauthor_taxonomy,
						'field'    => 'term_id',
						'terms'    => $term_ids,
					),
				),
			)
		);

		return ! empty( $query->posts );
	}

	/**
	 * Explain on the Delete Users screen what happens to bylines and linked guest authors.
	 *
	 * @param WP_User $current_user The current user.
	 * @param int[]   $user_ids     IDs of the users being deleted.
	 */
	public function delete_user_form_note( $current_user, $user_ids = array() ): void {
		$guest_authors = array();
		foreach ( (array) $user_ids as $user_id ) {
			$user = get_user_by( 'id', $user_id );
			if ( ! $user ) {
				continue;
			}
			$guest_author = $this->get_linked_guest_author( $user );
			if ( $guest_author ) {
				$guest_authors[] = array( $user, $guest_author );
			}
		}
		?>
		<div class="coauthors-delete-user-note">
			<p><strong><?php esc_html_e( 'Co-authors:', 'co-authors-plus' ); ?></strong></p>
			<ul class="ul-disc">
				<li><?php esc_html_e( 'Each user is removed from every byline they are on, including posts where they are not the main author.', 'co-authors-plus' ); ?></li>
				<li><?php esc_html_e( 'If you attribute the content to another user, that user takes their place on each byline, in the same position. If that user is already on the byline, the deleted user is just removed.', 'co-authors-plus' ); ?></li>
				<li><?php esc_html_e( 'If you delete the content, a post shared with another co-author who has an account is kept and given to that co-author. Other posts and pages go to the trash, and other post types are deleted permanently, unless they are set to be kept.', 'co-authors-plus' ); ?></li>
				<?php foreach ( $guest_authors as list( $user, $guest_author ) ) : ?>
					<li>
						<?php
						printf(
							/* translators: 1: User login. 2: Guest author display name. */
							esc_html__( '%1$s is linked to the guest author %2$s. The guest author will be deleted too and removed from every byline it is on, whichever option you choose. If you attribute the content, the other user takes its place. To keep the guest author, remove the link first.', 'co-authors-plus' ),
							'<strong>' . esc_html( $user->user_login ) . '</strong>',
							'<strong>' . esc_html( $guest_author->display_name ) . '</strong>'
						);
						?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php
	}

	/**
	 * Get the guest author linked to a user, if guest authors are enabled.
	 *
	 * @param WP_User $user The user.
	 * @return object|false The guest author, or false if there is none.
	 */
	private function get_linked_guest_author( WP_User $user ) {
		if ( ! $this->is_guest_authors_enabled() ) {
			return false;
		}

		$guest_author = $this->guest_authors->get_guest_author_by( 'linked_account', $user->user_login );

		return is_object( $guest_author ) ? $guest_author : false;
	}

	/**
	 * Return empty counts for `count_users_many_posts()`, to bypass the heavy
	 * and unused query results.
	 *
	 * @param string[]|null $counts   Post counts.
	 * @param array         $user_ids User IDs to return counts for.
	 * @return array
	 */
	public function bypass_user_post_count( $counts, $user_ids ) {
		return array_fill_keys(
			array_map( 'absint', $user_ids ),
			0
		);
	}

	/**
	 * Adds necessary javascript variables to admin pages
	 */
	public function js_vars(): void {

		$post_type = $this->get_current_post_type();
		if ( ! $this->is_valid_page() || ! $this->is_post_type_enabled( $post_type ) || ! $this->current_user_can_set_authors( $post_type ) ) {
			return;
		}
		?>
			<script type="text/javascript">
				// AJAX link used for the autosuggest
				var coAuthorsPlus_ajax_suggest_link =
				<?php
				echo wp_json_encode(
					add_query_arg(
						array(
							'action'    => 'coauthors_ajax_suggest',
							'post_type' => rawurlencode( get_post_type() ),
						),
						wp_nonce_url( 'admin-ajax.php', 'coauthors-search' )
					)
				);
				?>
				;
			</script>
		<?php
	}

	/**
	 * Helper to only add javascript to necessary pages. Avoids bloat in admin.
	 *
	 * @return bool
	 */
	public function is_valid_page(): bool {
		global $pagenow;

		return in_array( $pagenow, $this->_pages_whitelist );
	}

	/**
	 * Builds list of capabilities that CAP should filter.
	 *
	 * Will only work after $this->supported_post_types has been populated.
	 * Will only run once per request, and then cache the result.
	 * The result is cached in $this->to_be_filtered_caps since CoAuthors_Plus is only instantiated once and stored as a global.
	 *
	 * @deprecated 4.2.0 No longer used, co-author caps are handled by filter_map_meta_cap().
	 *
	 * @return array caps that CAP should filter
	 */
	public function get_to_be_filtered_caps(): array {
		_deprecated_function( __METHOD__, '4.2.0', 'CoAuthors_Plus::filter_map_meta_cap()' );

		if ( ! empty( $this->supported_post_types() ) && empty( $this->to_be_filtered_caps ) ) {
			$this->to_be_filtered_caps[] = 'edit_post'; // Need to filter this too, unfortunately: http://core.trac.wordpress.org/ticket/22415
			$this->to_be_filtered_caps[] = 'read_post';

			foreach ( $this->supported_post_types() as $single ) {
				$obj = get_post_type_object( $single );
				if ( $obj ) {
					$this->to_be_filtered_caps[] = $obj->cap->edit_post;
					$this->to_be_filtered_caps[] = $obj->cap->edit_others_posts; // This as well: http://core.trac.wordpress.org/ticket/22417
					$this->to_be_filtered_caps[] = $obj->cap->read_post;
				}
			}

			$this->to_be_filtered_caps = array_unique( $this->to_be_filtered_caps );
		}

		return $this->to_be_filtered_caps;
	}

	/**
	 * Allows co-authors to edit and delete the posts they're co-authors of.
	 *
	 * When the user is not the post author, WordPress asks for edit_others_posts
	 * or delete_others_posts. A co-author should be treated like the post author,
	 * so we ask for edit_posts or delete_posts instead. The status caps (such as
	 * edit_published_posts or delete_private_posts) are kept, so the user's own
	 * role still decides what they can do.
	 *
	 * This also covers read_post on drafts and pending posts, since core maps it to
	 * edit_post. Private posts still need read_private_posts, same as before.
	 *
	 * @since 4.2.0
	 *
	 * @param string[] $caps    Primitive caps required by the user.
	 * @param string   $cap     Capability being checked.
	 * @param int      $user_id User ID.
	 * @param array    $args    Extra arguments, the first one is the post ID.
	 * @return string[] Primitive caps required by the user.
	 */
	public function filter_map_meta_cap( $caps, $cap, $user_id, $args ) {
		if ( empty( $args ) && $user_id && is_admin() ) {
			return $this->maybe_allow_coauthor_save( $caps, $cap, (int) $user_id );
		}

		$actions = array(
			'edit_post'   => 'edit',
			'edit_page'   => 'edit',
			'delete_post' => 'delete',
			'delete_page' => 'delete',
		);
		if ( ! isset( $actions[ $cap ] ) || empty( $args[0] ) || ! $user_id ) {
			return $caps;
		}

		$post = get_post( $args[0] );
		if ( ! $post || 'revision' === $post->post_type || (int) $post->post_author === (int) $user_id ) {
			return $caps;
		}

		$post_type = get_post_type_object( $post->post_type );
		if ( ! $post_type || ! $post_type->map_meta_cap || ! $this->is_post_type_enabled( $post->post_type ) ) {
			return $caps;
		}

		$action = $actions[ $cap ];
		$key    = array_search( $post_type->cap->{ $action . '_others_posts' }, $caps, true );
		if ( false === $key || ! is_coauthor_for_post( $user_id, $post->ID ) ) {
			return $caps;
		}

		$caps[ $key ] = $post_type->cap->{ $action . '_posts' };

		// Like core does for the post author, a trashed post that was published or
		// scheduled still needs the published cap.
		if ( 'trash' === $post->post_status && in_array( get_post_meta( $post->ID, '_wp_trash_meta_status', true ), array( 'publish', 'future' ), true ) ) {
			$caps[] = $post_type->cap->{ $action . '_published_posts' };
		}

		return $caps;
	}

	/**
	 * Notes the post being saved once core has verified its save nonce.
	 *
	 * Core's post.php verifies the update-post_{ID} nonce before it saves a post
	 * from the classic editor (editpost) or stores a preview (preview), and both
	 * then reach _wp_translate_postdata(). Any other nonce check clears it.
	 *
	 * @since 4.2.0
	 *
	 * @param int|string $action The nonce action.
	 * @param int|false  $result Whether the nonce is valid.
	 */
	public function allow_coauthor_save( $action, $result ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Core has just verified the nonce.
		$post_id = isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0;

		$this->coauthor_save_post_id = ( $result && $post_id && 'update-post_' . $post_id === $action ) ? $post_id : 0;
	}

	/**
	 * Lets a co-author save a post they're co-author of from the classic editor.
	 *
	 * Core checks the edit_others_posts cap in _wp_translate_postdata() when the
	 * submitted post_author is not the current user, which is always true for a
	 * co-author who is not the post author. We only allow it for the post whose
	 * save nonce core has just verified, only when the post author is not
	 * changed, and only for the first check after the nonce, which is the one in
	 * _wp_translate_postdata(). Other admin requests, and later checks in the same
	 * save such as the sticky handling in edit_post(), see the user's own caps.
	 *
	 * @since 4.2.0
	 *
	 * @param string[] $caps    Primitive caps required by the user.
	 * @param string   $cap     Capability being checked.
	 * @param int      $user_id User ID.
	 * @return string[] Primitive caps required by the user.
	 */
	private function maybe_allow_coauthor_save( $caps, $cap, int $user_id ): array {
		if ( ! $this->coauthor_save_post_id || did_action( 'pre_post_update' ) ) {
			return $caps;
		}

		$post = get_post( $this->coauthor_save_post_id );
		if ( ! $post || 'revision' === $post->post_type || ! $this->is_post_type_enabled( $post->post_type ) ) {
			return $caps;
		}

		$post_type = get_post_type_object( $post->post_type );
		if ( ! $post_type || $cap !== $post_type->cap->edit_others_posts ) {
			return $caps;
		}

		// Only the first check after the nonce.
		$this->coauthor_save_post_id = 0;

		// Core verified the nonce before allow_coauthor_save() ran.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['post_author'] ) ) {
			return $caps;
		}

		$submitted_author = absint( ! empty( $_POST['post_author_override'] ) ? $_POST['post_author_override'] : $_POST['post_author'] );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// Core skips the check for the post author, so they never need the grant.
		if ( (int) $post->post_author === $user_id || (int) $post->post_author !== $submitted_author || ! is_coauthor_for_post( $user_id, $post->ID ) ) {
			return $caps;
		}

		return array( $post_type->cap->edit_posts );
	}

	/**
	 * Allows guest authors to edit the post they're co-authors of
	 *
	 * @deprecated 4.2.0 Co-author caps are now handled by filter_map_meta_cap().
	 *
	 * @param array $allcaps All the capabilities of the user.
	 * @param array $caps    Unused.
	 * @param array $args    Unused.
	 * @return array Unchanged capabilities.
	 */
	public function filter_user_has_cap( $allcaps, $caps = array(), $args = array() ) {
		_deprecated_function( __METHOD__, '4.2.0', 'CoAuthors_Plus::filter_map_meta_cap()' );

		return $allcaps;
	}

	/**
	 * Get the author term for a given co-author
	 *
	 * @since 3.0
	 *
	 * @param object $coauthor The co-author object
	 * @return object|false $author_term The author term on success
	 */
	public function get_author_term( $coauthor ) {

		if ( ! is_object( $coauthor ) ) {
			return;
		}

		$cache_key = 'author-term-' . $coauthor->user_nicename;
		$term      = wp_cache_get( $cache_key, 'co-authors-plus' );

		if ( false === $term ) {
			// See if the prefixed term is available, otherwise default to just the nicename
			$term = get_term_by( 'slug', Prefix::prefix_slug( $coauthor->user_nicename ), $this->coauthor_taxonomy );
			if ( ! $term ) {
				$term = get_term_by( 'slug', $coauthor->user_nicename, $this->coauthor_taxonomy );
			}
			wp_cache_set( $cache_key, $term, 'co-authors-plus' );
		}

		// The slug cap-foo is foo's prefixed term, not cap-foo's, unless the term holds cap-foo's login.
		if (
			$term
			&& $term->slug === $coauthor->user_nicename
			&& Prefix::slug_has_prefix( $term->slug )
			&& $term->name !== $coauthor->user_login
		) {
			return false;
		}

		// A user with the same nicename as a guest author has an unprefixed term instead, with their login as its name.
		if (
			$term
			&& $coauthor instanceof WP_User
			&& (
				$this->is_other_guest_authors_nicename( Prefix::strip_slug_prefix( $term->slug ), $coauthor )
				|| ( $term->slug === $coauthor->user_nicename && $this->is_other_guest_authors_nicename( $term->slug, $coauthor ) )
			)
		) {
			$own_term = Prefix::slug_has_prefix( $coauthor->user_nicename ) ? false : get_term_by( 'slug', $coauthor->user_nicename, $this->coauthor_taxonomy );

			return $own_term && $own_term->term_id !== $term->term_id && $own_term->name === $coauthor->user_login ? $own_term : false;
		}

		return $term;
	}

	/**
	 * Get the co-author an author term belongs to.
	 *
	 * A term slug isn't a nicename. cap-foo is foo's term even if a user's nicename
	 * is cap-foo, so a user found by the whole slug has to own the term.
	 *
	 * @since 4.2.1
	 * @internal
	 *
	 * @param WP_Term $term The author term.
	 * @return object|false The co-author on success.
	 */
	public function get_coauthor_by_term( $term ) {
		$nicename = Prefix::strip_slug_prefix( $term->slug );

		if ( ! Prefix::slug_has_prefix( $nicename ) ) {
			$coauthor = $this->get_coauthor_by( 'user_nicename', $nicename );
			$user     = $coauthor instanceof WP_User ? $coauthor : ( $coauthor->wp_user ?? null );

			// A guest author with a prefixed term can share a nicename with the user whose unprefixed term this is.
			$is_owner_known = $coauthor && ( $nicename !== $term->slug || $this->owns_author_term( $coauthor, $term ) );

			// The term name is its owner's login. Checking it avoids the uncached user lookup below.
			if ( $is_owner_known && ( ! $user || $user->user_login === $term->name || ( $user !== $coauthor && $coauthor->user_nicename === $nicename ) ) ) {
				return $coauthor;
			}

			// It could instead be a user's unprefixed term.
			$user = get_user_by( 'slug', $term->slug );
			if ( $user && $this->owns_author_term( $user, $term ) ) {
				return $this->get_coauthor_for_user( $user );
			}

			// A user's unprefixed term isn't the guest author's once the user's nicename changes.
			if ( ! $is_owner_known && $coauthor && ! $coauthor instanceof WP_User ) {
				$named_user = get_user_by( 'login', $term->name );
				if ( sanitize_title( $term->name ) !== $nicename || ( $named_user && $named_user->ID !== $this->extract_wp_user_id( $coauthor ) ) ) {
					return false;
				}
			}

			return $coauthor;
		}//end if

		// A doubled prefix means the co-author's own user_nicename starts with
		// 'cap-'. e.g. "Cap Ri" -> "cap-cap-ri". So cap-cap-ri is never ri's term.
		foreach ( array( $term->slug, $nicename ) as $value ) {
			$coauthor = $this->get_coauthor_by( 'user_nicename', $value );
			if ( $coauthor && ! $coauthor instanceof WP_User ) {
				// Editing a guest author doesn't clear the cached lookup by whole slug.
				$coauthor = $this->get_coauthor_by( 'ID', $coauthor->ID );
			}

			if ( $coauthor && $this->owns_author_term( $coauthor, $term ) ) {
				return $coauthor;
			}
		}

		return false;
	}

	/**
	 * Whether an author term is a co-author's own, or their linked user's.
	 *
	 * @param object|false $coauthor The co-author.
	 * @param WP_Term      $term     The author term.
	 * @return bool
	 */
	private function owns_author_term( $coauthor, $term ): bool {
		foreach ( array( $coauthor, $coauthor->wp_user ?? null ) as $owner ) {
			$own_term = $this->get_author_term( $owner );
			if ( $own_term && $own_term->term_id === $term->term_id ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Update the author term for a given co-author
	 *
	 * @since 3.0
	 *
	 * @param object $coauthor The co-author object (user or guest author)
	 * @return object|false $success Term object if successful, false if not
	 */
	public function update_author_term( $coauthor ) {

		if ( ! is_object( $coauthor ) ) {
			return false;
		}

		// Update the taxonomy term to include details about the user for searching
		$search_values = array();
		foreach ( $this->ajax_search_fields as $search_field ) {
			$search_values[] = $coauthor->$search_field;
		}
		$term_description = implode( ' ', $search_values );

		if ( $term = $this->get_author_term( $coauthor ) ) {
			if ( $term->description != $term_description ) {
				wp_update_term( $term->term_id, $this->coauthor_taxonomy, array( 'description' => $term_description ) );
			}
		} else {
			$coauthor_slug = Prefix::prefix_slug( $coauthor->user_nicename );

			// The prefixed slug is for the guest author with the same nicename. Without it, they have the unprefixed
			// one, and a 'cap-' one is for someone else.
			if ( $coauthor instanceof WP_User && $this->is_other_guest_authors_nicename( $coauthor->user_nicename, $coauthor ) ) {
				$prefixed_term = get_term_by( 'slug', $coauthor_slug, $this->coauthor_taxonomy );
				$coauthor_slug = $coauthor->user_nicename;

				if ( ! $prefixed_term || Prefix::slug_has_prefix( $coauthor_slug ) || get_term_by( 'slug', $coauthor_slug, $this->coauthor_taxonomy ) ) {
					return false;
				}
			}

			$args          = array(
				'slug'        => $coauthor_slug,
				'description' => $term_description,
			);

			$new_term = wp_insert_term( $coauthor->user_login, $this->coauthor_taxonomy, $args );

			if ( is_wp_error( $new_term ) ) {
				return $new_term;
			}
		}//end if
		wp_cache_delete( 'author-term-' . $coauthor->user_nicename, 'co-authors-plus' );
		return $this->get_author_term( $coauthor );
	}

	/**
	 * Refresh a co-author's author term when their user profile is updated.
	 *
	 * The author term description stores the user's searchable fields (display
	 * name, email, login). Without this, editing a user's profile leaves that
	 * description, and the cached term in the persistent 'co-authors-plus' object
	 * cache group, stale until a manual cache flush, so the author search keeps
	 * matching the old details. Only an existing co-author term is refreshed;
	 * users who are not co-authors do not get a term created here, to avoid
	 * unbounded term growth on sites with large, low-privilege user bases.
	 *
	 * @since 4.1.0
	 *
	 * @param int $user_id The ID of the updated user.
	 * @return void
	 */
	public function update_author_term_on_profile_update( $user_id ): void {
		$user = get_user_by( 'id', $user_id );
		if ( ! $user ) {
			return;
		}
		if ( $this->get_author_term( $user ) ) {
			$this->update_author_term( $user );
		}
	}

	/**
	 * Filter Edit Flow's 'ef_calendar_item_information_fields' to add co-authors
	 *
	 * @see https://github.com/Automattic/Co-Authors-Plus/issues/2
	 *
	 * @param array $information_fields
	 * @param int   $post_id
	 * @return array
	 */
	public function filter_ef_calendar_item_information_fields( $information_fields, $post_id ): array {

		// Don't add the author row again if another plugin has removed
		if ( ! array_key_exists( $this->coauthor_taxonomy, $information_fields ) ) {
			return $information_fields;
		}

		$co_authors = get_coauthors( $post_id );
		if ( count( $co_authors ) > 1 ) {
			$information_fields[ $this->coauthor_taxonomy ]['label'] = __( 'Authors', 'co-authors-plus' );
		}
		$co_authors_names = '';
		foreach ( $co_authors as $co_author ) {
			$co_authors_names .= $co_author->display_name . ', ';
		}
		$information_fields[ $this->coauthor_taxonomy ]['value'] = rtrim( $co_authors_names, ', ' );
		return $information_fields;
	}

	/**
	 * Filter Edit Flow's 'ef_story_budget_term_column_value' to add co-authors to the story budget
	 *
	 * @see https://github.com/Automattic/Co-Authors-Plus/issues/2
	 *
	 * @param string $column_name
	 * @param object $post
	 * @param object $parent_term
	 * @return string
	 */
	public function filter_ef_story_budget_term_column_value( $column_name, $post, $parent_term ): string {

		// We only want to modify the 'author' column
		if ( $this->coauthor_taxonomy != $column_name ) {
			return $column_name;
		}

		$co_authors       = get_coauthors( $post->ID );
		$co_authors_names = '';
		foreach ( $co_authors as $co_author ) {
			$co_authors_names .= $co_author->display_name . ', ';
		}
		return rtrim( $co_authors_names, ', ' );
	}

	/**
	 * Filter non-native users added by Co-Author-Plus in Jetpack
	 *
	 * @since 3.1
	 *
	 * @param array $og_tags Required. Array of Open Graph Tags.
	 * @param array $image_dimensions Optional. Dimensions for images used.
	 * @return array Open Graph Tags either as they were passed or updated.
	 */
	public function filter_jetpack_open_graph_tags( $og_tags, $image_dimensions = array() ): array {

		if ( is_author() ) {
			$author = get_queried_object();

			if ( $author !== null ) {
				$og_tags['og:title']           = $author->display_name;
				$og_tags['og:url']             = get_author_posts_url( $author->ID, $author->user_nicename );
				$og_tags['og:description']     = $author->description;
				$og_tags['profile:first_name'] = $author->first_name;
				$og_tags['profile:last_name']  = $author->last_name;
				if ( isset( $og_tags['article:author'] ) ) {
					$og_tags['article:author'] = get_author_posts_url( $author->ID, $author->user_nicename );
				}
			}
		} elseif ( is_singular() && $this->is_post_type_enabled() ) {
			$authors = get_coauthors();
			if ( ! empty( $authors ) ) {
				$author = array_shift( $authors );
				if ( isset( $og_tags['article:author'] ) ) {
					$og_tags['article:author'] = get_author_posts_url( $author->ID, $author->user_nicename );
				}
			}
		}

		// Send back the updated Open Graph Tags
		return apply_filters( 'coauthors_open_graph_tags', $og_tags );
	}

	/**
	 * Retrieve a list of author terms for a single post.
	 *
	 * Grabs a correctly ordered list of co-authors for a single post, appropriately
	 * cached because it requires `wp_get_object_terms()` to succeed.
	 *
	 * @param int $post_id ID of the post for which to retrieve co-authors.
	 * @return array Array of co-author WP_Term objects.
	 */
	public function get_coauthor_terms_for_post( $post_id ): array {

		if ( ! $post_id ) {
			return array();
		}

		$cache_key      = 'coauthors_post_' . $post_id;
		$coauthor_terms = wp_cache_get( $cache_key, 'co-authors-plus' );

		if ( false === $coauthor_terms ) {
			$coauthor_terms = wp_get_object_terms(
				$post_id,
				$this->coauthor_taxonomy,
				array(
					'orderby' => 'term_order',
					'order'   => 'ASC',
				)
			);

			// This usually happens if the taxonomy doesn't exist, which should never happen, but you never know.
			if ( is_wp_error( $coauthor_terms ) ) {
				return array();
			}

			wp_cache_set( $cache_key, $coauthor_terms, 'co-authors-plus' );
		}

		return $coauthor_terms;

	}

	/**
	 * Callback to clear the cache on post save and post delete.
	 *
	 * @param $post_id The Post ID.
	 */
	public function clear_cache( $post_id ): void {
		wp_cache_delete( 'coauthors_post_' . $post_id, 'co-authors-plus' );
	}

	/**
	 * Callback to clear the cache when an object's terms are changed.
	 *
	 * @param $post_id The Post ID.
	 */
	public function clear_cache_on_terms_set( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ): void {

		// We only care about the co-authors taxonomy.
		if ( $this->coauthor_taxonomy !== $taxonomy ) {
			return;
		}

		wp_cache_delete( 'coauthors_post_' . $object_id, 'co-authors-plus' );

	}

	/**
	 * Callback to clear the cache when terms are removed from an object.
	 *
	 * Deleting a term removes it from its posts this way, without set_object_terms.
	 *
	 * @param int    $object_id Object ID.
	 * @param array  $tt_ids    Removed term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy slug.
	 */
	public function clear_cache_on_terms_removed( $object_id, $tt_ids, $taxonomy ): void {
		if ( $this->coauthor_taxonomy === $taxonomy ) {
			$this->clear_cache( $object_id );
		}
	}

	/**
	 * Filter the author archive title so the displayed name reflects the co-author
	 * (including guest authors), while preserving whatever prefix core resolved.
	 *
	 * The third filter argument carries the prefix that core actually used after
	 * `get_the_archive_title_prefix` filters ran, so the core/query-title block's
	 * `showPrefix` toggle is honoured.
	 *
	 * @param string|null $title          Archive title. Core passes null when a
	 *                                    category or tag archive has no queried term.
	 * @param string      $original_title Archive title without prefix. Unused.
	 * @param string      $prefix         Archive title prefix as resolved by core.
	 * @return string Archive title.
	 */
	public function filter_author_archive_title( $title, $original_title = '', $prefix = '' ): string {
		$title = (string) $title;

		// Bail if not an author archive template.
		if ( ! is_author() ) {
			return $title;
		}

		$author_name_var = get_query_var( 'author_name' );
		if ( ! is_string( $author_name_var ) || '' === $author_name_var ) {
			return $title;
		}

		$author_slug = sanitize_title( $author_name_var );
		$author      = $this->get_coauthor_by( 'user_nicename', $author_slug );

		if ( ! is_object( $author ) || empty( $author->display_name ) ) {
			return $title;
		}

		$display_name = esc_html( $author->display_name );

		if ( '' === $prefix ) {
			return $display_name;
		}

		// Match core's `%1$s %2$s` archive-title format. The translatable part
		// is the prefix, which core has already resolved before reaching here.
		return sprintf( '%1$s %2$s', $prefix, $display_name );
	}

	/**
	 * Get the post count for the guest author
	 *
	 * For a linked guest author, this includes the linked user's posts.
	 *
	 * @since 4.2.1 Includes the linked user's posts when the guest author's own term has none.
	 *
	 * @param object $guest_author guest-author object.
	 * @return int post count for the guest author
	 */
	public function get_guest_author_post_count( $guest_author ): int {
		if ( ! is_object( $guest_author ) ) {
			return 0;
		}

		if ( ! empty( $guest_author->linked_account ) ) {
			$user = get_user_by( 'login', $guest_author->linked_account );
			if ( is_object( $user ) ) {
				return count_user_posts( $user->ID ); // phpcs:ignore
			}
		}

		$term = $this->get_author_term( $guest_author );

		return $term ? $term->count : 0;
	}

	/**
	 * Filter to display author image if exists instead of avatar.
	 *
	 * @param $url string Avatar URL
	 * @param $id  int Author ID
	 *
	 * @return array Avatar URL
	 */
	public function filter_pre_get_avatar_data_url( $args, $id ): array {
		global $wp_current_filter;

		if ( isset( $args['url'] ) || ! $id || ! is_numeric( $id ) || ! $this->is_guest_authors_enabled() ) {
			return $args;
		}

		// Do not filter the icon in the admin bar
		if ( doing_filter( 'admin_bar_menu' ) ) {
			return $args;
		}

		// Do not filter when the caller has flagged the lookup as a WP user.
		if ( isset( $args['user_type'] ) && 'wp-user' === $args['user_type'] ) {
			return $args;
		}

		// Do not filter when on the Users admin screens (core handles those).
		$current_screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! is_null( $current_screen ) && isset( $current_screen->parent_base ) && 'users' === $current_screen->parent_base ) {
			return $args;
		}

		// A numeric ID is ambiguous: a WP user ID can collide with a guest-author
		// post ID. Unless the caller has explicitly flagged the lookup as a
		// guest author, defer to WordPress when a matching user exists so core
		// contexts like post locks, the profile screen and heartbeat refreshes
		// keep rendering the correct user's avatar.
		$explicit_guest = isset( $args['user_type'] ) && 'guest-user' === $args['user_type'];
		if ( ! $explicit_guest && get_user_by( 'id', $id ) ) {
			return $args;
		}

		$coauthor = $this->get_coauthor_by( 'id', $id );
		if ( false !== $coauthor && isset( $coauthor->type ) && 'guest-author' === $coauthor->type ) {
			if ( has_post_thumbnail( $id ) ) {
				$args['url'] = get_the_post_thumbnail_url( $id, array( $args['width'], $args['height'] ) );
			} elseif ( isset( $coauthor->user_email ) ) {
				$args['url'] = get_avatar_url( $coauthor->user_email, $args );
			} else {
				$args['url'] = get_avatar_url( '', $args ); // Fallback to default.
			}
		}
		return $args;
	}

	/**
	 * Conditionally Hide Author Term Description
	 *
	 * If the current user does not have the required capability,
	 * hide the author term description by unsetting it.
	 *
	 * @link https://github.com/Automattic/Co-Authors-Plus/issues/930
	 * @param WP_REST_Response $response Response for an individual author taxonomy term.
	 * @return WP_REST_Response $response Same response, possibly mutated to eliminate value of description.
	 */
	public function conditionally_hide_author_term_description( WP_REST_Response $response ): \WP_REST_Response {
		if ( $this->current_user_can_view_author_term_description() ) {
			return $response;
		}

		$data = $response->get_data();

		if ( ! is_array( $data ) || ! array_key_exists( 'description', $data ) ) {
			return $response;
		}

		unset( $data['description'] );

		$response->set_data( $data );

		return $response;
	}

	/**
	 * Remove the description from XML-RPC author terms for users who cannot view it.
	 *
	 * @param array $term Term data prepared for XML-RPC.
	 * @return array
	 */
	public function conditionally_hide_xmlrpc_author_term_description( $term ) {
		if ( $this->coauthor_taxonomy === $term['taxonomy'] && ! $this->current_user_can_view_author_term_description() ) {
			unset( $term['description'] );
		}

		return $term;
	}

	/**
	 * Order author terms by name, for users who cannot view the description they asked to order by.
	 *
	 * @param array $args Arguments for get_terms().
	 * @return array
	 */
	public function filter_author_terms_orderby( $args ) {
		if (
			in_array( $this->coauthor_taxonomy, (array) ( $args['taxonomy'] ?? array() ), true )
			&& is_string( $args['orderby'] ?? null )
			&& 'description' === strtolower( $args['orderby'] )
			&& ! $this->current_user_can_view_author_term_description()
		) {
			$args['orderby'] = 'name';
		}

		return $args;
	}

	/**
	 * Apply the author term order rule to the XML-RPC method that takes an order.
	 *
	 * @param string $method XML-RPC method being called.
	 */
	public function filter_xmlrpc_author_terms_orderby( $method ): void {
		if ( 'wp.getTerms' === $method ) {
			add_filter( 'get_terms_args', array( $this, 'filter_author_terms_orderby' ) );
		}
	}

	/**
	 * Whether the current user can view author term descriptions.
	 *
	 * @return bool
	 */
	private function current_user_can_view_author_term_description(): bool {
		// The description holds every co-author's email address, which core only
		// shows to users who can list users.
		$capability = apply_filters(
			'coauthors_rest_view_description_cap',
			'list_users'
		);

		return current_user_can( $capability );
	}

	/**
	 * Create Bulk Edit Co-Authors box.
	 *
	 * This is used in the Bulk Edit screen to allow users to set Co-Authors
	 * for multiple posts at once.
	 *
	 * @link https://github.com/Automattic/Co-Authors-Plus/issues/551
	 * @param string $column_name The name of the column being edited.
	 * @param string $post_type The post type being edited.
	 * @return void
	 */
	public function _action_bulk_edit_custom_box( string $column_name, string $post_type ): void {
		if ( 'coauthors' !== $column_name || ! $this->is_post_type_enabled( $post_type ) || ! $this->current_user_can_set_authors( $post_type ) ) {
			return;
		}
		?>
		<label class="bulk-edit-group bulk-edit-coauthors">
			<span id="coauthors-bulk-edit-label" class="title"><?php esc_html_e( 'Authors', 'co-authors-plus' ) ?></span>
		</label>
		<div id="coauthors-edit" class="inline-edit-group wp-clearfix hide-if-no-js">
			<p id="coauthors-bulk-edit-desc"><?php echo wp_kses( __( 'Leave the field below blank to keep the Authors unchanged. Any change here will overwrite all previously assigned Authors.', 'co-authors-plus' ), array( 'strong' => array() ) ); ?></p>
			<input type="hidden" name="coauthors-nonce" value="<?php echo esc_attr( wp_create_nonce( 'coauthors-edit' ) ); ?>" />
		</div>
		<?php
	}

	/**
	 * Assign Co-Authors from the bulk edit screen.
	 *
	 * This function is called when the Bulk Edit form is submitted.
	 * It processes the submitted data and updates the Co-Authors for each post.
	 *
	 * Only posts that core actually updated are touched. The submitted post
	 * list also contains posts core skipped because the user cannot edit them
	 * or another user has them locked.
	 *
	 * @link https://github.com/Automattic/Co-Authors-Plus/issues/551
	 * @param array $updated IDs of the posts core updated.
	 * @param array $postarr The shared post data submitted from the bulk edit form.
	 * @return array $updated The updated post IDs, unchanged.
	 */
	public function action_bulk_edit_update_coauthors( array $updated, array $postarr ): array {
		if ( empty( $postarr['coauthors'] ) ) {
			return $updated;
		}

		$coauthors = array_map( 'sanitize_title', (array) $postarr['coauthors'] );

		foreach ( $updated as $post_id ) {
			// The form's post type is only what the list table showed; check each post's own.
			$post_type = get_post_type( $post_id );
			if ( $this->is_post_type_enabled( $post_type ) && $this->current_user_can_set_authors( $post_type ) && current_user_can( 'edit_post', $post_id ) ) {
				$this->add_coauthors( $post_id, $coauthors );
			}
		}

		return $updated;
	}
}
