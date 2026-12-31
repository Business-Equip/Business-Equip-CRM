<?php
/**
 * Registry of CRM entities.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and caches the entity definitions.
 */
final class Entities {

	/**
	 * Built entities, keyed by entity key.
	 *
	 * @var array<string, Entity>|null
	 */
	private static ?array $entities = null;

	/**
	 * All entities.
	 *
	 * @return array<string, Entity>
	 */
	public static function all(): array {
		if ( null === self::$entities ) {
			self::$entities = array();
			foreach ( self::builders() as $key => $builder ) {
				self::$entities[ $key ] = $builder();
			}
		}

		return self::$entities;
	}

	/**
	 * Whether an entity exists.
	 *
	 * @param string $key Entity key.
	 * @return bool
	 */
	public static function has( string $key ): bool {
		return isset( self::all()[ $key ] );
	}

	/**
	 * Get an entity.
	 *
	 * @param string $key Entity key.
	 * @return Entity
	 * @throws \InvalidArgumentException If the entity does not exist.
	 */
	public static function get( string $key ): Entity {
		if ( ! self::has( $key ) ) {
			throw new \InvalidArgumentException( esc_html( "Unknown CRM entity: {$key}" ) );
		}

		return self::all()[ $key ];
	}

	/**
	 * Entity builders, keyed by entity key.
	 *
	 * @return array<string, callable(): Entity>
	 */
	private static function builders(): array {
		return array(
			'organisations' => array( self::class, 'organisations' ),
			'contacts'      => array( self::class, 'contacts' ),
			'contact_roles' => array( self::class, 'contact_roles' ),
			'projects'      => array( self::class, 'projects' ),
			'products'      => array( self::class, 'products' ),
			'actions'       => array( self::class, 'actions' ),
			'interactions'  => array( self::class, 'interactions' ),
			'time_entries'  => array( self::class, 'time_entries' ),
		);
	}

	/**
	 * Organisations.
	 *
	 * @return Entity
	 */
	private static function organisations(): Entity {
		return new Entity(
			key: 'organisations',
			singular: __( 'Organisation', 'business-equip-crm' ),
			plural: __( 'Organisations', 'business-equip-crm' ),
			fields: array(
				'name'        => array(
					'label'    => __( 'Name', 'business-equip-crm' ),
					'type'     => 'text',
					'required' => true,
				),
				'type'        => array(
					'label'    => __( 'Type', 'business-equip-crm' ),
					'type'     => 'select',
					'required' => true,
					'default'  => 'client',
					'options'  => array(
						'client'   => __( 'Client', 'business-equip-crm' ),
						'prospect' => __( 'Prospect', 'business-equip-crm' ),
						'supplier' => __( 'Supplier', 'business-equip-crm' ),
					),
				),
				'status'      => array(
					'label'    => __( 'Status', 'business-equip-crm' ),
					'type'     => 'select',
					'required' => true,
					'default'  => 'active',
					'options'  => array(
						'active'   => __( 'Active', 'business-equip-crm' ),
						'inactive' => __( 'Inactive', 'business-equip-crm' ),
					),
				),
				'address_1'   => array(
					'label' => __( 'Address line 1', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'address_2'   => array(
					'label' => __( 'Address line 2', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'town'        => array(
					'label' => __( 'Town', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'county'      => array(
					'label' => __( 'County', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'postcode'    => array(
					'label' => __( 'Postcode', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'phone'       => array(
					'label' => __( 'Phone', 'business-equip-crm' ),
					'type'  => 'tel',
				),
				'email'       => array(
					'label' => __( 'Email', 'business-equip-crm' ),
					'type'  => 'email',
				),
				'hourly_rate' => array(
					'label' => __( 'Hourly rate', 'business-equip-crm' ),
					'type'  => 'money',
					'hint'  => __( 'Used to value time recorded for this client. Projects can have their own rate.', 'business-equip-crm' ),
				),
				'links'       => self::links_field(),
			),
			title_fields: array( 'name' ),
			list_columns: array( 'name', 'type', 'town', 'phone', 'status' ),
			search_columns: array( 'name', 'town', 'postcode', 'email', 'phone', 'links' ),
			filters: array( 'type', 'status' ),
			children: array(
				// Both are shown together by the Contact_Roles panel.
				array(
					'entity'        => 'contacts',
					'foreign_key'   => 'organisation_id',
					'blocks_delete' => true,
					'panel'         => false,
				),
				array(
					'entity'          => 'contact_roles',
					'foreign_key'     => 'organisation_id',
					'blocks_delete'   => false,
					'delete_with'     => true,
					'panel'           => false,
					'summary_columns' => array( 'contact_id', 'role', 'email', 'is_primary', 'start_date', 'end_date' ),
				),
				array(
					'entity'        => 'projects',
					'foreign_key'   => 'organisation_id',
					'blocks_delete' => true,
				),
				array(
					'entity'        => 'products',
					'foreign_key'   => 'organisation_id',
					'blocks_delete' => true,
				),
				array(
					'entity'        => 'actions',
					'foreign_key'   => 'organisation_id',
					'blocks_delete' => true,
				),
				array(
					'entity'        => 'interactions',
					'foreign_key'   => 'organisation_id',
					'blocks_delete' => true,
				),
				array(
					'entity'        => 'time_entries',
					'foreign_key'   => 'organisation_id',
					'blocks_delete' => true,
				),
			),
		);
	}

	/**
	 * Organisation relation field shared by most entities.
	 *
	 * @return array<string, mixed>
	 */
	private static function organisation_field(): array {
		return array(
			'label'    => __( 'Organisation', 'business-equip-crm' ),
			'type'     => 'relation',
			'entity'   => 'organisations',
			'required' => true,
		);
	}

	/**
	 * Contacts.
	 *
	 * @return Entity
	 */
	private static function contacts(): Entity {
		return new Entity(
			key: 'contacts',
			singular: __( 'Contact', 'business-equip-crm' ),
			plural: __( 'Contacts', 'business-equip-crm' ),
			fields: array(
				'first_name'      => array(
					'label'    => __( 'First name', 'business-equip-crm' ),
					'type'     => 'text',
					'required' => true,
				),
				'last_name'       => array(
					'label' => __( 'Last name', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'organisation_id' => array_merge(
					self::organisation_field(),
					array(
						'hint'           => __( 'The main organisation. Save the contact, then use "Link to an organisation" on their page to add others.', 'business-equip-crm' ),
						'also_linked_by' => array(
							'entity' => 'contact_roles',
							'key'    => 'contact_id',
						),
					)
				),
				'job_title'       => array(
					'label' => __( 'Job title', 'business-equip-crm' ),
					'type'  => 'text',
					'hint'  => __( 'The role at the main organisation.', 'business-equip-crm' ),
				),
				'email'           => array(
					'label'          => __( 'Email', 'business-equip-crm' ),
					'type'           => 'email',
					'hint'           => __( 'The main address. An extra address for another organisation goes on the link to that organisation.', 'business-equip-crm' ),
					'also_linked_by' => array(
						'entity' => 'contact_roles',
						'key'    => 'contact_id',
					),
				),
				'phone'           => array(
					'label' => __( 'Phone', 'business-equip-crm' ),
					'type'  => 'tel',
				),
				'mobile'          => array(
					'label' => __( 'Mobile', 'business-equip-crm' ),
					'type'  => 'tel',
				),
				'links'           => self::links_field(),
			),
			title_fields: array( 'first_name', 'last_name' ),
			list_columns: array( 'first_name', 'organisation_id', 'job_title', 'email', 'phone' ),
			search_columns: array( 'first_name', 'last_name', 'job_title', 'email', 'phone', 'mobile', 'links' ),
			filters: array( 'organisation_id' ),
			children: array(
				array(
					'entity'          => 'contact_roles',
					'foreign_key'     => 'contact_id',
					'blocks_delete'   => false,
					'delete_with'     => true,
					'panel'           => false,
					'summary_columns' => array( 'organisation_id', 'role', 'email', 'is_primary', 'start_date', 'end_date' ),
				),
				array(
					'entity'        => 'interactions',
					'foreign_key'   => 'contact_id',
					'blocks_delete' => false,
				),
				array(
					'entity'        => 'projects',
					'foreign_key'   => 'contact_id',
					'blocks_delete' => false,
				),
			),
		);
	}

	/**
	 * Contact roles: a contact's role at an organisation, with optional start and end dates.
	 *
	 * @return Entity
	 */
	private static function contact_roles(): Entity {
		return new Entity(
			key: 'contact_roles',
			singular: __( 'Contact role', 'business-equip-crm' ),
			plural: __( 'Contact roles', 'business-equip-crm' ),
			fields: array(
				'contact_id'      => array(
					'label'    => __( 'Contact', 'business-equip-crm' ),
					'type'     => 'relation',
					'entity'   => 'contacts',
					'required' => true,
				),
				'organisation_id' => self::organisation_field(),
				'role'            => array(
					'label' => __( 'Role', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'email'           => array(
					'label' => __( 'Email', 'business-equip-crm' ),
					'type'  => 'email',
					'hint'  => __( 'Only if they use a different address at this organisation. Leave empty to use the contact\'s main email.', 'business-equip-crm' ),
				),
				'is_primary'      => array(
					'label' => __( 'Primary contact', 'business-equip-crm' ),
					'type'  => 'checkbox',
					'hint'  => __( 'Each organisation has one: ticking this replaces the current one.', 'business-equip-crm' ),
				),
				'start_date'      => array(
					'label' => __( 'Start date', 'business-equip-crm' ),
					'type'  => 'date',
				),
				'end_date'        => array(
					'label' => __( 'End date', 'business-equip-crm' ),
					'type'  => 'date',
					'hint'  => __( 'Leave empty while the role is current. Ended roles are kept as history.', 'business-equip-crm' ),
				),
			),
			title_fields: array( 'role' ),
			list_columns: array( 'role', 'contact_id', 'organisation_id', 'email', 'is_primary', 'start_date', 'end_date' ),
			search_columns: array( 'role', 'email' ),
			filters: array( 'contact_id', 'organisation_id', 'is_primary' ),
			title: static function ( array $row ): string {
				$contact      = self::get( 'contacts' )->repository()->label( (int) ( $row['contact_id'] ?? 0 ) );
				$organisation = self::get( 'organisations' )->repository()->label( (int) ( $row['organisation_id'] ?? 0 ) );
				if ( empty( $row['role'] ) ) {
					/* translators: 1: contact name, 2: organisation name. */
					return sprintf( __( '%1$s at %2$s', 'business-equip-crm' ), $contact, $organisation );
				}

				/* translators: 1: contact name, 2: role, 3: organisation name. */
				return sprintf( __( '%1$s, %2$s at %3$s', 'business-equip-crm' ), $contact, $row['role'], $organisation );
			},
			prepare: static function ( array $data ): array {
				// Someone who has left is no longer the primary contact.
				if ( ! Contact_Roles::is_current( $data ) ) {
					$data['is_primary'] = 0;
				}
				return $data;
			},
			validate: static function ( array $data ): array {
				if ( ! empty( $data['start_date'] ) && ! empty( $data['end_date'] ) && $data['end_date'] < $data['start_date'] ) {
					return array( 'end_date' => __( 'The end date cannot be before the start date.', 'business-equip-crm' ) );
				}
				return array();
			},
		);
	}

	/**
	 * Projects.
	 *
	 * @return Entity
	 */
	private static function projects(): Entity {
		return new Entity(
			key: 'projects',
			singular: __( 'Project', 'business-equip-crm' ),
			plural: __( 'Projects', 'business-equip-crm' ),
			fields: array(
				'name'            => array(
					'label'    => __( 'Project name', 'business-equip-crm' ),
					'type'     => 'text',
					'required' => true,
				),
				'organisation_id' => self::organisation_field(),
				'contact_id'      => array(
					'label'     => __( 'Contact', 'business-equip-crm' ),
					'type'      => 'relation',
					'entity'    => 'contacts',
					'filter_by' => 'organisation_id',
				),
				'status'          => array(
					'label'    => __( 'Status', 'business-equip-crm' ),
					'type'     => 'select',
					'required' => true,
					'default'  => 'enquiry',
					'options'  => array(
						'enquiry'     => __( 'Enquiry', 'business-equip-crm' ),
						'quoted'      => __( 'Quoted', 'business-equip-crm' ),
						'in_progress' => __( 'In progress', 'business-equip-crm' ),
						'on_hold'     => __( 'On hold', 'business-equip-crm' ),
						'complete'    => __( 'Complete', 'business-equip-crm' ),
					),
				),
				'start_date'      => array(
					'label' => __( 'Start date', 'business-equip-crm' ),
					'type'  => 'date',
				),
				'due_date'        => array(
					'label' => __( 'Due date', 'business-equip-crm' ),
					'type'  => 'date',
				),
				'value'           => array(
					'label' => __( 'Value', 'business-equip-crm' ),
					'type'  => 'money',
				),
				'hourly_rate'     => array(
					'label'        => __( 'Hourly rate', 'business-equip-crm' ),
					'type'         => 'money',
					'hint'         => __( 'Starts as the client\'s hourly rate. Change it to charge this project differently.', 'business-equip-crm' ),
					'default_from' => array(
						'field'  => 'organisation_id',
						'entity' => 'organisations',
						'column' => 'hourly_rate',
					),
				),
				'github_repos'    => array(
					'label' => __( 'GitHub repositories', 'business-equip-crm' ),
					'type'  => 'repos',
					'hint'  => __( 'One per line, as owner/repo or a github.com link.', 'business-equip-crm' ),
				),
				'description'     => array(
					'label' => __( 'Description', 'business-equip-crm' ),
					'type'  => 'textarea',
				),
				'links'           => self::links_field(),
			),
			title_fields: array( 'name' ),
			list_columns: array( 'name', 'organisation_id', 'contact_id', 'status', 'due_date', 'value' ),
			search_columns: array( 'name', 'description', 'github_repos', 'links' ),
			filters: array( 'status', 'organisation_id' ),
			children: array(
				array(
					'entity'        => 'products',
					'foreign_key'   => 'project_id',
					'blocks_delete' => false,
				),
				array(
					'entity'        => 'actions',
					'foreign_key'   => 'project_id',
					'blocks_delete' => false,
				),
				array(
					'entity'        => 'time_entries',
					'foreign_key'   => 'project_id',
					'blocks_delete' => false,
				),
			),
			prepare: static function ( array $data ): array {
				// A project without its own rate takes the client's rate.
				if ( null === $data['hourly_rate'] && ! empty( $data['organisation_id'] ) ) {
					$organisation        = self::get( 'organisations' )->repository()->find( (int) $data['organisation_id'] );
					$data['hourly_rate'] = $organisation && null !== $organisation['hourly_rate'] ? (float) $organisation['hourly_rate'] : null;
				}
				return $data;
			},
			validate: static function ( array $data ): array {
				return self::contact_matches_organisation( $data );
			},
		);
	}

	/**
	 * Products a client has, e.g. a website hosted on WP Engine renewing annually.
	 *
	 * @return Entity
	 */
	private static function products(): Entity {
		return new Entity(
			key: 'products',
			singular: __( 'Product', 'business-equip-crm' ),
			plural: __( 'Products', 'business-equip-crm' ),
			fields: array(
				'name'             => array(
					'label'    => __( 'Name', 'business-equip-crm' ),
					'type'     => 'text',
					'required' => true,
				),
				'organisation_id'  => self::organisation_field(),
				'project_id'       => array(
					'label'     => __( 'Project', 'business-equip-crm' ),
					'type'      => 'relation',
					'entity'    => 'projects',
					'filter_by' => 'organisation_id',
				),
				'product_type_id'  => array(
					'label'    => __( 'Product type', 'business-equip-crm' ),
					'type'     => 'lookup',
					'list'     => 'product_type',
					'required' => true,
				),
				'platform_id'      => array(
					'label' => __( 'Platform', 'business-equip-crm' ),
					'type'  => 'lookup',
					'list'  => 'platform',
				),
				'environment_type' => array(
					'label'   => __( 'Environment', 'business-equip-crm' ),
					'type'    => 'select',
					'default' => '',
					'options' => array(
						'prd' => __( 'PRD (live)', 'business-equip-crm' ),
						'stg' => __( 'STG (staging)', 'business-equip-crm' ),
						'dev' => __( 'DEV (development)', 'business-equip-crm' ),
					),
				),
				'environment_name' => array(
					'label' => __( 'Environment name', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'php_version'      => array(
					'label' => __( 'PHP version', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'wp_version'       => array(
					'label' => __( 'WP version', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'live_since'       => array(
					'label' => __( 'Live since', 'business-equip-crm' ),
					'type'  => 'date',
				),
				'renewal_price'    => array(
					'label' => __( 'Renewal price', 'business-equip-crm' ),
					'type'  => 'money',
				),
				'billing_cycle'    => array(
					'label'    => __( 'Billing cycle', 'business-equip-crm' ),
					'type'     => 'select',
					'required' => true,
					'default'  => 'monthly',
					'options'  => array(
						'monthly' => __( 'Monthly', 'business-equip-crm' ),
						'annual'  => __( 'Annual', 'business-equip-crm' ),
					),
				),
				'renewal_month'    => array(
					'label'   => __( 'Renewal month', 'business-equip-crm' ),
					'type'    => 'month',
					'show_if' => array( 'billing_cycle' => 'annual' ),
				),
				'status'           => array(
					'label'    => __( 'Status', 'business-equip-crm' ),
					'type'     => 'select',
					'required' => true,
					'default'  => 'active',
					'options'  => array(
						'active'    => __( 'Active', 'business-equip-crm' ),
						'cancelled' => __( 'Cancelled', 'business-equip-crm' ),
					),
				),
				'links'            => self::links_field(),
			),
			title_fields: array( 'name' ),
			list_columns: array( 'name', 'links', 'organisation_id', 'product_type_id', 'platform_id', 'environment_type', 'php_version', 'wp_version', 'renewal_price', 'billing_cycle', 'status' ),
			search_columns: array( 'name', 'links', 'environment_name' ),
			filters: array( 'product_type_id', 'platform_id', 'environment_type', 'billing_cycle', 'status', 'organisation_id' ),
			children: array(
				array(
					'entity'        => 'actions',
					'foreign_key'   => 'product_id',
					'blocks_delete' => false,
				),
			),
			prepare: static function ( array $data ): array {
				if ( 'annual' !== $data['billing_cycle'] ) {
					$data['renewal_month'] = null;
				}
				return $data;
			},
			validate: static function ( array $data ): array {
				$errors = self::belongs_to_organisation( $data, 'project_id', 'projects' );
				if ( 'annual' === $data['billing_cycle'] && empty( $data['renewal_month'] ) ) {
					$errors['renewal_month'] = __( 'Please choose the month an annual product renews.', 'business-equip-crm' );
				}
				return $errors;
			},
		);
	}

	/**
	 * The links field shared by several entities.
	 *
	 * @return array<string, mixed>
	 */
	private static function links_field(): array {
		return array(
			'label' => __( 'Links', 'business-equip-crm' ),
			'type'  => 'links',
			'hint'  => __( 'Add as many as you need. The link types are managed under Settings.', 'business-equip-crm' ),
		);
	}

	/**
	 * Check that a chosen contact is linked to the chosen organisation, as its main one or through a role.
	 *
	 * @param array<string, mixed> $data Sanitised data.
	 * @return array<string, string>
	 */
	private static function contact_matches_organisation( array $data ): array {
		return self::belongs_to_organisation( $data, 'contact_id', 'contacts' );
	}

	/**
	 * Check that a related record belongs to the chosen organisation.
	 *
	 * @param array<string, mixed> $data   Sanitised data.
	 * @param string               $column Relation column, e.g. contact_id.
	 * @param string               $entity Related entity key.
	 * @return array<string, string>
	 */
	private static function belongs_to_organisation( array $data, string $column, string $entity ): array {
		if ( empty( $data[ $column ] ) || empty( $data['organisation_id'] ) ) {
			return array();
		}

		$repo = self::get( $entity )->repository();
		if ( $repo->find( (int) $data[ $column ] ) && ! $repo->is_linked( (int) $data[ $column ], 'organisation_id', (int) $data['organisation_id'] ) ) {
			return array(
				/* translators: %s: record type, e.g. Contact. */
				$column => sprintf( __( 'That %s belongs to a different organisation.', 'business-equip-crm' ), strtolower( self::get( $entity )->singular ) ),
			);
		}

		return array();
	}

	/**
	 * Actions (to-dos), linked to an organisation and optionally a project and/or product.
	 *
	 * @return Entity
	 */
	private static function actions(): Entity {
		return new Entity(
			key: 'actions',
			singular: __( 'Action', 'business-equip-crm' ),
			plural: __( 'Actions', 'business-equip-crm' ),
			fields: array(
				'title'           => array(
					'label'    => __( 'Action', 'business-equip-crm' ),
					'type'     => 'text',
					'required' => true,
				),
				'organisation_id' => self::organisation_field(),
				'project_id'      => array(
					'label'     => __( 'Project', 'business-equip-crm' ),
					'type'      => 'relation',
					'entity'    => 'projects',
					'filter_by' => 'organisation_id',
				),
				'product_id'      => array(
					'label'     => __( 'Product', 'business-equip-crm' ),
					'type'      => 'relation',
					'entity'    => 'products',
					'filter_by' => 'organisation_id',
				),
				'assigned_to'     => array(
					'label' => __( 'Assigned to', 'business-equip-crm' ),
					'type'  => 'user',
				),
				'due_date'        => array(
					'label' => __( 'Due date', 'business-equip-crm' ),
					'type'  => 'date',
				),
				'priority'        => array(
					'label'    => __( 'Priority', 'business-equip-crm' ),
					'type'     => 'select',
					'required' => true,
					'default'  => 'normal',
					'options'  => array(
						'low'    => __( 'Low', 'business-equip-crm' ),
						'normal' => __( 'Normal', 'business-equip-crm' ),
						'high'   => __( 'High', 'business-equip-crm' ),
					),
				),
				'status'          => array(
					'label'    => __( 'Status', 'business-equip-crm' ),
					'type'     => 'select',
					'required' => true,
					'default'  => 'open',
					'options'  => array(
						'open' => __( 'Open', 'business-equip-crm' ),
						'done' => __( 'Done', 'business-equip-crm' ),
					),
				),
				'description'     => array(
					'label' => __( 'Details', 'business-equip-crm' ),
					'type'  => 'textarea',
				),
				'links'           => self::links_field(),
			),
			title_fields: array( 'title' ),
			list_columns: array( 'title', 'organisation_id', 'project_id', 'product_id', 'assigned_to', 'due_date', 'priority', 'status' ),
			search_columns: array( 'title', 'description', 'links' ),
			filters: array( 'status', 'priority', 'assigned_to', 'organisation_id' ),
			children: array(
				array(
					'entity'        => 'time_entries',
					'foreign_key'   => 'action_id',
					'blocks_delete' => false,
				),
			),
			order_by: 'due_date',
			validate: static function ( array $data ): array {
				return array_merge(
					self::belongs_to_organisation( $data, 'project_id', 'projects' ),
					self::belongs_to_organisation( $data, 'product_id', 'products' )
				);
			},
		);
	}

	/**
	 * Interactions: emails, calls and meetings with a contact.
	 *
	 * @return Entity
	 */
	private static function interactions(): Entity {
		return new Entity(
			key: 'interactions',
			singular: __( 'Interaction', 'business-equip-crm' ),
			plural: __( 'Interactions', 'business-equip-crm' ),
			fields: array(
				'interaction_date' => array(
					'label'    => __( 'Date', 'business-equip-crm' ),
					'type'     => 'date',
					'required' => true,
				),
				'type'             => array(
					'label'    => __( 'Type', 'business-equip-crm' ),
					'type'     => 'select',
					'required' => true,
					'options'  => array(
						'email'     => __( 'Email', 'business-equip-crm' ),
						'phone'     => __( 'Phone call', 'business-equip-crm' ),
						'video'     => __( 'Video call', 'business-equip-crm' ),
						'in_person' => __( 'In person', 'business-equip-crm' ),
					),
				),
				'direction'        => array(
					'label'    => __( 'Inbound / outbound', 'business-equip-crm' ),
					'type'     => 'select',
					'required' => true,
					'options'  => array(
						'inbound'  => __( 'Inbound', 'business-equip-crm' ),
						'outbound' => __( 'Outbound', 'business-equip-crm' ),
					),
				),
				'organisation_id'  => self::organisation_field(),
				'contact_id'       => array(
					'label'     => __( 'Contact', 'business-equip-crm' ),
					'type'      => 'relation',
					'entity'    => 'contacts',
					'filter_by' => 'organisation_id',
					'hint'      => __( 'Leave empty only if it was with the organisation in general, e.g. its shared email address.', 'business-equip-crm' ),
				),
				'topic'            => array(
					'label'    => __( 'Topic', 'business-equip-crm' ),
					'type'     => 'text',
					'required' => true,
				),
				'details'          => array(
					'label' => __( 'Details', 'business-equip-crm' ),
					'type'  => 'textarea',
				),
				'is_draft'         => array(
					'label'   => __( 'Draft, not sent yet', 'business-equip-crm' ),
					'type'    => 'checkbox',
					'hint'    => __( 'Ticked for emails the CRM saved as drafts in Gmail. Untick it once the email has been sent.', 'business-equip-crm' ),
					'show_if' => array( 'type' => 'email' ),
				),
				'links'            => self::links_field(),
			),
			title_fields: array( 'topic' ),
			list_columns: array( 'topic', 'interaction_date', 'type', 'direction', 'organisation_id', 'contact_id' ),
			search_columns: array( 'topic', 'details', 'links' ),
			filters: array( 'type', 'direction', 'is_draft', 'organisation_id', 'contact_id' ),
			order_by: 'interaction_date',
			order: 'DESC',
			title: static function ( array $row ): string {
				$topic = (string) ( $row['topic'] ?? '' );

				/* translators: %s: subject of an email that has not been sent. */
				return '' !== $topic && ! empty( $row['is_draft'] ) ? sprintf( __( '%s (draft)', 'business-equip-crm' ), $topic ) : $topic;
			},
			prepare: static function ( array $data ): array {
				if ( 'email' !== $data['type'] ) {
					$data['is_draft'] = 0;
				}
				// With only a contact chosen, it was about their main organisation.
				if ( empty( $data['organisation_id'] ) && ! empty( $data['contact_id'] ) ) {
					$contact                 = self::get( 'contacts' )->repository()->find( (int) $data['contact_id'] );
					$data['organisation_id'] = $contact ? (int) $contact['organisation_id'] : null;
				}
				return $data;
			},
			validate: static function ( array $data ): array {
				return self::contact_matches_organisation( $data );
			},
		);
	}

	/**
	 * Time entries: time spent for a client, optionally on one of its projects and/or actions.
	 *
	 * @return Entity
	 */
	private static function time_entries(): Entity {
		return new Entity(
			key: 'time_entries',
			singular: __( 'Time entry', 'business-equip-crm' ),
			plural: __( 'Time entries', 'business-equip-crm' ),
			fields: array(
				'work_date'       => array(
					'label'    => __( 'Date', 'business-equip-crm' ),
					'type'     => 'date',
					'required' => true,
				),
				'minutes'         => array(
					'label'    => __( 'Time', 'business-equip-crm' ),
					'type'     => 'duration',
					'required' => true,
				),
				'organisation_id' => self::organisation_field(),
				'project_id'      => array(
					'label'     => __( 'Project', 'business-equip-crm' ),
					'type'      => 'relation',
					'entity'    => 'projects',
					'filter_by' => 'organisation_id',
				),
				'action_id'       => array(
					'label'     => __( 'Action', 'business-equip-crm' ),
					'type'      => 'relation',
					'entity'    => 'actions',
					'filter_by' => 'organisation_id',
				),
				'description'     => array(
					'label' => __( 'Work done', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'user_id'         => array(
					'label' => __( 'Recorded for', 'business-equip-crm' ),
					'type'  => 'user',
				),
				'billable'        => array(
					'label'   => __( 'Billable', 'business-equip-crm' ),
					'type'    => 'checkbox',
					'default' => 1,
				),
				'invoiced'        => array(
					'label' => __( 'Invoiced', 'business-equip-crm' ),
					'type'  => 'checkbox',
				),
			),
			title_fields: array( 'work_date' ),
			list_columns: array( 'work_date', 'organisation_id', 'project_id', 'action_id', 'description', 'user_id', 'minutes', 'billable', 'invoiced' ),
			search_columns: array( 'description' ),
			filters: array( 'organisation_id', 'user_id', 'billable', 'invoiced' ),
			order_by: 'work_date',
			order: 'DESC',
			title: static function ( array $row ): string {
				$date = empty( $row['work_date'] ) ? '' : date_i18n( get_option( 'date_format' ), strtotime( (string) $row['work_date'] ) );
				$time = empty( $row['minutes'] ) ? '' : Fields::format_duration( (int) $row['minutes'] );

				return trim( $date . ( '' !== $time ? ' · ' . $time : '' ) );
			},
			prepare: static function ( array $data ): array {
				// Time on an action counts towards the action's project.
				if ( ! empty( $data['action_id'] ) && empty( $data['project_id'] ) ) {
					$action = self::get( 'actions' )->repository()->find( (int) $data['action_id'] );
					if ( $action && ! empty( $action['project_id'] ) ) {
						$data['project_id'] = (int) $action['project_id'];
					}
				}
				if ( empty( $data['user_id'] ) ) {
					$data['user_id'] = get_current_user_id() ? get_current_user_id() : null;
				}
				return $data;
			},
			validate: static function ( array $data ): array {
				$errors = array_merge(
					self::belongs_to_organisation( $data, 'project_id', 'projects' ),
					self::belongs_to_organisation( $data, 'action_id', 'actions' )
				);

				if ( ! empty( $data['action_id'] ) && ! empty( $data['project_id'] ) && ! isset( $errors['action_id'] ) ) {
					$action = self::get( 'actions' )->repository()->find( (int) $data['action_id'] );
					if ( $action && ! empty( $action['project_id'] ) && (int) $action['project_id'] !== (int) $data['project_id'] ) {
						$errors['action_id'] = __( 'That action belongs to a different project.', 'business-equip-crm' );
					}
				}

				if ( ! empty( $data['minutes'] ) && (int) $data['minutes'] > 24 * 60 ) {
					$errors['minutes'] = __( 'A time entry cannot be more than 24 hours.', 'business-equip-crm' );
				}

				return $errors;
			},
		);
	}
}
