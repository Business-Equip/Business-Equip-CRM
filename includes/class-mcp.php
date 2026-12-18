<?php
/**
 * MCP server for AI assistants, through the WordPress MCP Adapter plugin.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a dedicated "Business Equip CRM" MCP server that lists every CRM ability as its own tool.
 *
 * Needs the MCP Adapter plugin (https://github.com/WordPress/mcp-adapter). Without it
 * the abilities are still registered, and nothing else happens.
 */
final class Mcp {

	/**
	 * MCP server ID.
	 */
	public const SERVER_ID = 'be-crm';

	/**
	 * REST namespace of the server endpoint.
	 */
	public const ROUTE_NAMESPACE = 'be-crm';

	/**
	 * REST route of the server endpoint.
	 */
	public const ROUTE = 'mcp';

	/**
	 * MCP Adapter class names used here.
	 */
	private const ADAPTER_CLASS   = 'WP\\MCP\\Core\\McpAdapter';
	private const TRANSPORT_CLASS = 'WP\\MCP\\Transport\\HttpTransport';
	private const ERROR_HANDLER   = 'WP\\MCP\\Infrastructure\\ErrorHandling\\ErrorLogMcpErrorHandler';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'mcp_adapter_init', array( $this, 'create_server' ) );
	}

	/**
	 * Create the CRM's MCP server.
	 *
	 * @param object $adapter MCP Adapter instance.
	 * @return void
	 */
	public function create_server( $adapter ): void {
		if ( ! Abilities::is_available() || ! is_object( $adapter ) || ! method_exists( $adapter, 'create_server' ) || ! class_exists( self::TRANSPORT_CLASS ) ) {
			return;
		}

		$result = $adapter->create_server(
			self::SERVER_ID,
			self::ROUTE_NAMESPACE,
			self::ROUTE,
			__( 'Business Equip CRM', 'business-equip-crm' ),
			__( 'Search, read, create and edit organisations, contacts, projects, products, actions and notes in the Business Equip CRM. Records cannot be deleted.', 'business-equip-crm' ),
			BE_CRM_VERSION,
			array( self::TRANSPORT_CLASS ),
			// Log tool errors (including routine validation failures) only while debugging.
			defined( 'WP_DEBUG' ) && WP_DEBUG && class_exists( self::ERROR_HANDLER ) ? self::ERROR_HANDLER : null,
			null,
			Abilities::names(),
			array(),
			array(),
			static function () {
				if ( ! is_user_logged_in() ) {
					return new \WP_Error( 'be_crm_mcp_unauthorised', __( 'Sign in with a WordPress username and Application Password.', 'business-equip-crm' ), array( 'status' => 401 ) );
				}
				if ( ! Plugin::current_user_can_manage() ) {
					return new \WP_Error( 'be_crm_mcp_forbidden', __( 'This user is not allowed to use the CRM.', 'business-equip-crm' ), array( 'status' => 403 ) );
				}
				return true;
			}
		);

		if ( is_wp_error( $result ) && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug-only report of a failed server setup.
			error_log( 'Business Equip CRM: MCP server not created: ' . $result->get_error_message() );
		}
	}

	/**
	 * Whether the MCP Adapter plugin is active.
	 *
	 * @return bool
	 */
	public static function adapter_active(): bool {
		return class_exists( self::ADAPTER_CLASS );
	}

	/**
	 * Address AI clients connect to.
	 *
	 * @return string
	 */
	public static function endpoint(): string {
		return rest_url( self::ROUTE_NAMESPACE . '/' . self::ROUTE );
	}

	/**
	 * Status shown on the CRM settings screen.
	 *
	 * @return array<string, mixed>
	 */
	public static function status(): array {
		return array(
			'abilities_api' => Abilities::is_available(),
			'adapter'       => self::adapter_active(),
			'app_passwords' => function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available(),
			'endpoint'      => self::endpoint(),
			'tools'         => count( Abilities::names() ),
			'new_user_url'  => admin_url( 'user-new.php' ),
			'users_url'     => admin_url( 'users.php?role=' . Installer::AI_ROLE ),
			'plugin_url'    => 'https://github.com/WordPress/mcp-adapter/releases/latest',
		);
	}
}
