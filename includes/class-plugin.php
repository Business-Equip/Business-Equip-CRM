<?php
/**
 * Main plugin class.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Boots the plugin and wires up its components.
 */
final class Plugin {

	/**
	 * Capability required to use any part of the CRM.
	 */
	public const CAPABILITY = 'manage_be_crm';

	/**
	 * Single instance of the plugin.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Get (and on first call, boot) the plugin instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}

		return self::$instance;
	}

	/**
	 * Private constructor: use Plugin::instance().
	 */
	private function __construct() {}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	private function boot(): void {
		// Upgrade on init, not plugins_loaded, so anything it translates loads safely.
		add_action( 'init', array( Installer::class, 'maybe_upgrade' ), 0 );

		add_action( 'init', array( $this, 'load_textdomain' ) );

		( new Shortcode() )->register();
		( new Controller() )->register();
		( new Action_Status() )->register();
		( new Interactions() )->register();
		( new Time_Tracking() )->register();
		( new Time_Reports() )->register();
		( new Contact_Roles() )->register();
		( new Files() )->register();
		( new Notes() )->register();
		( new Settings() )->register();
		( new Xero_Settings() )->register();
		( new Xero_Accounts() )->register();
		( new Xero_Sync() )->register();
		( new Xero_Write_Offs() )->register();
		( new Xero_Summary() )->register();
		( new Xero_Invoices() )->register();
		( new Gmail_Settings() )->register();
		( new Email_Templates() )->register();
		( new Emails() )->register();
		( new App() )->register();
		( new Abilities() )->register();
		( new Mcp() )->register();
	}

	/**
	 * Load translations.
	 *
	 * @return void
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'business-equip-crm', false, dirname( plugin_basename( BE_CRM_FILE ) ) . '/languages' );
	}

	/**
	 * Whether the current user may use the CRM.
	 *
	 * @return bool
	 */
	public static function current_user_can_manage(): bool {
		return is_user_logged_in() && current_user_can( self::CAPABILITY );
	}
}
