<?php
/**
 * Admin panel for recruiters setup.
 *
 * @package APFR\Classes
 */

namespace APFR;

defined( 'ABSPATH' ) || exit;

/**
 * Main Class.
 */
class Admin_Panel_For_Recruiters {

	/**
	 * Version.
	 *
	 * @var string
	 */
	public $version = '1.0.0';

	/**
	 * Plugin prefix.
	 *
	 * @var string
	 */
	public static $plugin_prefix = 'APFR';

	/**
	 * Plugin prefix in lowercase.
	 *
	 * @var string
	 */
	public static $plugin_prefix_lowercase = 'apfr';

	/**
	 * Plugin's options array name.
	 *
	 * @var string
	 */
	public static $plugin_option_name = 'settings';

	/**
	 * Text domain.
	 *
	 * @var string
	 */
	private $textdomain = 'admin-panel-for-recruiters';

	/**
	 * Enable/Disable debug mode.
	 *
	 * @var bool
	 */
	private $debug = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->debug = false;
		$this->define_constants();
		$this->init_hooks();
	}

	/**
	 * Hook into actions and filters.
	 *
	 * @return void
	 */
	private function init_hooks() {
		register_activation_hook( APFR_PLUGIN_FILE, array( $this, 'activate' ) );
		register_deactivation_hook( APFR_PLUGIN_FILE, array( $this, 'deactivate' ) );

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );

		add_action( 'init', array( $this, 'create_recruiter_role' ) );
		add_action( 'pre_get_posts', array( $this, 'limit_admin_posts_for_recruiters' ) );
		add_action( 'save_post_post', array( $this, 'enforce_allowed_categories_on_save' ), 10, 1 );
		add_filter( 'rest_pre_insert_post', array( $this, 'enforce_allowed_categories_on_rest_save' ), 10, 2 );
		add_filter( 'rest_post_dispatch', array( $this, 'filter_post_rest_response' ), 10, 3 );
		add_action( 'admin_menu', array( $this, 'remove_menu_items_for_recruiters' ) );
		add_action( 'admin_init', array( $this, 'redirect_recruiters_from_dashboard' ) );
		add_action( 'admin_head', array( $this, 'hide_comments_menu_css' ) );
		add_action( 'wp_before_admin_bar_render', array( $this, 'hide_comments_admin_bar' ) );

		add_filter( 'wp_terms_checklist_args', array( $this, 'filter_categories_checklist' ), 10, 1 );
		add_filter( 'user_has_cap', array( $this, 'restrict_post_editing_capabilities' ), 10, 4 );
		add_filter( 'rest_category_query', array( $this, 'limit_rest_categories_for_recruiters' ), 10, 1 );
		add_filter( 'rest_terms_query', array( $this, 'limit_rest_terms_for_recruiters' ), 10, 2 );
		add_filter( 'wp_count_posts', array( $this, 'filter_post_counts_for_recruiters' ), 10, 2 );
		add_filter( 'wp_dropdown_cats', array( $this, 'filter_category_dropdown_for_recruiters' ), 20, 2 );
		add_filter( 'user_has_cap', array( $this, 'ensure_media_access_for_recruiters' ), 10, 3 );

		// Additional hooks for Gutenberg media support.
		add_filter( 'rest_prepare_attachment', array( $this, 'ensure_attachment_access' ), 10, 3 );
		add_filter( 'ajax_query_attachments_args', array( $this, 'filter_media_library_for_recruiters' ), 10, 1 );
		add_action( 'rest_api_init', array( $this, 'add_rest_media_permissions' ) );
		add_filter( 'rest_pre_dispatch', array( $this, 'handle_media_rest_requests' ), 10, 3 );
		add_action( 'admin_menu', array( $this, 'ensure_media_menu_for_recruiters' ), 5 );
		add_action( 'admin_init', array( $this, 'force_media_capabilities_for_recruiters' ) );

		// Polylang restrictions for recruiters.
		$this->init_recruiter_polylang_hooks();

		// Clear category cache when categories are modified.
		add_action( 'created_category', array( $this, 'clear_category_cache' ) );
		add_action( 'edited_category', array( $this, 'clear_category_cache' ) );
		add_action( 'deleted_category', array( $this, 'clear_category_cache' ) );
	}

	/**
	 * Add access to media library for recruiters.
	 *
	 * @param array $allcaps - Array of all capabilities.
	 * @param array $caps    - Actual capabilities for meta capability.
	 * @param array $args    - Optional parameters passed to has_cap().
	 *
	 * @return array Modified capabilities array.
	 */
	public function ensure_media_access_for_recruiters( $allcaps, $caps, $args ) {
		if ( ! $this->is_current_user_recruiter() ) {
			return $allcaps;
		}

		// Ensure media library access for all capability checks.
		$allcaps['upload_files']       = true;
		$allcaps['edit_files']         = true;
		$allcaps['read_attachments']   = true;
		$allcaps['edit_attachments']   = true;
		$allcaps['delete_attachments'] = true;

		// Handle specific capability requests.
		if ( isset( $args[0] ) ) {
			$requested_cap = $args[0];

			// Grant media-related capabilities.
			if ( in_array( $requested_cap, array( 'upload_files', 'edit_attachments', 'read_attachments', 'delete_attachments', 'edit_files' ), true ) ) {
				$allcaps[ $requested_cap ] = true;
			}

			// Handle attachment-specific capabilities.
			if ( strpos( $requested_cap, 'edit_post' ) !== false || strpos( $requested_cap, 'delete_post' ) !== false ) {
				$post_id = isset( $args[2] ) ? intval( $args[2] ) : 0;
				if ( $post_id && get_post_type( $post_id ) === 'attachment' ) {
					$allcaps[ $requested_cap ] = true;
				}
			}
		}

		return $allcaps;
	}

	/**
	 * Ensure attachment access for REST API.
	 *
	 * @param WP_REST_Response $response - Response object.
	 * @param WP_Post          $post     - Post object.
	 * @param WP_REST_Request  $request  - Request object.
	 * @return WP_REST_Response Modified response.
	 */
	public function ensure_attachment_access( $response, $post, $request ) { //phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( ! $this->is_current_user_recruiter() ) {
			return $response;
		}

		// Ensure attachments are accessible for recruiters.
		return $response;
	}

	/**
	 * Filter media library query for recruiters.
	 *
	 * @param array $query - Query arguments.
	 * @return array Modified query arguments.
	 */
	public function filter_media_library_for_recruiters( $query ) {
		if ( ! $this->is_current_user_recruiter() ) {
			return $query;
		}

		// Allow recruiters to see all media files.
		return $query;
	}

	/**
	 * Add REST API permissions for media.
	 *
	 * @return void
	 */
	public function add_rest_media_permissions() {
		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		// Add custom permissions check for media endpoints.
		add_filter( 'rest_prepare_attachment', array( $this, 'ensure_attachment_rest_access' ), 10, 3 );
		add_filter( 'rest_attachment_query', array( $this, 'filter_attachment_rest_query' ), 10, 2 );
	}

	/**
	 * Ensure attachment REST access for recruiters.
	 *
	 * @param WP_REST_Response $response - Response object.
	 * @param WP_Post          $post     - Post object.
	 * @param WP_REST_Request  $request  - Request object.
	 * @return WP_REST_Response Modified response.
	 */
	public function ensure_attachment_rest_access( $response, $post, $request ) { //phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( ! $this->is_current_user_recruiter() ) {
			return $response;
		}

		// Ensure recruiters can access attachment data.
		return $response;
	}

	/**
	 * Filter attachment REST query for recruiters.
	 *
	 * @param array           $args    - Query arguments.
	 * @param WP_REST_Request $request - Request object.
	 * @return array Modified query arguments.
	 */
	public function filter_attachment_rest_query( $args, $request ) { //phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		if ( ! $this->is_current_user_recruiter() ) {
			return $args;
		}

		// Allow recruiters to query attachments.
		return $args;
	}

	/**
	 * Handle media REST requests for recruiters.
	 *
	 * @param mixed           $result  - Response to replace the requested version with.
	 * @param WP_REST_Server  $server  - Server instance.
	 * @param WP_REST_Request $request - Request used to generate the response.
	 * @return mixed Modified response.
	 */
	public function handle_media_rest_requests( $result, $server, $request ) {
		if ( ! $this->is_current_user_recruiter() ) {
			return $result;
		}

		$route = $request->get_route();

		// Handle media-related REST API routes.
		if ( strpos( $route, '/wp/v2/media' ) !== false ) {
			// Ensure current user can upload files.
			if ( ! current_user_can( 'upload_files' ) ) {
				// Temporarily grant upload capability.
				$user = wp_get_current_user();
				$user->add_cap( 'upload_files' );
				$user->add_cap( 'edit_attachments' );
				$user->add_cap( 'read_attachments' );
			}
		}

		return $result;
	}

	/**
	 * Ensure media menu is visible for recruiters.
	 *
	 * @return void
	 */
	public function ensure_media_menu_for_recruiters() {
		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		// Make sure media menu is accessible for recruiters.
		// WordPress automatically hides media menu if user doesn't have upload_files capability.
		// Since we ensure recruiters have this capability, menu should be visible.
		global $menu;

		// Check if media menu exists and make sure it's visible.
		$media_found = false;
		if ( isset( $menu ) && is_array( $menu ) ) {
			foreach ( $menu as $key => $item ) {
				if ( isset( $item[2] ) && 'upload.php' === $item[2] ) {
					$media_found = true;
					break;
				}
			}
		}

		// If media menu is not found, add it manually.
		if ( ! $media_found ) {
			add_menu_page(
				__( 'Media', 'admin-panel-for-recruiters' ),
				__( 'Media', 'admin-panel-for-recruiters' ),
				'upload_files',
				'upload.php',
				'',
				'dashicons-admin-media',
				10
			);
		}
	}

	/**
	 * Force media capabilities for recruiters in admin_init.
	 *
	 * @return void
	 */
	public function force_media_capabilities_for_recruiters() {
		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		// Force add capabilities to current user if they are a recruiter.
		$user = wp_get_current_user();
		if ( $user && ! $user->has_cap( 'upload_files' ) ) {
			$user->add_cap( 'upload_files' );
			$user->add_cap( 'edit_files' );
			$user->add_cap( 'read_attachments' );
			$user->add_cap( 'edit_attachments' );
			$user->add_cap( 'delete_attachments' );
		}
	}

	/**
	 * Initialize Polylang restriction hooks for recruiters.
	 *
	 * Sets up all the hooks needed to restrict Polylang functionality
	 * when the current user is a recruiter.
	 *
	 * @return void
	 */
	private function init_recruiter_polylang_hooks() {
		add_action( 'admin_init', array( $this, 'restrict_polylang_for_recruiters' ) );

		// Also restrict Yoast SEO admin bar elements.
		add_action( 'wp_before_admin_bar_render', array( $this, 'hide_yoast_admin_bar' ) );
		add_action( 'admin_head', array( $this, 'hide_yoast_admin_bar_css' ) );
	}


	/**
	 * Restrict Polylang functionality for recruiters.
	 *
	 * Prevents recruiters from adding language versions for posts
	 * when Polylang plugin is active.
	 *
	 * @return void
	 */
	public function restrict_polylang_for_recruiters() {
		// Check if Polylang is active.
		if ( ! function_exists( 'pll_languages_list' ) ) {
			return;
		}

		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		// Remove the language metabox from post editor.
		add_action( 'add_meta_boxes', array( $this, 'remove_polylang_metabox' ), 20 );

		// Prevent adding translations via admin bar.
		add_filter( 'pll_admin_bar_menu', '__return_empty_array' );

		// Hide language switcher in admin bar completely.
		add_action( 'wp_before_admin_bar_render', array( $this, 'hide_polylang_admin_bar' ) );

		// Add CSS to hide admin bar language elements.
		add_action( 'admin_head', array( $this, 'hide_polylang_admin_bar_css' ) );

		// Remove language column from posts list.
		add_filter( 'manage_posts_columns', array( $this, 'remove_polylang_columns' ), 20 );

		// Add CSS to hide Polylang elements in posts list.
		add_action( 'admin_head-edit.php', array( $this, 'hide_polylang_posts_list_elements' ) );

		// Prevent bulk language assignment.
		add_filter( 'bulk_actions-edit-post', array( $this, 'remove_polylang_bulk_actions' ) );

		// Hide language switcher in quick edit.
		add_action( 'admin_head-edit.php', array( $this, 'hide_polylang_quick_edit' ) );

		// Prevent REST API language operations.
		add_filter( 'rest_prepare_post', array( $this, 'remove_polylang_rest_data' ), 10, 1 );
	}

	/**
	 * Remove Polylang language metabox for recruiters.
	 *
	 * @return void
	 */
	public function remove_polylang_metabox() {
		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		// Remove language metabox.
		\remove_meta_box( 'ml_box', 'post', 'side' );
		\remove_meta_box( 'pll_posts_list', 'post', 'side' );
	}

	/**
	 * Remove Polylang columns from posts list for recruiters.
	 *
	 * @param array $columns - Array of column headers.
	 * @return array Modified columns array.
	 */
	public function remove_polylang_columns( $columns ) {
		if ( ! $this->is_current_user_recruiter() ) {
			return $columns;
		}

		// Remove language and translations columns with different possible names.
		$polylang_columns = array(
			'language',
			'translations',
			'post_lang',
			'pll_language',
			'pll_translations',
		);

		foreach ( $polylang_columns as $column ) {
			unset( $columns[ $column ] );
		}

		return $columns;
	}

	/**
	 * Remove Polylang bulk actions for recruiters.
	 *
	 * @param array $actions - Array of bulk actions.
	 * @return array Modified actions array.
	 */
	public function remove_polylang_bulk_actions( $actions ) {
		if ( ! $this->is_current_user_recruiter() ) {
			return $actions;
		}

		// Remove language-related bulk actions.
		foreach ( $actions as $key => $action ) {
			if ( strpos( $key, 'set_language' ) !== false || strpos( $key, 'pll_' ) !== false ) {
				unset( $actions[ $key ] );
			}
		}

		return $actions;
	}

	/**
	 * Hide Polylang language elements in quick edit for recruiters.
	 *
	 * @return void
	 */
	public function hide_polylang_quick_edit() {
		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		// Add CSS to hide language-related elements in quick edit.
		echo '<style>
			.inline-edit-row .inline-edit-language,
			.inline-edit-row .pll-quick-edit,
			.inline-edit-row select[name="inline_lang_choice"] {
				display: none !important;
			}
		</style>';
	}

	/**
	 * Hide Polylang elements in posts list for recruiters.
	 *
	 * @return void
	 */
	public function hide_polylang_posts_list_elements() {
		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		// Add CSS to hide all Polylang-related elements in posts list.
		echo '<style>
			/* Hide language flags column */
			.wp-list-table .column-language,
			.wp-list-table .column-translations,
			.wp-list-table .column-post_lang,
			.wp-list-table .column-pll_language,
			.wp-list-table .column-pll_translations,
			/* Hide language flags and translation buttons */
			.wp-list-table .pll-translation-flag,
			.wp-list-table .pll-edit-translation,
			.wp-list-table .pll-add-translation,
			.wp-list-table .translation,
			/* Hide language indicator icons */
			.wp-list-table img[src*="flags/"],
			.wp-list-table .language img,
			/* Hide translation action buttons */
			.wp-list-table a[href*="new_lang"],
			.wp-list-table a[href*="from_post"],
			/* Hide any element containing language flags */
			.wp-list-table td:has(img[src*="flags/"]),
			.wp-list-table th:has(img[src*="flags/"]) {
				display: none !important;
			}
			
			/* Hide specific Polylang classes */
			.pll-language-column,
			.pll-translations-column {
				display: none !important;
			}
		</style>';
	}

	/**
	 * Remove Polylang language data from REST API response for recruiters.
	 *
	 * @param WP_REST_Response $response - Response object.
	 * @return WP_REST_Response Modified response.
	 */
	public function remove_polylang_rest_data( $response ) {
		if ( ! $this->is_current_user_recruiter() ) {
			return $response;
		}

		$data = $response->get_data();

		// Remove language-related data.
		unset( $data['lang'] );
		unset( $data['translations'] );
		unset( $data['pll_sync_post'] );

		$response->set_data( $data );

		return $response;
	}

	/**
	 * Hide Polylang admin bar elements for recruiters.
	 *
	 * @return void
	 */
	public function hide_polylang_admin_bar() {
		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		global $wp_admin_bar;
		if ( $wp_admin_bar ) {
			// Remove various possible Polylang admin bar nodes.
			$wp_admin_bar->remove_node( 'languages' );
			$wp_admin_bar->remove_node( 'pll_languages' );
			$wp_admin_bar->remove_node( 'polylang' );
			$wp_admin_bar->remove_node( 'language-switcher' );
		}
	}

	/**
	 * Add CSS to hide Polylang admin bar elements for recruiters.
	 *
	 * @return void
	 */
	public function hide_polylang_admin_bar_css() {
		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		// Add CSS to hide language-related elements in admin bar.
		echo '<style>
			/* Hide language switcher in admin bar */
			#wp-admin-bar-languages,
			#wp-admin-bar-pll_languages,
			#wp-admin-bar-polylang,
			#wp-admin-bar-language-switcher,
			/* Hide language dropdown in admin bar */
			.wp-admin-bar #wp-admin-bar-polylang-dropdown,
			.wp-admin-bar .ab-item[href*="admin_lang"],
			/* Hide "Show all languages" text and dropdown */
			#wpadminbar .ab-item:contains("Show all languages"),
			#wpadminbar .ab-submenu li a[href*="admin_lang"],
			/* Target the specific dropdown shown in screenshot */
			#wpadminbar li[id*="polylang"],
			#wpadminbar li[id*="language"],
			/* Hide any admin bar item with language flags */
			#wpadminbar .ab-item img[src*="flags/"],
			#wpadminbar .ab-item:has(img[src*="flags/"]) {
				display: none !important;
			}
		</style>';
	}

	/**
	 * Hide Yoast SEO admin bar elements for recruiters.
	 *
	 * @return void
	 */
	public function hide_yoast_admin_bar() {
		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		global $wp_admin_bar;
		if ( $wp_admin_bar ) {
			// Remove various possible Yoast SEO admin bar nodes.
			$wp_admin_bar->remove_node( 'wpseo-menu' );
			$wp_admin_bar->remove_node( 'yoast-seo' );
			$wp_admin_bar->remove_node( 'wpseo-settings' );
			$wp_admin_bar->remove_node( 'wpseo-kwresearch' );
			$wp_admin_bar->remove_node( 'wpseo-analysis' );
			$wp_admin_bar->remove_node( 'wpseo-configuration' );
		}
	}

	/**
	 * Add CSS to hide Yoast SEO admin bar elements for recruiters.
	 *
	 * @return void
	 */
	public function hide_yoast_admin_bar_css() {
		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		// Add CSS to hide Yoast SEO-related elements in admin bar.
		echo '<style>
			/* Hide Yoast SEO admin bar items */
			#wp-admin-bar-wpseo-menu,
			#wp-admin-bar-yoast-seo,
			#wp-admin-bar-wpseo-settings,
			#wp-admin-bar-wpseo-kwresearch,
			#wp-admin-bar-wpseo-analysis,
			#wp-admin-bar-wpseo-configuration,
			/* Hide Yoast SEO dropdown menus */
			.wp-admin-bar #wp-admin-bar-wpseo-menu .ab-submenu,
			/* Hide any admin bar item containing "SEO" */
			#wpadminbar .ab-item[href*="admin.php?page=wpseo"],
			#wpadminbar li[id*="wpseo"],
			#wpadminbar li[id*="yoast"] {
				display: none !important;
			}
		</style>';
	}

	/**
	 * Get allowed category IDs (root category + descendants).
	 *
	 * Returns an array of category IDs that recruiters are allowed to work with,
	 * based on the 'darba-piedavajumi' root category and all its descendants.
	 *
	 * @return array Array of allowed category IDs.
	 */
	private function get_allowed_category_ids() {
		// Use static cache to avoid repeated queries.
		static $cached_ids = null;

		if ( null !== $cached_ids ) {
			return $cached_ids;
		}

		$root = \get_term_by( 'slug', 'darba-piedavajumi', 'category' );
		if ( ! $root || \is_wp_error( $root ) ) {
			$cached_ids = array();
			return $cached_ids;
		}

		// Get all descendants using get_term_children which is more reliable.
		$all_descendants = \get_term_children( $root->term_id, 'category' );

		if ( \is_wp_error( $all_descendants ) ) {
			$all_descendants = array();
		}

		// Also try alternative method to ensure we get all subcategories.
		$descendants_alt = \get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'child_of'   => $root->term_id,
				'fields'     => 'ids',
			)
		);

		if ( ! \is_wp_error( $descendants_alt ) ) {
			$all_descendants = array_merge( $all_descendants, $descendants_alt );
		}

		// Merge root category with all descendants and remove duplicates.
		$cached_ids = array_unique( array_merge( array( $root->term_id ), $all_descendants ) );

		// Convert to integers to ensure consistency.
		$cached_ids = array_map( 'intval', $cached_ids );

		return $cached_ids;
	}

	/**
	 * Clear cached category IDs.
	 *
	 * Called when categories are created, edited, or deleted
	 * to ensure the cache is refreshed.
	 *
	 * @return void
	 */
	public function clear_category_cache() {
		// Reset the static cache in get_allowed_category_ids.
		static $cached_ids;
		$cached_ids = null;
	}

	/**
	 * Create the "Recruiter" user role.
	 *
	 * Adds a custom user role with specific capabilities for managing posts
	 * within allowed categories only.
	 *
	 * @return void
	 */
	public function create_recruiter_role() {
		if ( ! get_role( 'recruiter' ) ) {
			add_role(
				'recruiter',
				'Recruiter',
				array(
					'read'                 => true,
					'edit_posts'           => true,
					'publish_posts'        => true,
					'delete_posts'         => true,
					'edit_others_posts'    => true,
					'edit_published_posts' => true,
					'delete_others_posts'  => true,
					'edit_private_posts'   => true,
					'read_private_posts'   => true,
					'upload_files'         => true,
					'edit_files'           => true,
					// Additional media capabilities for Gutenberg.
					'read_attachments'     => true,
					'edit_attachments'     => true,
					'delete_attachments'   => true,
				)
			);
		} else {
			$role = get_role( 'recruiter' );
			if ( $role ) {
				$role->add_cap( 'upload_files' );
				$role->add_cap( 'edit_files' );
				$role->add_cap( 'read_attachments' );
				$role->add_cap( 'edit_attachments' );
				$role->add_cap( 'delete_attachments' );
			}
		}
	}

	/**
	 * Check if current user is a recruiter.
	 *
	 * Helper method to determine if the current user has the recruiter role.
	 *
	 * @return bool True if user is a recruiter, false otherwise.
	 */
	private function is_current_user_recruiter() {
		$user = wp_get_current_user();
		return $user && in_array( 'recruiter', (array) $user->roles, true );
	}

	/**
	 * Limit admin post list to allowed categories for recruiters.
	 *
	 * Modifies the main query on the admin posts screen to only show posts
	 * from categories that recruiters are allowed to manage.
	 *
	 * @param WP_Query $query - The WP_Query instance.
	 * @return void
	 */
	public function limit_admin_posts_for_recruiters( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		// Only affect Posts screen.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'edit-post' !== $screen->id ) {
			return;
		}

		$categories = $this->get_allowed_category_ids();
		if ( $categories ) {
			$query->set( 'category__in', $categories );
		}
	}

	/**
	 * Filter categories checklist to hide disallowed categories.
	 *
	 * Modifies the category checklist in the post editor to only show
	 * categories that recruiters are allowed to use.
	 *
	 * @param array $args - Checklist arguments.
	 * @return array Modified arguments.
	 */
	public function filter_categories_checklist( $args ) {
		if ( ! $this->is_current_user_recruiter() ) {
			return $args;
		}

		$allowed = $this->get_allowed_category_ids();

		$walker          = new APFR_Walker_Category_Checklist();
		$walker->allowed = $allowed;
		$args['walker']  = $walker;

		return $args;
	}

	/**
	 * Enforce allowed categories on post save.
	 *
	 * Ensures that recruiters can only save posts with categories from
	 * the allowed list. Removes any disallowed categories automatically.
	 *
	 * @param int $post_id - Post ID.
	 * @return void
	 */
	public function enforce_allowed_categories_on_save( $post_id ) {
		// Bail on autosave/revisions.
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		// Skip nonce check for REST API requests (Gutenberg).
		$is_rest_request = defined( 'REST_REQUEST' ) && REST_REQUEST;

		// Verify nonce for classic editor only.
		if ( ! $is_rest_request ) {
			// For classic editor, check various possible nonce fields.
			$nonce_verified = false;

			// Check standard post nonce.
			if ( isset( $_POST['_wpnonce'] ) && wp_verify_nonce( $_POST['_wpnonce'], 'update-post_' . $post_id ) ) {
				$nonce_verified = true;
			}

			// Check meta box nonce.
			if ( ! $nonce_verified && isset( $_POST['meta-box-order-nonce'] ) && wp_verify_nonce( $_POST['meta-box-order-nonce'], 'meta-box-order' ) ) {
				$nonce_verified = true;
			}

			// Check closedpostboxes nonce.
			if ( ! $nonce_verified && isset( $_POST['closedpostboxesnonce'] ) && wp_verify_nonce( $_POST['closedpostboxesnonce'], 'closedpostboxes' ) ) {
				$nonce_verified = true;
			}

			// If none of the nonces verified, return.
			if ( ! $nonce_verified ) {
				return;
			}
		}

		$allowed = $this->get_allowed_category_ids();
		if ( ! $allowed ) {
			return;
		}

		// Get current post categories.
		$current_categories = wp_get_post_categories( $post_id, array( 'fields' => 'ids' ) );

		// For REST API (Gutenberg), we need to be more careful.
		// Don't modify categories if they are already valid.
		if ( $is_rest_request ) {
			// Check if current categories are valid.
			$valid_current = array_intersect( $current_categories, $allowed );

			// Only intervene if current categories are invalid.
			if ( ! empty( $current_categories ) && empty( $valid_current ) ) {
				// Current categories are not allowed, set to root.
				wp_set_post_categories( $post_id, array( $allowed[0] ) );
			} elseif ( empty( $current_categories ) ) {
				// No categories set, assign root.
				wp_set_post_categories( $post_id, array( $allowed[0] ) );
			}
			// If categories are valid, don't touch them.
			return;
		}

		// For classic editor, get from POST data.
		$submitted = isset( $_POST['post_category'] ) ? array_map( 'intval', (array) $_POST['post_category'] ) : $current_categories;

		// Intersect with allowed; if empty, assign root.
		$final = array_values( array_intersect( $submitted, $allowed ) );
		if ( empty( $final ) ) {
			$final = array( $allowed[0] );
		}

		// Only update if categories changed.
		if ( array_diff( $current_categories, $final ) || array_diff( $final, $current_categories ) ) {
			// Persist sanitized categories.
			wp_set_post_categories( $post_id, $final, false );
		}
	}

	/**
	 * Enforce allowed categories on REST API post save (Gutenberg).
	 *
	 * Ensures that recruiters can only save posts with categories from
	 * the allowed list when using Gutenberg editor via REST API.
	 *
	 * @param stdClass        $prepared_post - Post object.
	 * @param WP_REST_Request $request       - Request object.
	 * @return stdClass Modified post object.
	 */
	public function enforce_allowed_categories_on_rest_save( $prepared_post, $request ) {
		if ( ! $this->is_current_user_recruiter() ) {
			return $prepared_post;
		}

		$allowed = $this->get_allowed_category_ids();
		if ( ! $allowed ) {
			return $prepared_post;
		}

		// Get categories from the request.
		$categories = $request->get_param( 'categories' );

		if ( ! empty( $categories ) && is_array( $categories ) ) {
			// Filter categories to only allowed ones.
			$final = array_values( array_intersect( $categories, $allowed ) );

			// If no valid categories, assign root category.
			if ( empty( $final ) ) {
				$final = array( $allowed[0] );
			}

			// Update the prepared post.
			$prepared_post->post_category = $final;
		} elseif ( empty( $categories ) && isset( $prepared_post->ID ) ) {
			// If updating existing post with no categories, check current categories.
			$current_categories = wp_get_post_categories( $prepared_post->ID, array( 'fields' => 'ids' ) );
			$valid_current      = array_intersect( $current_categories, $allowed );

			// Only set root category if current categories are invalid.
			if ( empty( $valid_current ) ) {
				$prepared_post->post_category = array( $allowed[0] );
			}
		} else {
			// If no categories specified for new post, assign root category.
			$prepared_post->post_category = array( $allowed[0] );
		}

		return $prepared_post;
	}

	/**
	 * Filter post REST API response for recruiters.
	 *
	 * Ensures categories in REST responses are filtered for recruiters.
	 *
	 * @param WP_REST_Response $response - Response object.
	 * @param WP_REST_Server   $server   - Server instance.
	 * @param WP_REST_Request  $request  - Request object.
	 * @return WP_REST_Response Modified response.
	 */
	public function filter_post_rest_response( $response, $server, $request ) {
		if ( ! $this->is_current_user_recruiter() ) {
			return $response;
		}

		$route = $request->get_route();

		// Only filter post-related routes.
		if ( ! preg_match( '#/wp/v2/posts#', $route ) ) {
			return $response;
		}

		$allowed = $this->get_allowed_category_ids();
		if ( ! $allowed ) {
			return $response;
		}

		$data = $response->get_data();

		// Handle single post response.
		if ( isset( $data['id'] ) && isset( $data['categories'] ) ) {
			$filtered_categories = array_values( array_intersect( $data['categories'], $allowed ) );
			if ( empty( $filtered_categories ) ) {
				$filtered_categories = array( $allowed[0] );
			}
			$data['categories'] = $filtered_categories;
			$response->set_data( $data );
		} elseif ( is_array( $data ) ) { // Handle multiple posts response.
			foreach ( $data as $key => $post_data ) {
				if ( isset( $post_data['categories'] ) ) {
					$filtered_categories = array_values( array_intersect( $post_data['categories'], $allowed ) );
					if ( empty( $filtered_categories ) ) {
						$filtered_categories = array( $allowed[0] );
					}
					$data[ $key ]['categories'] = $filtered_categories;
				}
			}
			$response->set_data( $data );
		}

		return $response;
	}

	/**
	 * Restrict post editing capabilities for recruiters.
	 *
	 * Prevents recruiters from editing posts that are outside their
	 * allowed categories by modifying user capabilities dynamically.
	 *
	 * @param array   $allcaps - An array of all the user's capabilities.
	 * @param array   $caps    - Actual capabilities for meta capability.
	 * @param array   $args    - Optional parameters passed to has_cap().
	 * @param WP_User $user    - The user object.
	 * @return array Modified capabilities array.
	 */
	public function restrict_post_editing_capabilities( $allcaps, $caps, $args, $user ) {
		$cap     = isset( $args[0] ) ? $args[0] : '';
		$post_id = isset( $args[2] ) ? intval( $args[2] ) : 0;

		if ( ! $post_id || ! in_array( $cap, array( 'edit_post', 'delete_post', 'read_post' ), true ) ) {
			return $allcaps;
		}

		$u = get_user_by( 'id', $user->ID );
		if ( ! $u || ! in_array( 'recruiter', (array) $u->roles, true ) ) {
			return $allcaps;
		}

		$allowed   = $this->get_allowed_category_ids();
		$post_cats = wp_get_post_categories( $post_id, array( 'fields' => 'ids' ) );

		// If post has NO allowed category, deny edit/delete.
		if ( $post_cats && empty( array_intersect( $post_cats, $allowed ) ) ) {
			$allcaps['edit_post']   = false;
			$allcaps['delete_post'] = false;
		}

		return $allcaps;
	}

	/**
	 * Remove menu items that recruiters don't need.
	 *
	 * Hides certain admin menu items from recruiters to simplify
	 * their interface and prevent access to unnecessary features.
	 *
	 * @return void
	 */
	public function remove_menu_items_for_recruiters() {
		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		// Hide Dashboard, Pages, Tools, Comments, etc.
		remove_menu_page( 'index.php' );           // Dashboard.
		remove_menu_page( 'edit-comments.php' );  // Comments.
		remove_menu_page( 'tools.php' );          // Tools.
		remove_menu_page( 'edit.php?post_type=page' ); // Pages.

		// Contact Form 7 - Try multiple possible slugs.
		remove_menu_page( 'admin.php?page=wpcf7' );
		remove_menu_page( 'wpcf7' );

		// Yoast SEO - Try multiple possible slugs.
		remove_menu_page( 'admin.php?page=wpseo_workouts' );
		remove_menu_page( 'wpseo_workouts' );
		remove_menu_page( 'admin.php?page=wpseo_dashboard' );
		remove_menu_page( 'wpseo_dashboard' );

		// Hide Link Checker plugin menu.
		remove_menu_page( 'link-checker-settings' ); // Link Checker.
		remove_menu_page( 'blc_dash' );           // Broken Link Checker (alternative slug).
		remove_menu_page( 'view-broken-links' );  // View Broken Links.
	}

	/**
	 * Add CSS to hide comments menu and notification bubble for recruiters.
	 *
	 * @return void
	 */
	public function hide_comments_menu_css() {
		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		// Add CSS to hide comments menu and notification bubble.
		echo '<style>
			/* Hide comments menu completely */
			#menu-comments,
			.wp-menu-open a[href="edit-comments.php"],
			a[href="edit-comments.php"],
			/* Hide comments notification bubble */
			#menu-comments .update-plugins,
			#menu-comments .awaiting-mod,
			#menu-comments .comment-count,
			#adminmenu .wp-submenu li a[href="edit-comments.php"],
			/* Hide specific elements with comment counts */
			#adminmenu .wp-menu-name:contains("Comments"),
			.wp-menu-name:has(.update-plugins),
			/* Alternative selectors for comment bubbles */
			.update-plugins.count-43,
			.update-plugins.count-*,
			span.update-plugins[title*="comment"],
			span.awaiting-mod,
			/* Hide entire menu item containing comments */
			li#menu-comments {
				display: none !important;
			}
		</style>';
	}

	/**
	 * Hide comments from admin bar for recruiters.
	 *
	 * @return void
	 */
	public function hide_comments_admin_bar() {
		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		global $wp_admin_bar;
		if ( $wp_admin_bar ) {
			// Remove comments from admin bar.
			$wp_admin_bar->remove_node( 'comments' );
		}
	}

	/**
	 * Redirect recruiters from dashboard to posts page.
	 *
	 * Automatically redirects recruiters away from the dashboard (index.php)
	 * to the posts listing page (edit.php) since they don't need dashboard access.
	 *
	 * @return void
	 */
	public function redirect_recruiters_from_dashboard() {
		if ( ! $this->is_current_user_recruiter() ) {
			return;
		}

		// Get the current admin page.
		global $pagenow;

		// Check if we're on the dashboard.
		if ( 'index.php' === $pagenow ) {
			// Redirect to posts page.
			wp_safe_redirect( admin_url( 'edit.php' ) );
			exit;
		}
	}

	/**
	 * Limit categories in REST API for Gutenberg.
	 *
	 * Restricts the categories available in the Gutenberg editor's
	 * category panel to only those allowed for recruiters.
	 *
	 * @param array $args - Query arguments.
	 * @return array Modified query arguments.
	 */
	public function limit_rest_categories_for_recruiters( $args ) {
		if ( ! $this->is_current_user_recruiter() ) {
			return $args;
		}

		$allowed = $this->get_allowed_category_ids();
		if ( ! $allowed ) {
			return $args;
		}

		$args['include']      = $allowed;
		$args['hide_empty']   = false;
		$args['orderby']      = 'name';
		$args['hierarchical'] = true;

		return $args;
	}

	/**
	 * Limit terms in REST API for Gutenberg.
	 *
	 * Fallback filter for any generic terms endpoint that Gutenberg
	 * or plugins might use, specifically for categories.
	 *
	 * @param array           $args    - Query arguments.
	 * @param WP_REST_Request $request - REST request object.
	 * @return array Modified query arguments.
	 */
	public function limit_rest_terms_for_recruiters( $args, $request ) {
		if ( ! $this->is_current_user_recruiter() ) {
			return $args;
		}

		// Apply only to the built-in categories collection.
		$route = $request->get_route();
		if ( false === strpos( $route, '/wp/v2/categories' ) ) {
			return $args;
		}

		$allowed = $this->get_allowed_category_ids();
		if ( ! $allowed ) {
			return $args;
		}

		$args['include']      = $allowed;
		$args['hide_empty']   = false;
		$args['orderby']      = 'name';
		$args['hierarchical'] = true;

		return $args;
	}

	/**
	 * Filter post counts for recruiters.
	 *
	 * Modifies the post status counts (All, Published, Drafts, etc.)
	 * to only include posts from allowed categories for recruiters.
	 *
	 * @param stdClass $counts    - Post counts by status.
	 * @param string   $post_type - Post type.
	 * @return stdClass Modified post counts.
	 */
	public function filter_post_counts_for_recruiters( $counts, $post_type ) {
		if ( 'post' !== $post_type ) {
			return $counts;
		}

		if ( ! $this->is_current_user_recruiter() ) {
			return $counts;
		}

		$allowed = $this->get_allowed_category_ids();
		if ( ! $allowed ) {
			return $counts;
		}

		// Get all registered post statuses.
		$all_statuses = get_post_stati( array(), 'names' );
		$must_have    = array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' );
		$all_statuses = array_values( array_unique( array_merge( $all_statuses, $must_have ) ) );

		$new = new \stdClass();

		// Count posts for each status within allowed categories.
		foreach ( $all_statuses as $status ) {
			$query          = new \WP_Query(
				array(
					'post_type'        => 'post',
					'post_status'      => $status,
					'tax_query'        => array(
						array(
							'taxonomy'         => 'category',
							'field'            => 'term_id',
							'terms'            => $allowed,
							'operator'         => 'IN',
							'include_children' => true,
						),
					),
					'fields'           => 'ids',
					'posts_per_page'   => 1,
					'no_found_rows'    => false,
					'suppress_filters' => true,
				)
			);
			$new->{$status} = (int) $query->found_posts;
		}

		// Ensure all properties exist.
		foreach ( $all_statuses as $status ) {
			if ( ! isset( $new->{$status} ) ) {
				$new->{$status} = 0;
			}
		}

		return $new;
	}

	/**
	 * Filter category dropdown for recruiters.
	 *
	 * Modifies the category dropdown in admin screens to only show
	 * categories that recruiters are allowed to work with.
	 *
	 * @param string $output      - HTML output of the dropdown.
	 * @param array  $parsed_args - Parsed arguments for the dropdown.
	 * @return string Modified HTML output.
	 */
	public function filter_category_dropdown_for_recruiters( $output, $parsed_args ) {
		if ( ! $this->is_current_user_recruiter() ) {
			return $output;
		}

		$output                 = '';
		$parsed_args['include'] = $this->get_allowed_category_ids();

		$option_none_value = $parsed_args['option_none_value'];

		if ( ! isset( $parsed_args['pad_counts'] ) && $parsed_args['show_count'] && $parsed_args['hierarchical'] ) {
			$parsed_args['pad_counts'] = true;
		}

		$tab_index           = $parsed_args['tab_index'];
		$tab_index_attribute = '';
		if ( (int) $tab_index > 0 ) {
			$tab_index_attribute = " tabindex=\"$tab_index\"";
		}

		// Avoid clashes with the 'name' param of get_terms().
		$get_terms_args = $parsed_args;
		unset( $get_terms_args['name'] );
		$categories = get_terms( $get_terms_args );

		$name     = esc_attr( $parsed_args['name'] );
		$class    = esc_attr( $parsed_args['class'] );
		$id       = $parsed_args['id'] ? esc_attr( $parsed_args['id'] ) : $name;
		$required = $parsed_args['required'] ? 'required' : '';

		$aria_describedby_attribute = $parsed_args['aria_describedby'] ? ' aria-describedby="' . esc_attr( $parsed_args['aria_describedby'] ) . '"' : '';

		if ( ! $parsed_args['hide_if_empty'] || ! empty( $categories ) ) {
			$output = "<select $required name='$name' id='$id' class='$class'$tab_index_attribute$aria_describedby_attribute>\n";
		} else {
			$output = '';
		}

		if ( empty( $categories ) && ! $parsed_args['hide_if_empty'] && ! empty( $parsed_args['show_option_none'] ) ) {
			$show_option_none = apply_filters( 'list_cats', $parsed_args['show_option_none'], null ); //phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			$output          .= "\t<option value='" . esc_attr( $option_none_value ) . "' selected='selected'>$show_option_none</option>\n";
		}

		if ( ! empty( $categories ) ) {
			if ( $parsed_args['show_option_all'] ) {
				$show_option_all = apply_filters( 'list_cats', $parsed_args['show_option_all'], null ); //phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				$selected        = ( '0' === (string) $parsed_args['selected'] ) ? " selected='selected'" : '';
				$output         .= "\t<option value='0'$selected>$show_option_all</option>\n";
			}

			if ( $parsed_args['show_option_none'] ) {
				$show_option_none = apply_filters( 'list_cats', $parsed_args['show_option_none'], null ); //phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
				$selected         = selected( $option_none_value, $parsed_args['selected'], false );
				$output          .= "\t<option value='" . esc_attr( $option_none_value ) . "'$selected>$show_option_none</option>\n";
			}

			if ( $parsed_args['hierarchical'] ) {
				$depth = $parsed_args['depth'];
			} else {
				$depth = -1;
			}
			$output .= walk_category_dropdown_tree( $categories, $depth, $parsed_args );
		}

		if ( ! $parsed_args['hide_if_empty'] || ! empty( $categories ) ) {
			$output .= "</select>\n";
		}

		return $output;
	}

	/**
	 * Get plugin settings.
	 *
	 * @return array
	 */
	private function get_plugin_settings() {
		return get_option( self::$plugin_prefix_lowercase . '_' . self::$plugin_option_name );
	}

	/**
	 * Update plugin settings.
	 *
	 * @param string $name  - key.
	 * @param mixed  $value - value.
	 *
	 * @return void
	 */
	private function update_plugin_settings( $name, $value ) {

		if ( ! $name || ! $value ) {
			return;
		}

		$data = $this->get_plugin_settings();

		if ( ! $data || ! is_array( $data ) ) {
			$data = array();
		}

		$data[ $name ] = $value;

		update_option( self::$plugin_prefix_lowercase . '_' . self::$plugin_option_name, $data );
	}

	/**
	 * Run code during plugin activation.
	 *
	 * @return void
	 */
	public function activate() {
	}

	/**
	 * Run code during plugin deactivation.
	 *
	 * @return void
	 */
	public function deactivate() {
	}

	/**
	 * Load client assets.
	 *
	 * @return void
	 */
	public function enqueue_scripts() {
		wp_enqueue_style( self::$plugin_prefix_lowercase . '-style', APFR_PLUGIN_DIR_URL . 'assets/css/style.min.css', array(), $this->version );
		wp_enqueue_script( self::$plugin_prefix_lowercase . '-scripts', APFR_PLUGIN_DIR_URL . 'assets/js/scripts.min.js', array( 'jquery' ), $this->version, true );
	}

	/**
	 * Load admin assets.
	 *
	 * @return void
	 */
	public function enqueue_admin_scripts() {
		wp_enqueue_style( self::$plugin_prefix_lowercase . '-style-admin', APFR_PLUGIN_DIR_URL . 'assets/css/style-admin.min.css', array(), $this->version );
		wp_enqueue_script( self::$plugin_prefix_lowercase . '-scripts-admin', APFR_PLUGIN_DIR_URL . 'assets/js/scripts-admin.min.js', array( 'jquery' ), $this->version, true );
	}

	/**
	 * Define constant.
	 *
	 * @param string      $name  - Constant name.
	 * @param string|bool $value - Constant value.
	 *
	 * @return void
	 */
	private function define( $name, $value ) {
		if ( ! defined( $name ) ) {
			define( $name, $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound
		}
	}

	/**
	 * Define Constants.
	 *
	 * @return void
	 */
	private function define_constants() {
		$this->define( self::$plugin_prefix . '_VERSION', $this->version );
		$this->define( self::$plugin_prefix . '_TEXT_DOMAIN', $this->textdomain );
		$this->define( self::$plugin_prefix . '_PLUGIN_DIR_PATH', plugin_dir_path( APFR_PLUGIN_FILE ) );
		$this->define( self::$plugin_prefix . '_PLUGIN_DIR_URL', plugin_dir_url( APFR_PLUGIN_FILE ) );
	}

	/**
	 * Add log message.
	 *
	 * @param string $message       - Text message.
	 * @param string $log_file_name - File name.
	 *
	 * @return void
	 */
	private function add_log_message( $message, $log_file_name = 'debug.log' ) {

		if ( $this->debug ) {
			// Create a timestamp for the log entry.
			$timestamp = gmdate( 'Y-m-d H:i:s' );

			// Format the log message.
			$log_entry = "[$timestamp] - $message" . PHP_EOL;

			// Append the log message to the log file using WP_Filesystem.
			if ( ! function_exists( 'WP_Filesystem' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}

			WP_Filesystem();

			global $wp_filesystem;

			$log_file_path = trailingslashit( APFR_PLUGIN_DIR_PATH ) . $log_file_name;
			if ( $wp_filesystem->exists( $log_file_path ) ) {
				$current_content = $wp_filesystem->get_contents( $log_file_path );
			} else {
				$current_content = '';
			}

			$wp_filesystem->put_contents( $log_file_path, $current_content . $log_entry, FS_CHMOD_FILE );
		}
	}
}
