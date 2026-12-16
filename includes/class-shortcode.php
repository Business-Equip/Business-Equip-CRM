<?php
/**
 * The [be_crm] shortcode.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders the main CRM shortcode.
 */
final class Shortcode {

	/**
	 * Shortcode tag.
	 */
	public const TAG = 'be_crm';

	/**
	 * Asset handle.
	 */
	private const HANDLE = 'be-crm';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( self::TAG, array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * Register (but do not enqueue) front-end assets.
	 *
	 * @return void
	 */
	public function register_assets(): void {
		wp_register_style( self::HANDLE, BE_CRM_URL . 'assets/css/be-crm.css', array(), BE_CRM_VERSION );
		wp_register_script(
			self::HANDLE,
			BE_CRM_URL . 'assets/js/be-crm.js',
			array(),
			BE_CRM_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array<string, string>|string $atts Shortcode attributes (unused).
	 * @return string
	 */
	public function render( $atts = array() ): string {
		unset( $atts );

		wp_enqueue_style( self::HANDLE );

		if ( ! is_user_logged_in() ) {
			return View::render( 'login' );
		}

		if ( ! Plugin::current_user_can_manage() ) {
			return View::render( 'no-access' );
		}

		wp_enqueue_script( self::HANDLE );

		$view = Router::current_view();

		return View::render(
			'layout',
			array(
				'current_view' => $view,
				'content'      => $this->render_view( $view ),
			)
		);
	}

	/**
	 * Render the body of the selected view.
	 *
	 * @param string $view View key.
	 * @return string
	 */
	private function render_view( string $view ): string {
		if ( 'dashboard' === $view ) {
			return View::render( 'dashboard', Dashboard::data() );
		}

		return View::render(
			'placeholder',
			array( 'title' => Router::views()[ $view ] )
		);
	}
}
