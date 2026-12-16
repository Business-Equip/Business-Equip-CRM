<?php
/**
 * Dashboard data.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Collects the figures shown on the CRM dashboard.
 */
final class Dashboard {

	/**
	 * Number of upcoming actions to list.
	 */
	private const UPCOMING_LIMIT = 10;

	/**
	 * Data for the dashboard template.
	 *
	 * @return array<string, mixed>
	 */
	public static function data(): array {
		return array(
			'counts'   => self::counts(),
			'actions'  => self::open_actions(),
			'renewals' => self::renewals(),
		);
	}

	/**
	 * Record counts per entity, keyed by view.
	 *
	 * @return array<string, int>
	 */
	private static function counts(): array {
		global $wpdb;

		$counts = array();
		foreach ( array( 'organisations', 'contacts', 'projects', 'products' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live count from a custom table.
			$counts[ $table ] = (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM %i', Schema::table_name( $table ) )
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live count from a custom table.
		$counts['actions'] = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', Schema::table_name( 'actions' ), 'open' )
		);

		return $counts;
	}

	/**
	 * Open actions ordered by due date (overdue first, undated last).
	 *
	 * @return array<int, object>
	 */
	private static function open_actions(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live list from custom tables.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT a.id, a.title, a.due_date, a.priority, o.name AS organisation_name
				FROM %i a
				LEFT JOIN %i o ON o.id = a.organisation_id
				WHERE a.status = %s
				ORDER BY a.due_date IS NULL, a.due_date ASC, a.id ASC
				LIMIT %d',
				Schema::table_name( 'actions' ),
				Schema::table_name( 'organisations' ),
				'open',
				self::UPCOMING_LIMIT
			)
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Active annual products renewing this month and next month.
	 *
	 * @return array<int, array{month: int, rows: array<int, array<string, mixed>>}>
	 */
	private static function renewals(): array {
		global $wpdb;

		$this_month = (int) current_time( 'n' );
		$next_month = 12 === $this_month ? 1 : $this_month + 1;
		$renewals   = array();

		foreach ( array( $this_month, $next_month ) as $month ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live list from a custom table.
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE status = %s AND billing_cycle = %s AND renewal_month = %d ORDER BY name ASC',
					Schema::table_name( 'products' ),
					'active',
					'annual',
					$month
				),
				ARRAY_A
			);

			$renewals[] = array(
				'month' => $month,
				'rows'  => is_array( $rows ) ? $rows : array(),
			);
		}

		return $renewals;
	}
}
