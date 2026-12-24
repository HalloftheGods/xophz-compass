<?php

/**
 * The file that defines the core plugin class
 *
 * A class definition that includes attributes and functions used across both the
 * public-facing side of the site and the admin area.
 *
 * @link       https://mycompassconsulting.com
 * @since      0.0.0
 *
 * @package    Xophz_Compass
 * @subpackage Xophz_Compass/includes
 */

/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 * @since      0.0.0
 * @package    Xophz_Compass
 * @subpackage Xophz_Compass/includes
 */

if ( ! trait_exists( 'Xophz_Compass_Hookable_Trait' ) ) {
	$trait_file = dirname( __DIR__ ) . '/includes/core/trait-compass-hookable.php';
	if ( file_exists( $trait_file ) ) {
		require_once $trait_file;
	}
}

class Xophz_Compass {
	use Xophz_Compass_Hookable_Trait;

	/**
	 * The loader that's responsible for maintaining and registering all hooks that power
	 * the plugin.
	 *
	 * @since    0.0.0
	 * @access   protected
	 * @var      Xophz_Compass_Loader    $loader    Maintains and registers all hooks for the plugin.
	 */
	protected $loader;

	/**
	 * The unique identifier of this plugin.
	 *
	 * @since    0.0.0
	 * @access   protected
	 * @var      string    $plugin_name    The string used to uniquely identify this plugin.
	 */
	protected $plugin_name;

	/**
	 * The current version of the plugin.
	 *
	 * @since    0.0.0
	 * @access   protected
	 * @var      string    $version    The current version of the plugin.
	 */
	protected $version;

	/**
	 * Define the core functionality of the plugin.
	 *
	 * Set the plugin name and the plugin version that can be used throughout the plugin.
	 * Load the dependencies, define the locale, and set the hooks for the admin area and
	 * the public-facing side of the site.
	 *
	 * @since    0.0.0
	 */
	public function __construct() {
		if ( defined( 'XOPHZ_COMPASS_VERSION' ) ) {
			$this->version = XOPHZ_COMPASS_VERSION;
		} else {
			$this->version = '1.0.0';
		}
		$this->plugin_name = 'xophz-compass';

		$this->load_dependencies();
		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_public_hooks();
	}

	/**
	 * Load the required dependencies for this plugin.
	 *
	 * Include the following files that make up the plugin:
	 *
	 * - Xophz_Compass_Loader. Orchestrates the hooks of the plugin.
	 * - Xophz_Compass_i18n. Defines internationalization functionality.
	 * - Xophz_Compass_Admin. Defines all hooks for the admin area.
	 * - Xophz_Compass_Public. Defines all hooks for the public side of the site.
	 *
	 * Create an instance of the loader which will be used to register the hooks
	 * with WordPress.
	 *
	 * @since    0.0.0
	 * @access   private
	 */
	private function load_dependencies() {
		$plugin_dir = defined( 'XOPHZ_COMPASS_PATH' ) ? XOPHZ_COMPASS_PATH : plugin_dir_path( __DIR__ );

		/**
		 * The class responsible for centralized branding configuration.
		 */
		require_once $plugin_dir . 'includes/class-xophz-compass-branding.php';

		/**
		 * The class responsible for defining all actions that occur in the admin area.
		 */
		require_once $plugin_dir . 'admin/class-xophz-compass-admin.php';

		/**
		 * The class responsible for defining all actions that occur in the public-facing
		 * side of the site.
		 */
		require_once $plugin_dir . 'public/class-xophz-compass-public.php';

		/**
		 * The class responsible for handling Constellations relationship mappings.
		 */
		require_once $plugin_dir . 'includes/class-xophz-compass-constellations-api.php';

		/**
		 * The class responsible for pre-flight diagnostics in the setup wizard.
		 */
		require_once $plugin_dir . 'includes/class-xophz-compass-diagnostics-api.php';

		/**
		 * The class responsible for the per-user launcher order endpoint.
		 */
		require_once $plugin_dir . 'includes/class-xophz-compass-plugin-order-api.php';

		/**
		 * The class serving live GitHub metrics and contact details to the phone app.
		 */
		require_once $plugin_dir . 'includes/class-xophz-compass-phone-metrics-api.php';

		/**
		 * The class responsible for handling external Sparks from plugins.
		 */
		require_once $plugin_dir . 'includes/class-xophz-compass-sparks-api.php';

		/**
		 * The class responsible for handling the Modules Ecosystem API.
		 */
		require_once $plugin_dir . 'includes/class-xophz-compass-modules-api.php';

		/**
		 * The telescope backend handling
		 */
		require_once $plugin_dir . 'includes/class-xophz-compass-telescope-cpt.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-telescope-api.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-polls-api.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-updater.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-passport-api.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-passport-pin-api.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-auth-api.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-license-api.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-matrix-api.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-performance-api.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-twilio-api.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-push-api.php';
		if ( ! class_exists( 'Xophz_Compass_Bulletin_Board_CPT' ) ) {
			require_once $plugin_dir . 'includes/class-xophz-compass-cafeteria-cpt.php';
			Xophz_Compass_Cafeteria_CPT::init();
		}

		require_once $plugin_dir . 'includes/class-xophz-compass-3d-block.php';
		require_once $plugin_dir . 'includes/core/class-compass-consent.php';
		require_once $plugin_dir . 'includes/core/class-compass-stripe-compliance.php';
		require_once $plugin_dir . 'includes/core/class-compass-checkout-catalog.php';
		require_once $plugin_dir . 'includes/core/class-compass-age-gate.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-integrations.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-plugins-manager-rest.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-catalog-shortcode.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-gateway.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-suite-menu-api.php';
		require_once $plugin_dir . 'includes/class-xophz-compass-suite-checkout-api.php';
		Xophz_Compass_Integrations::get_instance();

		$this->loader = $this;

		


	}

	/**
	 * Define the locale for this plugin for internationalization.
	 *
	 * Uses the Xophz_Compass_i18n class in order to set the domain and to register the hook
	 * with WordPress.
	 *
	 * @since    0.0.0
	 * @access   private
	 */
	private function set_locale() {
		load_plugin_textdomain(
			'xophz-compass',
			false,
			dirname( dirname( plugin_basename( __FILE__ ) ) ) . '/languages/'
		);
	}

	/**
	 * Register all of the hooks related to the admin area functionality
	 * of the plugin.
	 *
	 * @since    0.0.0
	 * @access   private
	 */
	private function define_admin_hooks() {

		$plugin_admin = new Xophz_Compass_Admin( $this->get_plugin_name(), $this->get_version() );

		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_styles', 999999 );
		$this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'enqueue_scripts' );
    $this->loader->add_filter( 'script_loader_tag', $plugin_admin, 'add_module_type', 10, 3 );
		$this->loader->add_action( 'admin_menu', $plugin_admin, 'trigger_register_plugins', 5 );
		$this->loader->add_action( 'admin_menu', $plugin_admin, 'add_menu'); 
		$this->loader->add_action( 'admin_menu', $plugin_admin, 'add_w4_my_compass_menu');
		$this->loader->add_action( 'admin_init', $plugin_admin, 'register_my_compass_settings');
		$this->loader->add_action( 'admin_init', $plugin_admin, 'handle_admin_my_compass_shortcut');
		$this->loader->add_filter( 'admin_body_class', $plugin_admin, 'add_admin_body_classes' );
		$this->loader->add_filter( 'login_redirect', $plugin_admin, 'redirect_login_to_compass', 10, 3 );
		// $this->loader->add_action( 'load-index.php', $plugin_admin, 'redirect_dashboard_index' );
		$this->loader->add_action( 'admin_bar_menu', $plugin_admin, 'add_compass_admin_bar_button', 12 );
		$this->loader->add_action( 'admin_menu', $plugin_admin, 'sort_xophz_submenu_alphabetically', 999 ); 
		$this->loader->add_action( 'wp_ajax_get_plugins', $plugin_admin, 'getPluginsByXoph'); 
		$this->loader->add_action( 'wp_ajax_nopriv_get_plugins', $plugin_admin, 'getPluginsByXoph'); 
		$this->loader->add_filter( 'extra_plugin_headers', $plugin_admin, 'add_category_header' );
		$this->loader->add_action( 'wp_ajax_activate_plugin', $plugin_admin, 'activate_plugin'); 
		$this->loader->add_action( 'wp_ajax_deactivate_plugin', $plugin_admin, 'deactivate_plugin'); 
    $this->loader->add_action( 'wp_ajax_get_current_user', $plugin_admin, 'getCurrentUser' );
		$this->loader->add_action( 'wp_ajax_deactivate_plugin', $plugin_admin, 'deactivate_plugin'); 
    $this->loader->add_action( 'wp_ajax_save_plugin_order', $plugin_admin, 'save_plugin_order' );
    $this->loader->add_action( 'wp_ajax_get_plugin_order', $plugin_admin, 'get_plugin_order' ); 
    $this->loader->add_action( 'wp_ajax_nopriv_get_plugin_order', $plugin_admin, 'get_plugin_order' ); 
    $this->loader->add_action( 'wp_ajax_get_forminator_modules', $plugin_admin, 'get_forminator_modules' );
    $this->loader->add_action( 'wp_ajax_get_compass_admin_menu', $plugin_admin, 'ajax_get_compass_admin_menu' );

    $this->loader->add_filter( 'manage_posts_columns', $plugin_admin, 'posts_column_views');
    
    $this->loader->add_action( 'manage_posts_custom_column', $plugin_admin,'posts_custom_column_views',5,2);

    $this->loader->add_filter( 'manage_pages_columns', $plugin_admin, 'posts_column_views');

    $this->loader->add_action( 'manage_pages_custom_column', $plugin_admin,'posts_custom_column_views',5,2);

    $this->loader->add_action( 'admin_footer_text', $plugin_admin,'change_admin_footer',9999);
    $this->loader->add_action( 'update_footer', $plugin_admin,'change_footer',9999);
    $this->loader->add_action( 'admin_footer', $plugin_admin, 'render_sidebar_version' );
    $this->loader->add_action( 'admin_head', $plugin_admin, 'output_wp_admin_frame_bridge', 5 );

    // Register branding REST API endpoints
    $this->loader->add_action( 'rest_api_init', $plugin_admin, 'register_branding_endpoints' );

    // Register Constellations API & Cleanup Hooks
    $plugin_constellations = new Xophz_Compass_Constellations_API();
    $this->loader->add_action( 'rest_api_init', $plugin_constellations, 'register_routes' );
    $this->loader->add_action( 'before_delete_post', $plugin_constellations, 'cleanup_orphaned_post' );
    $this->loader->add_action( 'deleted_user', $plugin_constellations, 'cleanup_orphaned_user' );

    // Register the per-user launcher order endpoint (admin Accelerate and phone)
    $plugin_order = new Xophz_Compass_Plugin_Order_API();
    $this->loader->add_action( 'rest_api_init', $plugin_order, 'register_routes' );

    // Register setup wizard diagnostics endpoint
    $plugin_diagnostics = new Xophz_Compass_Diagnostics_API();
    $this->loader->add_action( 'rest_api_init', $plugin_diagnostics, 'register_routes' );

    // Register phone metrics and contact endpoints
    $plugin_phone_metrics = new Xophz_Compass_Phone_Metrics_API();
    $this->loader->add_action( 'rest_api_init', $plugin_phone_metrics, 'register_routes' );

    // Register Sparks API
    $plugin_sparks = new Xophz_Compass_Sparks_API();
    $this->loader->add_action( 'rest_api_init', $plugin_sparks, 'register_routes' );

    // Register Modules Ecosystem API
    $plugin_modules = new Xophz_Compass_Modules_API();
    $this->loader->add_action( 'rest_api_init', $plugin_modules, 'register_routes' );

    // Register Connectors REST API
    $this->loader->add_action( 'rest_api_init', 'Xophz_Compass_Connectors', 'register_routes' );

    // Register Telescope API & CPT
    $this->loader->add_action( 'init', 'Xophz_Compass_Telescope_CPT', 'register_post_type' );
    $plugin_telescope_api = new Xophz_Compass_Telescope_API();
    $this->loader->add_action( 'rest_api_init', $plugin_telescope_api, 'register_routes' );

    // Check DB Schema
    $this->loader->add_action( 'admin_init', $this, 'check_db_schema' );

    // Register Passport API
    $plugin_passport = new Xophz_Compass_Passport_API();
    $this->loader->add_action( 'rest_api_init', $plugin_passport, 'register_routes' );

    // Register Passport IPFS pin route (Pinata JWT stays server-side via the pinata_jwt connector)
    $plugin_passport_pin = new Xophz_Compass_Passport_Pin_API();
    $this->loader->add_action( 'rest_api_init', $plugin_passport_pin, 'register_routes' );

    // Register Centralized Auth API
    $plugin_auth = new Xophz_Compass_Auth_API();
    $this->loader->add_action( 'rest_api_init', $plugin_auth, 'register_routes' );

    // Register Server-Verified License API
    $plugin_license = new Xophz_Compass_License_API();
    $this->loader->add_action( 'rest_api_init', $plugin_license, 'register_routes' );

    // Register public My Remarkably Organized Suite Menu REST API & WP nav menu location
    $plugin_suite_menu = new Xophz_Compass_Suite_Menu_API();
    $this->loader->add_action( 'after_setup_theme', $plugin_suite_menu, 'register_menu_location' );
    $this->loader->add_action( 'rest_api_init', $plugin_suite_menu, 'register_routes' );
    $this->loader->add_filter( 'rest_post_dispatch', $plugin_suite_menu, 'filter_rest_post_dispatch', 10, 3 );

    // Register central Stripe Checkout & License Authority for all My Remarkably Organized Suite apps
    $plugin_suite_checkout = new Xophz_Compass_Suite_Checkout_API();
    $this->loader->add_action( 'rest_api_init', $plugin_suite_checkout, 'register_routes' );
    $this->loader->add_filter( 'rest_post_dispatch', $plugin_suite_checkout, 'filter_rest_post_dispatch', 10, 3 );

		// Register Polls API
    $plugin_polls = new Xophz_Compass_Polls_API();
    $this->loader->add_action( 'rest_api_init', $plugin_polls, 'register_routes' );

    // Register Gemini API wrapper
    require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-xophz-compass-gemini-api.php';
    $plugin_gemini = new Xophz_Compass_Gemini_API();
    $this->loader->add_action( 'rest_api_init', $plugin_gemini, 'register_routes' );

    // Register Aurora / North AI Chat Orchestrator & Abilities Engine
    require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-xophz-compass-aurora-rest-bridge.php';
    require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-xophz-compass-aurora-abilities.php';
    require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-xophz-compass-ai-providers.php';
    require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-xophz-compass-aurora-api.php';
    $plugin_aurora = new Xophz_Compass_Aurora_API();
    $this->loader->add_action( 'rest_api_init', $plugin_aurora, 'register_routes' );

    // Publish Compass abilities (read + write) to the native Abilities API so the MCP Adapter can serve them
    require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-xophz-compass-mcp-bridge.php';
    $plugin_mcp = new Xophz_Compass_MCP_Bridge();
    $this->loader->add_action( 'wp_abilities_api_categories_init', $plugin_mcp, 'register_category' );
    $this->loader->add_action( 'wp_abilities_api_init', $plugin_mcp, 'register_abilities' );

    // Register OAuth 2.1 + PKCE + DCR gateway & admin API for native WordPress MCP
    $mcp_dir = plugin_dir_path( dirname( __FILE__ ) ) . 'includes/mcp/';
    require_once $mcp_dir . 'class-xophz-compass-mcp-oauth-clients.php';
    require_once $mcp_dir . 'class-xophz-compass-mcp-oauth-store.php';
    require_once $mcp_dir . 'class-xophz-compass-mcp-consent-view.php';
    require_once $mcp_dir . 'class-xophz-compass-mcp-oauth.php';
    require_once $mcp_dir . 'class-xophz-compass-mcp-guard.php';
    require_once $mcp_dir . 'class-xophz-compass-mcp-admin-api.php';
    $mcp_clients   = new Xophz_Compass_MCP_OAuth_Clients();
    $mcp_store     = new Xophz_Compass_MCP_OAuth_Store();
    $mcp_oauth     = new Xophz_Compass_MCP_OAuth( $mcp_clients, $mcp_store );
    $mcp_guard     = new Xophz_Compass_MCP_Guard( $mcp_store );
    $mcp_admin_api = new Xophz_Compass_MCP_Admin_API( $mcp_clients, $mcp_store );
    $this->loader->add_action( 'parse_request', $mcp_oauth, 'handle_template_redirect', 0 );
    $this->loader->add_action( 'rest_api_init', $mcp_oauth, 'register_rest_routes' );
    $this->loader->add_action( 'rest_api_init', $mcp_admin_api, 'register_routes' );
    $this->loader->add_filter( 'determine_current_user', $mcp_guard, 'filter_determine_current_user', 16 );
    $this->loader->add_filter( 'rest_authentication_errors', $mcp_guard, 'filter_rest_authentication_errors', 99 );
    $this->loader->add_filter( 'rest_post_dispatch', $mcp_guard, 'filter_rest_post_dispatch', 10, 3 );
    $this->loader->add_filter( 'rest_allowed_cors_headers', $mcp_guard, 'filter_allowed_cors_headers' );
    $this->loader->add_filter( 'rest_exposed_cors_headers', $mcp_guard, 'filter_exposed_cors_headers' );
    $this->loader->add_filter( 'mcp_adapter_pre_tool_call', $mcp_guard, 'filter_pre_tool_call', 10, 4 );

    // Register Stripe API wrapper
    require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-xophz-compass-stripe-api.php';
    $stripe_api = new Xophz_Compass_Stripe_API();
    $this->loader->add_action( 'rest_api_init', $stripe_api, 'register_routes' );

    // Register Universal API Gateway
    $gateway_api = new Xophz_Compass_Gateway();
    $this->loader->add_action( 'rest_api_init', $gateway_api, 'register_routes' );

    // Register Matrix (Org Chart) API
    $matrix_api = new Xophz_Compass_Matrix_API();
    $this->loader->add_action( 'init', $matrix_api, 'register_taxonomy' );
    $this->loader->add_action( 'rest_api_init', $matrix_api, 'register_routes' );

    // Register Performance Widget API
    $performance_api = new Xophz_Compass_Performance_API();
    $this->loader->add_action( 'rest_api_init', $performance_api, 'register_routes' );

    // Register Universal Companion Plugins Manager REST API
    $plugins_manager_api = new Xophz_Compass_Plugins_Manager_REST();
    $this->loader->add_action( 'rest_api_init', $plugins_manager_api, 'register_routes' );

    // GitHub Plugin Updater (auto-discovers all xophz-compass-* plugins)
    Xophz_Compass_Updater::init();
	}

	/**
	 * Checks if the database schema is up to date, and if not, runs activation.
	 *
	 * @since    1.0.0
	 */
	public function check_db_schema() {
		if ( get_option( 'xophz_compass_db_version' ) !== $this->version ) {
			require_once plugin_dir_path( dirname( __FILE__ ) ) . 'includes/class-xophz-compass-activator.php';
			Xophz_Compass_Activator::activate();
			update_option( 'xophz_compass_db_version', $this->version );
		}
	}

	/**
	 * Register all of the hooks related to the public-facing functionality
	 * of the plugin.
	 *
	 * @since    0.0.0
	 * @access   private
	 */
	private function define_public_hooks() {

		$plugin_public = new Xophz_Compass_Public( $this->get_plugin_name(), $this->get_version() );

		$this->loader->add_action( 'wp_head', 'Xophz_Compass_Consent', 'echo_consent_mode_defaults', 1 );
		$this->loader->add_action( 'wp_head', $plugin_public, 'setPostViews' );
		$this->loader->add_action( 'wp_head', $plugin_public, 'inject_aeo_json_ld' );
		$this->loader->add_action( 'template_redirect', $plugin_public, 'serve_llms_txt' );
		$this->loader->add_action( 'template_redirect', $plugin_public, 'handle_my_compass_route' );

		// $this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'enqueue_styles' );
		// $this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'enqueue_scripts' );

    $this->loader->add_filter( 'rest_enabled', $plugin_public, 'enable_rest_api' );
    $this->loader->add_filter( 'rest_jsonp_enabled', $plugin_public, 'enable_rest_api' );

    // Register admin_color as a REST API field for users
    $this->loader->add_action( 'rest_api_init', $this, 'register_admin_color_rest_field' );
    
    // Register views field
    $this->loader->add_action( 'rest_api_init', $this, 'register_post_views_rest_field' );

    // Mail sender modifier hooks
    $this->loader->add_filter( 'wp_mail_from', $this, 'modify_mail_from' );
    $this->loader->add_filter( 'wp_mail_from_name', $this, 'modify_mail_from_name' );

    // Dynamic /buy/... route resolver for Compass plugins and themes
    $this->loader->add_filter( 'xophz_resolve_buy_request', $this, 'resolve_compass_buy_request', 10, 3 );

    // Register auth cookie bridging and AJAX nonce refresh hooks early on all requests
    $plugin_auth_hooks = new Xophz_Compass_Auth_API();
    $plugin_auth_hooks->register_hooks();
	}

	/**
	 * Run the loader to execute all of the hooks with WordPress.
	 *
	 * @since    0.0.0
	 */
	public function run() {
		$this->run_hooks();
	}

	/**
	 * The name of the plugin used to uniquely identify it within the context of
	 * WordPress and to define internationalization functionality.
	 *
	 * @since     1.0.0
	 * @return    string    The name of the plugin.
	 */
	public function get_plugin_name() {
		return $this->plugin_name;
	}

	/**
	 * The reference to the class that orchestrates the hooks with the plugin.
	 *
	 * @since     1.0.0
	 * @return    Xophz_Compass_Loader    Orchestrates the hooks of the plugin.
	 */
	public function get_loader() {
		return $this->loader;
	}

	/**
	 * Retrieve the version number of the plugin.
	 *
	 * @since     1.0.0
	 * @return    string    The version number of the plugin.
	 */
	public function get_version() {
		return $this->version;
	}

	/**
	 * Register admin_color as a REST API field for users.
	 * This allows the color scheme picker to save via REST API.
	 *
	 * @since     1.0.0
	 */
	public function register_admin_color_rest_field() {
		register_rest_field('user', 'admin_color', [
			'get_callback' => function($user) {
				return get_user_option('admin_color', $user['id']);
			},
			'update_callback' => function($value, $user) {
				// Ensure admin color schemes are registered
				// (they may not be available in REST context by default)
				if (function_exists('wp_admin_css_color')) {
					// Trigger loading of color schemes if not already loaded
					global $_wp_admin_css_colors;
					if (empty($_wp_admin_css_colors)) {
						// Register the default schemes
						require_once(ABSPATH . 'wp-admin/includes/misc.php');
						if (function_exists('register_admin_color_schemes')) {
							register_admin_color_schemes();
						}
					}
				}
				
				// Validate the color scheme - use a simple allowlist if global not available
				global $_wp_admin_css_colors;
				$valid_schemes = !empty($_wp_admin_css_colors) 
					? array_keys($_wp_admin_css_colors)
					: ['fresh', 'light', 'modern', 'blue', 'coffee', 'ectoplasm', 'midnight', 'ocean', 'sunrise'];
				
				if (!in_array($value, $valid_schemes, true)) {
					return new WP_Error(
						'invalid_admin_color',
						'Invalid admin color scheme: ' . $value,
						['status' => 400]
					);
				}
				
				$sanitized = sanitize_text_field($value);
				update_user_option($user->ID, 'admin_color', $sanitized, true);

				global $wpdb;
				$prefixed_key = $wpdb->get_blog_prefix() . 'admin_color';
				delete_user_meta($user->ID, $prefixed_key);

				return true;
			},
			'schema' => [
				'description' => 'Admin color scheme for the user.',
				'type' => 'string',
				'context' => ['view', 'edit'],
			]
		]);
	}

	/**
	 * Register post_views_count as a REST API field for posts.
	 *
	 * @since     1.0.0
	 */
	public function register_post_views_rest_field() {
		$types = array_values( get_post_types( ['public' => true] ) );
		register_rest_field($types, 'post_views_count', [
			'get_callback' => function($post) {
				return (int) get_post_meta($post['id'], 'post_views_count', true);
			},
			'schema' => [
				'description' => 'Number of times the post has been viewed.',
				'type' => 'integer',
				'context' => ['view', 'edit'],
			]
		]);

		register_rest_route( 'xophz-compass/v1', '/track-view', [
			'methods'             => 'POST',
			'callback'            => function( $request ) {
				$post_id = (int) $request->get_param( 'post_id' );
				if ( ! $post_id ) {
					return new WP_Error( 'invalid_post_id', 'Invalid Post ID', [ 'status' => 400 ] );
				}
				$tracked = Xophz_Compass_Public::incrementPostViews( $post_id );
				return [
					'success' => true,
					'tracked' => $tracked,
					'views'   => (int) get_post_meta( $post_id, 'post_views_count', true ),
				];
			},
			'permission_callback' => '__return_true',
			'args'                => [
				'post_id' => [
					'required'          => true,
					'validate_callback' => function( $param ) {
						return is_numeric( $param );
					}
				]
			]
		] );

		foreach ( $types as $type ) {
			add_filter( "rest_prepare_{$type}", function( $response, $post, $request ) {
				if ( 'GET' === $request->get_method() && isset( $request['id'] ) && (int) $request['id'] === (int) $post->ID ) {
					Xophz_Compass_Public::incrementPostViews( $post->ID );
				}
				return $response;
			}, 10, 3 );
		}
	}

	/**
	 * Change the default email address in outgoing mail.
	 *
	 * @since     1.0.0
	 */
	public function modify_mail_from($old_email) {
		$new_email = get_option('xophz_compass_mail_sender_email');
		if ( ! empty( $new_email ) ) {
			return $new_email;
		}

		// Default to noreply@sitedomain
		$sitename = wp_parse_url( network_home_url(), PHP_URL_HOST );
		if ( null === $sitename ) {
			$sitename = 'example.com';
		}
		if ( strpos( $sitename, 'www.' ) === 0 ) {
			$sitename = substr( $sitename, 4 );
		}
		return 'noreply@' . $sitename;
	}

	/**
	 * Change the default name in outgoing mail.
	 *
	 * @since     1.0.0
	 */
	public function modify_mail_from_name($old_name) {
		$new_name = get_option('xophz_compass_mail_sender_name');
		if ( ! empty( $new_name ) ) {
			return $new_name;
		}

		// Default to SITENAME
		return wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
	}

	/**
	 * Resolve dynamic /buy/... requests for Compass ecosystem plugins and themes.
	 *
	 * @param array|null $resolved
	 * @param array      $segments Path segments (e.g. ['xophz-magic-hat'] or ['my-compass', 'xophz-magic-hat']).
	 * @param array      $query    Query string params ($_GET).
	 * @return array|null
	 */
	public function resolve_compass_buy_request( $resolved, $segments, $query = array() ) {
		if ( ! empty( $resolved['handled'] ) ) {
			return $resolved;
		}

		if ( empty( $segments ) || ! is_array( $segments ) ) {
			return $resolved;
		}

		// Handle /buy/my-compass/{slug}
		if ( $segments[0] === 'my-compass' ) {
			array_shift( $segments );
			if ( empty( $segments ) ) {
				return $resolved;
			}
		}

		$raw_slug = $segments[0];
		$tier_from_path = $segments[1] ?? '';

		$module = class_exists( 'Xophz_Compass_Modules_API' ) ? Xophz_Compass_Modules_API::find_module( $raw_slug ) : null;
		if ( ! $module ) {
			return $resolved;
		}

		// Normalize tier and billing aliases (e.g. single -> personal, team -> business, single-annual -> tier=personal, billing=annual)
		$parsed_tier    = '';
		$parsed_billing = '';
		if ( ! empty( $tier_from_path ) ) {
			$raw_tier = sanitize_key( $tier_from_path );
			if ( strpos( $raw_tier, '-' ) !== false ) {
				$parts        = explode( '-', $raw_tier, 2 );
				$tier_part    = $parts[0];
				$billing_part = $parts[1];
				if ( in_array( $billing_part, array( 'annual', 'lifetime', 'monthly' ), true ) ) {
					$parsed_billing = $billing_part;
				}
				if ( in_array( $tier_part, array( 'single', 'personal' ), true ) ) {
					$parsed_tier = 'personal';
				} elseif ( in_array( $tier_part, array( 'team', 'business', 'shop' ), true ) ) {
					$parsed_tier = 'business';
				} elseif ( in_array( $tier_part, array( 'agency', 'fleet', 'unlimited', 'node', 'turnkey' ), true ) ) {
					$parsed_tier = 'agency';
				}
			} elseif ( in_array( $raw_tier, array( 'single', 'personal' ), true ) ) {
				$parsed_tier = 'personal';
			} elseif ( in_array( $raw_tier, array( 'team', 'business', 'shop' ), true ) ) {
				$parsed_tier = 'business';
			} elseif ( in_array( $raw_tier, array( 'agency', 'fleet', 'unlimited', 'node', 'turnkey' ), true ) ) {
				$parsed_tier = 'agency';
			} elseif ( in_array( $raw_tier, array( 'annual', 'lifetime', 'monthly' ), true ) ) {
				$parsed_tier    = 'personal';
				$parsed_billing = $raw_tier;
			}
		}

		// If no tier was specified in path or query, render the Bedrock Smoky Canvas Checkout Takeover
		$has_tier_param = ! empty( $query['tier'] ) || ! empty( $parsed_tier ) || ( ! empty( $tier_from_path ) && in_array( $tier_from_path, array( 'personal', 'business', 'agency', 'annual', 'lifetime', 'monthly' ), true ) );
		if ( ! $has_tier_param ) {
			$takeover_template = dirname( __FILE__ ) . '/templates/checkout-takeover-template.php';
			if ( file_exists( $takeover_template ) ) {
				include $takeover_template;
				exit;
			}
		}

		$raw_tier = sanitize_key( $query['tier'] ?? ( $parsed_tier ?: ( $tier_from_path ?: 'personal' ) ) );
		if ( in_array( $raw_tier, array( 'single', 'personal' ), true ) ) {
			$tier = 'personal';
		} elseif ( in_array( $raw_tier, array( 'team', 'business', 'shop' ), true ) ) {
			$tier = 'business';
		} elseif ( in_array( $raw_tier, array( 'agency', 'fleet', 'unlimited', 'node', 'turnkey' ), true ) ) {
			$tier = 'agency';
		} elseif ( in_array( $raw_tier, array( 'annual', 'lifetime', 'monthly' ), true ) ) {
			$billing  = $raw_tier;
			$tier     = 'personal';
		} else {
			$tier = $raw_tier;
		}

		if ( empty( $billing ) ) {
			$billing = sanitize_key( $query['billing'] ?? ( $parsed_billing ?: ( $segments[2] ?? 'annual' ) ) );
		}

		$pricing = Xophz_Compass_Modules_API::get_plugin_pricing( $raw_slug, $tier, $billing );
		$mode = ( $pricing['billing'] === 'lifetime' ) ? 'payment' : 'subscription';

		$test_requested  = ! empty( $query['test'] ) || ! empty( $query['test_mode'] ) || ! empty( $query['sandbox'] );
		$return_origin   = $query['return_origin'] ?? ( $query['return_url'] ?? '' );
		$from_local      = ! empty( $return_origin ) && ( strpos( $return_origin, 'localhost' ) !== false || strpos( $return_origin, '127.0.0.1' ) !== false );
		$force_test_mode = $test_requested || $from_local;

		$trial_days = 0;
		if ( $mode === 'subscription' ) {
			if ( isset( $query['trial_days'] ) ) {
				$trial_days = intval( $query['trial_days'] );
			} elseif ( isset( $pricing['trial_days'] ) ) {
				$trial_days = intval( $pricing['trial_days'] );
			}
		}

		$interval = ( $mode === 'subscription' )
			? ( ( $pricing['billing'] ?? $billing ) === 'monthly' ? 'month' : 'year' )
			: '';

		$metadata = array(
			'source'      => 'compass_modules_registry',
			'plugin_slug' => $module['slug'],
			'tier'        => $pricing['tier'],
			'billing'     => $pricing['billing'],
			'sites'       => $pricing['sites'],
			'trial_days'  => $trial_days,
			'interval'    => $interval,
			'route'       => implode( '/', $segments ),
			'env'         => $force_test_mode ? 'sandbox' : 'production',
		);

		return array(
			'handled'      => true,
			'price'        => $pricing['price'],
			'product_name' => $pricing['name'],
			'license'      => $pricing['name'],
			'mode'         => $mode,
			'interval'     => $interval,
			'trial_days'   => $trial_days,
			'tier'         => $pricing['tier'],
			'force_test'   => $force_test_mode,
			'metadata'     => $metadata,
		);
	}

	/**
	 * Registry of external third-party admin plugins registered with Compass.
	 *
	 * @var array
	 */
	public static $registered_admin_plugins = array();

	/**
	 * Register an external third-party plugin with the Compass admin portal.
	 *
	 * @param array $args Plugin configuration arguments.
	 * @return bool True if registered successfully, false otherwise.
	 */
	public static function register_admin_plugin( $args ) {
		if ( empty( $args['slug'] ) ) {
			return false;
		}

		$slug = sanitize_key( $args['slug'] );
		$defaults = array(
			'slug'        => $slug,
			'name'        => ucwords( str_replace( '-', ' ', $slug ) ),
			'title'       => ucwords( str_replace( '-', ' ', $slug ) ),
			'description' => '',
			'icon'        => 'fal fa-puzzle-piece',
			'color'       => '#62c9ff',
			'category'    => 'Command Deck',
			'script_url'  => '',
			'style_url'   => '',
			'version'     => '1.0.0',
			'capability'  => 'manage_options',
			'navigation'  => array(),
			'mount_mode'  => 'component',
		);

		$plugin_data = wp_parse_args( $args, $defaults );
		if ( empty( $plugin_data['name'] ) && ! empty( $plugin_data['title'] ) ) {
			$plugin_data['name'] = $plugin_data['title'];
		}

		self::$registered_admin_plugins[ $slug ] = $plugin_data;

		// Add WordPress submenu under Compass
		$register_submenu = function() use ( $slug, $plugin_data ) {
			global $submenu;
			$compass = 'xophz-compass';
			$cap = ! empty( $plugin_data['capability'] ) ? $plugin_data['capability'] : 'manage_options';
			$title = $plugin_data['name'];

			if ( ! isset( $submenu[ $compass ] ) ) {
				$submenu[ $compass ] = array();
			}

			// Prevent duplicate submenu entries
			$target_url = "admin.php?page={$compass}#/plugin/{$slug}";
			foreach ( $submenu[ $compass ] as $item ) {
				if ( isset( $item[2] ) && ( $item[2] === $target_url || $item[2] === "admin.php?page={$compass}#/{$slug}" ) ) {
					return;
				}
			}

			$submenu[ $compass ][] = array(
				__( $title, 'xophz-compass' ),
				$cap,
				$target_url,
			);
		};

		if ( did_action( 'admin_menu' ) ) {
			$register_submenu();
		} else {
			add_action( 'admin_menu', $register_submenu, 12 );
		}

		return true;
	}

	/**
	 * Discover installed child or external COMPASS plugins providing an admin script or bridge.
	 */
	public static function discover_installed_admin_plugins() {
		if ( ! defined( 'WP_PLUGIN_DIR' ) ) {
			return;
		}

		$plugin_dirs = glob( WP_PLUGIN_DIR . '/xophz-compass-*', GLOB_ONLYDIR );
		if ( empty( $plugin_dirs ) ) {
			return;
		}

		if ( ! function_exists( 'get_file_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		foreach ( $plugin_dirs as $dir ) {
			$folder = basename( $dir );
			$slug = str_replace( 'xophz-compass-', '', $folder );

			if ( isset( self::$registered_admin_plugins[ $slug ] ) ) {
				continue;
			}

			$admin_script = $dir . '/admin/js/' . $slug . '-admin.js';
			if ( ! file_exists( $admin_script ) ) {
				continue;
			}

			$main_file = $dir . '/' . $folder . '.php';
			if ( ! file_exists( $main_file ) ) {
				continue;
			}

			$plugin_data = get_file_data( $main_file, array(
				'name'        => 'Plugin Name',
				'title'       => 'Title',
				'description' => 'Description',
				'version'     => 'Version',
				'category'    => 'Category',
			) );

			$name = ! empty( $plugin_data['name'] ) ? trim( str_replace( 'Xophz', '', $plugin_data['name'] ) ) : ucwords( str_replace( '-', ' ', $slug ) );
			$title = ! empty( $plugin_data['title'] ) ? $plugin_data['title'] : $name;
			$desc = ! empty( $plugin_data['description'] ) ? $plugin_data['description'] : '';
			$cat = ! empty( $plugin_data['category'] ) ? $plugin_data['category'] : 'Command Deck';
			$ver = ! empty( $plugin_data['version'] ) ? $plugin_data['version'] : '1.0.0';

			$icon_url = file_exists( $dir . '/icon.svg' )
				? plugins_url( 'icon.svg', $main_file )
				: ( file_exists( $dir . '/icon.png' ) ? plugins_url( 'icon.png', $main_file ) : '' );

			$navigation = array();
			if ( $slug === 'card-vault' ) {
				$navigation = array(
					array( 'path' => '', 'title' => 'Dealer HQ', 'icon' => 'fal fa-tachometer-alt' ),
					array( 'path' => 'consignors', 'title' => 'Consignors', 'icon' => 'fal fa-users' ),
					array( 'path' => 'payouts', 'title' => 'Payouts Ledger', 'icon' => 'fal fa-file-invoice-dollar' ),
					array( 'path' => 'settings', 'title' => 'Settings & Sync', 'icon' => 'fal fa-sliders-h' ),
				);
			}

			self::register_admin_plugin( array(
				'slug'        => $slug,
				'name'        => $name,
				'title'       => $title,
				'description' => $desc,
				'icon'        => $icon_url,
				'color'       => '#62c9ff',
				'category'    => $cat,
				'script_url'  => plugins_url( 'admin/js/' . $slug . '-admin.js', $main_file ),
				'version'     => $ver,
				'capability'  => 'manage_options',
				'navigation'  => $navigation,
			) );
		}
	}

	/**
	 * Get all registered external admin plugins.
	 *
	 * @return array
	 */
	public static function get_registered_admin_plugins() {
		self::discover_installed_admin_plugins();
		return self::$registered_admin_plugins;
	}

	/**
	 * Resolve the icon URL for a Compass plugin using the same precedence as the admin app sheet.
	 *
	 * @param string $plugin_folder Plugin directory slug (e.g. 'xophz-compass-bazaar' or 'xophz-compass').
	 * @param string $text_domain   Optional plugin text domain; defaults to $plugin_folder.
	 * @return string Relative or remote icon URL.
	 */
	public static function resolve_plugin_icon( $plugin_folder, $text_domain = '' ) {
		$folder = trim( (string) $plugin_folder, "/\\ \t\n\r\0\x0B" );
		if ( '' === $folder ) {
			return '';
		}

		$domain        = '' !== $text_domain ? (string) $text_domain : $folder;
		$plugin_dir    = wp_make_link_relative( plugins_url( $folder ) );
		$compass_root  = dirname( __DIR__ );
		$compass_file  = $compass_root . '/xophz-compass.php';
		$icon_path     = WP_PLUGIN_DIR . '/' . $folder . '/icon.svg';
		$icon_png_path = WP_PLUGIN_DIR . '/' . $folder . '/icon.png';
		$bundled_png   = $compass_root . '/assets/' . $domain . '.png';
		$bundled_svg   = $compass_root . '/assets/' . $domain . '.svg';

		if ( file_exists( $icon_path ) ) {
			$icon_version = filemtime( $icon_path );
			return "{$plugin_dir}/icon.svg?v={$icon_version}";
		}
		if ( file_exists( $icon_png_path ) ) {
			$icon_version = filemtime( $icon_png_path );
			return "{$plugin_dir}/icon.png?v={$icon_version}";
		}
		if ( file_exists( $bundled_png ) ) {
			return wp_make_link_relative( plugins_url( 'assets/' . $domain . '.png', $compass_file ) );
		}
		if ( file_exists( $bundled_svg ) ) {
			return wp_make_link_relative( plugins_url( 'assets/' . $domain . '.svg', $compass_file ) );
		}

		$owner = ( strpos( $domain, 'super-nerd-bros' ) !== false || strpos( $domain, 'nook-phone' ) !== false )
			? 'SuperNerdBros'
			: 'HalloftheGods';
		return "https://raw.githubusercontent.com/{$owner}/{$domain}/main/icon.svg";
	}

	/**
	 * Get active Compass plugins.
	 *
	 * Uses $submenu['xophz-compass'] if available (backend),
	 * or resolves active plugins from get_option('active_plugins') and active_sitewide_plugins (frontend).
	 *
	 * @return array Array of active plugins with slug, textDomain, title, description, icon, and url.
	 */
	public static function get_active_compass_plugins() {
		$plugins = array();

		// In admin area, if submenu is already populated, extract active child items
		global $submenu;
		if ( ! empty( $submenu['xophz-compass'] ) && is_array( $submenu['xophz-compass'] ) ) {
			foreach ( $submenu['xophz-compass'] as $index => $item ) {
				// Skip first item which is Compass / Dashboard
				if ( 0 === $index ) {
					continue;
				}
				$title = isset( $item[0] ) ? $item[0] : '';
				$cap   = isset( $item[1] ) ? $item[1] : 'manage_options';
				$url   = isset( $item[2] ) ? $item[2] : '';

				if ( ! current_user_can( $cap ) ) {
					continue;
				}

				if ( strpos( $url, 'http://' ) !== 0 && strpos( $url, 'https://' ) !== 0 ) {
					$url = admin_url( $url );
				}

				$slug = '';
				if ( preg_match( '#[?&]page=xophz-compass(?:#/|/)?([a-z0-9_-]+)#i', $url, $m ) ) {
					$slug = $m[1];
				} else {
					$slug = sanitize_key( wp_strip_all_tags( $title ) );
				}

				$folder = 'xophz-compass-' . $slug;
				$description = class_exists( 'Xophz_Compass_Branding' )
					? Xophz_Compass_Branding::get_plugin_description( $slug, '' )
					: '';

				$plugins[] = array(
					'slug'        => $slug,
					'textDomain'  => $folder,
					'title'       => wp_strip_all_tags( $title ),
					'description' => $description,
					'icon'        => self::resolve_plugin_icon( $folder ),
					'url'         => $url,
				);
			}

			return apply_filters( 'xophz_compass_active_plugins', $plugins );
		}

		// Frontend or early fallback: inspect active plugins
		$active_plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$sitewide = (array) get_site_option( 'active_sitewide_plugins', array() );
			$active_plugins = array_merge( $active_plugins, array_keys( $sitewide ) );
		}

		if ( empty( $active_plugins ) ) {
			return apply_filters( 'xophz_compass_active_plugins', $plugins );
		}

		if ( ! function_exists( 'get_file_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$route_map = array(
			'quests'        => 'questbook',
			'alphabet-soup' => 'newsroom',
		);

		foreach ( $active_plugins as $plugin_file ) {
			$folder = dirname( $plugin_file );
			if ( strpos( $folder, 'xophz-compass-' ) !== 0 ) {
				continue;
			}

			$slug      = str_replace( 'xophz-compass-', '', $folder );
			$full_file = WP_PLUGIN_DIR . '/' . $plugin_file;

			$name        = '';
			$description = '';
			$text_domain = $folder;
			if ( file_exists( $full_file ) ) {
				$data = get_file_data(
					$full_file,
					array(
						'name'        => 'Plugin Name',
						'description' => 'Description',
						'text_domain' => 'Text Domain',
					)
				);
				if ( ! empty( $data['name'] ) ) {
					$name = trim( str_replace( 'Xophz', '', $data['name'] ) );
				}
				if ( ! empty( $data['description'] ) ) {
					$description = trim( $data['description'] );
				}
				if ( ! empty( $data['text_domain'] ) ) {
					$text_domain = trim( $data['text_domain'] );
				}
			}
			if ( empty( $name ) ) {
				$name = ucwords( str_replace( '-', ' ', $slug ) );
			}

			if ( class_exists( 'Xophz_Compass_Branding' ) ) {
				$name        = Xophz_Compass_Branding::get_plugin_name( $slug, $name );
				$description = Xophz_Compass_Branding::get_plugin_description( $slug, $description );
			}

			$route_slug = isset( $route_map[ $slug ] ) ? $route_map[ $slug ] : $slug;
			$url        = admin_url( 'admin.php?page=xophz-compass#/' . $route_slug );

			$plugins[] = array(
				'slug'        => $slug,
				'textDomain'  => $text_domain,
				'title'       => $name,
				'description' => $description,
				'icon'        => self::resolve_plugin_icon( $folder, $text_domain ),
				'url'         => $url,
			);
		}

		usort( $plugins, function( $a, $b ) {
			return strcasecmp( $a['title'], $b['title'] );
		} );

		return apply_filters( 'xophz_compass_active_plugins', $plugins );
	}

  public static function add_submenu($plugin, $args=[]){
      global $submenu;

      $register_submenu = function() use ($plugin, $args, &$submenu) {
          if ( ! function_exists( 'get_plugin_data' ) ) {
              require_once ABSPATH . 'wp-admin/includes/plugin.php';
          }
          
          $cap = (isset($args['cap']) && !empty($args['cap'])) 
            ? $args['cap'] : "manage_options";

          $plugin_file = WP_PLUGIN_DIR . "/{$plugin}/{$plugin}.php";
          if ( ! file_exists( $plugin_file ) ) return;

          // Disable markup and translation to prevent early textdomain loading (WP 6.7)
          $plugin_data = get_plugin_data( $plugin_file, false, false );
          
          if (!$plugin_data || empty($plugin_data['TextDomain'])) return;

          $compass = substr($plugin_data['TextDomain'], 0, 13);
          $page  = substr($plugin_data['TextDomain'], 14);

          // Route mapping for renamed plugins
          $route_map = [
              'quests' => 'questbook',
              'alphabet-soup' => 'newsroom'
          ];
          $route_slug = isset($route_map[$page]) ? $route_map[$page] : $page;

          // Use branding helper for customizable plugin name
          $default_name = trim(str_replace('Xophz', '', $plugin_data['Name']));
          $plugin_name = Xophz_Compass_Branding::get_plugin_name($page, $default_name);

          if ( ! isset( $submenu[ $compass ] ) ) {
              $submenu[ $compass ] = array();
          }

          $target_url = "admin.php?page={$compass}#/{$route_slug}";

          // Prevent duplicate submenu entries
          foreach ( $submenu[ $compass ] as $item ) {
              if ( isset( $item[2] ) && (
                  $item[2] === $target_url ||
                  $item[2] === "admin.php?page={$compass}#/plugin/{$page}" ||
                  $item[2] === "admin.php?page={$compass}#/plugin/{$route_slug}" ||
                  $item[2] === "admin.php?page={$compass}#/{$page}"
              ) ) {
                  return;
              }
          }

          $submenu[ $compass ][] = [
              __( $plugin_name, $compass ),
              $cap,
              $target_url
          ];
      };

      if (did_action('admin_menu')) {
          $register_submenu();
      } else {
          add_action('admin_menu', $register_submenu, 11);
      }
  }

	/**
	 * Output data as json .
	 *
	 * @since     1.0.0
	 */
  public static function output_json($json){
    wp_send_json($json);
  }

	/**
	 * Retrieve the json contents from the input request.
	 *
	 * @since     1.0.0
	 * @return    string    HTTP Method.
	 */
  public static function get_input_json(){
    $input = file_get_contents('php://input');
    $json = json_decode($input);
    if ($json !== null) {
      return $json;
    }

    // Fallback for form-encoded PUT/POST requests
    if (!empty($input)) {
        parse_str($input, $parsed_args);
        if (!empty($parsed_args)) {
            return (object) array_merge(wp_unslash($_REQUEST), wp_unslash($parsed_args));
        }
    }

    return (object) wp_unslash($_REQUEST);
  }

	/**
	 * Retrieve the current HTTP method.
	 *
	 * @since     1.0.0
	 * @return    string    HTTP Method.
	 */
  public static function get_http_method(){
    return Xophz_Compass_Sanitization::get_http_method();
  }

  public static function update_post_meta($id, $key, $payload){
    if(is_array($key)){
      foreach ($key  as $k) {
        Xophz_Compass::update_post_meta(
          $id, $k, $payload
        );
      }
      return;
    }

    if( isset($payload[$key]) ){
      $value = $payload[$key];
      update_post_meta(
        $id,
        $key,
        $value 
      );
    }
  }

  /**
   * undocumented function
   *
   * @return void
   */
  public static function output_error($msg, $status){
    http_response_code($status);
    Xophz_Compass::output_json([
      'error' => [
        'status' => $status,
        'msg'   => $msg
      ] 
    ]);
  }
}
