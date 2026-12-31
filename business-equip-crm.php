<?php
/**
 * Plugin Name:       Business Equip CRM
 * Plugin URI:        https://github.com/businessequip/Business-Equip-CRM
 * Description:       A lightweight CRM for managing Organisations, Contacts, Projects, Products, Actions, Interactions and Notes through the [be_crm] shortcode.
 * Version:           2.41.0
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            Business Equip
 * Author URI:        https://www.businessequip.co.uk/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       business-equip-crm
 * Domain Path:       /languages
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

define( 'BE_CRM_VERSION', '2.41.0' );
define( 'BE_CRM_DB_VERSION', '21' );
define( 'BE_CRM_FILE', __FILE__ );
define( 'BE_CRM_PATH', plugin_dir_path( __FILE__ ) );
define( 'BE_CRM_URL', plugin_dir_url( __FILE__ ) );

require_once BE_CRM_PATH . 'includes/class-autoloader.php';
Autoloader::register();

register_activation_hook( __FILE__, array( Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Xero_Sync::class, 'unschedule' ) );

add_action( 'plugins_loaded', array( Plugin::class, 'instance' ) );
