<?php
/**
 * Settings screen: manage the editable lookup lists.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the settings view and handles lookup changes.
 */
final class Settings {

	/**
	 * Product column that uses each lookup list.
	 */
	private const USAGE = array(
		'product_type' => 'product_type_id',
		'platform'     => 'platform_id',
	);

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'be_crm_render_view', array( $this, 'render' ), 10, 2 );
		add_filter( 'be_crm_operations', array( $this, 'add_operations' ) );
	}

	/**
	 * Render the settings view.
	 *
	 * @param string|null $output Output from earlier filters.
	 * @param string      $view   View key.
	 * @return string|null
	 */
	public function render( $output, string $view ) {
		if ( 'settings' !== $view || null !== $output ) {
			return $output;
		}

		$lists = array();
		foreach ( Lookups::lists() as $list_key => $label ) {
			$rows = Lookups::all( $list_key );
			foreach ( $rows as &$row ) {
				$row['usage'] = self::usage( $list_key, (int) $row['id'] );
			}
			unset( $row );

			$lists[ $list_key ] = array(
				'label' => $label,
				'rows'  => $rows,
			);
		}

		return View::render(
			'settings',
			array(
				'lists' => $lists,
				'mcp'   => Mcp::status(),
			)
		);
	}

	/**
	 * Register lookup operations with the controller.
	 *
	 * @param array<string, callable> $operations Operations.
	 * @return array<string, callable>
	 */
	public function add_operations( array $operations ): array {
		$operations['lookup_add']    = array( $this, 'add' );
		$operations['lookup_update'] = array( $this, 'update' );
		$operations['lookup_delete'] = array( $this, 'delete' );

		return $operations;
	}

	/**
	 * Add a lookup entry (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function add(): string {
		$list_key = isset( $_POST['be_crm_list'] ) ? sanitize_key( wp_unslash( $_POST['be_crm_list'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$label    = isset( $_POST['be_crm_label'] ) ? sanitize_text_field( wp_unslash( $_POST['be_crm_label'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().

		if ( ! isset( Lookups::lists()[ $list_key ] ) || '' === $label ) {
			Notices::add( 'error', __( 'Please enter a name.', 'business-equip-crm' ) );
			return Router::url( 'settings' );
		}

		if ( $this->label_exists( $list_key, $label ) ) {
			/* translators: %s: entry name. */
			Notices::add( 'error', sprintf( __( '"%s" is already in the list.', 'business-equip-crm' ), $label ) );
			return Router::url( 'settings' );
		}

		$max = 0;
		foreach ( Lookups::all( $list_key ) as $row ) {
			$max = max( $max, (int) $row['sort_order'] );
		}

		Lookups::add( $list_key, $label, $max + 1, self::posted_entities( $list_key ) );
		/* translators: %s: entry name. */
		Notices::add( 'success', sprintf( __( '"%s" added.', 'business-equip-crm' ), $label ) );

		return Router::url( 'settings' );
	}

	/**
	 * Update a lookup entry (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function update(): string {
		$id     = isset( $_POST['be_crm_lookup_id'] ) ? absint( $_POST['be_crm_lookup_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$label  = isset( $_POST['be_crm_label'] ) ? sanitize_text_field( wp_unslash( $_POST['be_crm_label'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$order  = isset( $_POST['be_crm_sort_order'] ) ? (int) $_POST['be_crm_sort_order'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$active = ! empty( $_POST['be_crm_is_active'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$row    = Lookups::find( $id );

		if ( ! $row || '' === $label ) {
			Notices::add( 'error', __( 'Please enter a name.', 'business-equip-crm' ) );
			return Router::url( 'settings' );
		}

		if ( $this->label_exists( (string) $row['list_key'], $label, $id ) ) {
			/* translators: %s: entry name. */
			Notices::add( 'error', sprintf( __( '"%s" is already in the list.', 'business-equip-crm' ), $label ) );
			return Router::url( 'settings' );
		}

		Lookups::update( $id, $label, $order, $active, self::posted_entities( (string) $row['list_key'] ) );
		/* translators: %s: entry name. */
		Notices::add( 'success', sprintf( __( '"%s" saved.', 'business-equip-crm' ), $label ) );

		return Router::url( 'settings' );
	}

	/**
	 * Delete a lookup entry if nothing uses it (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function delete(): string {
		$id  = isset( $_POST['be_crm_lookup_id'] ) ? absint( $_POST['be_crm_lookup_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$row = Lookups::find( $id );

		if ( ! $row ) {
			return Router::url( 'settings' );
		}

		$used = self::usage( (string) $row['list_key'], $id );
		if ( $used > 0 && Links::LIST_KEY === $row['list_key'] ) {
			Notices::add(
				'error',
				sprintf(
					/* translators: 1: link type, 2: number of links. */
					_n(
						'"%1$s" is used by %2$d link, so it cannot be deleted. Untick "Active" to hide it instead.',
						'"%1$s" is used by %2$d links, so it cannot be deleted. Untick "Active" to hide it instead.',
						$used,
						'business-equip-crm'
					),
					$row['label'],
					$used
				)
			);
			return Router::url( 'settings' );
		}

		if ( $used > 0 ) {
			Notices::add(
				'error',
				sprintf(
					/* translators: 1: entry name, 2: number of products. */
					_n(
						'"%1$s" is used by %2$d product, so it cannot be deleted. Untick "Active" to hide it instead.',
						'"%1$s" is used by %2$d products, so it cannot be deleted. Untick "Active" to hide it instead.',
						$used,
						'business-equip-crm'
					),
					$row['label'],
					$used
				)
			);
			return Router::url( 'settings' );
		}

		Lookups::delete( $id );
		/* translators: %s: entry name. */
		Notices::add( 'success', sprintf( __( '"%s" deleted.', 'business-equip-crm' ), $row['label'] ) );

		return Router::url( 'settings' );
	}

	/**
	 * Number of products (or links, for a link type) using a lookup entry.
	 *
	 * @param string $list_key List key.
	 * @param int    $id       Lookup ID.
	 * @return int
	 */
	private static function usage( string $list_key, int $id ): int {
		if ( Links::LIST_KEY === $list_key ) {
			return Links::count_type( $id );
		}

		if ( ! isset( self::USAGE[ $list_key ] ) ) {
			return 0;
		}

		return Entities::get( 'products' )->repository()->count_by( self::USAGE[ $list_key ], $id );
	}

	/**
	 * Record types ticked for a link type.
	 *
	 * @param string $list_key List key.
	 * @return string Comma-separated entity keys; always empty for the other lists.
	 */
	private static function posted_entities( string $list_key ): string {
		if ( Links::LIST_KEY !== $list_key ) {
			return '';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$posted = isset( $_POST['be_crm_entities'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['be_crm_entities'] ) ) : array();

		return implode( ',', array_intersect( array_keys( Links::entities() ), $posted ) );
	}

	/**
	 * Whether a label already exists in a list (case-insensitive).
	 *
	 * @param string $list_key List key.
	 * @param string $label    Label.
	 * @param int    $except   ID to ignore.
	 * @return bool
	 */
	private function label_exists( string $list_key, string $label, int $except = 0 ): bool {
		// "Other" is built in for links.
		if ( Links::LIST_KEY === $list_key && 0 === strcasecmp( 'Other', $label ) ) {
			return true;
		}

		foreach ( Lookups::all( $list_key ) as $row ) {
			if ( (int) $row['id'] !== $except && 0 === strcasecmp( (string) $row['label'], $label ) ) {
				return true;
			}
		}

		return false;
	}
}
