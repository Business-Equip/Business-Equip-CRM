<?php
/**
 * Template renderer.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Renders PHP templates from the templates/ directory.
 *
 * A theme can override any template by placing a copy in
 * {theme}/business-equip-crm/{template}.php.
 */
final class View {

	/**
	 * Render a template and return its output.
	 *
	 * @param string               $template Template name without extension.
	 * @param array<string, mixed> $data     Variables available to the template as $data.
	 * @return string
	 */
	public static function render( string $template, array $data = array() ): string {
		$file = self::locate( $template );
		if ( '' === $file ) {
			return '';
		}

		ob_start();
		// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- $data is used by the included template.
		( static function ( string $be_crm_file, array $data ): void {
			include $be_crm_file;
		} )( $file, $data );

		return (string) ob_get_clean();
	}

	/**
	 * Render a template and echo its output.
	 *
	 * @param string               $template Template name without extension.
	 * @param array<string, mixed> $data     Variables available to the template as $data.
	 * @return void
	 */
	public static function output( string $template, array $data = array() ): void {
		echo self::render( $template, $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Templates escape their own output.
	}

	/**
	 * Find a template, preferring a theme override.
	 *
	 * @param string $template Template name without extension.
	 * @return string Absolute path, or empty string if not found.
	 */
	private static function locate( string $template ): string {
		$template = sanitize_file_name( $template ) . '.php';

		$override = locate_template( 'business-equip-crm/' . $template );
		if ( '' !== $override ) {
			return $override;
		}

		$file = BE_CRM_PATH . 'templates/' . $template;

		return is_readable( $file ) ? $file : '';
	}
}
