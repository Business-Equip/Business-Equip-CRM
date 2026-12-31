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

		return is_array( $row ) ? $this->with_links( array( $row ) )[0] : null;
	}

	/**
	 * Query a page of records.
	 *
	 * @param array<string, mixed> $args Query arguments: search, where (column => value), orderby, order, page, per_page (0 for all), links (false to leave out each record's links).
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
				'links'    => true,
			)
		);

		$clauses = array( '1=1' );
		$values  = array( $this->entity->table() );

		foreach ( (array) $args['where'] as $column => $value ) {
			/**
			 * Filters the SQL for a list filter that is not a column.
			 *
			 * @param array{0: string, 1: array<int, mixed>}|null $clause Clause with placeholders and their values, or null to ignore the filter.
			 * @param string                                      $column Filter key.
			 * @param string                                      $value  Chosen value.
			 * @param Entity                                      $entity Entity.
			 */
			$parts = $this->is_column( (string) $column )
				? $this->where_clause( (string) $column, (string) $value )
				: apply_filters( 'be_crm_query_clause', null, (string) $column, (string) $value, $this->entity );
			if ( ! is_array( $parts ) ) {
				continue;
			}
			[ $clause, $clause_values ] = $parts;

			$clauses[] = $clause;
			$values    = array_merge( $values, $clause_values );
		}

		$search = trim( (string) $args['search'] );
		if ( '' !== $search && ! empty( $this->entity->search_columns ) ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			$or   = array();
			foreach ( $this->entity->search_columns as $column ) {
				[ $clause, $clause_values ] = $this->where_clause( $column, $like, 'LIKE' );

				$or[]   = $clause;
				$values = array_merge( $values, $clause_values );
			}
			$clauses[] = '( ' . implode( ' OR ', $or ) . ' )';
		}

		$where = implode( ' AND ', $clauses );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $where holds only placeholders built above.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", $values ) );

		$orderby  = $this->is_column( (string) $args['orderby'] ) ? (string) $args['orderby'] : 'id';
		$order    = 'DESC' === strtoupper( (string) $args['order'] ) ? 'DESC' : 'ASC';
		$sql      = "SELECT * FROM %i WHERE {$where} ORDER BY %i {$order}, id {$order}";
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
			'rows'  => $args['links'] ? $this->with_links( (array) $rows ) : (array) $rows,
			'total' => $total,
		);
	}

	/**
	 * SQL that matches a column's value, including links held in a link table (also_linked_by).
	 *
	 * @param string $column   Column name.
	 * @param string $value    Value.
	 * @param string $operator '=' or 'LIKE'.
	 * @return array{0: string, 1: array<int, string>} Clause with placeholders, and their values.
	 */
	private function where_clause( string $column, string $value, string $operator = '=' ): array {
		$operator = 'LIKE' === $operator ? 'LIKE' : '=';
		$link     = $this->entity->field( $column )['also_linked_by'] ?? null;

		if ( Links::column( $this->entity ) === $column ) {
			return array(
				"id IN ( SELECT object_id FROM %i WHERE object_type = %s AND ( url {$operator} %s OR name {$operator} %s ) )",
				array( Schema::table_name( 'links' ), $this->entity->key, $value, $value ),
			);
		}

		if ( null === $link ) {
			return array( "%i {$operator} %s", array( $column, $value ) );
		}

		return array(
			"( %i {$operator} %s OR id IN ( SELECT %i FROM %i WHERE %i {$operator} %s ) )",
			array( $column, $value, $link['key'], Entities::get( $link['entity'] )->table(), $column, $value ),
		);
	}

	/**
	 * Add each record's links to its links field.
	 *
	 * @param array<int, array<string, mixed>> $rows Records.
	 * @return array<int, array<string, mixed>>
	 */
	private function with_links( array $rows ): array {
		$column = Links::column( $this->entity );
		if ( null === $column ) {
			return $rows;
		}

		$links = Links::for_records( $this->entity->key, array_map( 'intval', array_column( $rows, 'id' ) ) );
		foreach ( $rows as &$row ) {
			$row[ $column ] = $links[ (int) $row['id'] ] ?? array();
		}
		unset( $row );

		return $rows;
	}

	/**
	 * Take the links, which have their own table, out of a record's values.
	 *
	 * @param array<string, mixed> $data Column => value; the links are removed.
	 * @return mixed Links, or null when they are not being changed.
	 */
	private function take_links( array &$data ) {
		$column = Links::column( $this->entity );
		$links  = null === $column ? null : ( $data[ $column ] ?? null );
		if ( null !== $column ) {
			unset( $data[ $column ] );
		}

		return $links;
	}

	/**
	 * Whether a record is linked to another through a column (or its link table).
	 *
	 * @param int    $id     Record ID.
	 * @param string $column Relation column, e.g. organisation_id.
	 * @param int    $value  Related record ID.
	 * @return bool
	 */
	public function is_linked( int $id, string $column, int $value ): bool {
		return $this->query(
			array(
				'where'    => array(
					'id'    => $id,
					$column => $value,
				),
				'per_page' => 1,
			)
		)['total'] > 0;
	}

	/**
	 * Insert a record.
	 *
	 * @param array<string, mixed> $data Column => value.
	 * @return int New ID, or 0 on failure.
	 */
	public function insert( array $data ): int {
		global $wpdb;

		$links              = $this->take_links( $data );
		$now                = current_time( 'mysql', true );
		$data['created_at'] = $now;
		$data['updated_at'] = $now;
		$data['created_by'] = get_current_user_id();

		$ok = $wpdb->insert( $this->entity->table(), $data );
		$id = $ok ? (int) $wpdb->insert_id : 0;

		self::$labels = array();

		if ( $id && null !== $links && ! Links::save( $this->entity->key, $id, $links ) ) {
			$this->delete( $id );
			return 0;
		}

		return $id;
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

		$links              = $this->take_links( $data );
		$data['updated_at'] = current_time( 'mysql', true );

		self::$labels = array();

		return false !== $wpdb->update( $this->entity->table(), $data, array( 'id' => $id ) )
			&& ( null === $links || Links::save( $this->entity->key, $id, $links ) );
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

		if ( null !== Links::column( $this->entity ) ) {
			Links::delete( $this->entity->key, $id );
		}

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

		[ $clause, $values ] = $this->where_clause( $column, (string) $id );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $clause holds only placeholders.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$clause}", array_merge( array( $this->entity->table() ), $values ) ) );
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
	 * @param string $filter_column Optional column whose value is returned for client-side filtering
	 *                              (several values, separated by spaces, when there is a link table).
	 * @return array<int, array{label: string, filter: string}>
	 */
	public function options( string $filter_column = '' ): array {
		$result  = $this->query(
			array(
				'per_page' => 0,
				'orderby'  => $this->entity->title_fields[0] ?? 'id',
				'links'    => false,
			)
		);
		$options = array();
		$link    = $this->entity->field( $filter_column )['also_linked_by'] ?? null;
		$linked  = array();
		if ( null !== $link ) {
			foreach ( Entities::get( $link['entity'] )->repository()->query( array( 'per_page' => 0 ) )['rows'] as $row ) {
				$linked[ (int) $row[ $link['key'] ] ][] = (string) $row[ $filter_column ];
			}
		}
		foreach ( $result['rows'] as $row ) {
			$filter = '' !== $filter_column ? array( (string) ( $row[ $filter_column ] ?? '' ) ) : array();
			$filter = array_merge( $filter, $linked[ (int) $row['id'] ] ?? array() );

			$options[ (int) $row['id'] ] = array(
				'label'  => $this->entity->title( $row ),
				'filter' => implode( ' ', array_unique( $filter ) ),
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
			|| ( isset( $this->entity->fields[ $column ] ) && Links::column( $this->entity ) !== $column );
	}
}
