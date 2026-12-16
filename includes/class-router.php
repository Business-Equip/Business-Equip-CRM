<?php
/**
 * Front-end router for the [be_crm] shortcode.
 *
 * Views are selected with query arguments on the page that holds the
 * shortcode, e.g. ?be_view=organisations&be_id=12.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the current view and builds CRM URLs.
 */
final class Router {

	/**
	 * Query argument that selects the view.
	 */
	public const VIEW_ARG = 'be_view';

	/**
	 * Query argument that selects a record.
	 */
	public const ID_ARG = 'be_id';

	/**
	 * Default view.
	 */
	public const DEFAULT_VIEW = 'dashboard';

	/**
	 * Available views and their navigation labels.
	 *
	 * @return array<string, string>
	 */
	public static function views(): array {
		return array(
			'dashboard'     => __( 'Dashboard', 'business-equip-crm' ),
			'organisations' => __( 'Organisations', 'business-equip-crm' ),
			'contacts'      => __( 'Contacts', 'business-equip-crm' ),
			'projects'      => __( 'Projects', 'business-equip-crm' ),
			'products'      => __( 'Products', 'business-equip-crm' ),
			'actions'       => __( 'Actions', 'business-equip-crm' ),
			'settings'      => __( 'Settings', 'business-equip-crm' ),
		);
	}

	/**
	 * The view requested in the current URL, falling back to the dashboard.
	 *
	 * @return string
	 */
	public static function current_view(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation parameter.
		$view = isset( $_GET[ self::VIEW_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::VIEW_ARG ] ) ) : self::DEFAULT_VIEW;

		return array_key_exists( $view, self::views() ) ? $view : self::DEFAULT_VIEW;
	}

	/**
	 * The record ID requested in the current URL, or 0.
	 *
	 * @return int
	 */
	public static function current_id(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation parameter.
		return isset( $_GET[ self::ID_ARG ] ) ? absint( $_GET[ self::ID_ARG ] ) : 0;
	}

	/**
	 * Build a URL to a CRM view on the current page.
	 *
	 * @param string               $view View key.
	 * @param int                  $id   Optional record ID.
	 * @param array<string, mixed> $args Extra query arguments.
	 * @return string
	 */
	public static function url( string $view = self::DEFAULT_VIEW, int $id = 0, array $args = array() ): string {
		$base = get_permalink();
		if ( ! $base ) {
			$base = home_url( '/' );
		}

		$query = array( self::VIEW_ARG => $view );
		if ( $id > 0 ) {
			$query[ self::ID_ARG ] = $id;
		}

		return add_query_arg( array_merge( $query, $args ), $base );
	}
}
