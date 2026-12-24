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
		add_filter( 'be_crm_update_data', array( $this, 'change_main_organisation' ), 10, 3 );
		add_filter( 'be_crm_operations', array( $this, 'add_operations' ) );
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
	 * Whether a role is that of the organisation's primary contact.
	 *
	 * @param array<string, mixed> $role Role record.
	 * @return bool
	 */
	public static function is_primary( array $role ): bool {
		return ! empty( $role['is_primary'] ) && self::is_current( $role );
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
					'email'           => '',
					'is_primary'      => 0,
					'start_date'      => null,
					'end_date'        => null,
				);
			}
		}

		// An organisation's primary contact comes first.
		if ( ! $is_contact ) {
			usort( $roles, static fn( array $a, array $b ): int => self::is_primary( $b ) <=> self::is_primary( $a ) );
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
	 * Register the "Make main" and "Make primary" operations with the controller.
	 *
	 * @param array<string, callable> $operations Operations.
	 * @return array<string, callable>
	 */
	public function add_operations( array $operations ): array {
		$operations['role_make_main']    = array( $this, 'make_main' );
		$operations['role_make_primary'] = array( $this, 'make_primary' );

		return $operations;
	}

	/**
	 * Make a role's organisation the contact's main one, with the role as the job title
	 * (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function make_main(): string {
		$role_id  = isset( $_POST['be_crm_id'] ) ? absint( $_POST['be_crm_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$role     = Entities::get( self::ENTITY )->repository()->find( $role_id );
		$contacts = Entities::get( 'contacts' );
		$contact  = $role ? $contacts->repository()->find( (int) $role['contact_id'] ) : null;
		if ( ! $contact ) {
			Notices::add( 'error', __( 'That record no longer exists.', 'business-equip-crm' ) );
			return Router::url( 'contacts' );
		}

		$id  = (int) $contact['id'];
		$url = Router::with_from( Router::url( 'contacts', $id ) );
		if ( ! self::is_current( $role ) ) {
			Notices::add( 'error', __( 'That role has ended, so it cannot be the main one.', 'business-equip-crm' ) );
			return $url;
		}

		self::ensure_main_role( $contact );

		$data                    = array_intersect_key( $contact, $contacts->fields );
		$data['organisation_id'] = (int) $role['organisation_id'];
		$data['job_title']       = (string) $role['role'];

		if ( ! $contacts->repository()->update( $id, $data ) ) {
			Notices::add( 'error', __( 'Sorry, the record could not be saved.', 'business-equip-crm' ) );
			return $url;
		}

		do_action( 'be_crm_saved', 'contacts', $id, $data );

		Notices::add(
			'success',
			sprintf(
				/* translators: 1: organisation name, 2: contact name. */
				__( '%1$s is now the main organisation for %2$s.', 'business-equip-crm' ),
				Entities::get( 'organisations' )->repository()->label( $data['organisation_id'] ),
				$contacts->title( $contact )
			)
		);

		return $url;
	}

	/**
	 * Make a role's contact the primary one for its organisation, in place of any other
	 * (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function make_primary(): string {
		$role_id = isset( $_POST['be_crm_id'] ) ? absint( $_POST['be_crm_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$roles   = Entities::get( self::ENTITY );
		$role    = $roles->repository()->find( $role_id );
		if ( ! $role ) {
			Notices::add( 'error', __( 'That record no longer exists.', 'business-equip-crm' ) );
			return Router::url( 'organisations' );
		}

		$url = Router::with_from( Router::url( 'organisations', (int) $role['organisation_id'] ) );
		if ( ! self::is_current( $role ) ) {
			Notices::add( 'error', __( 'That role has ended, so it cannot be the primary contact.', 'business-equip-crm' ) );
			return $url;
		}

		$data               = array_intersect_key( $role, $roles->fields );
		$data['is_primary'] = 1;

		if ( ! $roles->repository()->update( $role_id, $data ) ) {
			Notices::add( 'error', __( 'Sorry, the record could not be saved.', 'business-equip-crm' ) );
			return $url;
		}

		do_action( 'be_crm_saved', self::ENTITY, $role_id, $data );

		Notices::add(
			'success',
			sprintf(
				/* translators: 1: contact name, 2: organisation name. */
				__( '%1$s is now the primary contact for %2$s.', 'business-equip-crm' ),
				Entities::get( 'contacts' )->repository()->label( (int) $role['contact_id'] ),
				Entities::get( 'organisations' )->repository()->label( (int) $role['organisation_id'] )
			)
		);

		return $url;
	}

	/**
	 * Leave one role as the primary one at an organisation.
	 *
	 * @param int $keep_id         Role to keep.
	 * @param int $organisation_id Organisation ID.
	 * @return void
	 */
	private static function clear_other_primaries( int $keep_id, int $organisation_id ): void {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET is_primary = 0 WHERE organisation_id = %d AND id <> %d AND is_primary = 1',
				Schema::table_name( self::ENTITY ),
				$organisation_id,
				$keep_id
			)
		);
	}

	/**
	 * When a contact's main organisation is changed but the job title is not, use the
	 * role they already have at the new one, so the old job title does not replace it.
	 *
	 * @param array<string, mixed> $data     New values.
	 * @param Entity               $entity   Entity.
	 * @param array<string, mixed> $existing Stored record.
	 * @return array<string, mixed>
	 */
	public function change_main_organisation( array $data, Entity $entity, array $existing ): array {
		if ( 'contacts' !== $entity->key || (int) $data['organisation_id'] === (int) $existing['organisation_id'] ) {
			return $data;
		}

		self::ensure_main_role( $existing );

		if ( (string) $data['job_title'] === (string) $existing['job_title'] ) {
			$roles = self::find(
				array(
					'contact_id'      => (int) $existing['id'],
					'organisation_id' => (int) $data['organisation_id'],
				)
			);
			if ( ! empty( $roles ) && self::is_current( $roles[0] ) ) {
				$data['job_title'] = (string) $roles[0]['role'];
			}
		}

		return $data;
	}

	/**
	 * Make sure a contact has a role at its main organisation, so the link outlives a change of main organisation.
	 *
	 * @param array<string, mixed> $contact Contact record.
	 * @return void
	 */
	private static function ensure_main_role( array $contact ): void {
		$link = array(
			'contact_id'      => (int) $contact['id'],
			'organisation_id' => (int) $contact['organisation_id'],
		);
		if ( empty( self::find( $link ) ) ) {
			Entities::get( self::ENTITY )->repository()->insert( array_merge( $link, array( 'role' => (string) $contact['job_title'] ) ) );
		}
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
			if ( ! empty( $data['is_primary'] ) ) {
				self::clear_other_primaries( $id, (int) $data['organisation_id'] );
			}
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

	/**
	 * Carry over the "Primary contact" ticks that used to be on contacts, once, on upgrade.
	 *
	 * Nothing stopped an organisation having several. The most recently updated contact is
	 * kept, and a note on the organisation names the others.
	 *
	 * @return void
	 */
	public static function migrate_primary(): void {
		global $wpdb;

		$contacts = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, organisation_id, first_name, last_name FROM %i WHERE is_primary = 1 ORDER BY updated_at DESC, id DESC',
				Schema::table_name( 'contacts' )
			),
			ARRAY_A
		);

		$names = array();
		foreach ( is_array( $contacts ) ? $contacts : array() as $contact ) {
			$organisation_id = (int) $contact['organisation_id'];
			$roles           = self::find(
				array(
					'contact_id'      => (int) $contact['id'],
					'organisation_id' => $organisation_id,
				)
			);
			if ( empty( $roles ) || ! self::is_current( $roles[0] ) ) {
				continue;
			}

			if ( empty( $names[ $organisation_id ] ) ) {
				$wpdb->update( Schema::table_name( self::ENTITY ), array( 'is_primary' => 1 ), array( 'id' => (int) $roles[0]['id'] ) );
			}
			$names[ $organisation_id ][] = trim( $contact['first_name'] . ' ' . $contact['last_name'] );
		}

		foreach ( $names as $organisation_id => $people ) {
			if ( count( $people ) > 1 ) {
				Notes::insert(
					'organisations',
					$organisation_id,
					sprintf(
						/* translators: 1: contact name, 2: list of contact names. */
						__( 'An organisation now has one primary contact. %1$s was kept. Also ticked before the update: %2$s.', 'business-equip-crm' ),
						$people[0],
						implode( ', ', array_slice( $people, 1 ) )
					)
				);
			}
		}
	}
}
