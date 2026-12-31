<?php
/**
 * Registers the CRM's abilities with the WordPress Abilities API.
 *
 * Abilities let AI assistants (through the MCP Adapter) and other clients
 * search, read, create and edit CRM records. There are no delete abilities.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the ability definitions from the entity definitions.
 */
final class Abilities {

	/**
	 * Ability category slug, also the ability namespace.
	 */
	public const CATEGORY = 'be-crm';

	/**
	 * Most records a search returns per page.
	 */
	public const MAX_PER_PAGE = 100;

	/**
	 * Field types that can be used as exact-match search filters.
	 */
	private const FILTER_TYPES = array( 'select', 'relation', 'lookup', 'user', 'month', 'checkbox' );

	/**
	 * Register hooks, if this WordPress has the Abilities API (6.9+).
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! self::is_available() ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Whether the Abilities API is available.
	 *
	 * @return bool
	 */
	public static function is_available(): bool {
		return function_exists( 'wp_register_ability' ) && function_exists( 'wp_register_ability_category' );
	}

	/**
	 * Register the CRM ability category.
	 *
	 * @return void
	 */
	public function register_category(): void {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'Business Equip CRM', 'business-equip-crm' ),
				'description' => __( 'Search, read, create and edit organisations, contacts, projects, products, actions, interactions and notes in the Business Equip CRM.', 'business-equip-crm' ),
			)
		);
	}

	/**
	 * Register every CRM ability.
	 *
	 * @return void
	 */
	public function register_abilities(): void {
		foreach ( self::definitions() as $name => $args ) {
			wp_register_ability( $name, $args );
		}
	}

	/**
	 * Names of all CRM abilities.
	 *
	 * @return string[]
	 */
	public static function names(): array {
		$names = array(
			self::name( 'describe-crm' ),
			self::name( 'get-dashboard' ),
		);

		foreach ( Entities::all() as $entity ) {
			$names[] = self::name( 'search-' . self::plural_slug( $entity ) );
			$names[] = self::name( 'get-' . self::singular_slug( $entity ) );
			$names[] = self::name( 'create-' . self::singular_slug( $entity ) );
			$names[] = self::name( 'update-' . self::singular_slug( $entity ) );
		}

		$names[] = self::name( 'add-note' );

		return $names;
	}

	/**
	 * Full ability name.
	 *
	 * @param string $slug Ability slug without the namespace.
	 * @return string
	 */
	public static function name( string $slug ): string {
		return self::CATEGORY . '/' . $slug;
	}

	/**
	 * Name of an ability as an MCP tool (MCP does not allow "/" in tool names).
	 *
	 * @param string $slug Ability slug without the namespace.
	 * @return string
	 */
	public static function tool_name( string $slug ): string {
		return self::CATEGORY . '-' . $slug;
	}

	/**
	 * Singular slug for an entity key, e.g. organisations => organisation.
	 *
	 * @param Entity $entity Entity.
	 * @return string
	 */
	public static function singular_slug( Entity $entity ): string {
		$slug = self::plural_slug( $entity );
		if ( str_ends_with( $slug, 'ies' ) ) {
			return substr( $slug, 0, -3 ) . 'y';
		}

		return str_ends_with( $slug, 's' ) ? substr( $slug, 0, -1 ) : $slug;
	}

	/**
	 * Plural slug for an entity key, e.g. time_entries => time-entries (ability names use hyphens).
	 *
	 * @param Entity $entity Entity.
	 * @return string
	 */
	public static function plural_slug( Entity $entity ): string {
		return str_replace( '_', '-', $entity->key );
	}

	/**
	 * All ability definitions, keyed by ability name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function definitions(): array {
		$definitions = array();

		$definitions[ self::name( 'describe-crm' ) ] = self::definition(
			__( 'Describe the CRM', 'business-equip-crm' ),
			__( 'Explains the CRM record types and their fields, lists the product types, platforms and users that fields can refer to (with their IDs), and gives the address of the CRM page. Call this first to learn which values are allowed.', 'business-equip-crm' ),
			self::empty_input(),
			array( Ability_Handlers::class, 'describe' ),
			true
		);

		$definitions[ self::name( 'get-dashboard' ) ] = self::definition(
			__( 'Get the CRM dashboard', 'business-equip-crm' ),
			__( 'Returns record counts, the next open actions (overdue first) and active annual products renewing this month and next month.', 'business-equip-crm' ),
			self::empty_input(),
			array( Ability_Handlers::class, 'dashboard' ),
			true
		);

		foreach ( Entities::all() as $entity ) {
			$singular = strtolower( $entity->singular );
			$plural   = strtolower( $entity->plural );
			$slug     = self::singular_slug( $entity );

			$definitions[ self::name( 'search-' . self::plural_slug( $entity ) ) ] = self::definition(
				/* translators: %s: record type, plural, e.g. organisations. */
				sprintf( __( 'Search %s', 'business-equip-crm' ), $plural ),
				sprintf(
					/* translators: 1: record type, plural. 2: searched field labels. */
					__( 'Finds %1$s. "search" matches part of: %2$s. "filters" match fields exactly (use IDs for linked records). Results are paged; "total" is the number of matches.', 'business-equip-crm' ),
					$plural,
					implode( ', ', self::labels( $entity, $entity->search_columns ) )
				),
				self::search_schema( $entity ),
				static fn( $input = null ) => Ability_Handlers::search( $entity, $input ),
				true
			);

			$definitions[ self::name( 'get-' . $slug ) ] = self::definition(
				/* translators: %s: record type, e.g. organisation. */
				sprintf( __( 'Get a %s', 'business-equip-crm' ), $singular ),
				sprintf(
					/* translators: %s: record type, e.g. organisation. */
					__( 'Returns one %s by ID with all its fields, the records linked to it and its notes (newest first).', 'business-equip-crm' ),
					$singular
				),
				self::id_schema( $entity ),
				static fn( $input = null ) => Ability_Handlers::get( $entity, $input ),
				true
			);

			$definitions[ self::name( 'create-' . $slug ) ] = self::definition(
				/* translators: %s: record type, e.g. organisation. */
				sprintf( __( 'Create a %s', 'business-equip-crm' ), $singular ),
				sprintf(
					/* translators: %s: record type, e.g. organisation. */
					__( 'Creates a new %s and returns it. Search first to avoid creating a duplicate.', 'business-equip-crm' ),
					$singular
				),
				self::record_schema( $entity, false ),
				static fn( $input = null ) => Ability_Handlers::create( $entity, $input ),
				false
			);

			$definitions[ self::name( 'update-' . $slug ) ] = self::definition(
				/* translators: %s: record type, e.g. organisation. */
				sprintf( __( 'Update a %s', 'business-equip-crm' ), $singular ),
				sprintf(
					/* translators: %s: record type, e.g. organisation. */
					__( 'Changes only the fields given on an existing %s; other fields keep their values. Send an empty string or null to clear an optional field. The change is recorded in a note on the record.', 'business-equip-crm' ),
					$singular
				),
				self::record_schema( $entity, true ),
				static fn( $input = null ) => Ability_Handlers::update( $entity, $input ),
				false,
				true
			);
		}

		$definitions[ self::name( 'add-note' ) ] = self::definition(
			__( 'Add a note', 'business-equip-crm' ),
			__( 'Adds a note to any CRM record. To record a call, email or meeting with a contact, create an interaction instead.', 'business-equip-crm' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'record_type' => array(
						'type'        => 'string',
						'description' => __( 'Type of record the note belongs to.', 'business-equip-crm' ),
						'enum'        => array_keys( Entities::all() ),
					),
					'record_id'   => array(
						'type'        => 'integer',
						'description' => __( 'ID of the record.', 'business-equip-crm' ),
						'minimum'     => 1,
					),
					'note'        => array(
						'type'        => 'string',
						'description' => __( 'The note text. Line breaks are kept.', 'business-equip-crm' ),
						'minLength'   => 1,
					),
				),
				'required'             => array( 'record_type', 'record_id', 'note' ),
				'additionalProperties' => false,
			),
			array( Ability_Handlers::class, 'add_note' ),
			false
		);

		return $definitions;
	}

	/**
	 * One ability definition.
	 *
	 * @param string               $label        Label.
	 * @param string               $description  Description for the AI.
	 * @param array<string, mixed> $input_schema JSON Schema for the input.
	 * @param callable             $callback     Execute callback.
	 * @param bool                 $read_only    Whether the ability only reads data.
	 * @param bool                 $idempotent   Whether repeating the call has no further effect.
	 * @return array<string, mixed>
	 */
	private static function definition( string $label, string $description, array $input_schema, callable $callback, bool $read_only, bool $idempotent = false ): array {
		return array(
			'label'               => $label,
			'description'         => $description,
			'category'            => self::CATEGORY,
			'input_schema'        => $input_schema,
			'execute_callback'    => $callback,
			'permission_callback' => array( Plugin::class, 'current_user_can_manage' ),
			'meta'                => array(
				'annotations' => array(
					'readonly'    => $read_only,
					'destructive' => false,
					'idempotent'  => $read_only || $idempotent,
				),
				'mcp'         => array(
					'public' => true,
					'type'   => 'tool',
				),
			),
		);
	}

	/**
	 * Input schema for abilities that take no input.
	 *
	 * @return array<string, mixed>
	 */
	private static function empty_input(): array {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'default'              => array(),
		);
	}

	/**
	 * Input schema for fetching one record by ID.
	 *
	 * @param Entity $entity Entity.
	 * @return array<string, mixed>
	 */
	private static function id_schema( Entity $entity ): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'id' => array(
					'type'        => 'integer',
					/* translators: %s: record type, e.g. organisation. */
					'description' => sprintf( __( 'ID of the %s.', 'business-equip-crm' ), strtolower( $entity->singular ) ),
					'minimum'     => 1,
				),
			),
			'required'             => array( 'id' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Input schema for a search.
	 *
	 * @param Entity $entity Entity.
	 * @return array<string, mixed>
	 */
	private static function search_schema( Entity $entity ): array {
		$filters = array();
		foreach ( self::filter_columns( $entity ) as $column ) {
			$filters[ $column ] = self::field_schema( $entity, $column, false );
		}

		$sortable = array_merge( array( 'id' ), array_values( array_diff( array_keys( $entity->fields ), array( Links::column( $entity ) ) ) ), array( 'created_at', 'updated_at' ) );

		return array(
			'type'                 => 'object',
			'properties'           => array(
				'search'   => array(
					'type'        => 'string',
					'description' => __( 'Text to look for. Leave out to list all records.', 'business-equip-crm' ),
				),
				'filters'  => array(
					'type'                 => 'object',
					'description'          => __( 'Exact-match filters, all of which must match.', 'business-equip-crm' ),
					'properties'           => $filters,
					'additionalProperties' => false,
				),
				'orderby'  => array(
					'type'        => 'string',
					'description' => __( 'Field to sort by.', 'business-equip-crm' ),
					'enum'        => $sortable,
				),
				'order'    => array(
					'type'    => 'string',
					'enum'    => array( 'asc', 'desc' ),
					'default' => 'asc',
				),
				'page'     => array(
					'type'    => 'integer',
					'minimum' => 1,
					'default' => 1,
				),
				'per_page' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => self::MAX_PER_PAGE,
					'default' => 25,
				),
			),
			'additionalProperties' => false,
			'default'              => array(),
		);
	}

	/**
	 * Columns usable as exact-match filters.
	 *
	 * @param Entity $entity Entity.
	 * @return string[]
	 */
	public static function filter_columns( Entity $entity ): array {
		$columns = array();
		foreach ( $entity->fields as $column => $field ) {
			if ( in_array( $field['type'], self::FILTER_TYPES, true ) ) {
				$columns[] = $column;
			}
		}

		return $columns;
	}

	/**
	 * Input schema for creating (all fields) or updating (ID plus any fields) a record.
	 *
	 * @param Entity $entity Entity.
	 * @param bool   $update Whether this is for an update.
	 * @return array<string, mixed>
	 */
	private static function record_schema( Entity $entity, bool $update ): array {
		$properties = array();
		$required   = array();

		if ( $update ) {
			$properties['id'] = self::id_schema( $entity )['properties']['id'];
			$required[]       = 'id';
		}

		foreach ( $entity->fields as $column => $field ) {
			$properties[ $column ] = self::field_schema( $entity, $column, true );

			$has_default = 'select' === $field['type'] && isset( $field['default'] );
			if ( ! $update && ! empty( $field['required'] ) && ! $has_default ) {
				$required[] = $column;
			}
		}

		return array(
			'type'                 => 'object',
			'properties'           => $properties,
			'required'             => $required,
			'additionalProperties' => false,
		);
	}

	/**
	 * JSON Schema for one field.
	 *
	 * @param Entity $entity    Entity.
	 * @param string $column    Column name.
	 * @param bool   $clearable Whether empty values are allowed (to clear an optional field).
	 * @return array<string, mixed>
	 */
	private static function field_schema( Entity $entity, string $column, bool $clearable ): array {
		$field       = $entity->field( $column ) ?? array(
			'label' => $column,
			'type'  => 'text',
		);
		$description = (string) $field['label'];
		$required    = ! empty( $field['required'] );
		$nullable    = $clearable && ! $required;

		if ( ! empty( $field['show_if'] ) ) {
			foreach ( $field['show_if'] as $other => $value ) {
				/* translators: 1: field description, 2: other field, 3: value. */
				$description = sprintf( __( '%1$s. Only used when %2$s is "%3$s".', 'business-equip-crm' ), $description, $other, $value );
			}
		}

		switch ( $field['type'] ) {
			case 'select':
				$enum = array_map( 'strval', array_keys( $field['options'] ?? array() ) );
				if ( $nullable ) {
					$enum[] = '';
				}
				$schema = array(
					'type' => 'string',
					'enum' => $enum,
				);
				if ( $clearable && isset( $field['default'] ) ) {
					/* translators: 1: field description, 2: default value. */
					$description = sprintf( __( '%1$s. Defaults to "%2$s" on new records.', 'business-equip-crm' ), $description, $field['default'] );
				}
				break;

			case 'checkbox':
				$schema = array( 'type' => 'boolean' );
				break;

			case 'money':
				$schema       = array(
					'type'    => $nullable ? array( 'number', 'null' ) : 'number',
					'minimum' => 0,
				);
				$description .= ' ' . __( '(GBP, number only)', 'business-equip-crm' );
				break;

			case 'month':
				$schema       = array(
					'type'    => $nullable ? array( 'integer', 'null' ) : 'integer',
					'minimum' => 1,
					'maximum' => 12,
				);
				$description .= ' ' . __( '(1 = January … 12 = December)', 'business-equip-crm' );
				break;

			case 'duration':
				$schema       = array( 'type' => $nullable ? array( 'string', 'null' ) : 'string' );
				$description .= ' ' . __( '(hours and minutes as "1:30", decimal hours as "1.5", or "1h 30m" / "45m"; returned as whole minutes)', 'business-equip-crm' );
				break;

			case 'repos':
				$schema       = array( 'type' => $nullable ? array( 'string', 'null' ) : 'string' );
				$description .= ' ' . __( '(GitHub repositories, one per line, as owner/repo or a github.com link; returned as owner/repo lines; sending a value replaces the whole list)', 'business-equip-crm' );
				break;

			case 'links':
				$schema       = array(
					'type'  => $nullable ? array( 'array', 'null' ) : 'array',
					'items' => array(
						'type'                 => 'object',
						'properties'           => array(
							'type_id' => array(
								'type'        => 'integer',
								'description' => sprintf(
									/* translators: %s: ability name. */
									__( 'Link type ID from the link_type list of %s, or 0 for Other. Only types whose record_types include this one can be used.', 'business-equip-crm' ),
									self::tool_name( 'describe-crm' )
								),
								'minimum'     => 0,
							),
							'type'    => array(
								'type'        => 'string',
								'description' => __( 'Link type label, e.g. "Website". Used only when type_id is left out.', 'business-equip-crm' ),
							),
							'name'    => array(
								'type'        => 'string',
								'description' => __( 'What the link is. Only kept for type Other.', 'business-equip-crm' ),
							),
							'url'     => array(
								'type'        => 'string',
								'description' => __( 'Web address (http or https).', 'business-equip-crm' ),
								'minLength'   => 1,
							),
						),
						'required'             => array( 'url' ),
						'additionalProperties' => false,
					),
				);
				$description .= ' ' . __( '(any number of links; sending a value replaces the whole list, so include the links to keep)', 'business-equip-crm' );
				break;

			case 'date':
				$schema       = array(
					'type'    => $nullable ? array( 'string', 'null' ) : 'string',
					'pattern' => $nullable ? '^(\d{4}-\d{2}-\d{2})?$' : '^\d{4}-\d{2}-\d{2}$',
				);
				$description .= ' ' . __( '(YYYY-MM-DD)', 'business-equip-crm' );
				break;

			case 'relation':
				$related      = Entities::get( (string) $field['entity'] );
				$schema       = array(
					'type'    => $nullable ? array( 'integer', 'null' ) : 'integer',
					'minimum' => 1,
				);
				$description .= ' ' . sprintf(
					/* translators: 1: record type, 2: ability name. */
					__( '(ID of a %1$s; find it with %2$s)', 'business-equip-crm' ),
					strtolower( $related->singular ),
					self::tool_name( 'search-' . self::plural_slug( $related ) )
				);
				break;

			case 'lookup':
			case 'user':
				$schema       = array(
					'type'    => $nullable ? array( 'integer', 'null' ) : 'integer',
					'minimum' => 1,
				);
				$description .= ' ' . sprintf(
					/* translators: %s: ability name. */
					__( '(ID; the choices are listed by %s)', 'business-equip-crm' ),
					self::tool_name( 'describe-crm' )
				);
				break;

			default:
				$schema = array( 'type' => $nullable ? array( 'string', 'null' ) : 'string' );
				if ( $required && $clearable ) {
					$schema['minLength'] = 1;
				}
		}

		$schema['description'] = $description;

		return $schema;
	}

	/**
	 * Field labels for a list of columns.
	 *
	 * @param Entity   $entity  Entity.
	 * @param string[] $columns Columns.
	 * @return string[]
	 */
	private static function labels( Entity $entity, array $columns ): array {
		return array_map(
			static fn( string $column ): string => strtolower( (string) ( $entity->field( $column )['label'] ?? $column ) ),
			$columns
		);
	}
}
