<?php
/**
 * Full-page app layout for CRM pages.
 *
 * Any page containing [be_crm] is shown with the plugin's own HTML page
 * (templates/app.php) instead of the theme's templates, and the theme's
 * stylesheets and scripts are not loaded on it. This makes the CRM look and
 * behave the same whatever theme the site uses. WordPress itself still runs
 * normally: wp_head() and wp_footer() are called, so the admin bar and
 * plugins that hook in there keep working.
 *
 * Use [be_crm layout="theme"] to show the CRM inside the theme instead.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Takes over the page template and assets for CRM pages.
 */
final class App {

	/**
	 * Core style handles that only exist to style themes or blocks.
	 */
	private const THEME_STYLE_HANDLES = array(
		'global-styles',
		'classic-theme-styles',
		'wp-block-library-theme',
		'core-block-supports',
	);

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'template_include', array( $this, 'template' ), 99 );
		add_action( 'wp_enqueue_scripts', array( $this, 'remove_theme_assets' ), PHP_INT_MAX );
		add_action( 'wp_print_styles', array( $this, 'remove_theme_assets' ), 1 );
		add_action( 'wp_print_footer_scripts', array( $this, 'remove_theme_assets' ), 1 );
	}

	/**
	 * Whether the current page uses the app layout.
	 *
	 * @return bool
	 */
	public static function is_app_page(): bool {
		$atts = Shortcode::page_atts();

		return null !== $atts && 'theme' !== ( $atts['layout'] ?? '' );
	}

	/**
	 * Use the app template on CRM pages.
	 *
	 * @param string $template Template chosen by WordPress.
	 * @return string
	 */
	public function template( string $template ): string {
		if ( ! self::is_app_page() ) {
			return $template;
		}

		$file = BE_CRM_PATH . 'templates/app.php';

		return is_readable( $file ) ? $file : $template;
	}

	/**
	 * Dequeue the theme's styles and scripts on CRM pages.
	 *
	 * @return void
	 */
	public function remove_theme_assets(): void {
		if ( ! self::is_app_page() ) {
			return;
		}

		$theme_url = wp_parse_url( get_theme_root_uri(), PHP_URL_PATH );
		$theme_url = is_string( $theme_url ) ? $theme_url : '/wp-content/themes';

		foreach ( array( wp_styles(), wp_scripts() ) as $deps ) {
			foreach ( $deps->queue as $handle ) {
				$src = $deps->registered[ $handle ]->src ?? '';
				if (
					in_array( $handle, self::THEME_STYLE_HANDLES, true )
					|| ( is_string( $src ) && str_contains( $src, $theme_url . '/' ) )
				) {
					$deps->dequeue( $handle );
				}
			}
		}

		remove_action( 'wp_head', 'wp_custom_css_cb', 101 );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' );
		remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 );
	}
}
