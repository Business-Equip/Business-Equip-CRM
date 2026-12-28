<?php
/**
 * Financial summary on the dashboard, from the stored Xero figures.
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
	 * Number of customers listed with overdue invoices.
	 */
	public const MOST_OVERDUE = 10;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'be_crm_dashboard', array( $this, 'show' ) );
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
		return Router::url() . '#be-crm-xero-summary';
	}

	/**
	 * Show the summary while a Xero organisation is connected.
	 *
	 * @return void
	 */
	public function show(): void {
		if ( '' === Xero_Client::settings()['tenant_id'] ) {
			return;
		}

		$state = Xero_Sync::state();
		$today = current_datetime();
		$month = $today->modify( 'first day of this month' );
		View::output(
			'xero-summary',
			array(
				'updated_at' => $state['synced_at'],
				'error'      => $state['error'],
				'this_month' => $month->format( 'Y-m-d' ),
				'last_month' => $month->modify( '-1 month' )->format( 'Y-m-d' ),
				'totals'     => $state['synced_at'] ? self::totals( $month, $today ) : array(),
				'overdue'    => $state['synced_at'] ? self::most_overdue( $today ) : array(),
			)
		);
	}

	/**
	 * Amounts by currency, the most used currency first.
	 *
	 * Invoices count by their date, when approved, paid or not, and before any credit notes.
	 *
	 * @param \DateTimeImmutable $month First day of this month.
	 * @param \DateTimeImmutable $today Today.
	 * @return array<string, array{this_net: float, this_tax: float, last_net: float, last_tax: float, due: float, credit: float, overdue: float, balance: float}> Always has at least one currency.
	 */
	private static function totals( \DateTimeImmutable $month, \DateTimeImmutable $today ): array {
		global $wpdb;

		$this_from = $month->format( 'Y-m-d' );
		$last_from = $month->modify( '-1 month' )->format( 'Y-m-d' );
		$to        = $today->format( 'Y-m-d' );

		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT currency,
				SUM(CASE WHEN kind = 'invoice' AND issue_date BETWEEN %s AND %s THEN net ELSE 0 END) AS this_net,
				SUM(CASE WHEN kind = 'invoice' AND issue_date BETWEEN %s AND %s THEN tax ELSE 0 END) AS this_tax,
				SUM(CASE WHEN kind = 'invoice' AND issue_date >= %s AND issue_date < %s THEN net ELSE 0 END) AS last_net,
				SUM(CASE WHEN kind = 'invoice' AND issue_date >= %s AND issue_date < %s THEN tax ELSE 0 END) AS last_tax,
				SUM(CASE WHEN kind = 'invoice' AND status = 'AUTHORISED' THEN due ELSE 0 END) AS due,
				SUM(CASE WHEN kind = 'credit' THEN due ELSE 0 END) AS credit,
				SUM(CASE WHEN kind = 'invoice' AND status = 'AUTHORISED' AND due_date < %s THEN due ELSE 0 END) AS overdue
				FROM %i WHERE status IN ('AUTHORISED', 'PAID') GROUP BY currency ORDER BY COUNT(*) DESC, currency",
				$this_from,
				$to,
				$this_from,
				$to,
				$last_from,
				$this_from,
				$last_from,
				$this_from,
				$to,
				Schema::table_name( Xero_Sync::TABLE )
			),
			ARRAY_A
		);

		$totals = array();
		foreach ( $rows as $row ) {
			$currency = (string) $row['currency'];
			unset( $row['currency'] );
			$totals[ $currency ]            = array_map( 'floatval', $row );
			$totals[ $currency ]['balance'] = round( $totals[ $currency ]['due'] - $totals[ $currency ]['credit'], 2 );
		}

		// Leave out a currency that was only used in the past.
		$totals = array_filter( $totals, 'array_filter' );

		return $totals ? $totals : array( 'GBP' => array_fill_keys( array( 'this_net', 'this_tax', 'last_net', 'last_tax', 'due', 'credit', 'overdue', 'balance' ), 0.0 ) );
	}

	/**
	 * Customers with the largest overdue amounts, and the organisations in the CRM linked to them.
	 *
	 * @param \DateTimeImmutable $today Today.
	 * @return array<int, array{contact_id: string, name: string, currency: string, overdue: float, invoices: int, oldest: string, organisations: array<int, string>}>
	 */
	private static function most_overdue( \DateTimeImmutable $today ): array {
		global $wpdb;

		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT contact_id, MAX(contact_name) AS name, currency, SUM(due) AS overdue, COUNT(*) AS invoices, MIN(due_date) AS oldest
				FROM %i WHERE kind = 'invoice' AND status = 'AUTHORISED' AND due > 0 AND due_date < %s
				GROUP BY contact_id, currency ORDER BY overdue DESC, oldest LIMIT %d",
				Schema::table_name( Xero_Sync::TABLE ),
				$today->format( 'Y-m-d' ),
				self::MOST_OVERDUE
			),
			ARRAY_A
		);

		$tenant_id = Xero_Client::settings()['tenant_id'];
		foreach ( $rows as &$row ) {
			$row['overdue']       = (float) $row['overdue'];
			$row['invoices']      = (int) $row['invoices'];
			$row['organisations'] = '' === $row['contact_id'] ? array() : array_column(
				(array) $wpdb->get_results(
					$wpdb->prepare(
						'SELECT id, name FROM %i WHERE xero_contact_id = %s AND xero_tenant_id = %s ORDER BY name',
						Schema::table_name( 'organisations' ),
						$row['contact_id'],
						$tenant_id
					),
					ARRAY_A
				),
				'name',
				'id'
			);
		}
		unset( $row );

		return $rows;
	}
}
