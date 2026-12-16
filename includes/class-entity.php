<?php
/**
 * Entity definition.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Describes one CRM record type: its table, fields, list columns and relations.
 *
 * Field definitions are arrays with these keys:
 * - label     (string) Field label.
 * - type      (string) text|email|url|tel|textarea|select|date|money|checkbox|relation|lookup|user|month.
 * - required  (bool)   Whether a value is required.
 * - options   (array)  For select: value => label.
 * - entity    (string) For relation: the related entity key.
 * - list      (string) For lookup: the lookup list key.
 * - default   (mixed)  Default value for new records.
 * - filter_by (string) For relation: field on this form that narrows the options (e.g. organisation_id).
 * - show_if   (array)  field => value; only show this field when that field has that value.
 */
final class Entity {

	/**
	 * Constructor.
	 *
	 * @param string                              $key            Entity key, also the table short name and view key.
	 * @param string                              $singular       Singular label.
	 * @param string                              $plural         Plural label.
	 * @param array<string, array<string, mixed>> $fields         Field definitions keyed by column.
	 * @param string[]                            $title_fields   Columns joined to make a record's display name.
	 * @param string[]                            $list_columns   Columns shown in the list table.
	 * @param string[]                            $search_columns Columns searched by the list search box.
	 * @param string[]                            $filters        Columns offered as list filters (select/lookup/relation).
	 * @param array<int, array<string, mixed>>    $children       Related records: entity, foreign_key, blocks_delete.
	 * @param string                              $order_by       Default list sort column (defaults to the first title field).
	 * @param callable|null                       $prepare        Adjusts sanitised data before saving: fn( array $data ): array.
	 * @param callable|null                       $validate       Extra validation: fn( array $data ): array of field => message.
	 */
	public function __construct(
		public string $key,
		public string $singular,
		public string $plural,
		public array $fields,
		public array $title_fields,
		public array $list_columns,
		public array $search_columns = array(),
		public array $filters = array(),
		public array $children = array(),
		public string $order_by = '',
		private $prepare = null,
		private $validate = null
	) {}

	/**
	 * Full database table name.
	 *
	 * @return string
	 */
	public function table(): string {
		return Schema::table_name( $this->key );
	}

	/**
	 * A field definition.
	 *
	 * @param string $column Column name.
	 * @return array<string, mixed>|null
	 */
	public function field( string $column ): ?array {
		return $this->fields[ $column ] ?? null;
	}

	/**
	 * Display name for a record.
	 *
	 * @param array<string, mixed> $row Record.
	 * @return string
	 */
	public function title( array $row ): string {
		$parts = array();
		foreach ( $this->title_fields as $column ) {
			if ( isset( $row[ $column ] ) && '' !== (string) $row[ $column ] ) {
				$parts[] = (string) $row[ $column ];
			}
		}

		if ( empty( $parts ) ) {
			/* translators: %d: record ID. */
			return sprintf( __( '#%d', 'business-equip-crm' ), (int) ( $row['id'] ?? 0 ) );
		}

		return implode( ' ', $parts );
	}

	/**
	 * Apply the entity's prepare callback.
	 *
	 * @param array<string, mixed> $data Sanitised data.
	 * @return array<string, mixed>
	 */
	public function prepare( array $data ): array {
		return is_callable( $this->prepare ) ? ( $this->prepare )( $data ) : $data;
	}

	/**
	 * Apply the entity's extra validation.
	 *
	 * @param array<string, mixed> $data Sanitised data.
	 * @return array<string, string>
	 */
	public function extra_errors( array $data ): array {
		return is_callable( $this->validate ) ? ( $this->validate )( $data ) : array();
	}

	/**
	 * Repository for this entity.
	 *
	 * @return Repository
	 */
	public function repository(): Repository {
		return new Repository( $this );
	}
}
