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
		$operations['xero_write_off'] = array( $this, 'write_off' );
		$operations['xero_restore']   = array( $this, 'restore' );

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
		global $wpdb;

		$invoice = self::posted_invoice();
		if ( ! $invoice || ! self::can_write_off( $invoice ) ) {
			Notices::add( 'error', __( 'Sorry, that invoice cannot be written off.', 'business-equip-crm' ) );
			return self::return_url();
		}

		$saved = $wpdb->replace(
			Schema::table_name( self::TABLE ),
			array(
				'invoice_id' => $invoice['id'],
				'created_at' => current_time( 'mysql', true ),
				'created_by' => get_current_user_id(),
			),
			array( '%s', '%s', '%d' )
		);
		if ( $saved ) {
			/* translators: %s: invoice number. */
			Notices::add( 'success', sprintf( __( 'Invoice %s written off. It is no longer counted in any total. Nothing was changed in Xero.', 'business-equip-crm' ), $invoice['number'] ) );
		} else {
			Notices::add( 'error', __( 'Sorry, the invoice could not be written off.', 'business-equip-crm' ) );
		}

		return self::return_url();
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
		global $wpdb;

		$id = isset( $_POST['be_crm_invoice'] ) ? sanitize_text_field( wp_unslash( $_POST['be_crm_invoice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().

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
