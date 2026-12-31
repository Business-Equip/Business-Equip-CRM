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
	 * Usual order of the list.
	 */
	private const NEWEST_FIRST = 'issue_date DESC, number DESC, id';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// Before the financial summary, which has the same view.
		add_filter( 'be_crm_render_view', array( $this, 'render' ), 5, 2 );
		add_action( 'template_redirect', array( $this, 'maybe_export' ) );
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
	 * @return array<string, array{label: string, from: string, to: string}>
	 */
	public static function presets(): array {
		$today = current_datetime();
		$month = $today->modify( 'first day of this month' );
		$year  = (int) $today->format( 'Y' );

		return array(
			'all'        => array(
				'label' => __( 'All dates', 'business-equip-crm' ),
				'from'  => '',
				'to'    => '',
			),
			'this_month' => array(
				'label' => __( 'This month', 'business-equip-crm' ),
				'from'  => $month->format( 'Y-m-d' ),
				'to'    => $today->format( 'Y-m-d' ),
			),
			'last_month' => array(
				'label' => __( 'Last month', 'business-equip-crm' ),
				'from'  => $month->modify( '-1 month' )->format( 'Y-m-d' ),
				'to'    => $month->modify( '-1 day' )->format( 'Y-m-d' ),
			),
			'this_year'  => array(
				'label' => __( 'This year', 'business-equip-crm' ),
				'from'  => $year . '-01-01',
				'to'    => $today->format( 'Y-m-d' ),
			),
			'last_year'  => array(
				'label' => __( 'Last year', 'business-equip-crm' ),
				'from'  => ( $year - 1 ) . '-01-01',
				'to'    => ( $year - 1 ) . '-12-31',
			),
		);
	}

	/**
	 * Address that downloads the written off invoices as an Excel file.
	 *
	 * @param array{status?: string, from?: string, to?: string, contact?: string, search?: string} $filters Filters.
	 * @return string
	 */
	public static function export_url( array $filters ): string {
		return add_query_arg( Time_Reports::EXPORT_ARG, 'xlsx', self::url( $filters ) );
	}

	/**
	 * The filters in the current address.
	 *
	 * @return array{status: string, from: string, to: string, contact: string, search: string}
	 */
	private static function request_filters(): array {
		$status = Router::query_text( self::STATUS_ARG );

		return array(
			'status'  => array_key_exists( $status, self::statuses() ) ? $status : '',
			'from'    => (string) Time_Reports::valid_date( Router::query_text( self::FROM_ARG ) ),
			'to'      => (string) Time_Reports::valid_date( Router::query_text( self::TO_ARG ) ),
			'contact' => Router::query_text( self::CONTACT_ARG ),
			'search'  => Router::query_text( Router::SEARCH_ARG ),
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

		$filters = self::request_filters();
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
				'rows'          => self::rows( $where, 'overdue' === $filters['status'] ? 'due_date, issue_date, id' : self::NEWEST_FIRST, $page ),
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
	 * Send the written off invoices as an Excel file when asked to: a summary, then every invoice.
	 *
	 * @return void
	 */
	public function maybe_export(): void {
		if ( Xero_Summary::VIEW !== Router::current_view() || 'xlsx' !== Router::query_text( Time_Reports::EXPORT_ARG ) || 'written_off' !== Router::query_text( self::STATUS_ARG ) || ! Shortcode::is_crm_page() ) {
			return;
		}

		if ( ! Plugin::current_user_can_manage() ) {
			wp_die( esc_html__( 'Sorry, you do not have permission to do that.', 'business-equip-crm' ), '', array( 'response' => 403 ) );
		}

		$filters = self::request_filters();
		$linked  = Xero_Accounts::linked_organisations();
		$where   = self::where( $filters, $linked );
		$totals  = self::totals( $where );
		$names   = static fn( array $row, string $name ): string => implode( ', ', $linked[ $row['contact_id'] ] ?? array( $name ) );

		$file = new Xlsx();
		$file->add_sheet( __( 'Summary', 'business-equip-crm' ), array( 44, 12, 26 ), self::summary_sheet( $filters, self::by_customer( $where ), $totals, $names ) );
		$file->add_sheet(
			__( 'Invoices', 'business-equip-crm' ),
			array( 16, 36, 32, 13, 13, 13, 13, 13, 13, 13 ),
			self::invoices_sheet( self::rows( $where, self::NEWEST_FIRST, 1, PHP_INT_MAX ), $totals, $names ),
			true
		);

		if ( ! $file->download( 'written-off-invoices-' . current_time( 'Y-m-d' ) . '.xlsx' ) ) {
			wp_die( esc_html__( 'Sorry, the Excel file could not be created. The PHP zip extension may be missing on this server.', 'business-equip-crm' ), '', array( 'response' => 500 ) );
		}
		exit;
	}

	/**
	 * Rows of the summary sheet: the filters used, then the total for each organisation.
	 *
	 * @param array{status: string, from: string, to: string, contact: string, search: string}     $filters   Filters.
	 * @param array<int, array{contact_id: string, name: string, invoices: string, total: string}> $customers From by_customer().
	 * @param array{rows: int, net: float, tax: float, total: float, due: float}                   $totals    From totals().
	 * @param callable                                                                             $names     Gives the organisation's name for a row.
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	private static function summary_sheet( array $filters, array $customers, array $totals, callable $names ): array {
		$date  = static fn( string $value ): string => (string) mysql2date( 'j M Y', $value );
		$dates = __( 'All dates', 'business-equip-crm' );
		if ( '' !== $filters['from'] && '' !== $filters['to'] ) {
			/* translators: 1: first date, 2: last date. */
			$dates = sprintf( __( '%1$s to %2$s', 'business-equip-crm' ), $date( $filters['from'] ), $date( $filters['to'] ) );
		} elseif ( '' !== $filters['from'] ) {
			/* translators: %s: date. */
			$dates = sprintf( __( 'From %s', 'business-equip-crm' ), $date( $filters['from'] ) );
		} elseif ( '' !== $filters['to'] ) {
			/* translators: %s: date. */
			$dates = sprintf( __( 'Up to %s', 'business-equip-crm' ), $date( $filters['to'] ) );
		}

		$rows = array(
			array( Xlsx::text( __( 'Written off invoices', 'business-equip-crm' ), 'title' ) ),
			/* translators: %s: range of dates. */
			array( Xlsx::text( sprintf( __( 'Invoice dates: %s', 'business-equip-crm' ), $dates ) ) ),
		);
		if ( '' !== $filters['search'] ) {
			/* translators: %s: text searched for. */
			$rows[] = array( Xlsx::text( sprintf( __( 'Search: %s', 'business-equip-crm' ), $filters['search'] ) ) );
		}
		$updated_at = Xero_Sync::state()['synced_at'];
		if ( $updated_at ) {
			/* translators: %s: date and time. */
			$rows[] = array( Xlsx::text( sprintf( __( 'Figures from Xero on %s', 'business-equip-crm' ), wp_date( 'j M Y H:i', $updated_at ) ) ) );
		}
		$rows[] = array();
		$rows[] = array(
			Xlsx::text( __( 'Organisation', 'business-equip-crm' ), 'heading' ),
			Xlsx::text( __( 'Invoices', 'business-equip-crm' ), 'heading_right' ),
			Xlsx::text( __( 'Written off, including VAT', 'business-equip-crm' ), 'heading_right' ),
		);

		$first = count( $rows ) + 1;
		foreach ( $customers as $customer ) {
			$rows[] = array(
				Xlsx::text( $names( $customer, $customer['name'] ) ),
				Xlsx::number( (int) $customer['invoices'] ),
				Xlsx::money( (float) $customer['total'] ),
			);
		}
		$last = count( $rows );
		$sum  = static fn( string $column ): string => $last < $first ? '' : "SUM({$column}{$first}:{$column}{$last})";

		$rows[] = array(
			Xlsx::text( __( 'Total', 'business-equip-crm' ), 'total' ),
			Xlsx::number( $totals['rows'], 'total_number', $sum( 'B' ) ),
			Xlsx::money( $totals['total'], 'total_money', $sum( 'C' ) ),
		);

		return $rows;
	}

	/**
	 * Rows of the invoices sheet. The total follows the filters set in Excel.
	 *
	 * @param array<int, array<string, mixed>>                                   $invoices From rows().
	 * @param array{rows: int, net: float, tax: float, total: float, due: float} $totals   From totals().
	 * @param callable                                                           $names    Gives the organisation's name for a row.
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	private static function invoices_sheet( array $invoices, array $totals, callable $names ): array {
		$rows = array(
			array(
				Xlsx::text( __( 'Invoice', 'business-equip-crm' ), 'heading' ),
				Xlsx::text( __( 'Organisation', 'business-equip-crm' ), 'heading' ),
				Xlsx::text( __( 'Reference', 'business-equip-crm' ), 'heading' ),
				Xlsx::text( __( 'Date', 'business-equip-crm' ), 'heading_right' ),
				Xlsx::text( __( 'Due date', 'business-equip-crm' ), 'heading_right' ),
				Xlsx::text( __( 'Written off', 'business-equip-crm' ), 'heading_right' ),
				Xlsx::text( __( 'Excl. VAT', 'business-equip-crm' ), 'heading_right' ),
				Xlsx::text( __( 'VAT', 'business-equip-crm' ), 'heading_right' ),
				Xlsx::text( __( 'Total', 'business-equip-crm' ), 'heading_right' ),
				Xlsx::text( __( 'Outstanding', 'business-equip-crm' ), 'heading_right' ),
			),
		);
		foreach ( $invoices as $invoice ) {
			$rows[] = array(
				Xlsx::text( '' !== $invoice['number'] ? $invoice['number'] : __( 'No number', 'business-equip-crm' ) ),
				Xlsx::text( $names( $invoice, $invoice['contact_name'] ) ),
				Xlsx::text( $invoice['reference'] ),
				Xlsx::date( (string) $invoice['issue_date'] ),
				Xlsx::date( (string) $invoice['due_date'] ),
				Xlsx::date( get_date_from_gmt( $invoice['written_off_at'], 'Y-m-d' ) ),
				Xlsx::money( (float) $invoice['net'] ),
				Xlsx::money( (float) $invoice['tax'] ),
				Xlsx::money( (float) $invoice['total'] ),
				Xlsx::money( (float) $invoice['due'] ),
			);
		}
		$last = count( $rows );
		$sum  = static fn( string $column ): string => $last < 2 ? '' : "SUBTOTAL(9,{$column}2:{$column}{$last})";

		$rows[] = array(
			Xlsx::text( __( 'Total', 'business-equip-crm' ), 'total' ),
			Xlsx::text( '', 'total' ),
			Xlsx::text( '', 'total' ),
			Xlsx::text( '', 'total' ),
			Xlsx::text( '', 'total' ),
			Xlsx::text( '', 'total' ),
			Xlsx::money( $totals['net'], 'total_money', $sum( 'G' ) ),
			Xlsx::money( $totals['tax'], 'total_money', $sum( 'H' ) ),
			Xlsx::money( $totals['total'], 'total_money', $sum( 'I' ) ),
			Xlsx::money( $totals['due'], 'total_money', $sum( 'J' ) ),
		);

		return $rows;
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
	 * @param int    $limit Invoices on a page.
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( string $where, string $order, int $page, int $limit = self::PER_PAGE ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Prepared in where(), and a fixed order.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d",
				Schema::table_name( Xero_Sync::TABLE ),
				$limit,
				( $page - 1 ) * $limit
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return Xero_Write_Offs::add_dates( $rows );
	}

	/**
	 * Customers in order of what they were invoiced, excluding VAT.
	 *
	 * It uses the condition of the list, so each amount matches the invoices the list shows for the customer.
	 *
	 * @param string $from First invoice date, or '' for no limit.
	 * @param string $to   Last invoice date, or '' for no limit.
	 * @return array<int, array{contact_id: string, name: string, invoices: string, net: string, total: string}>
	 */
	public static function most_invoiced( string $from, string $to ): array {
		$filters = array(
			'status'  => '',
			'from'    => $from,
			'to'      => $to,
			'contact' => '',
			'search'  => '',
		);

		return self::by_customer( self::where( $filters, array() ), 'net' );
	}

	/**
	 * Number of invoices and their value for each customer, largest first.
	 *
	 * @param string $where Prepared condition.
	 * @param string $order Amount to sort by, net or total, not from user input.
	 * @return array<int, array{contact_id: string, name: string, invoices: string, net: string, total: string}>
	 */
	private static function by_customer( string $where, string $order = 'total' ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Prepared in where(), and a fixed order.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT contact_id, MAX(contact_name) AS name, COUNT(*) AS invoices, SUM(net) AS net, SUM(total) AS total
				FROM %i WHERE {$where} GROUP BY contact_id ORDER BY {$order} DESC, name, contact_id",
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
