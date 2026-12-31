<?php
/**
 * Financial summary page, from the stored Xero figures.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables.

/**
 * Shows invoiced amounts, VAT, what is owed and who owes the most. Covers every customer in Xero, linked or not.
 */
final class Xero_Summary {

	/**
	 * View key.
	 */
	public const VIEW = 'finance';

	/**
	 * Number of customers listed with overdue invoices, and how many more each press of the button adds.
	 */
	public const MOST_OVERDUE = 10;

	/**
	 * Query argument with the number of customers to list.
	 */
	private const SHOW_ARG = 'be_overdue';

	/**
	 * Number of customers listed by what they were invoiced, and how many more each press of the button adds.
	 */
	public const MOST_INVOICED = 10;

	/**
	 * Query arguments of that list: the period, and the number of customers.
	 */
	public const PERIOD_ARG         = 'be_period';
	private const INVOICED_SHOW_ARG = 'be_invoiced';

	/**
	 * Period between the dates entered. The others are the keys of Xero_Invoices::presets().
	 */
	public const CUSTOM = 'custom';

	/**
	 * The only currency shown.
	 */
	public const CURRENCY = 'GBP';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'be_crm_render_view', array( $this, 'render' ), 10, 2 );
		add_filter( 'be_crm_operations', array( $this, 'add_operations' ) );
	}

	/**
	 * Handle the Refresh button.
	 *
	 * @param array<string, callable> $operations Operations.
	 * @return array<string, callable>
	 */
	public function add_operations( array $operations ): array {
		$operations['xero_sync'] = array( $this, 'refresh' );

		return $operations;
	}

	/**
	 * Update every customer's figures now (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function refresh(): string {
		$result = Xero_Sync::update();
		if ( ! is_wp_error( $result ) ) {
			Notices::add( 'success', __( 'Figures updated from Xero.', 'business-equip-crm' ) );
		} elseif ( 'be_crm_xero_busy' === $result->get_error_code() ) {
			Notices::add( 'info', $result->get_error_message() );
		}

		// Any other error is shown with the figures.
		return Router::url( self::VIEW );
	}

	/**
	 * Render the page. It is only in the menu while a Xero organisation is connected.
	 *
	 * @param string|null $output Output so far.
	 * @param string      $view   Current view.
	 * @return string|null
	 */
	public function render( $output, string $view ) {
		if ( self::VIEW !== $view || is_string( $output ) ) {
			return $output;
		}

		$state = Xero_Sync::state();
		$today = current_datetime();
		$month = $today->modify( 'first day of this month' );
		$limit = self::limit( self::SHOW_ARG, self::MOST_OVERDUE );
		$shown = self::limit( self::INVOICED_SHOW_ARG, self::MOST_INVOICED );
		$dates = self::period();

		// Changing one list leaves the other as it is.
		$overdue_args  = $limit > self::MOST_OVERDUE ? array( self::SHOW_ARG => $limit ) : array();
		$invoiced_args = self::period_args( $dates ) + ( $shown > self::MOST_INVOICED ? array( self::INVOICED_SHOW_ARG => $shown ) : array() );
		$invoiced      = $state['synced_at'] ? Xero_Invoices::most_invoiced( $dates['from'], $dates['to'] ) : array();

		// One more than is shown tells whether there are more.
		$overdue = $state['synced_at'] ? self::most_overdue( $today, $limit + 1 ) : array();
		return View::render(
			'xero-summary',
			array(
				'updated_at'  => $state['synced_at'],
				'error'       => $state['error'],
				'this_month'  => array(
					'from' => $month->format( 'Y-m-d' ),
					'to'   => $today->format( 'Y-m-d' ),
				),
				'last_month'  => array(
					'from' => $month->modify( '-1 month' )->format( 'Y-m-d' ),
					'to'   => $month->modify( '-1 day' )->format( 'Y-m-d' ),
				),
				'totals'      => $state['synced_at'] ? self::totals( $month, $today ) : array(),
				'written_off' => $state['synced_at'] ? self::written_off() : array(),
				'overdue'     => array_slice( $overdue, 0, $limit ),
				'more_url'    => count( $overdue ) > $limit
					? Router::url( self::VIEW, 0, array( self::SHOW_ARG => $limit + self::MOST_OVERDUE ) + $invoiced_args ) . '#be-crm-overdue-' . ( $limit + 1 )
					: '',
				'invoiced'    => array(
					'period'        => $dates,
					'periods'       => self::period_urls( $overdue_args ),
					'form_args'     => array( self::PERIOD_ARG => self::CUSTOM ) + $overdue_args,
					'rows'          => array_slice( $invoiced, 0, $shown ),
					'customers'     => count( $invoiced ),
					'net'           => array_sum( array_map( 'floatval', array_column( $invoiced, 'net' ) ) ),
					'organisations' => Xero_Accounts::linked_organisations(),
					'more_url'      => count( $invoiced ) > $shown
						? Router::url( self::VIEW, 0, array( self::INVOICED_SHOW_ARG => $shown + self::MOST_INVOICED ) + $invoiced_args + $overdue_args ) . '#be-crm-invoiced-' . ( $shown + 1 )
						: '',
				),
			)
		);
	}

	/**
	 * Number of customers to list, from the address.
	 *
	 * @param string $arg   Query argument.
	 * @param int    $least Fewest to list.
	 * @return int
	 */
	private static function limit( string $arg, int $least ): int {
		return max( $least, min( 1000, absint( Router::query_text( $arg ) ) ) );
	}

	/**
	 * The period chosen for the customers invoiced the most: all dates unless the address has another.
	 *
	 * @return array{key: string, from: string, to: string}
	 */
	private static function period(): array {
		$presets = Xero_Invoices::presets();
		$key     = Router::query_text( self::PERIOD_ARG );
		$from    = '';
		$to      = '';
		if ( self::CUSTOM === $key ) {
			$from = (string) Time_Reports::valid_date( Router::query_text( Xero_Invoices::FROM_ARG ) );
			$to   = (string) Time_Reports::valid_date( Router::query_text( Xero_Invoices::TO_ARG ) );
			if ( '' !== $from && '' !== $to && $from > $to ) {
				[ $from, $to ] = array( $to, $from );
			}
		} elseif ( isset( $presets[ $key ] ) ) {
			$from = $presets[ $key ]['from'];
			$to   = $presets[ $key ]['to'];
		}

		return array(
			'key'  => '' === $from && '' === $to ? 'all' : $key,
			'from' => $from,
			'to'   => $to,
		);
	}

	/**
	 * Query arguments for a period.
	 *
	 * @param array{key: string, from: string, to: string} $period From period().
	 * @return array<string, string>
	 */
	private static function period_args( array $period ): array {
		if ( 'all' === $period['key'] ) {
			return array();
		}

		$args = array( self::PERIOD_ARG => $period['key'] );
		if ( self::CUSTOM === $period['key'] ) {
			$args[ Xero_Invoices::FROM_ARG ] = $period['from'];
			$args[ Xero_Invoices::TO_ARG ]   = $period['to'];
		}

		return $args;
	}

	/**
	 * Buttons for the periods.
	 *
	 * @param array<string, int> $args Other query arguments to keep.
	 * @return array<string, array{label: string, url: string}>
	 */
	private static function period_urls( array $args ): array {
		$labels = array(
			'this_month' => __( 'This month', 'business-equip-crm' ),
			'last_month' => __( 'Last month', 'business-equip-crm' ),
			'this_year'  => __( 'Current year', 'business-equip-crm' ),
			'last_year'  => __( 'Last year', 'business-equip-crm' ),
			'all'        => __( 'All', 'business-equip-crm' ),
		);

		$periods = array();
		foreach ( $labels as $key => $label ) {
			$periods[ $key ] = array(
				'label' => $label,
				'url'   => Router::url( self::VIEW, 0, array( self::PERIOD_ARG => $key ) + $args ) . '#be-crm-invoiced',
			);
		}

		return $periods;
	}

	/**
	 * Amounts in pounds.
	 *
	 * Invoices count by their date, when approved, paid or not, and before any credit notes. Those written off do not count.
	 * What is still due on a month's invoices excludes VAT too: a part payment pays the same share of the VAT.
	 *
	 * @param \DateTimeImmutable $month First day of this month.
	 * @param \DateTimeImmutable $today Today.
	 * @return array{this_net: float, this_tax: float, this_due: float, this_paid: float, last_net: float, last_tax: float, last_due: float, last_paid: float, due: float, credit: float, overdue: float, balance: float}
	 */
	private static function totals( \DateTimeImmutable $month, \DateTimeImmutable $today ): array {
		global $wpdb;

		$counted = Xero_Write_Offs::not_written_off();

		$this_from = $month->format( 'Y-m-d' );
		$last_from = $month->modify( '-1 month' )->format( 'Y-m-d' );
		$to        = $today->format( 'Y-m-d' );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Prepared in not_written_off().
		$row = (array) $wpdb->get_row(
			$wpdb->prepare(
				"SELECT SUM(CASE WHEN kind = 'invoice' AND issue_date BETWEEN %s AND %s THEN net ELSE 0 END) AS this_net,
				SUM(CASE WHEN kind = 'invoice' AND issue_date BETWEEN %s AND %s THEN tax ELSE 0 END) AS this_tax,
				SUM(CASE WHEN kind = 'invoice' AND issue_date >= %s AND issue_date < %s THEN net ELSE 0 END) AS last_net,
				SUM(CASE WHEN kind = 'invoice' AND issue_date >= %s AND issue_date < %s THEN tax ELSE 0 END) AS last_tax,
				SUM(CASE WHEN kind = 'invoice' AND issue_date BETWEEN %s AND %s AND total <> 0 THEN due * net / total ELSE 0 END) AS this_due,
				SUM(CASE WHEN kind = 'invoice' AND issue_date >= %s AND issue_date < %s AND total <> 0 THEN due * net / total ELSE 0 END) AS last_due,
				SUM(CASE WHEN kind = 'invoice' AND status = 'AUTHORISED' THEN due ELSE 0 END) AS due,
				SUM(CASE WHEN kind = 'credit' THEN due ELSE 0 END) AS credit,
				SUM(CASE WHEN kind = 'invoice' AND status = 'AUTHORISED' AND due_date < %s THEN due ELSE 0 END) AS overdue
				FROM %i WHERE status IN ('AUTHORISED', 'PAID') AND currency = %s AND {$counted}",
				$this_from,
				$to,
				$this_from,
				$to,
				$last_from,
				$this_from,
				$last_from,
				$this_from,
				$this_from,
				$to,
				$last_from,
				$this_from,
				$to,
				Schema::table_name( Xero_Sync::TABLE ),
				self::CURRENCY
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		// Every sum is null when there are no invoices.
		$totals            = array_map( 'floatval', $row );
		$totals['balance'] = round( $totals['due'] - $totals['credit'], 2 );
		foreach ( array( 'this', 'last' ) as $period ) {
			// Rounded first, so that what is paid and what is due add up to what was invoiced.
			$totals[ $period . '_due' ]  = round( $totals[ $period . '_due' ], 2 );
			$totals[ $period . '_paid' ] = round( $totals[ $period . '_net' ] - $totals[ $period . '_due' ], 2 );
		}

		return $totals;
	}

	/**
	 * Number of invoices written off, and their value including VAT.
	 *
	 * @return array{invoices: int, total: float}
	 */
	private static function written_off(): array {
		global $wpdb;

		$where = Xero_Write_Offs::written_off();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Prepared in written_off().
		$row = (array) $wpdb->get_row(
			$wpdb->prepare( "SELECT COUNT(*) AS invoices, SUM(total) AS total FROM %i WHERE {$where} AND currency = %s", Schema::table_name( Xero_Sync::TABLE ), self::CURRENCY ),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array(
			'invoices' => (int) ( $row['invoices'] ?? 0 ),
			'total'    => (float) ( $row['total'] ?? 0 ),
		);
	}

	/**
	 * Customers with the largest overdue amounts, and the organisations in the CRM linked to them.
	 *
	 * @param \DateTimeImmutable $today Today.
	 * @param int                $limit Most customers to return.
	 * @return array<int, array{contact_id: string, name: string, overdue: float, invoices: int, oldest: string, organisations: array<int, string>}>
	 */
	private static function most_overdue( \DateTimeImmutable $today, int $limit ): array {
		global $wpdb;

		$counted = Xero_Write_Offs::not_written_off();

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Prepared in not_written_off().
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT contact_id, MAX(contact_name) AS name, SUM(due) AS overdue, COUNT(*) AS invoices, MIN(due_date) AS oldest
				FROM %i WHERE kind = 'invoice' AND status = 'AUTHORISED' AND due > 0 AND due_date < %s AND currency = %s AND {$counted}
				GROUP BY contact_id ORDER BY overdue DESC, oldest, contact_id LIMIT %d",
				Schema::table_name( Xero_Sync::TABLE ),
				$today->format( 'Y-m-d' ),
				self::CURRENCY,
				$limit
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$linked = Xero_Accounts::linked_organisations();
		foreach ( $rows as &$row ) {
			$row['overdue']       = (float) $row['overdue'];
			$row['invoices']      = (int) $row['invoices'];
			$row['organisations'] = $linked[ $row['contact_id'] ] ?? array();
		}
		unset( $row );

		return $rows;
	}
}
