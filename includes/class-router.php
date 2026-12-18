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
	 * Query argument that selects a sub-screen (new, edit).
	 */
	public const DO_ARG = 'be_do';

	/**
	 * Query argument for list search.
	 */
	public const SEARCH_ARG = 'be_s';

	/**
	 * Query argument for list page number.
	 */
	public const PAGE_ARG = 'be_page';

	/**
	 * Query argument prefix for list filters (be_f[column]).
	 */
	public const FILTER_ARG = 'be_f';

	/**
	 * Query argument holding prefilled values for new records (be_p[column]).
	 */
	public const PREFILL_ARG = 'be_p';

	/**
	 * Default view.
	 */
	public const DEFAULT_VIEW = 'dashboard';

	/**
	 * Query argument that clears a list's remembered search and filters.
	 */
	public const CLEAR_ARG = 'be_clear';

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
	 * The sub-screen requested in the current URL: 'new', 'edit' or ''.
	 *
	 * @return string
	 */
	public static function current_do(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation parameter.
		$do = isset( $_GET[ self::DO_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::DO_ARG ] ) ) : '';

		return in_array( $do, array( 'new', 'edit' ), true ) ? $do : '';
	}

	/**
	 * A read-only query argument from the current URL, sanitised as text.
	 *
	 * @param string $name Argument name.
	 * @return string
	 */
	public static function query_text( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation parameter.
		return isset( $_GET[ $name ] ) && is_scalar( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
	}

	/**
	 * Whether the current URL carries a query argument (even an empty one).
	 *
	 * @param string $name Argument name.
	 * @return bool
	 */
	public static function has_query_arg( string $name ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation parameter.
		return isset( $_GET[ $name ] );
	}

	/**
	 * List filters from the current URL, column => value.
	 *
	 * @return array<string, string>
	 */
	public static function current_filters(): array {
		return self::query_array( self::FILTER_ARG );
	}

	/**
	 * Prefilled values for a new record from the current URL, column => value.
	 *
	 * @return array<string, string>
	 */
	public static function current_prefill(): array {
		return self::query_array( self::PREFILL_ARG );
	}

	/**
	 * A read-only array query argument, sanitised as key => text.
	 *
	 * @param string $name Argument name.
	 * @return array<string, string>
	 */
	private static function query_array( string $name ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only navigation parameter, sanitised below.
		$raw = isset( $_GET[ $name ] ) && is_array( $_GET[ $name ] ) ? wp_unslash( $_GET[ $name ] ) : array();

		$filters = array();
		foreach ( $raw as $column => $value ) {
			if ( is_scalar( $value ) && '' !== (string) $value ) {
				$filters[ sanitize_key( $column ) ] = sanitize_text_field( (string) $value );
			}
		}

		return $filters;
	}

	/**
	 * URL of the page that holds the shortcode.
	 *
	 * @return string
	 */
	public static function base_url(): string {
		$id   = get_queried_object_id();
		$base = $id ? get_permalink( $id ) : get_permalink();

		return $base ? $base : home_url( '/' );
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
		$base  = self::base_url();
		$query = array( self::VIEW_ARG => $view );
		if ( $id > 0 ) {
			$query[ self::ID_ARG ] = $id;
		}

		return add_query_arg( array_merge( $query, $args ), $base );
	}
}
