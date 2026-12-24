<?php
/**
 * Editable lookup lists (product types, platforms, link types).
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table, cached per request below.

/**
 * Reads and writes the lookups table.
 */
final class Lookups {

	/**
	 * Per-request cache of all rows, keyed by ID.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private static ?array $rows = null;

	/**
	 * The editable lists and their labels.
	 *
	 * @return array<string, string>
	 */
	public static function lists(): array {
		return array(
			'product_type' => __( 'Product types', 'business-equip-crm' ),
			'platform'     => __( 'Platforms', 'business-equip-crm' ),
			'link_type'    => __( 'Link types', 'business-equip-crm' ),
		);
	}

	/**
	 * All rows for a list, in sort order.
	 *
	 * @param string $list_key    List key.
	 * @param bool   $active_only Only active entries.
	 * @return array<int, array<string, mixed>>
	 */
	public static function all( string $list_key, bool $active_only = false ): array {
		$rows = array_filter(
			self::rows(),
			static fn( array $row ): bool => $row['list_key'] === $list_key && ( ! $active_only || (int) $row['is_active'] )
		);

		usort(
			$rows,
			static fn( array $a, array $b ): int => array( (int) $a['sort_order'], $a['label'] ) <=> array( (int) $b['sort_order'], $b['label'] )
		);

		return $rows;
	}

	/**
	 * Active entries as id => label, for dropdowns.
	 *
	 * @param string $list_key List key.
	 * @return array<int, string>
	 */
	public static function options( string $list_key ): array {
		$options = array();
		foreach ( self::all( $list_key, true ) as $row ) {
			$options[ (int) $row['id'] ] = (string) $row['label'];
		}

		return $options;
	}

	/**
	 * Label for an ID.
	 *
	 * @param int $id Lookup ID.
	 * @return string
	 */
	public static function label( int $id ): string {
		return (string) ( self::rows()[ $id ]['label'] ?? '' );
	}

	/**
	 * Add an entry.
	 *
	 * @param string $list_key   List key.
	 * @param string $label      Label.
	 * @param int    $sort_order Sort order.
	 * @param string $entities   Comma-separated entity keys (link types only).
	 * @return bool
	 */
	public static function add( string $list_key, string $label, int $sort_order, string $entities = '' ): bool {
		global $wpdb;

		$now        = current_time( 'mysql', true );
		self::$rows = null;

		return (bool) $wpdb->insert(
			Schema::table_name( 'lookups' ),
			array(
				'list_key'   => $list_key,
				'label'      => $label,
				'sort_order' => $sort_order,
				'is_active'  => 1,
				'entities'   => $entities,
				'created_at' => $now,
				'updated_at' => $now,
				'created_by' => get_current_user_id(),
			),
			array( '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%d' )
		);
	}

	/**
	 * Update an entry.
	 *
	 * @param int    $id         Lookup ID.
	 * @param string $label      Label.
	 * @param int    $sort_order Sort order.
	 * @param bool   $is_active  Active flag.
	 * @param string $entities   Comma-separated entity keys (link types only).
	 * @return bool
	 */
	public static function update( int $id, string $label, int $sort_order, bool $is_active, string $entities = '' ): bool {
		global $wpdb;

		self::$rows = null;

		return false !== $wpdb->update(
			Schema::table_name( 'lookups' ),
			array(
				'label'      => $label,
				'sort_order' => $sort_order,
				'is_active'  => $is_active ? 1 : 0,
				'entities'   => $entities,
				'updated_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $id ),
			array( '%s', '%d', '%d', '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Delete an entry.
	 *
	 * @param int $id Lookup ID.
	 * @return bool
	 */
	public static function delete( int $id ): bool {
		global $wpdb;

		self::$rows = null;

		return (bool) $wpdb->delete( Schema::table_name( 'lookups' ), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Find a row.
	 *
	 * @param int $id Lookup ID.
	 * @return array<string, mixed>|null
	 */
	public static function find( int $id ): ?array {
		return self::rows()[ $id ] ?? null;
	}

	/**
	 * All rows, cached per request.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows(): array {
		global $wpdb;

		if ( null === self::$rows ) {
			self::$rows = array();
			$results    = $wpdb->get_results(
				$wpdb->prepare( 'SELECT * FROM %i', Schema::table_name( 'lookups' ) ),
				ARRAY_A
			);
			foreach ( (array) $results as $row ) {
				self::$rows[ (int) $row['id'] ] = $row;
			}
		}

		return self::$rows;
	}
}
