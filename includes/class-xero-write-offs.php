<?php
/**
 * Invoices marked as written off, so that no total counts them.
 *
 * This is only recorded in the CRM: Xero is not changed. It is kept apart from the copy
 * of Xero's figures, so updating them or reconnecting Xero does not lose it.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables.

/**
 * Writes off and restores invoices.
 */
final class Xero_Write_Offs {

	/**
	 * Table, without its prefix. Each row is an invoice that is written off.
	 */
	public const TABLE = 'xero_write_offs';

	/**
	 * Invoice statuses that count in the totals, so that can be written off.
	 */
	private const STATUSES = array( 'AUTHORISED', 'PAID' );

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'be_crm_operations', array( $this, 'add_operations' ) );
	}

	/**
	 * Register the form handlers.
	 *
	 * @param array<string, callable> $operations Operations.
	 * @return array<string, callable>
	 */
	public function add_operations( array $operations ): array {
		$operations['xero_write_off']         = array( $this, 'write_off' );
		$operations['xero_restore']           = array( $this, 'restore' );
		$operations['xero_write_off_overdue'] = array( $this, 'write_off_overdue' );

		return $operations;
	}

	/**
	 * Whether an invoice is approved, paid or not. Drafts and voided invoices never count.
	 *
	 * @param array<string, mixed> $invoice Invoice.
	 * @return bool
	 */
	public static function can_write_off( array $invoice ): bool {
		return 'credit' !== ( $invoice['kind'] ?? 'invoice' ) && in_array( $invoice['status'], self::STATUSES, true );
	}

	/**
	 * Whether an invoice is written off. One that was voided in Xero later is shown as voided instead.
	 *
	 * @param array<string, mixed> $invoice Invoice, from add_dates().
	 * @return bool
	 */
	public static function is_written_off( array $invoice ): bool {
		return '' !== ( $invoice['written_off_at'] ?? '' ) && self::can_write_off( $invoice );
	}

	/**
	 * Add when each invoice was written off, as written_off_at: '' if it was not.
	 *
	 * @param array<int, array<string, mixed>> $invoices Invoices.
	 * @return array<int, array<string, mixed>>
	 */
	public static function add_dates( array $invoices ): array {
		global $wpdb;

		if ( ! $invoices ) {
			return array();
		}

		$dates = array_column(
			(array) $wpdb->get_results( $wpdb->prepare( 'SELECT invoice_id, created_at FROM %i', Schema::table_name( self::TABLE ) ), ARRAY_A ),
			'created_at',
			'invoice_id'
		);
		foreach ( $invoices as &$invoice ) {
			$invoice['written_off_at'] = (string) ( $dates[ $invoice['id'] ] ?? '' );
		}
		unset( $invoice );

		return $invoices;
	}

	/**
	 * SQL condition on the xero_documents table that leaves out invoices written off.
	 *
	 * @return string Prepared SQL.
	 */
	public static function not_written_off(): string {
		global $wpdb;

		return $wpdb->prepare( 'id NOT IN ( SELECT invoice_id FROM %i )', Schema::table_name( self::TABLE ) );
	}

	/**
	 * SQL condition on the xero_documents table for invoices written off.
	 *
	 * @return string Prepared SQL.
	 */
	public static function written_off(): string {
		global $wpdb;

		return $wpdb->prepare( "kind = 'invoice' AND status IN ('AUTHORISED', 'PAID') AND id IN ( SELECT invoice_id FROM %i )", Schema::table_name( self::TABLE ) );
	}

	/**
	 * Write off an invoice (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function write_off(): string {
		$invoice = self::posted_invoice();
		if ( ! $invoice || ! self::can_write_off( $invoice ) ) {
			Notices::add( 'error', __( 'Sorry, that invoice cannot be written off.', 'business-equip-crm' ) );
			return self::return_url();
		}

		if ( self::save( $invoice['id'] ) ) {
			/* translators: %s: invoice number. */
			Notices::add( 'success', sprintf( __( 'Invoice %s written off. It is no longer counted in any total. Nothing was changed in Xero.', 'business-equip-crm' ), $invoice['number'] ) );
		} else {
			Notices::add( 'error', __( 'Sorry, the invoice could not be written off.', 'business-equip-crm' ) );
		}

		return self::return_url();
	}

	/**
	 * Write off the overdue invoices named in the form (nonce and capability already checked).
	 *
	 * Only those the user was asked about, and of them only those still overdue.
	 *
	 * @return string Redirect URL.
	 */
	public function write_off_overdue(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$ids      = isset( $_POST['be_crm_invoices'] ) ? explode( ',', sanitize_text_field( wp_unslash( $_POST['be_crm_invoices'] ) ) ) : array();
		$invoices = self::add_dates( array_values( array_filter( array_map( array( self::class, 'find' ), $ids ) ) ) );
		$saved    = 0;
		foreach ( $invoices as $invoice ) {
			$invoice['due_date'] = (string) $invoice['due_date'];
			if ( Xero_Accounts::is_overdue( $invoice ) && self::save( $invoice['id'] ) ) {
				++$saved;
			}
		}

		if ( $saved ) {
			/* translators: %s: number of invoices. */
			Notices::add( 'success', sprintf( _n( '%s overdue invoice written off. It is no longer counted in any total. Nothing was changed in Xero.', '%s overdue invoices written off. They are no longer counted in any total. Nothing was changed in Xero.', $saved, 'business-equip-crm' ), number_format_i18n( $saved ) ) );
		} else {
			Notices::add( 'error', __( 'No overdue invoices were written off.', 'business-equip-crm' ) );
		}

		return self::return_url();
	}

	/**
	 * Record an invoice as written off.
	 *
	 * @param string $id Invoice ID.
	 * @return bool
	 */
	private static function save( string $id ): bool {
		global $wpdb;

		return (bool) $wpdb->replace(
			Schema::table_name( self::TABLE ),
			array(
				'invoice_id' => $id,
				'created_at' => current_time( 'mysql', true ),
				'created_by' => get_current_user_id(),
			),
			array( '%s', '%s', '%d' )
		);
	}

	/**
	 * Count a written-off invoice again (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function restore(): string {
		global $wpdb;

		$invoice = self::posted_invoice();
		if ( $invoice && $wpdb->delete( Schema::table_name( self::TABLE ), array( 'invoice_id' => $invoice['id'] ), array( '%s' ) ) ) {
			/* translators: %s: invoice number. */
			Notices::add( 'success', sprintf( __( 'Invoice %s restored. It is counted in the totals again.', 'business-equip-crm' ), $invoice['number'] ) );
		}

		return self::return_url();
	}

	/**
	 * The stored invoice named in a submitted form.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function posted_invoice(): ?array {
		$id = isset( $_POST['be_crm_invoice'] ) ? sanitize_text_field( wp_unslash( $_POST['be_crm_invoice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().

		return self::find( $id );
	}

	/**
	 * A stored invoice.
	 *
	 * @param string $id Invoice ID.
	 * @return array<string, mixed>|null
	 */
	private static function find( string $id ): ?array {
		global $wpdb;

		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM %i WHERE id = %s AND kind = 'invoice'", Schema::table_name( Xero_Sync::TABLE ), $id ),
			ARRAY_A
		);
	}

	/**
	 * The page the form was on, with its filters.
	 *
	 * @return string
	 */
	private static function return_url(): string {
		$url = wp_get_referer();

		return ( $url ? $url : Router::url( Xero_Summary::VIEW ) ) . '#be-crm-xero';
	}
}
