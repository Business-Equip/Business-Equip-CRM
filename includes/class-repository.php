<?php
/**
 * Generic data access for an entity's custom table.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables; values change on every edit so object caching adds little.

/**
 * CRUD queries for one entity.
 */
final class Repository {

	/**
	 * Display-name cache: entity key => id => label.
	 *
	 * @var array<string, array<int, string>>
	 */
	private static array $labels = array();

	/**
	 * Constructor.
	 *
	 * @param Entity $entity Entity definition.
	 */
	public function __construct( private Entity $entity ) {}

	/**
	 * Find one record.
	 *
	 * @param int $id Record ID.
	 * @return array<string, mixed>|null
	 */
	public function find( int $id ): ?array {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->entity->table(), $id ),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Query a page of records.
	 *
	 * @param array<string, mixed> $args Query arguments: search, where (column => value), orderby, order, page, per_page (0 for all).
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	public function query( array $args = array() ): array {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'search'   => '',
				'where'    => array(),
				'orderby'  => '' !== $this->entity->order_by ? $this->entity->order_by : ( $this->entity->title_fields[0] ?? 'id' ),
				'order'    => $this->entity->order,
				'page'     => 1,
				'per_page' => 25,
			)
		);

		$clauses = array( '1=1' );
		$values  = array( $this->entity->table() );

		foreach ( (array) $args['where'] as $column => $value ) {
			if ( ! $this->is_column( (string) $column ) ) {
				continue;
			}
			$clauses[] = '%i = %s';
			$values[]  = $column;
			$values[]  = (string) $value;
		}

		$search = trim( (string) $args['search'] );
		if ( '' !== $search && ! empty( $this->entity->search_columns ) ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			$or   = array();
			foreach ( $this->entity->search_columns as $column ) {
				$or[]     = '%i LIKE %s';
				$values[] = $column;
				$values[] = $like;
			}
			$clauses[] = '( ' . implode( ' OR ', $or ) . ' )';
		}

		$where = implode( ' AND ', $clauses );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $where holds only placeholders built above.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", $values ) );

		$orderby  = $this->is_column( (string) $args['orderby'] ) ? (string) $args['orderby'] : 'id';
		$order    = 'DESC' === strtoupper( (string) $args['order'] ) ? 'DESC' : 'ASC';
		$sql      = "SELECT * FROM %i WHERE {$where} ORDER BY %i {$order}, id ASC";
		$values[] = $orderby;

		$per_page = max( 0, (int) $args['per_page'] );
		if ( $per_page > 0 ) {
			$sql     .= ' LIMIT %d OFFSET %d';
			$values[] = $per_page;
			$values[] = ( max( 1, (int) $args['page'] ) - 1 ) * $per_page;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql holds only placeholders and a whitelisted sort direction.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $values ), ARRAY_A );

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Insert a record.
	 *
	 * @param array<string, mixed> $data Column => value.
	 * @return int New ID, or 0 on failure.
	 */
	public function insert( array $data ): int {
		global $wpdb;

		$now                = current_time( 'mysql', true );
		$data['created_at'] = $now;
		$data['updated_at'] = $now;
		$data['created_by'] = get_current_user_id();

		$ok = $wpdb->insert( $this->entity->table(), $data );

		self::$labels = array();

		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Update a record.
	 *
	 * @param int                  $id   Record ID.
	 * @param array<string, mixed> $data Column => value.
	 * @return bool
	 */
	public function update( int $id, array $data ): bool {
		global $wpdb;

		$data['updated_at'] = current_time( 'mysql', true );

		self::$labels = array();

		return false !== $wpdb->update( $this->entity->table(), $data, array( 'id' => $id ) );
	}

	/**
	 * Delete a record.
	 *
	 * @param int $id Record ID.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		global $wpdb;

		self::$labels = array();

		return (bool) $wpdb->delete( $this->entity->table(), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Count records where a column equals an ID.
	 *
	 * @param string $column Column name.
	 * @param int    $id     Value.
	 * @return int
	 */
	public function count_by( string $column, int $id ): int {
		global $wpdb;

		return (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE %i = %d', $this->entity->table(), $column, $id )
		);
	}

	/**
	 * Set a column to NULL wherever it equals an ID (used to unlink optional relations).
	 *
	 * @param string $column Column name.
	 * @param int    $id     Value.
	 * @return void
	 */
	public function unlink( string $column, int $id ): void {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare( 'UPDATE %i SET %i = NULL WHERE %i = %d', $this->entity->table(), $column, $column, $id )
		);
	}

	/**
	 * Options for a relation dropdown.
	 *
	 * @param string $filter_column Optional column whose value is returned for client-side filtering.
	 * @return array<int, array{label: string, filter: string}>
	 */
	public function options( string $filter_column = '' ): array {
		$result  = $this->query(
			array(
				'per_page' => 0,
				'orderby'  => $this->entity->title_fields[0] ?? 'id',
			)
		);
		$options = array();
		foreach ( $result['rows'] as $row ) {
			$options[ (int) $row['id'] ] = array(
				'label'  => $this->entity->title( $row ),
				'filter' => '' !== $filter_column ? (string) ( $row[ $filter_column ] ?? '' ) : '',
			);
		}

		return $options;
	}

	/**
	 * Display name for a record ID, cached per request.
	 *
	 * @param int $id Record ID.
	 * @return string Empty string if not found.
	 */
	public function label( int $id ): string {
		$key = $this->entity->key;

		if ( ! isset( self::$labels[ $key ] ) ) {
			self::$labels[ $key ] = array();
			foreach ( $this->options() as $option_id => $option ) {
				self::$labels[ $key ][ $option_id ] = $option['label'];
			}
		}

		return self::$labels[ $key ][ $id ] ?? '';
	}

	/**
	 * Whether a column may be used in queries.
	 *
	 * @param string $column Column name.
	 * @return bool
	 */
	private function is_column( string $column ): bool {
		return 'id' === $column
			|| 'created_at' === $column
			|| 'updated_at' === $column
			|| isset( $this->entity->fields[ $column ] );
	}
}
