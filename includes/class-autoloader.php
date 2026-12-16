<?php
/**
 * Class autoloader.
 *
 * Maps classes in the BusinessEquip\CRM namespace to files that follow the
 * WordPress naming convention, e.g. BusinessEquip\CRM\Admin\Settings_Page
 * loads includes/admin/class-settings-page.php.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Autoloader for plugin classes.
 */
final class Autoloader {

	/**
	 * Namespace prefix handled by this autoloader.
	 */
	private const PREFIX = __NAMESPACE__ . '\\';

	/**
	 * Register the autoloader with SPL.
	 *
	 * @return void
	 */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Load the file for a given class, if it belongs to this plugin.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function load( string $class_name ): void {
		if ( ! str_starts_with( $class_name, self::PREFIX ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( self::PREFIX ) );
		$parts    = explode( '\\', $relative );
		$class    = array_pop( $parts );

		$directory = '';
		foreach ( $parts as $part ) {
			$directory .= strtolower( str_replace( '_', '-', $part ) ) . '/';
		}

		$file = BE_CRM_PATH . 'includes/' . $directory . 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
