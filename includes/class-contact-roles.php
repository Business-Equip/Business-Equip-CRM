<?php
/**
 * Links contacts to any number of organisations, each with a role and dates.
 *
 * A contact keeps one main organisation (contacts.organisation_id) and job title.
 * Every link, including the main one, is a contact_roles record, so a person's
 * history is kept: ended roles stay on record with their end date.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables.

/**
 * Panels on contact and organisation pages, and keeping the main role in step with the contact.
 */
final class Contact_Roles {

	/**
	 * Entity key.
	 */
	public const ENTITY = 'contact_roles';

	/**
	 * Current roles of every contact, once looked up: contact ID => organisation IDs.
	 *
	 * @var array<int, int[]>|null
	 */
	private static ?array $current_organisations = null;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'be_crm_before_related', array( $this, 'panel' ), 10, 2 );
		add_action( 'be_crm_saved', array( $this, 'sync' ), 10, 3 );
		add_filter( 'be_crm_saved_url', array( $this, 'saved_url' ), 10, 3 );
	}

	/**
	 * Whether a role has not ended.
	 *
	 * @param array<string, mixed> $role Role record.
	 * @return bool
	 */
	public static function is_current( array $role ): bool {
		return empty( $role['end_date'] ) || (string) $role['end_date'] >= current_time( 'Y-m-d' );
	}

	/**
	 * Role records matching a contact and/or organisation: current first, then the most recent.
	 *
	 * @param array<string, int> $where Column => ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function find( array $where ): array {
		$rows = Entities::get( self::ENTITY )->repository()->query(
			array(
				'where'    => $where,
				'per_page' => 0,
			)
		)['rows'];

		usort(
			$rows,
			static fn( array $a, array $b ): int =>
				array( self::is_current( $b ), (string) $b['end_date'], (string) $b['start_date'], (int) $b['id'] )
				<=> array( self::is_current( $a ), (string) $a['end_date'], (string) $a['start_date'], (int) $a['id'] )
		);

		return $rows;
	}

	/**
	 * Organisations a contact currently has a role at, other than the main one.
	 *
	 * @param array<string, mixed> $contact Contact record.
	 * @return int[] Organisation IDs.
	 */
	public static function other_organisations( array $contact ): array {
		if ( null === self::$current_organisations ) {
			self::$current_organisations = array();
			foreach ( self::find( array() ) as $role ) {
				if ( self::is_current( $role ) ) {
					self::$current_organisations[ (int) $role['contact_id'] ][] = (int) $role['organisation_id'];
				}
			}
		}

		$ids = self::$current_organisations[ (int) $contact['id'] ] ?? array();

		return array_values( array_unique( array_diff( $ids, array( (int) $contact['organisation_id'] ) ) ) );
	}

	/**
	 * Show a contact's organisations, or an organisation's contacts, on its page.
	 *
	 * @param Entity               $entity Entity.
	 * @param array<string, mixed> $record Record.
	 * @return void
	 */
	public function panel( Entity $entity, array $record ): void {
		if ( ! in_array( $entity->key, array( 'contacts', 'organisations' ), true ) ) {
			return;
		}

		$id          = (int) $record['id'];
		$is_contact  = 'contacts' === $entity->key;
		$own_column  = $is_contact ? 'contact_id' : 'organisation_id';
		$roles       = self::find( array( $own_column => $id ) );
		$contacts    = $is_contact ? array( $record ) : Entities::get( 'contacts' )->repository()->query(
			array(
				'where'    => array( 'organisation_id' => $id ),
				'per_page' => 0,
			)
		)['rows'];
		$contacts    = array_column( $contacts, null, 'id' );
		$with_a_role = array();
		foreach ( $roles as $role ) {
			$with_a_role[ $role['contact_id'] . '-' . $role['organisation_id'] ] = true;
		}

		// A contact added outside the CRM (e.g. imported by SQL) may not have a role record for its main organisation.
		foreach ( $contacts as $contact ) {
			$is_main = $is_contact || (int) $contact['organisation_id'] === $id;
			if ( $is_main && ! isset( $with_a_role[ $contact['id'] . '-' . $contact['organisation_id'] ] ) ) {
				$roles[] = array(
					'id'              => 0,
					'contact_id'      => $contact['id'],
					'organisation_id' => $contact['organisation_id'],
					'role'            => $contact['job_title'],
					'start_date'      => null,
					'end_date'        => null,
				);
			}
		}

		View::output(
			'contact-roles',
			array(
				'entity'     => Entities::get( self::ENTITY ),
				'is_contact' => $is_contact,
				'id'         => $id,
				'roles'      => $roles,
				'contacts'   => $contacts,
			)
		);
	}

	/**
	 * Keep a contact's job title and the role at its main organisation in step.
	 *
	 * @param string               $entity_key Entity key.
	 * @param int                  $id         Record ID.
	 * @param array<string, mixed> $data       Saved values.
	 * @return void
	 */
	public function sync( string $entity_key, int $id, array $data ): void {
		if ( 'contacts' === $entity_key ) {
			$this->sync_from_contact( $id, $data );
		} elseif ( self::ENTITY === $entity_key ) {
			$this->sync_from_role( $data );
		}
	}

	/**
	 * After saving a contact: make sure its main organisation has a role with the job title.
	 *
	 * @param int                  $id   Contact ID.
	 * @param array<string, mixed> $data Saved contact values.
	 * @return void
	 */
	private function sync_from_contact( int $id, array $data ): void {
		$repo  = Entities::get( self::ENTITY )->repository();
		$link  = array(
			'contact_id'      => $id,
			'organisation_id' => (int) $data['organisation_id'],
		);
		$title = (string) $data['job_title'];
		$roles = self::find( $link );

		if ( empty( $roles ) ) {
			$repo->insert( array_merge( $link, array( 'role' => $title ) ) );
			return;
		}

		// With several current roles there is no telling which one the job title was, so leave them alone.
		$current = array_values( array_filter( $roles, array( self::class, 'is_current' ) ) );
		if ( '' !== $title && 1 === count( $current ) && $title !== (string) $current[0]['role'] ) {
			$repo->update( (int) $current[0]['id'], array( 'role' => $title ) );
		}
	}

	/**
	 * After saving a role at a contact's main organisation: update the contact's job title,
	 * unless the job title is still one of the contact's current roles there.
	 *
	 * @param array<string, mixed> $data Saved role values.
	 * @return void
	 */
	private function sync_from_role( array $data ): void {
		$repo    = Entities::get( 'contacts' )->repository();
		$contact = $repo->find( (int) $data['contact_id'] );
		if ( ! $contact || (int) $contact['organisation_id'] !== (int) $data['organisation_id'] ) {
			return;
		}

		$roles   = self::find(
			array(
				'contact_id'      => (int) $data['contact_id'],
				'organisation_id' => (int) $data['organisation_id'],
			)
		);
		$current = array_filter(
			array_column( array_filter( $roles, array( self::class, 'is_current' ) ), 'role' ),
			'strlen'
		);
		if ( empty( $current ) || in_array( (string) $contact['job_title'], $current, true ) ) {
			return;
		}

		$saved = (string) $data['role'];
		$repo->update(
			(int) $contact['id'],
			array( 'job_title' => in_array( $saved, $current, true ) ? $saved : reset( $current ) )
		);
	}

	/**
	 * After saving a role, go back to the contact or organisation it was opened from.
	 *
	 * @param string $url    Default URL (the role's own page).
	 * @param Entity $entity Entity.
	 * @param int    $id     Record ID.
	 * @return string
	 */
	public function saved_url( string $url, Entity $entity, int $id ): string {
		if ( self::ENTITY !== $entity->key ) {
			return $url;
		}

		if ( ! empty( Router::from_trail() ) ) {
			return Router::back( $entity )['url'];
		}

		$role = $entity->repository()->find( $id );

		return $role ? Router::url( 'contacts', (int) $role['contact_id'] ) : $url;
	}

	/**
	 * Give every contact without one a role at its main organisation, from its job title.
	 *
	 * @return void
	 */
	public static function backfill(): void {
		global $wpdb;

		$now = current_time( 'mysql', true );

		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (contact_id, organisation_id, role, created_at, updated_at, created_by)
				SELECT c.id, c.organisation_id, c.job_title, %s, %s, c.created_by
				FROM %i c
				LEFT JOIN %i r ON r.contact_id = c.id AND r.organisation_id = c.organisation_id
				WHERE r.id IS NULL',
				Schema::table_name( self::ENTITY ),
				$now,
				$now,
				Schema::table_name( 'contacts' ),
				Schema::table_name( self::ENTITY )
			)
		);
	}
}
