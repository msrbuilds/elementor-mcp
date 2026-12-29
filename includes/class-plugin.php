<?php
/**
 * Main plugin orchestrator.
 *
 * Singleton that initializes all components, registers hooks for the
 * Abilities API and MCP Adapter, and coordinates the plugin lifecycle.
 *
 * @package EMCP_Tools
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin orchestrator singleton.
 *
 * @since 1.0.0
 */
class EMCP_Tools_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * The data access layer.
	 *
	 * @var EMCP_Tools_Data
	 */
	private $data;

	/**
	 * The element factory.
	 *
	 * @var EMCP_Tools_Element_Factory
	 */
	private $factory;

	/**
	 * The schema generator.
	 *
	 * @var EMCP_Tools_Schema_Generator
	 */
	private $schema_generator;

	/**
	 * The ability registrar.
	 *
	 * @var EMCP_Tools_Ability_Registrar
	 */
	private $registrar;

	/**
	 * The admin settings page handler.
	 *
	 * @var EMCP_Tools_Admin|null
	 */
	private $admin = null;

	/**
	 * Registered ability names (populated after registration).
	 *
	 * @var string[]
	 */
	private $ability_names = array();

	/**
	 * Gets the singleton instance.
	 *
	 * @since 1.0.0
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->init();
		}

		return self::$instance;
	}

	/**
	 * Private constructor to enforce singleton.
	 *
	 * @since 1.0.0
	 */
	private function __construct() {}

	/**
	 * Initializes the plugin components and hooks.
	 *
	 * @since 1.0.0
	 */
	private function init(): void {
		// Admin settings page.
		if ( is_admin() && class_exists( 'EMCP_Tools_Admin' ) ) {
			$this->admin = new EMCP_Tools_Admin();
			$this->admin->init();
		}

		// Register hooks.
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );

		// Register after the adapter's default server, when present. Our callback
		// also initializes the lazy Abilities API when that server is disabled.
		add_action( 'mcp_adapter_init', array( $this, 'register_mcp_server' ), 20 );

		// Apply the disabled-tools option from the admin settings page on every
		// request. The admin class is only loaded in is_admin() context, so the
		// MCP REST endpoint would otherwise never see this filter and would
		// expose every registered tool regardless of what the user disabled.
		add_filter( 'emcp_tools_ability_names', array( $this, 'filter_disabled_tools' ) );

		// With the server switched off, EMCP's tools answer no remote call: the core
		// Abilities REST route ran them anyway (security report GHSA-x539).
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'refuse_core_route_when_off' ), 10, 3 );
		// Tools that ship switched off are switched off before any of them can run.
		add_action( 'init', array( __CLASS__, 'ensure_tool_defaults' ), 1 );

		// Refuse MCP requests whose Host header no longer matches this site's
		// home host (connector left pointed at an old/temporary domain).
		add_filter( 'rest_pre_dispatch', array( 'EMCP_Tools_MCP_Host_Guard', 'guard' ), 5, 3 );
		// Adapter 0.7 requires MCP-Protocol-Version after initialize; fill it from
		// the negotiated session for clients that omit it (the Cloud Gateway did).
		add_filter( 'rest_pre_dispatch', array( 'EMCP_Tools_MCP_Protocol_Header', 'fill' ), 4, 3 );
		// Never cache/buffer MCP responses (LiteSpeed/QUIC drop-suspect, Issue 1).
		add_filter( 'rest_pre_serve_request', array( 'EMCP_Tools_MCP_Host_Guard', 'no_store_headers' ), 10, 4 );

		// MCP log: routed requests are recorded by the adapter observability
		// handler (create_server below); this REST fallback records the HTTP
		// requests the router never sees (spec 9.2).
		add_filter( 'rest_pre_dispatch', array( 'EMCP_Tools_MCP_Log_Recorder', 'pre_dispatch' ), 6, 3 );
		add_filter( 'rest_post_dispatch', array( 'EMCP_Tools_MCP_Log_Recorder', 'post_dispatch' ), 10, 3 );
	}

	/**
	 * Removes tools the user disabled from the registered ability names list.
	 *
	 * @since 1.6.0
	 *
	 * @param string[] $names The registered ability names.
	 * @return string[] Ability names with disabled tools removed.
	 */
	public function filter_disabled_tools( array $names ): array {
		$disabled = get_option( 'emcp_tools_disabled_tools', array() );
		if ( ! is_array( $disabled ) || empty( $disabled ) ) {
			return $names;
		}

		return array_values( array_diff( $names, $disabled ) );
	}

	/**
	 * Option name for the "Activate Abilities API for EMCP" server gate.
	 *
	 * @since 1.7.4
	 * @var string
	 */
	const OPTION_SERVER_ENABLED = 'emcp_tools_server_enabled';

	/**
	 * Whether the MCP server should be exposed. On by default; the Connection
	 * tab toggle writes '0' to switch it off.
	 *
	 * @since 1.7.4
	 *
	 * @return bool
	 */
	public static function is_server_enabled(): bool {
		return '1' === (string) get_option( self::OPTION_SERVER_ENABLED, '1' );
	}

	/**
	 * Refuses the core Abilities REST routes for EMCP's tools while the server is
	 * switched off. Hooked on `rest_request_before_callbacks`.
	 *
	 * @since 3.23.1
	 *
	 * @param mixed $response Response so far.
	 * @param mixed $handler  Route handler.
	 * @param mixed $request  WP_REST_Request.
	 * @return mixed
	 */
	public static function refuse_core_route_when_off( $response, $handler, $request ) {
		if ( is_wp_error( $response ) || ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) {
			return $response;
		}
		$name = method_exists( $request, 'get_param' ) ? $request->get_param( 'name' ) : '';
		if ( ! self::is_core_ability_route( (string) $request->get_route(), is_scalar( $name ) ? (string) $name : '' ) || self::is_server_enabled() ) {
			return $response;
		}
		return new WP_Error(
			'emcp_tools_server_off',
			__( 'EMCP Tools is switched off on this site. An administrator can turn it on under EMCP Tools, Connection.', 'emcp-tools' ),
			array( 'status' => 403 )
		);
	}

	/**
	 * Whether a REST route is a core Abilities route for one of EMCP's tools.
	 * WordPress matches routes without regard to case, so this does too.
	 *
	 * @since 3.23.1
	 *
	 * @param string $route Request route.
	 * @param string $name  The route's `name` parameter.
	 */
	public static function is_core_ability_route( string $route, string $name ): bool {
		$route = strtolower( rawurldecode( $route ) );
		if ( 0 !== strpos( $route, '/wp-abilities/' ) ) {
			return false;
		}
		return 0 === strpos( strtolower( rawurldecode( $name ) ), 'emcp-tools/' ) || false !== strpos( $route, '/emcp-tools/' );
	}

	/** Plugin version whose tool defaults were last checked outside wp-admin. */
	const OPTION_DEFAULTS_CHECKED = 'emcp_tools_defaults_checked';

	/**
	 * Applies the versioned tool defaults (tools that ship switched off) before any
	 * tool can run. They were applied on `admin_init` only, so after an update a new
	 * tool that ships off ran through REST or MCP until an admin page loaded
	 * (security report GHSA-x539). Checked once per plugin version.
	 *
	 * @since 3.23.1
	 */
	public static function ensure_tool_defaults(): void {
		static $done = false;
		if ( $done || ! defined( 'EMCP_TOOLS_VERSION' ) ) {
			return;
		}
		$done = true;
		if ( EMCP_TOOLS_VERSION === (string) get_option( self::OPTION_DEFAULTS_CHECKED, '' ) ) {
			return;
		}
		if ( ! class_exists( 'EMCP_Tools_Admin' ) && class_exists( 'EMCP_Tools_Bootstrap' ) ) {
			EMCP_Tools_Bootstrap::require_admin_classes();
		}
		if ( ! class_exists( 'EMCP_Tools_Admin' ) ) {
			return;
		}
		try {
			( new EMCP_Tools_Admin() )->maybe_apply_default_disabled_tools();
		} catch ( \Throwable $e ) {
			return;
		}
		update_option( self::OPTION_DEFAULTS_CHECKED, EMCP_TOOLS_VERSION, true );
	}

	/**
	 * Option: "compact tool mode" (the meta-tool dispatcher). Default OFF.
	 *
	 * @var string
	 */
	const OPTION_DISPATCHER_MODE = 'emcp_tools_dispatcher_mode';

	/**
	 * Whether "compact tool mode" (the meta-tool dispatcher) is on. Default OFF —
	 * when on, the server surfaces the 3 dispatcher tools instead of every
	 * individual tool.
	 *
	 * @since 3.2.0
	 *
	 * @return bool
	 */
	public static function is_dispatcher_mode(): bool {
		return '1' === (string) get_option( self::OPTION_DISPATCHER_MODE, '0' );
	}

	/**
	 * Registers the ability category.
	 *
	 * Called during `wp_abilities_api_categories_init`.
	 *
	 * @since 1.0.0
	 */
	public function register_category(): void {
		wp_register_ability_category(
			'emcp-tools',
			array(
				'label'       => __( 'MCP Tools for WordPress & Page Builders', 'emcp-tools' ),
				'description' => __( 'Tools for reading and manipulating Elementor page designs via MCP.', 'emcp-tools' ),
			)
		);
	}

	/**
	 * Registers all abilities with the WordPress Abilities API.
	 *
	 * Called during `wp_abilities_api_init`.
	 *
	 * @since 1.0.0
	 */
	public function register_abilities(): void {
		// Another plugin's REST call (Elementor's own MCP server starts the registry
		// on every one) needs none of EMCP's abilities (3.23.1).
		if ( class_exists( 'EMCP_Tools_Request_Scope' ) && EMCP_Tools_Request_Scope::skips_abilities() ) {
			return;
		}
		// The ~80 ability classes are deferred off the boot path (memory); ensure
		// they're loaded before the registrar instantiates them. Idempotent, and
		// a no-op when boot() already loaded the surface for this request.
		EMCP_Tools_Bootstrap::load_mcp_surface();
		self::ensure_tool_defaults();
		if ( null === $this->registrar ) {
			$this->registrar = new EMCP_Tools_Ability_Registrar( $this->get_data(), $this->get_factory(), $this->get_schema_generator(), new EMCP_Tools_Settings_Validator( $this->get_schema_generator() ) );
		}
		$this->ability_names = $this->registrar->register_all( EMCP_Tools_Bootstrap::elementor_active() );
	}

	/**
	 * Returns the active (post-filter) ability names — the exact set exposed to
	 * the MCP server, with user-disabled tools and Pro-disabled-by-default
	 * already removed. Used by the AI Chat
	 * /execute-ability and /abilities endpoints so the chat can never run a tool
	 * the admin disabled. Triggers the lazy Abilities API init if it hasn't run.
	 *
	 * @since 3.1.0
	 *
	 * @return string[]
	 */
	public function get_active_ability_names(): array {
		if ( empty( $this->ability_names ) ) {
			// Any registry lookup triggers wp_abilities_api_init → register_abilities().
			// wp_has_ability() is a silent check: list-pages is Elementor-only, and
			// wp_get_ability() raises a "not found" notice without Elementor.
			if ( function_exists( 'wp_has_ability' ) ) {
				wp_has_ability( 'emcp-tools/list-pages' );
			} elseif ( function_exists( 'wp_get_ability' ) ) {
				wp_get_ability( 'emcp-tools/list-pages' );
			}
		}
		return is_array( $this->ability_names ) ? $this->ability_names : array();
	}

	/**
	 * Registers the MCP server with the MCP Adapter.
	 *
	 * Called during `mcp_adapter_init`.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP\MCP\Core\McpAdapter $mcp_adapter The MCP adapter instance.
	 */
	public function register_mcp_server( $mcp_adapter ): void {
		// "Activate Abilities API for EMCP" gate (Connection tab). On by default;
		// when switched off, the abilities stay registered in core but no MCP
		// server endpoint is created — nothing is exposed to AI agents.
		if ( ! self::is_server_enabled() ) {
			return;
		}

		// A REST call for another route (Elementor, core, any plugin) never reaches
		// the server, and creating it registers every ability: skip it (3.23.1).
		if ( class_exists( 'EMCP_Tools_Request_Scope' ) && EMCP_Tools_Request_Scope::skips_mcp_server() ) {
			return;
		}

		// The default adapter server is optional (Elementor 4.3.3 disables it
		// while its own MCP is off). Initialize our abilities independently so
		// the endpoint does not silently disappear on a fresh REST request.
		if ( empty( $this->get_active_ability_names() ) ) {
			return;
		}

		// Compact tool mode: surface only the 3 dispatcher tools instead of every
		// individual ability (the rest stay registered and reachable via call-tool).
		if ( self::is_dispatcher_mode() ) {
			// Exactly the 3 meta-tools — the core context abilities are folded in
			// too (reachable through call-tool), so the surface stays at 3.
			$tools = EMCP_Tools_Dispatcher_Abilities::NAMES;
		} else {
			$tools = $this->ability_names;

			// Also expose WordPress core's read-only context abilities (site/user/
			// environment info) on our server — registered by core, free to surface.
			foreach ( array( 'core/get-site-info', 'core/get-user-info', 'core/get-environment-info' ) as $emcp_core_ability ) {
				if ( function_exists( 'wp_get_ability' ) && wp_get_ability( $emcp_core_ability ) && ! in_array( $emcp_core_ability, $tools, true ) ) {
					$tools[] = $emcp_core_ability;
				}
			}

			// Other plugins' abilities marked for MCP clients, when the Tools
			// screen setting is on (off by default; issue #224).
			$tools = array_merge( $tools, self::passthrough_names( $tools ) );
		}

		// The adapter's default error handler hides every ability it cannot turn
		// into a tool, which leaves a connected client with an empty list (#227).
		require_once __DIR__ . '/class-mcp-registration-monitor.php';
		require_once __DIR__ . '/class-mcp-error-handler.php';
		EMCP_Tools_MCP_Registration_Monitor::reset();
		$error_handler = class_exists( 'EMCP_Tools_MCP_Error_Handler', false ) ? 'EMCP_Tools_MCP_Error_Handler' : null;

		$mcp_adapter->create_server(
			'emcp-tools-server',                                   // server_id
			'mcp',                                                    // route_namespace
			'emcp-tools-server',                                   // route
			__( 'MCP Tools for WordPress & Page Builders Server', 'emcp-tools' ),            // server_name
			EMCP_Tools_Site_Context::server_instructions(),         // description (base + env + profile + site context)
			'v' . EMCP_TOOLS_VERSION,                              // version
			array( \WP\MCP\Transport\HttpTransport::class ),          // transports
			$error_handler,                                           // error_handler (records dropped tools)
			EMCP_Tools_MCP_Log_Recorder::observability_class(),       // observability_handler (null: REST fallback logs)
			$tools,                                                   // tools
			array(),                                                  // resources
			array(),                                                  // prompts
			// OAuth bearer auth when enabled (falls through to App Password); else adapter default.
			( class_exists( 'EMCP_Tools_OAuth_Server' ) && EMCP_Tools_OAuth_Server::is_enabled() )
				? array( 'EMCP_Tools_OAuth_Bearer', 'permission_callback' )
				: null                                                // transport_permission_callback
		);

		EMCP_Tools_MCP_Registration_Monitor::flush();
		require_once __DIR__ . '/class-mcp-foreign-policy.php';
		EMCP_Tools_MCP_Foreign_Policy::register();
		add_filter( 'mcp_adapter_tools_list', array( 'EMCP_Tools_MCP_Registration_Monitor', 'watch_list' ), PHP_INT_MAX, 2 );
	}

	/**
	 * Other plugins' MCP abilities to add to a tool list (none while the
	 * "Include other plugins' MCP tools" setting is off).
	 *
	 * @since 3.23.1
	 *
	 * @param string[] $taken Ability names already on the list.
	 * @return string[]
	 */
	public static function passthrough_names( array $taken ): array {
		if ( ! class_exists( 'EMCP_Tools_MCP_Passthrough' ) ) {
			require_once __DIR__ . '/class-mcp-passthrough.php';
		}
		return EMCP_Tools_MCP_Passthrough::names( $taken );
	}

	/**
	 * Gets the data access layer instance.
	 *
	 * @since 1.0.0
	 *
	 * @return EMCP_Tools_Data
	 */
	public function get_data(): EMCP_Tools_Data {
		if ( null === $this->data ) {
			$this->data = new EMCP_Tools_Data();
		}
		return $this->data;
	}

	/**
	 * Gets the element factory instance.
	 *
	 * @since 1.0.0
	 *
	 * @return EMCP_Tools_Element_Factory
	 */
	public function get_factory(): EMCP_Tools_Element_Factory {
		if ( null === $this->factory ) {
			$this->factory = new EMCP_Tools_Element_Factory();
		}
		return $this->factory;
	}

	/**
	 * Gets the schema generator instance.
	 *
	 * @since 1.0.0
	 *
	 * @return EMCP_Tools_Schema_Generator
	 */
	public function get_schema_generator(): EMCP_Tools_Schema_Generator {
		if ( null === $this->schema_generator ) {
			$this->schema_generator = new EMCP_Tools_Schema_Generator();
		}
		return $this->schema_generator;
	}

	/**
	 * Prevents cloning.
	 *
	 * @since 1.0.0
	 */
	private function __clone() {}
}
