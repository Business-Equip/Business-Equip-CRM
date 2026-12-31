<?php
/**
 * Execute callbacks for the CRM abilities.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the CRM abilities and shapes their results.
 *
 * Input has already been checked against the ability's JSON Schema and the
 * permission callback has passed. Values are still sanitised and validated
 * with the same rules as the CRM's own forms.
 */
final class Ability_Handlers {

	/**
	 * Field types whose values are shown with a readable label as well.
	 */
	private const LABELLED_TYPES = array( 'select', 'relation', 'lookup', 'user', 'month', 'duration' );

	/**
	 * Address of the CRM page, once looked up.
	 *
	 * @var string|null
	 */
	private static ?string $page_url = null;

	/**
	 * Describe the CRM's record types, fields and choices.
	 *
	 * @return array<string, mixed>
	 */
	public static function describe(): array {
		$record_types = array();
		foreach ( Entities::all() as $entity ) {
			$fields = array();
			foreach ( $entity->fields as $column => $field ) {
				$fields[ $column ] = array_filter(
					array(
						'label'    => (string) $field['label'],
						'type'     => (string) $field['type'],
						'required' => ! empty( $field['required'] ),
						'options'  => $field['options'] ?? null,
						'default'  => $field['default'] ?? null,
						'links_to' => 'relation' === $field['type'] ? (string) $field['entity'] : null,
						'list'     => 'lookup' === $field['type'] ? (string) $field['list'] : null,
						'show_if'  => $field['show_if'] ?? null,
					),
					static fn( $value ): bool => null !== $value
				);
			}

			$slug                         = Abilities::singular_slug( $entity );
			$record_types[ $entity->key ] = array(
				'singular'       => $entity->singular,
				'plural'         => $entity->plural,
				'fields'         => $fields,
				'search_matches' => $entity->search_columns,
				'filters'        => Abilities::filter_columns( $entity ),
				'tools'          => array(
					'search' => Abilities::tool_name( 'search-' . Abilities::plural_slug( $entity ) ),
					'get'    => Abilities::tool_name( 'get-' . $slug ),
					'create' => Abilities::tool_name( 'create-' . $slug ),
					'update' => Abilities::tool_name( 'update-' . $slug ),
				),
			);
		}

		$lists = array();
		foreach ( array_keys( Lookups::lists() ) as $list_key ) {
			$lists[ $list_key ] = array_map(
				static fn( array $row ): array => array_merge(
					array(
						'id'     => (int) $row['id'],
						'label'  => (string) $row['label'],
						'active' => (bool) (int) $row['is_active'],
					),
					Links::LIST_KEY === $list_key ? array( 'record_types' => Links::type_entities( $row ) ) : array()
				),
				Lookups::all( $list_key )
			);
		}

		$users = array();
		foreach ( Fields::choices( array( 'type' => 'user' ) ) as $user_id => $choice ) {
			$users[] = array(
				'id'   => (int) $user_id,
				'name' => $choice['label'],
			);
		}

		return array(
			'crm_url'      => self::page_url(),
			'record_types' => $record_types,
			'lists'        => $lists,
			'users'        => $users,
			'notes'        => __( 'Notes can be added to any record with be-crm-add-note and are returned by the get tools. Records cannot be deleted through these tools. Every change made through an update tool is also written as a note on the record. An organisation is required on contacts, projects, products, actions and interactions; a linked project, product or action must belong to the same organisation, and a linked contact must be linked to it. A contact can belong to several organisations: organisation_id and job_title on the contact are the main one, and each contact role links the contact to an organisation with a role and optional start and end dates. The contact holds the main email; an extra address used at another organisation goes in the email of that contact role, and contact search finds it. is_primary on a contact role marks the one primary contact of its organisation; setting it replaces the previous one. To link an existing person to another organisation create a contact role, not a second contact. When someone leaves, set the end_date of the role so the history is kept. Websites, social media pages and other web addresses are held in links on organisations, contacts, projects, products, actions and interactions: each has a type from the link_type list, which says which record types it can be used on, or type_id 0 (Other) with a free-text name. Interactions record an email, phone call, video call or meeting with a contact; the contact is left out only when it was with the organisation in general. is_draft marks an email saved in Gmail that has not been confirmed as sent. Money is in GBP. Time entries record time spent for an organisation (the client), optionally on one of its projects and/or actions; the date defaults to today only on the CRM form, so always send work_date, and user_id defaults to the signed-in user.', 'business-equip-crm' ),
			'current_user' => wp_get_current_user()->display_name,
		);
	}

	/**
	 * Dashboard figures.
	 *
	 * @return array<string, mixed>
	 */
	public static function dashboard(): array {
		$data     = Dashboard::data();
		$products = Entities::get( 'products' );
		$months   = Fields::months();

		$actions = array();
		foreach ( $data['actions'] as $action ) {
			$actions[] = array(
				'id'           => (int) $action->id,
				'title'        => (string) $action->title,
				'organisation' => (string) $action->organisation_name,
				'due_date'     => $action->due_date ? (string) $action->due_date : null,
				'overdue'      => $action->due_date && $action->due_date < current_time( 'Y-m-d' ),
				'priority'     => (string) $action->priority,
			);
		}

		$renewals = array();
		foreach ( $data['renewals'] as $group ) {
			$renewals[] = array(
				'month'    => $months[ (int) $group['month'] ] ?? (string) $group['month'],
				'products' => array_map(
					static fn( array $row ): array => self::format( $products, $row ),
					$group['rows']
				),
			);
		}

		return array(
			'today'        => current_time( 'Y-m-d' ),
			'counts'       => array(
				'organisations' => $data['counts']['organisations'],
				'contacts'      => $data['counts']['contacts'],
				'projects'      => $data['counts']['projects'],
				'products'      => $data['counts']['products'],
				'open_actions'  => $data['counts']['actions'],
			),
			'open_actions' => $actions,
			'renewals'     => $renewals,
		);
	}

	/**
	 * Search records.
	 *
	 * @param Entity $entity Entity.
	 * @param mixed  $input  Ability input.
	 * @return array<string, mixed>
	 */
	public static function search( Entity $entity, $input = null ): array {
		$input    = is_array( $input ) ? $input : array();
		$per_page = min( Abilities::MAX_PER_PAGE, max( 1, (int) ( $input['per_page'] ?? 25 ) ) );
		$page     = max( 1, (int) ( $input['page'] ?? 1 ) );
		$args     = array(
			'search'   => (string) ( $input['search'] ?? '' ),
			'where'    => array(),
			'page'     => $page,
			'per_page' => $per_page,
		);

		if ( ! empty( $input['orderby'] ) ) {
			$args['orderby'] = (string) $input['orderby'];
		}
		if ( ! empty( $input['order'] ) ) {
			$args['order'] = (string) $input['order'];
		}

		$allowed = Abilities::filter_columns( $entity );
		foreach ( (array) ( $input['filters'] ?? array() ) as $column => $value ) {
			if ( ! in_array( $column, $allowed, true ) || null === $value ) {
				continue;
			}
			$args['where'][ $column ] = is_bool( $value ) ? (int) $value : $value;
		}

		$result = $entity->repository()->query( $args );

		return array(
			'total'    => $result['total'],
			'page'     => $page,
			'per_page' => $per_page,
			'pages'    => (int) ceil( $result['total'] / $per_page ),
			'records'  => array_map(
				static fn( array $row ): array => self::format( $entity, $row ),
				$result['rows']
			),
		);
	}

	/**
	 * Get one record with its linked records and notes.
	 *
	 * @param Entity $entity Entity.
	 * @param mixed  $input  Ability input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function get( Entity $entity, $input = null ) {
		$id     = absint( is_array( $input ) ? ( $input['id'] ?? 0 ) : 0 );
		$record = $entity->repository()->find( $id );
		if ( ! $record ) {
			return self::not_found( $entity, $id );
		}

		$linked = array();
		foreach ( $entity->children as $child ) {
			$child_entity = Entities::get( $child['entity'] );
			$rows         = $child_entity->repository()->query(
				array(
					'where'    => array( $child['foreign_key'] => $id ),
					'per_page' => 0,
				)
			)['rows'];

			$linked[ $child_entity->key ] = array_map(
				static function ( array $row ) use ( $child_entity, $child ): array {
					$summary = array(
						'id'    => (int) $row['id'],
						'title' => $child_entity->title( $row ),
					);
					if ( isset( $row['status'] ) ) {
						$summary['status'] = (string) $row['status'];
					}
					foreach ( $child['summary_columns'] ?? array() as $column ) {
						$summary[ $column ] = self::typed( $child_entity->field( $column ), $row[ $column ] ?? null );
					}
					return $summary;
				},
				$rows
			);
		}

		$notes = array_map(
			static function ( array $note ): array {
				$author = get_userdata( (int) $note['created_by'] );
				return array(
					'id'         => (int) $note['id'],
					'note'       => (string) $note['note'],
					'created_at' => (string) $note['created_at'],
					'created_by' => $author ? $author->display_name : '',
				);
			},
			Notes::for_record( $entity->key, $id )
		);

		return array(
			'record' => self::format( $entity, $record ),
			'linked' => $linked,
			'notes'  => $notes,
		);
	}

	/**
	 * Create a record.
	 *
	 * @param Entity $entity Entity.
	 * @param mixed  $input  Ability input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function create( Entity $entity, $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$raw   = self::raw_values( $input );

		// Fields left out start with their default, as on the CRM's own form.
		foreach ( $entity->fields as $column => $field ) {
			if ( ! array_key_exists( $column, $raw ) && isset( $field['default'] ) ) {
				$raw[ $column ] = (string) $field['default'];
			}
		}

		$data   = Fields::sanitize_input( $entity, $raw );
		$errors = self::validate( $entity, $input, $data );
		if ( ! empty( $errors ) ) {
			return self::invalid( $errors );
		}

		$repo = $entity->repository();
		$id   = $repo->insert( $data );
		if ( ! $id ) {
			return new \WP_Error( 'be_crm_save_failed', __( 'Sorry, the record could not be saved.', 'business-equip-crm' ), array( 'status' => 500 ) );
		}

		do_action( 'be_crm_saved', $entity->key, $id, $data );

		return array(
			'created' => true,
			'record'  => self::format( $entity, (array) $repo->find( $id ) ),
		);
	}

	/**
	 * Update some fields of a record and note the change on it.
	 *
	 * @param Entity $entity Entity.
	 * @param mixed  $input  Ability input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function update( Entity $entity, $input = null ) {
		$input    = is_array( $input ) ? $input : array();
		$id       = absint( $input['id'] ?? 0 );
		$repo     = $entity->repository();
		$existing = $repo->find( $id );
		if ( ! $existing ) {
			return self::not_found( $entity, $id );
		}

		unset( $input['id'] );

		$merged = array();
		foreach ( array_keys( $entity->fields ) as $column ) {
			$merged[ $column ] = array_key_exists( $column, $input ) ? $input[ $column ] : ( $existing[ $column ] ?? null );
		}

		$data   = Fields::sanitize_input( $entity, self::raw_values( $merged ) );
		$errors = self::validate( $entity, $input, $data, $existing );
		if ( ! empty( $errors ) ) {
			return self::invalid( $errors );
		}

		/** This filter is documented in includes/class-controller.php */
		$data = (array) apply_filters( 'be_crm_update_data', $data, $entity, $existing );

		$changes = self::changes( $entity, $existing, $data );
		if ( empty( $changes ) ) {
			return array(
				'updated' => false,
				'message' => __( 'Nothing changed: the record already has these values.', 'business-equip-crm' ),
				'record'  => self::format( $entity, $existing ),
			);
		}

		if ( ! $repo->update( $id, $data ) ) {
			return new \WP_Error( 'be_crm_save_failed', __( 'Sorry, the record could not be saved.', 'business-equip-crm' ), array( 'status' => 500 ) );
		}

		do_action( 'be_crm_saved', $entity->key, $id, $data );

		Notes::insert(
			$entity->key,
			$id,
			sprintf(
				/* translators: %s: list of changes, one per line. */
				__( "Updated by AI assistant:\n%s", 'business-equip-crm' ),
				implode( "\n", $changes )
			)
		);

		return array(
			'updated' => true,
			'changes' => $changes,
			'record'  => self::format( $entity, (array) $repo->find( $id ) ),
		);
	}

	/**
	 * Add a note to a record.
	 *
	 * @param mixed $input Ability input.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function add_note( $input = null ) {
		$input = is_array( $input ) ? $input : array();
		$type  = sanitize_key( (string) ( $input['record_type'] ?? '' ) );
		$id    = absint( $input['record_id'] ?? 0 );
		$note  = sanitize_textarea_field( (string) ( $input['note'] ?? '' ) );

		if ( ! Entities::has( $type ) ) {
			return new \WP_Error( 'be_crm_invalid', __( 'Unknown record type.', 'business-equip-crm' ), array( 'status' => 400 ) );
		}

		$entity = Entities::get( $type );
		if ( ! $entity->repository()->find( $id ) ) {
			return self::not_found( $entity, $id );
		}

		if ( '' === $note ) {
			return self::invalid( array( 'note' => __( 'Please write a note before saving.', 'business-equip-crm' ) ) );
		}

		$note_id = Notes::insert( $type, $id, $note );
		if ( ! $note_id ) {
			return new \WP_Error( 'be_crm_save_failed', __( 'Sorry, the note could not be saved.', 'business-equip-crm' ), array( 'status' => 500 ) );
		}

		return array(
			'created'     => true,
			'note_id'     => $note_id,
			'record_type' => $type,
			'record_id'   => $id,
			'crm_link'    => self::record_url( $type, $id ),
		);
	}

	/**
	 * Shape a stored record for an AI client: typed values, readable labels and a link.
	 *
	 * @param Entity               $entity Entity.
	 * @param array<string, mixed> $row    Stored record.
	 * @return array<string, mixed>
	 */
	public static function format( Entity $entity, array $row ): array {
		$id  = (int) ( $row['id'] ?? 0 );
		$out = array(
			'id'    => $id,
			'title' => $entity->title( $row ),
		);

		foreach ( $entity->fields as $column => $field ) {
			$value          = self::typed( $field, $row[ $column ] ?? null );
			$out[ $column ] = $value;

			if ( null !== $value && in_array( $field['type'], self::LABELLED_TYPES, true ) ) {
				$out[ $column . '_label' ] = Fields::text( $field, $value );
			}
		}

		foreach ( array( 'completed_at', 'created_at', 'updated_at' ) as $column ) {
			if ( array_key_exists( $column, $row ) ) {
				$out[ $column ] = null === $row[ $column ] ? null : (string) $row[ $column ];
			}
		}

		if ( ! empty( $row['created_by'] ) ) {
			$author            = get_userdata( (int) $row['created_by'] );
			$out['created_by'] = $author ? $author->display_name : '';
		}

		$out['crm_link'] = self::record_url( $entity->key, $id );

		return $out;
	}

	/**
	 * Convert a stored value to the JSON type the ability schema describes.
	 *
	 * @param array<string, mixed> $field Field definition.
	 * @param mixed                $value Stored value.
	 * @return mixed
	 */
	private static function typed( array $field, $value ) {
		if ( 'links' === $field['type'] ) {
			return Links::for_client( $value );
		}

		if ( 'checkbox' === $field['type'] ) {
			return (bool) (int) $value;
		}

		if ( null === $value || '' === $value ) {
			return null;
		}

		switch ( $field['type'] ) {
			case 'money':
				return (float) $value;
			case 'month':
			case 'duration':
			case 'relation':
			case 'lookup':
			case 'user':
				return (int) $value;
			default:
				return (string) $value;
		}
	}

	/**
	 * Validate sanitised data, also reporting values the sanitisers had to drop.
	 *
	 * The CRM forms rely on the browser to stop a badly formed email address or
	 * date reaching the server; an AI client has no such check, so say so
	 * instead of saving the field empty.
	 *
	 * @param Entity               $entity Entity.
	 * @param array<string, mixed> $input  Values sent by the client.
	 * @param array<string, mixed> $data   Sanitised values.
	 * @param array<string, mixed> $existing Stored record being changed, if any.
	 * @return array<string, string> Column => error message.
	 */
	private static function validate( Entity $entity, array $input, array $data, array $existing = array() ): array {
		$errors = array();
		foreach ( $input as $column => $value ) {
			$field = $entity->field( (string) $column );
			if ( ! $field || ! is_scalar( $value ) || '' === trim( (string) $value ) ) {
				continue;
			}

			if ( 'email' === $field['type'] && ( '' === $data[ $column ] || ! is_email( $data[ $column ] ) ) ) {
				$errors[ $column ] = __( 'Please enter a valid email address.', 'business-equip-crm' );
			} elseif ( 'date' === $field['type'] && null === $data[ $column ] ) {
				$errors[ $column ] = __( 'Please enter a real date as YYYY-MM-DD.', 'business-equip-crm' );
			} elseif ( 'duration' === $field['type'] && null === $data[ $column ] ) {
				$errors[ $column ] = __( 'Please give the time as hours and minutes ("1:30"), decimal hours ("1.5") or "1h 30m".', 'business-equip-crm' );
			}
		}

		return array_merge( Fields::validate( $entity, $data, $existing ), $errors );
	}

	/**
	 * Turn JSON input values into the strings the form sanitisers expect.
	 *
	 * @param array<string, mixed> $input Input values.
	 * @return array<string, mixed>
	 */
	private static function raw_values( array $input ): array {
		foreach ( $input as $column => $value ) {
			if ( is_bool( $value ) ) {
				$input[ $column ] = $value ? '1' : '0';
			} elseif ( null === $value ) {
				$input[ $column ] = '';
			}
		}

		return $input;
	}

	/**
	 * Readable list of changed fields, e.g. "Status: Open → Done".
	 *
	 * @param Entity               $entity   Entity.
	 * @param array<string, mixed> $existing Stored record before the change.
	 * @param array<string, mixed> $data     Sanitised new values.
	 * @return string[]
	 */
	private static function changes( Entity $entity, array $existing, array $data ): array {
		$changes = array();
		foreach ( $entity->fields as $column => $field ) {
			$before = self::typed( $field, $existing[ $column ] ?? null );
			$after  = self::typed( $field, $data[ $column ] ?? null );
			if ( $before === $after ) {
				continue;
			}

			$from = Fields::text( $field, $before );
			$to   = Fields::text( $field, $after );

			$changes[] = sprintf(
				'%1$s: %2$s → %3$s',
				$field['label'],
				'' === $from ? __( '(empty)', 'business-equip-crm' ) : self::shorten( $from ),
				'' === $to ? __( '(empty)', 'business-equip-crm' ) : self::shorten( $to )
			);
		}

		return $changes;
	}

	/**
	 * Shorten long text for the change note.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function shorten( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/', ' ', $text ) );

		return mb_strlen( $text ) > 80 ? mb_substr( $text, 0, 79 ) . '…' : $text;
	}

	/**
	 * Error for a record that does not exist.
	 *
	 * @param Entity $entity Entity.
	 * @param int    $id     Record ID.
	 * @return \WP_Error
	 */
	private static function not_found( Entity $entity, int $id ): \WP_Error {
		return new \WP_Error(
			'be_crm_not_found',
			/* translators: 1: record type, 2: record ID. */
			sprintf( __( 'There is no %1$s with ID %2$d.', 'business-equip-crm' ), strtolower( $entity->singular ), $id ),
			array( 'status' => 404 )
		);
	}

	/**
	 * Error for values that failed validation.
	 *
	 * @param array<string, string> $errors Column => message.
	 * @return \WP_Error
	 */
	private static function invalid( array $errors ): \WP_Error {
		$lines = array();
		foreach ( $errors as $column => $message ) {
			$lines[] = $column . ': ' . $message;
		}

		return new \WP_Error(
			'be_crm_invalid',
			/* translators: %s: list of problems. */
			sprintf( __( 'The record was not saved. %s', 'business-equip-crm' ), implode( ' ', $lines ) ),
			array(
				'status' => 400,
				'errors' => $errors,
			)
		);
	}

	/**
	 * Link to a record on the CRM page, or an empty string if there is no CRM page.
	 *
	 * @param string $view Entity key.
	 * @param int    $id   Record ID.
	 * @return string
	 */
	private static function record_url( string $view, int $id ): string {
		$base = self::page_url();
		if ( '' === $base ) {
			return '';
		}

		return add_query_arg(
			array(
				Router::VIEW_ARG => $view,
				Router::ID_ARG   => $id,
			),
			$base
		);
	}

	/**
	 * Address of the first published page holding [be_crm].
	 *
	 * @return string
	 */
	public static function page_url(): string {
		global $wpdb;

		if ( null === self::$page_url ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One small lookup per request, cached in a static.
			$page_id        = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT ID FROM %i WHERE post_type = 'page' AND post_status = 'publish' AND post_content LIKE %s ORDER BY ID ASC LIMIT 1",
					$wpdb->posts,
					'%' . $wpdb->esc_like( '[be_crm' ) . '%'
				)
			);
			$permalink      = $page_id ? get_permalink( $page_id ) : '';
			self::$page_url = $permalink ? (string) $permalink : '';
		}

		return self::$page_url;
	}
}
