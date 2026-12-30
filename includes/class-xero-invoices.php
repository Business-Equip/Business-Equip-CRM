<?php
/**
 * List of invoices behind the financial summary, with filters.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.

/**
 * Lists the stored Xero invoices of every customer, in pounds.
 */
final class Xero_Invoices {

	/**
	 * Query arguments. The list is shown when the status is in the address, even if empty.
	 */
	public const STATUS_ARG  = 'be_status';
	public const FROM_ARG    = 'be_date_from';
	public const TO_ARG      = 'be_date_to';
	public const CONTACT_ARG = 'be_contact';

	/**
	 * Invoices on a page.
	 */
	private const PER_PAGE = 50;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// Before the financial summary, which has the same view.
		add_filter( 'be_crm_render_view', array( $this, 'render' ), 5, 2 );
	}

	/**
	 * Choices for the status filter.
	 *
	 * @return array<string, string>
	 */
	public static function statuses(): array {
		return array(
			''            => __( 'All raised, paid or not', 'business-equip-crm' ),
			'paid'        => __( 'Paid', 'business-equip-crm' ),
			'outstanding' => __( 'Outstanding', 'business-equip-crm' ),
			'awaiting'    => __( 'Awaiting payment', 'business-equip-crm' ),
			'overdue'     => __( 'Overdue', 'business-equip-crm' ),
			'draft'       => __( 'Draft or awaiting approval', 'business-equip-crm' ),
			'voided'      => __( 'Voided', 'business-equip-crm' ),
			'written_off' => __( 'Written off', 'business-equip-crm' ),
		);
	}

	/**
	 * Address of the list.
	 *
	 * @param array{status?: string, from?: string, to?: string, contact?: string, search?: string} $filters Filters.
	 * @return string
	 */
	public static function url( array $filters = array() ): string {
		return Router::url(
			Xero_Summary::VIEW,
			0,
			array( self::STATUS_ARG => $filters['status'] ?? '' ) + array_map(
				'rawurlencode',
				array_filter(
					array(
						self::FROM_ARG     => $filters['from'] ?? '',
						self::TO_ARG       => $filters['to'] ?? '',
						self::CONTACT_ARG  => $filters['contact'] ?? '',
						Router::SEARCH_ARG => $filters['search'] ?? '',
					),
					'strlen'
				)
			)
		);
	}

	/**
	 * Common ranges of dates.
	 *
	 * @return array<int, array{label: string, from: string, to: string}>
	 */
	private static function presets(): array {
		$today = current_datetime();
		$month = $today->modify( 'first day of this month' );
		$year  = (int) $today->format( 'Y' );

		return array(
			array(
				'label' => __( 'All dates', 'business-equip-crm' ),
				'from'  => '',
				'to'    => '',
			),
			array(
				'label' => __( 'This month', 'business-equip-crm' ),
				'from'  => $month->format( 'Y-m-d' ),
				'to'    => $today->format( 'Y-m-d' ),
			),
			array(
				'label' => __( 'Last month', 'business-equip-crm' ),
				'from'  => $month->modify( '-1 month' )->format( 'Y-m-d' ),
				'to'    => $month->modify( '-1 day' )->format( 'Y-m-d' ),
			),
			array(
				'label' => __( 'This year', 'business-equip-crm' ),
				'from'  => $year . '-01-01',
				'to'    => $today->format( 'Y-m-d' ),
			),
			array(
				'label' => __( 'Last year', 'business-equip-crm' ),
				'from'  => ( $year - 1 ) . '-01-01',
				'to'    => ( $year - 1 ) . '-12-31',
			),
		);
	}

	/**
	 * Render the list.
	 *
	 * @param string|null $output Output so far.
	 * @param string      $view   Current view.
	 * @return string|null
	 */
	public function render( $output, string $view ) {
		if ( Xero_Summary::VIEW !== $view || ! Router::has_query_arg( self::STATUS_ARG ) ) {
			return $output;
		}

		$status  = Router::query_text( self::STATUS_ARG );
		$filters = array(
			'status'  => array_key_exists( $status, self::statuses() ) ? $status : '',
			'from'    => (string) Time_Reports::valid_date( Router::query_text( self::FROM_ARG ) ),
			'to'      => (string) Time_Reports::valid_date( Router::query_text( self::TO_ARG ) ),
			'contact' => Router::query_text( self::CONTACT_ARG ),
			'search'  => Router::query_text( Router::SEARCH_ARG ),
		);
		$linked  = Xero_Accounts::linked_organisations();
		$where   = self::where( $filters, $linked );
		$totals  = self::totals( $where );
		$pages   = (int) max( 1, ceil( $totals['rows'] / self::PER_PAGE ) );
		$page    = min( $pages, max( 1, absint( Router::query_text( Router::PAGE_ARG ) ) ) );
		$state   = Xero_Sync::state();

		return View::render(
			'xero-invoices',
			array(
				'filters'       => $filters,
				'contacts'      => self::contacts(),
				'presets'       => self::presets(),
				'rows'          => self::rows( $where, 'overdue' === $filters['status'] ? 'due_date, issue_date, id' : 'issue_date DESC, number DESC, id', $page ),
				'organisations' => $linked,
				'customers'     => 'written_off' === $filters['status'] && '' === $filters['contact'] ? self::by_customer( $where ) : array(),
				'totals'        => $totals,
				'page'          => $page,
				'pages'         => $pages,
				'updated_at'    => $state['synced_at'],
				'error'         => $state['error'],
			)
		);
	}

	/**
	 * SQL condition for the filters. It matches the way the financial summary counts.
	 *
	 * @param array{status: string, from: string, to: string, contact: string, search: string} $filters Filters.
	 * @param array<string, array<int, string>>                                                $linked  Organisations by Xero contact ID.
	 * @return string Prepared SQL.
	 */
	private static function where( array $filters, array $linked ): string {
		global $wpdb;

		$statuses = array(
			''            => "kind = 'invoice' AND status IN ('AUTHORISED', 'PAID')",
			'paid'        => "kind = 'invoice' AND status = 'PAID'",
			// Unused credit notes come off what is outstanding.
			'outstanding' => "status = 'AUTHORISED' AND due > 0",
			// Approved and not overdue, as in the status column.
			'awaiting'    => $wpdb->prepare( "kind = 'invoice' AND status = 'AUTHORISED' AND ( due <= 0 OR due_date IS NULL OR due_date >= %s )", current_time( 'Y-m-d' ) ),
			'overdue'     => $wpdb->prepare( "kind = 'invoice' AND status = 'AUTHORISED' AND due > 0 AND due_date < %s", current_time( 'Y-m-d' ) ),
			'draft'       => "kind = 'invoice' AND status IN ('DRAFT', 'SUBMITTED')",
			'voided'      => "kind = 'invoice' AND status = 'VOIDED'",
			'written_off' => Xero_Write_Offs::written_off(),
		);

		// Drafts and voided invoices are in no total, so writing off makes no difference to them.
		$counted = in_array( $filters['status'], array( 'draft', 'voided', 'written_off' ), true ) ? '1 = 1' : Xero_Write_Offs::not_written_off();

		$where = array( $counted, $statuses[ $filters['status'] ], $wpdb->prepare( 'currency = %s', Xero_Summary::CURRENCY ) );
		if ( '' !== $filters['from'] ) {
			$where[] = $wpdb->prepare( 'issue_date >= %s', $filters['from'] );
		}
		if ( '' !== $filters['to'] ) {
			$where[] = $wpdb->prepare( 'issue_date <= %s', $filters['to'] );
		}
		if ( '' !== $filters['contact'] ) {
			$where[] = $wpdb->prepare( 'contact_id = %s', $filters['contact'] );
		}
		if ( '' !== $filters['search'] ) {
			$like  = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
			$match = array( $wpdb->prepare( 'number LIKE %s OR reference LIKE %s OR contact_name LIKE %s', $like, $like, $like ) );

			// An organisation can have another name in the CRM than in Xero.
			foreach ( $linked as $contact_id => $names ) {
				if ( false !== mb_stripos( implode( "\n", $names ), $filters['search'] ) ) {
					$match[] = $wpdb->prepare( 'contact_id = %s', $contact_id );
				}
			}
			$where[] = '(' . implode( ' OR ', $match ) . ')';
		}

		return implode( ' AND ', $where );
	}

	/**
	 * Number of rows and their sums. Credit notes only count in what is due, which they reduce.
	 *
	 * @param string $where Prepared condition.
	 * @return array{rows: int, net: float, tax: float, total: float, due: float}
	 */
	private static function totals( string $where ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Prepared in where().
		$row = (array) $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS row_count,
				SUM(CASE WHEN kind = 'invoice' THEN net ELSE 0 END) AS net,
				SUM(CASE WHEN kind = 'invoice' THEN tax ELSE 0 END) AS tax,
				SUM(CASE WHEN kind = 'invoice' THEN total ELSE 0 END) AS total,
				SUM(CASE WHEN kind = 'invoice' THEN due ELSE -due END) AS due
				FROM %i WHERE {$where}",
				Schema::table_name( Xero_Sync::TABLE )
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array(
			'rows'  => (int) ( $row['row_count'] ?? 0 ),
			'net'   => (float) ( $row['net'] ?? 0 ),
			'tax'   => (float) ( $row['tax'] ?? 0 ),
			'total' => (float) ( $row['total'] ?? 0 ),
			'due'   => (float) ( $row['due'] ?? 0 ),
		);
	}

	/**
	 * One page of invoices.
	 *
	 * @param string $where Prepared condition.
	 * @param string $order Columns to sort by, not from user input.
	 * @param int    $page  Page number, from 1.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( string $where, string $order, int $page ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Prepared in where(), and a fixed order.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d",
				Schema::table_name( Xero_Sync::TABLE ),
				self::PER_PAGE,
				( $page - 1 ) * self::PER_PAGE
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return Xero_Write_Offs::add_dates( $rows );
	}

	/**
	 * Number of invoices and their value for each customer, largest first.
	 *
	 * @param string $where Prepared condition.
	 * @return array<int, array{contact_id: string, name: string, invoices: string, total: string}>
	 */
	private static function by_customer( string $where ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Prepared in where().
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT contact_id, MAX(contact_name) AS name, COUNT(*) AS invoices, SUM(total) AS total
				FROM %i WHERE {$where} GROUP BY contact_id ORDER BY total DESC, name",
				Schema::table_name( Xero_Sync::TABLE )
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Customers with invoices, for the customer filter.
	 *
	 * @return array<string, string> Xero contact ID => name.
	 */
	private static function contacts(): array {
		global $wpdb;

		return array_column(
			(array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT contact_id, MAX(contact_name) AS name FROM %i WHERE currency = %s AND contact_id <> '' GROUP BY contact_id ORDER BY name",
					Schema::table_name( Xero_Sync::TABLE ),
					Xero_Summary::CURRENCY
				),
				ARRAY_A
			),
			'name',
			'contact_id'
		);
	}
}
