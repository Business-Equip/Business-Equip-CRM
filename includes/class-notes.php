<?php
/**
 * Notes that can be attached to any CRM record.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.

/**
 * Notes panel, storage and form handling.
 */
final class Notes {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'be_crm_after_single', array( $this, 'panel' ), 10, 2 );
		add_action( 'be_crm_deleted', array( $this, 'delete_for' ), 10, 2 );
		add_filter( 'be_crm_operations', array( $this, 'add_operations' ) );
	}

	/**
	 * Notes for a record, newest first.
	 *
	 * @param string $object_type Entity key.
	 * @param int    $object_id   Record ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_record( string $object_type, int $object_id ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE object_type = %s AND object_id = %d ORDER BY created_at DESC, id DESC',
				Schema::table_name( 'notes' ),
				$object_type,
				$object_id
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Save a note against a record, as the current user.
	 *
	 * @param string $object_type Entity key.
	 * @param int    $object_id   Record ID.
	 * @param string $note        Sanitised note text.
	 * @return int New note ID, or 0 on failure.
	 */
	public static function insert( string $object_type, int $object_id, string $note ): int {
		global $wpdb;

		$now = current_time( 'mysql', true );
		$ok  = $wpdb->insert(
			Schema::table_name( 'notes' ),
			array(
				'object_type' => $object_type,
				'object_id'   => $object_id,
				'note'        => $note,
				'created_at'  => $now,
				'updated_at'  => $now,
				'created_by'  => get_current_user_id(),
			),
			array( '%s', '%d', '%s', '%s', '%s', '%d' )
		);

		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Render the notes panel under a record.
	 *
	 * @param Entity               $entity Entity.
	 * @param array<string, mixed> $record Record.
	 * @return void
	 */
	public function panel( Entity $entity, array $record ): void {
		View::output(
			'notes',
			array(
				'entity' => $entity,
				'record' => $record,
				'notes'  => self::for_record( $entity->key, (int) $record['id'] ),
			)
		);
	}

	/**
	 * Delete all notes for a record that has been deleted.
	 *
	 * @param string $object_type Entity key.
	 * @param int    $object_id   Record ID.
	 * @return void
	 */
	public function delete_for( string $object_type, int $object_id ): void {
		global $wpdb;

		$wpdb->delete(
			Schema::table_name( 'notes' ),
			array(
				'object_type' => $object_type,
				'object_id'   => $object_id,
			),
			array( '%s', '%d' )
		);
	}

	/**
	 * Register note operations with the controller.
	 *
	 * @param array<string, callable> $operations Operations.
	 * @return array<string, callable>
	 */
	public function add_operations( array $operations ): array {
		$operations['note_add']    = array( $this, 'add' );
		$operations['note_delete'] = array( $this, 'delete' );

		return $operations;
	}

	/**
	 * Add a note (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function add(): string {
		$type = isset( $_POST['be_crm_entity'] ) ? sanitize_key( wp_unslash( $_POST['be_crm_entity'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$id   = isset( $_POST['be_crm_id'] ) ? absint( $_POST['be_crm_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$note = isset( $_POST['be_crm_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['be_crm_note'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().

		if ( ! Entities::has( $type ) || ! Entities::get( $type )->repository()->find( $id ) ) {
			return Router::url();
		}

		if ( '' === $note ) {
			Notices::add( 'error', __( 'Please write a note before saving.', 'business-equip-crm' ) );
			return Router::with_from( Router::url( $type, $id ) ) . '#be-crm-notes';
		}

		self::insert( $type, $id, $note );

		Notices::add( 'success', __( 'Note added.', 'business-equip-crm' ) );

		return Router::with_from( Router::url( $type, $id ) ) . '#be-crm-notes';
	}

	/**
	 * Delete a note (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function delete(): string {
		global $wpdb;

		$note_id = isset( $_POST['be_crm_note_id'] ) ? absint( $_POST['be_crm_note_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$table   = Schema::table_name( 'notes' );
		$note    = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $note_id ), ARRAY_A );

		if ( ! $note ) {
			return Router::url();
		}

		$wpdb->delete( $table, array( 'id' => $note_id ), array( '%d' ) );
		Notices::add( 'success', __( 'Note deleted.', 'business-equip-crm' ) );

		return Router::with_from( Router::url( (string) $note['object_type'], (int) $note['object_id'] ) ) . '#be-crm-notes';
	}
}
