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
			'projects'      => array( self::class, 'projects' ),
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
				'name'      => array(
					'label'    => __( 'Name', 'business-equip-crm' ),
					'type'     => 'text',
					'required' => true,
				),
				'type'      => array(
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
				'status'    => array(
					'label'    => __( 'Status', 'business-equip-crm' ),
					'type'     => 'select',
					'required' => true,
					'default'  => 'active',
					'options'  => array(
						'active'   => __( 'Active', 'business-equip-crm' ),
						'inactive' => __( 'Inactive', 'business-equip-crm' ),
					),
				),
				'address_1' => array(
					'label' => __( 'Address line 1', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'address_2' => array(
					'label' => __( 'Address line 2', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'town'      => array(
					'label' => __( 'Town', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'county'    => array(
					'label' => __( 'County', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'postcode'  => array(
					'label' => __( 'Postcode', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'phone'     => array(
					'label' => __( 'Phone', 'business-equip-crm' ),
					'type'  => 'tel',
				),
				'email'     => array(
					'label' => __( 'Email', 'business-equip-crm' ),
					'type'  => 'email',
				),
				'website'   => array(
					'label' => __( 'Website', 'business-equip-crm' ),
					'type'  => 'url',
				),
			),
			title_fields: array( 'name' ),
			list_columns: array( 'name', 'type', 'town', 'phone', 'status' ),
			search_columns: array( 'name', 'town', 'postcode', 'email', 'phone', 'website' ),
			filters: array( 'type', 'status' ),
			children: array(
				array(
					'entity'        => 'contacts',
					'foreign_key'   => 'organisation_id',
					'blocks_delete' => true,
				),
				array(
					'entity'        => 'projects',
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
				'organisation_id' => self::organisation_field(),
				'job_title'       => array(
					'label' => __( 'Job title', 'business-equip-crm' ),
					'type'  => 'text',
				),
				'email'           => array(
					'label' => __( 'Email', 'business-equip-crm' ),
					'type'  => 'email',
				),
				'phone'           => array(
					'label' => __( 'Phone', 'business-equip-crm' ),
					'type'  => 'tel',
				),
				'mobile'          => array(
					'label' => __( 'Mobile', 'business-equip-crm' ),
					'type'  => 'tel',
				),
				'is_primary'      => array(
					'label' => __( 'Primary contact', 'business-equip-crm' ),
					'type'  => 'checkbox',
				),
			),
			title_fields: array( 'first_name', 'last_name' ),
			list_columns: array( 'first_name', 'organisation_id', 'job_title', 'email', 'phone', 'is_primary' ),
			search_columns: array( 'first_name', 'last_name', 'job_title', 'email', 'phone', 'mobile' ),
			filters: array( 'organisation_id' ),
			children: array(
				array(
					'entity'        => 'projects',
					'foreign_key'   => 'contact_id',
					'blocks_delete' => false,
				),
			),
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
				'description'     => array(
					'label' => __( 'Description', 'business-equip-crm' ),
					'type'  => 'textarea',
				),
			),
			title_fields: array( 'name' ),
			list_columns: array( 'name', 'organisation_id', 'contact_id', 'status', 'due_date', 'value' ),
			search_columns: array( 'name', 'description' ),
			filters: array( 'status', 'organisation_id' ),
			validate: static function ( array $data ): array {
				return self::contact_matches_organisation( $data );
			},
		);
	}

	/**
	 * Check that a chosen contact belongs to the chosen organisation.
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

		$related = self::get( $entity )->repository()->find( (int) $data[ $column ] );
		if ( $related && (int) $related['organisation_id'] !== (int) $data['organisation_id'] ) {
			return array(
				/* translators: %s: record type, e.g. Contact. */
				$column => sprintf( __( 'That %s belongs to a different organisation.', 'business-equip-crm' ), strtolower( self::get( $entity )->singular ) ),
			);
		}

		return array();
	}
}
