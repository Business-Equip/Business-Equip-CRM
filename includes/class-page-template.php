<?php
/**
 * "BE CRM full width" page template.
 *
 * Lets a page holding [be_crm] use the full width of the site instead of the
 * theme's narrow content column. Works with classic themes (a PHP template
 * using the theme's header and footer) and block themes (a block template
 * using the theme's header and footer template parts, WordPress 6.7+).
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and loads the full-width page template.
 */
final class Page_Template {

	/**
	 * Template file name stored in the page's _wp_page_template meta (classic themes).
	 */
	public const CLASSIC_SLUG = 'be-crm-full-width.php';

	/**
	 * Block template slug (block themes).
	 */
	public const BLOCK_SLUG = 'be-crm-full-width';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block_template' ) );
		add_filter( 'theme_page_templates', array( $this, 'add_classic_template' ) );
		add_filter( 'template_include', array( $this, 'load_classic_template' ) );
		add_filter( 'body_class', array( $this, 'body_class' ) );
	}

	/**
	 * Template label shown in the page editor.
	 *
	 * @return string
	 */
	private static function label(): string {
		return __( 'BE CRM full width', 'business-equip-crm' );
	}

	/**
	 * Register the block template for block themes.
	 *
	 * @return void
	 */
	public function register_block_template(): void {
		if ( ! function_exists( 'register_block_template' ) || ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() ) {
			return;
		}

		register_block_template(
			'business-equip-crm//' . self::BLOCK_SLUG,
			array(
				'title'       => self::label(),
				'description' => __( 'Full-width page for the Business Equip CRM.', 'business-equip-crm' ),
				'post_types'  => array( 'page' ),
				'content'     => '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->'
					. '<!-- wp:group {"tagName":"main","className":"be-crm-page","layout":{"type":"default"}} -->'
					. '<main class="wp-block-group be-crm-page"><!-- wp:post-content {"layout":{"type":"default"}} /--></main>'
					. '<!-- /wp:group -->'
					. '<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->',
			)
		);
	}

	/**
	 * Offer the template in the page editor for classic themes.
	 *
	 * @param array<string, string> $templates Templates.
	 * @return array<string, string>
	 */
	public function add_classic_template( array $templates ): array {
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			return $templates;
		}

		$templates[ self::CLASSIC_SLUG ] = self::label();

		return $templates;
	}

	/**
	 * Use the plugin's PHP template when a page has chosen it.
	 *
	 * @param string $template Template path.
	 * @return string
	 */
	public function load_classic_template( string $template ): string {
		if ( ! is_page() || self::CLASSIC_SLUG !== get_page_template_slug() ) {
			return $template;
		}

		$file = BE_CRM_PATH . 'templates/page-full-width.php';

		return is_readable( $file ) ? $file : $template;
	}

	/**
	 * Add a body class when the template is in use.
	 *
	 * @param string[] $classes Classes.
	 * @return string[]
	 */
	public function body_class( array $classes ): array {
		$slug = is_page() ? get_page_template_slug() : '';
		if ( self::CLASSIC_SLUG === $slug || self::BLOCK_SLUG === $slug ) {
			$classes[] = 'be-crm-full-width';
		}

		return $classes;
	}
}
