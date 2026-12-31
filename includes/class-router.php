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
	 * Query argument choosing how many records a list shows per page.
	 */
	public const PER_PAGE_ARG = 'be_pp';

	/**
	 * Query/POST argument listing the records the user came from, newest first,
	 * e.g. "projects-5,organisations-12". Used for the back link on record pages.
	 */
	public const FROM_ARG = 'be_from';

	/**
	 * Most records kept in the "came from" trail.
	 */
	private const FROM_LIMIT = 5;

	/**
	 * Available views and their navigation labels.
	 *
	 * @return array<string, string>
	 */
	public static function views(): array {
		$views = array(
			'dashboard'     => __( 'Dashboard', 'business-equip-crm' ),
			'organisations' => __( 'Organisations', 'business-equip-crm' ),
			'contacts'      => __( 'Contacts', 'business-equip-crm' ),
			'projects'      => __( 'Projects', 'business-equip-crm' ),
			'products'      => __( 'Products', 'business-equip-crm' ),
			'actions'       => __( 'Actions', 'business-equip-crm' ),
			'interactions'  => __( 'Interactions', 'business-equip-crm' ),
			'time_entries'  => __( 'Time', 'business-equip-crm' ),
			'reports'       => __( 'Time reports', 'business-equip-crm' ),
			'finance'       => __( 'Financial summary', 'business-equip-crm' ),
			'settings'      => __( 'Settings', 'business-equip-crm' ),
		);

		// The figures come from Xero.
		if ( '' === Xero_Client::settings()['tenant_id'] ) {
			unset( $views[ Xero_Summary::VIEW ] );
		}

		return $views;
	}

	/**
	 * The view requested in the current URL, falling back to the dashboard.
	 *
	 * @return string
	 */
	public static function current_view(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation parameter.
		$view = isset( $_GET[ self::VIEW_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::VIEW_ARG ] ) ) : self::DEFAULT_VIEW;

		// Record types without a menu entry (contact roles) still have their own pages.
		return array_key_exists( $view, self::views() ) || Entities::has( $view ) ? $view : self::DEFAULT_VIEW;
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

	/**
	 * The "came from" trail of the current request (URL or submitted form), newest first.
	 *
	 * @return array<int, array{0: string, 1: int}> Entity key and record ID pairs.
	 */
	public static function from_trail(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read-only navigation parameter, sanitised below; forms are verified by Controller::handle().
		$raw = wp_unslash( $_GET[ self::FROM_ARG ] ?? $_POST[ self::FROM_ARG ] ?? '' );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}

		$trail = array();
		foreach ( explode( ',', sanitize_text_field( $raw ) ) as $item ) {
			if ( preg_match( '/^([a-z_]+)-(\d+)$/', trim( $item ), $match ) && Entities::has( $match[1] ) && (int) $match[2] > 0 ) {
				$trail[] = array( $match[1], (int) $match[2] );
			}
			if ( count( $trail ) >= self::FROM_LIMIT ) {
				break;
			}
		}

		return $trail;
	}

	/**
	 * Encode a trail for a URL.
	 *
	 * @param array<int, array{0: string, 1: int}> $trail Trail, newest first.
	 * @return string
	 */
	private static function encode_trail( array $trail ): string {
		$items = array();
		foreach ( array_slice( $trail, 0, self::FROM_LIMIT ) as $step ) {
			$items[] = $step[0] . '-' . $step[1];
		}

		return implode( ',', $items );
	}

	/**
	 * The trail to give links that leave the record being viewed: this record, then where it came from.
	 *
	 * @return string Encoded trail, or '' when not on a record page.
	 */
	public static function from_here(): string {
		$view = self::current_view();
		$id   = self::current_id();
		if ( ! $id || '' !== self::current_do() || ! Entities::has( $view ) ) {
			return '';
		}

		$trail = array_filter(
			self::from_trail(),
			static fn( array $step ): bool => ! ( $step[0] === $view && $step[1] === $id )
		);

		return self::encode_trail( array_merge( array( array( $view, $id ) ), array_values( $trail ) ) );
	}

	/**
	 * URL of a record (or a screen) reached from the record being viewed, remembering where the user was.
	 *
	 * @param string               $view View key.
	 * @param int                  $id   Record ID.
	 * @param array<string, mixed> $args Extra query arguments.
	 * @return string
	 */
	public static function link_from_here( string $view, int $id = 0, array $args = array() ): string {
		$from = self::from_here();
		if ( '' !== $from ) {
			$args[ self::FROM_ARG ] = $from;
		}

		return self::url( $view, $id, $args );
	}

	/**
	 * Add the current request's trail to a URL, so the back link survives edits and form posts.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function with_from( string $url ): string {
		$trail = self::from_trail();

		return empty( $trail ) ? $url : add_query_arg( self::FROM_ARG, self::encode_trail( $trail ), $url );
	}

	/**
	 * Hidden form field carrying the current trail.
	 *
	 * @return void
	 */
	public static function from_field(): void {
		$trail = self::from_trail();
		if ( ! empty( $trail ) ) {
			echo '<input type="hidden" name="' . esc_attr( self::FROM_ARG ) . '" value="' . esc_attr( self::encode_trail( $trail ) ) . '">';
		}
	}

	/**
	 * Where the back link on a record page goes: the record the user came from, or the list.
	 *
	 * @param Entity $entity Entity of the record being viewed.
	 * @return array{url: string, label: string}
	 */
	public static function back( Entity $entity ): array {
		$trail = self::from_trail();
		while ( ! empty( $trail ) ) {
			[ $key, $id ] = array_shift( $trail );
			$from_entity  = Entities::get( $key );
			$label        = $from_entity->repository()->label( $id );
			if ( '' !== $label ) {
				$args = empty( $trail ) ? array() : array( self::FROM_ARG => self::encode_trail( $trail ) );
				return array(
					'url'   => self::url( $key, $id, $args ),
					'label' => $label,
				);
			}
		}

		return array(
			'url'   => self::url( $entity->key ),
			'label' => $entity->plural,
		);
	}
}
