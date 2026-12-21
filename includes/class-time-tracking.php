<?php
/**
 * Recording time against clients, projects and actions.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Adds "Record time" buttons and sensible defaults for new time entries.
 */
final class Time_Tracking {

	/**
	 * Entities whose pages get a "Record time" button.
	 */
	private const RECORD_FROM = array( 'organisations', 'projects', 'actions' );

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'be_crm_new_record_values', array( $this, 'defaults' ), 10, 2 );
		add_action( 'be_crm_single_actions', array( $this, 'record_button' ), 5, 2 );
		add_action( 'be_crm_saved', array( $this, 'sync_invoiced' ), 10, 2 );
	}

	/**
	 * Fix or free a time entry's invoiced amount after it is saved (form or AI).
	 *
	 * @param string $entity_key Entity key.
	 * @param int    $id         Record ID.
	 * @return void
	 */
	public function sync_invoiced( string $entity_key, int $id ): void {
		if ( 'time_entries' === $entity_key ) {
			Time_Reports::sync_invoiced_amounts( array( $id ) );
		}
	}

	/**
	 * New time entries start on today's date, recorded for the current user.
	 *
	 * @param array<string, mixed> $values Starting values.
	 * @param Entity               $entity Entity.
	 * @return array<string, mixed>
	 */
	public function defaults( array $values, Entity $entity ): array {
		if ( 'time_entries' === $entity->key ) {
			$values['work_date'] = current_time( 'Y-m-d' );
			$values['user_id']   = get_current_user_id();
		}

		return $values;
	}

	/**
	 * Show a "Record time" button on organisation, project and action pages.
	 *
	 * @param Entity               $entity Entity being viewed.
	 * @param array<string, mixed> $record Record.
	 * @return void
	 */
	public function record_button( Entity $entity, array $record ): void {
		if ( ! in_array( $entity->key, self::RECORD_FROM, true ) ) {
			return;
		}

		$column = array(
			'organisations' => 'organisation_id',
			'projects'      => 'project_id',
			'actions'       => 'action_id',
		)[ $entity->key ];
		$total  = self::total_minutes( $column, (int) $record['id'] );
		if ( $total > 0 ) {
			printf(
				'<span class="be-crm__time-total">%s</span>',
				/* translators: %s: hours and minutes, e.g. 12:30. */
				esc_html( sprintf( __( '%s recorded', 'business-equip-crm' ), Fields::format_duration( $total ) ) )
			);
		}

		printf(
			'<a class="be-crm__button be-crm__button--primary" href="%1$s">%2$s</a>',
			esc_url( Router::link_from_here( 'time_entries', 0, array( Router::DO_ARG => 'new' ) + self::prefill( $entity, $record ) ) ),
			esc_html__( 'Record time', 'business-equip-crm' )
		);

		if ( 'organisations' === $entity->key ) {
			printf(
				'<a class="be-crm__button" href="%1$s">%2$s</a>',
				esc_url(
					Time_Reports::url(
						array(
							'period'  => 'month',
							'filters' => array( 'organisation_id' => (int) $record['id'] ),
						)
					)
				),
				esc_html__( 'Time report', 'business-equip-crm' )
			);
		}
	}

	/**
	 * Prefilled values for a time entry recorded from a record.
	 *
	 * @param Entity               $entity Entity being viewed.
	 * @param array<string, mixed> $record Record.
	 * @return array<string, array<string, int>>
	 */
	public static function prefill( Entity $entity, array $record ): array {
		$values = array();

		switch ( $entity->key ) {
			case 'organisations':
				$values['organisation_id'] = (int) $record['id'];
				break;

			case 'projects':
				$values['organisation_id'] = (int) $record['organisation_id'];
				$values['project_id']      = (int) $record['id'];
				break;

			case 'actions':
				$values['organisation_id'] = (int) $record['organisation_id'];
				$values['action_id']       = (int) $record['id'];
				if ( ! empty( $record['project_id'] ) ) {
					$values['project_id'] = (int) $record['project_id'];
				}
				break;
		}

		return array( Router::PREFILL_ARG => $values );
	}

	/**
	 * Total minutes recorded against a record.
	 *
	 * @param string $column Column, e.g. project_id.
	 * @param int    $id     Record ID.
	 * @return int
	 */
	public static function total_minutes( string $column, int $id ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live total from a custom table.
		return (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COALESCE(SUM(minutes), 0) FROM %i WHERE %i = %d', Schema::table_name( 'time_entries' ), $column, $id )
		);
	}
}
