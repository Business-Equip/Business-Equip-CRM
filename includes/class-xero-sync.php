<?php
/**
 * Keeps a copy of Xero's sales invoices and unused credit notes in the database.
 *
 * Once a day every customer is updated together, reading only what has changed since
 * the last time. A single customer can be updated at any time with Refresh. Nothing
 * is ever sent back to Xero.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.

/**
 * Reads from Xero into the xero_documents table, and reads that table.
 */
final class Xero_Sync {

	/**
	 * Table, without its prefix. Each row is an invoice or a credit note.
	 */
	public const TABLE = 'xero_documents';

	/**
	 * Scheduled event that updates the figures.
	 */
	public const HOOK = 'be_crm_xero_sync';

	/**
	 * Option holding when the figures were updated and any error.
	 */
	public const STATE_OPTION = 'be_crm_xero_sync';

	/**
	 * Option holding when single customers were refreshed since the last full update.
	 */
	private const CONTACTS_OPTION = 'be_crm_xero_contacts';

	/**
	 * Option that is present while an update runs.
	 */
	private const LOCK_OPTION = 'be_crm_xero_lock';

	/**
	 * Hour of the day, in the site's time zone, of the daily update.
	 */
	private const HOUR = 5;

	/**
	 * Everything is read again this often, not only changes, so that nothing missed stays missed.
	 */
	private const FULL_EVERY = WEEK_IN_SECONDS;

	/**
	 * Changes are read from a little before the last update, in case clocks differ.
	 */
	private const OVERLAP = 10 * MINUTE_IN_SECONDS;

	/**
	 * Invoice statuses kept. Deleted drafts are not.
	 */
	private const STATUSES = array( 'DRAFT', 'SUBMITTED', 'AUTHORISED', 'PAID', 'VOIDED' );

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( self::HOOK, array( $this, 'run' ) );
		add_action( 'init', array( $this, 'schedule' ), 20 );
	}

	/**
	 * Make sure the daily update is scheduled while Xero is connected, and the first one runs soon.
	 *
	 * @return void
	 */
	public function schedule(): void {
		$next = wp_next_scheduled( self::HOOK );
		if ( ! Xero_Client::is_connected() ) {
			if ( $next ) {
				self::unschedule();
			}
			return;
		}

		if ( ! $next ) {
			$time = current_datetime()->setTime( self::HOUR, 0 );
			if ( $time->getTimestamp() <= time() ) {
				$time = $time->modify( '+1 day' );
			}
			wp_schedule_event( $time->getTimestamp(), 'daily', self::HOOK );
		}

		$state = self::state();
		if ( ! $state['synced_at'] && ! $state['failed_at'] && ! wp_next_scheduled( self::HOOK, array( 'first' ) ) ) {
			wp_schedule_single_event( time(), self::HOOK, array( 'first' ) );
		}
	}

	/**
	 * Remove every scheduled update.
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		wp_unschedule_hook( self::HOOK );
	}

	/**
	 * Run a scheduled update, and try again in an hour if Xero could not be read.
	 *
	 * @return void
	 */
	public function run(): void {
		$result = self::update();

		if ( is_wp_error( $result )
			&& ! in_array( $result->get_error_code(), array( 'be_crm_xero_not_connected', 'be_crm_xero_denied', 'be_crm_xero_client', 'be_crm_xero_busy' ), true )
			&& ! wp_next_scheduled( self::HOOK, array( 'retry' ) )
		) {
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, self::HOOK, array( 'retry' ) );
		}
	}

	/**
	 * When the figures were last updated, for the Xero organisation connected now.
	 *
	 * @return array{tenant_id: string, synced_at: int, full_at: int, failed_at: int, error: string}
	 */
	public static function state(): array {
		$empty = array(
			'tenant_id' => Xero_Client::settings()['tenant_id'],
			'synced_at' => 0,
			'full_at'   => 0,
			'failed_at' => 0,
			'error'     => '',
		);
		$state = get_option( self::STATE_OPTION );

		return is_array( $state ) && ( $state['tenant_id'] ?? '' ) === $empty['tenant_id'] ? array_merge( $empty, $state ) : $empty;
	}

	/**
	 * Delete the stored figures.
	 *
	 * @return void
	 */
	public static function clear(): void {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', Schema::table_name( self::TABLE ) ) );
		delete_option( self::STATE_OPTION );
		delete_option( self::CONTACTS_OPTION );
	}

	/**
	 * A Xero organisation was connected: drop another one's figures, and update soon if the last time failed.
	 *
	 * @return void
	 */
	public static function connected(): void {
		$state  = self::state();
		$stored = get_option( self::STATE_OPTION );
		if ( ! is_array( $stored ) || ( $stored['tenant_id'] ?? '' ) !== $state['tenant_id'] ) {
			self::clear();
			return;
		}

		if ( $state['failed_at'] ) {
			$state['failed_at'] = 0;
			$state['error']     = '';
			update_option( self::STATE_OPTION, $state, false );
			wp_schedule_single_event( time(), self::HOOK, array( 'retry' ) );
		}
	}

	/**
	 * Update the figures of every customer.
	 *
	 * @return true|\WP_Error
	 */
	public static function update() {
		if ( ! Xero_Client::is_connected() ) {
			return new \WP_Error( 'be_crm_xero_not_connected', __( 'The connection to Xero has ended. Please reconnect it under Settings.', 'business-equip-crm' ) );
		}
		if ( ! self::lock() ) {
			return new \WP_Error( 'be_crm_xero_busy', __( 'The figures from Xero are being updated now. Please look again in a minute.', 'business-equip-crm' ) );
		}

		$state   = self::state();
		$started = time();
		$is_full = $state['full_at'] <= $started - self::FULL_EVERY;
		$since   = $is_full ? 0 : $state['synced_at'] - self::OVERLAP;
		$result  = self::read( '', $since );

		if ( is_wp_error( $result ) ) {
			$state['failed_at'] = time();
			$state['error']     = $result->get_error_message();
		} else {
			$state['synced_at'] = $started;
			$state['full_at']   = $is_full && $result ? $started : $state['full_at'];
			$state['failed_at'] = 0;
			$state['error']     = '';

			// Later than these, so they are no longer needed.
			update_option( self::CONTACTS_OPTION, array_filter( self::refreshed(), static fn( int $time ): bool => $time > $started ), false );
		}

		// Do not bring back the figures of a connection that was changed meanwhile.
		if ( Xero_Client::settings()['tenant_id'] === $state['tenant_id'] ) {
			update_option( self::STATE_OPTION, $state, false );
		} else {
			self::clear();
		}
		delete_option( self::LOCK_OPTION );

		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Update the figures of one customer.
	 *
	 * @param string $contact_id Xero contact ID.
	 * @return true|\WP_Error
	 */
	public static function update_contact( string $contact_id ) {
		$started = time();
		$result  = self::read( $contact_id, 0 );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		update_option( self::CONTACTS_OPTION, array( $contact_id => $started ) + self::refreshed(), false );

		return true;
	}

	/**
	 * When a customer's figures were last updated.
	 *
	 * @param string $contact_id Xero contact ID.
	 * @return int Timestamp, or 0 if they never were.
	 */
	public static function updated_at( string $contact_id ): int {
		return max( self::state()['synced_at'], self::refreshed()[ $contact_id ] ?? 0 );
	}

	/**
	 * When single customers were refreshed.
	 *
	 * @return array<string, int> Xero contact ID => timestamp.
	 */
	private static function refreshed(): array {
		return array_map( 'intval', (array) get_option( self::CONTACTS_OPTION, array() ) );
	}

	/**
	 * Read invoices and credit notes from Xero into the database.
	 *
	 * @param string $contact_id Only this customer, or '' for all.
	 * @param int    $since      Only what changed since this time, or 0 for everything.
	 * @return bool|\WP_Error Whether everything was seen, so rows no longer in Xero could be removed.
	 */
	private static function read( string $contact_id, int $since ) {
		$invoice_query = array(
			// Deleted drafts are only of interest as changes, to remove them here.
			'Statuses' => implode( ',', $since ? array_merge( self::STATUSES, array( 'DELETED' ) ) : self::STATUSES ),
			'where'    => 'Type=="ACCREC"',
		);
		$credit_where  = 'Type=="ACCRECCREDIT"' . ( $since ? '' : ' AND Status=="AUTHORISED"' );
		if ( '' !== $contact_id ) {
			$invoice_query['ContactIDs'] = $contact_id;
			$credit_where               .= ' AND Contact.ContactID==guid("' . $contact_id . '")';
		}

		$complete = true;
		foreach (
			array(
				'invoice' => array( 'Invoices', $invoice_query ),
				'credit'  => array( 'CreditNotes', array( 'where' => $credit_where ) ),
			) as $kind => [ $name, $query ]
		) {
			$seen    = array();
			$on_page = static function ( array $rows ) use ( $kind, &$seen ): void {
				foreach ( $rows as $row ) {
					$id = self::save( $kind, $row );
					if ( '' !== $id ) {
						$seen[ $id ] = true;
					}
				}
			};

			$count = Xero_Client::get_pages( $name, $query + array( 'order' => 'Date DESC' ), $on_page, $since );
			if ( is_wp_error( $count ) ) {
				return $count;
			}
			if ( $since ) {
				continue;
			}

			// Records can move between pages while they are read. The other way round picks up any that were missed.
			$found = count( $seen );
			if ( $found < $count ) {
				$count = Xero_Client::get_pages( $name, $query + array( 'order' => 'Date ASC' ), $on_page );
				if ( is_wp_error( $count ) ) {
					return $count;
				}
				if ( count( $seen ) > $found && count( $seen ) < $count ) {
					$complete = false;
					continue;
				}
			}
			self::remove_missing( $kind, $contact_id, $seen );
		}

		return $complete;
	}

	/**
	 * Store an invoice or credit note, or remove it when it no longer matters.
	 *
	 * @param string               $kind 'invoice' or 'credit'.
	 * @param array<string, mixed> $row  Record from Xero.
	 * @return string Its ID, or '' if it has none.
	 */
	private static function save( string $kind, array $row ): string {
		global $wpdb;

		$is_credit = 'credit' === $kind;
		$id        = strtolower( (string) ( $row[ $is_credit ? 'CreditNoteID' : 'InvoiceID' ] ?? '' ) );
		if ( ! wp_is_uuid( $id ) ) {
			return '';
		}

		$table  = Schema::table_name( self::TABLE );
		$status = sanitize_text_field( (string) ( $row['Status'] ?? '' ) );
		$due    = (float) ( $row[ $is_credit ? 'RemainingCredit' : 'AmountDue' ] ?? 0 );
		$keep   = $is_credit ? 'AUTHORISED' === $status && $due > 0 : in_array( $status, self::STATUSES, true );
		if ( ! $keep ) {
			$wpdb->delete( $table, array( 'id' => $id ), array( '%s' ) );
			return $id;
		}

		$date     = self::read_date( $row, 'Date' );
		$due_date = self::read_date( $row, 'DueDate' );
		$total    = (float) ( $row['Total'] ?? 0 );
		$tax      = (float) ( $row['TotalTax'] ?? 0 );
		$wpdb->replace(
			$table,
			array(
				'id'           => $id,
				'kind'         => $kind,
				'contact_id'   => strtolower( sanitize_text_field( (string) ( $row['Contact']['ContactID'] ?? '' ) ) ),
				'contact_name' => mb_substr( sanitize_text_field( (string) ( $row['Contact']['Name'] ?? '' ) ), 0, 255 ),
				'number'       => mb_substr( sanitize_text_field( (string) ( $row[ $is_credit ? 'CreditNoteNumber' : 'InvoiceNumber' ] ?? '' ) ), 0, 255 ),
				'reference'    => mb_substr( sanitize_text_field( (string) ( $row['Reference'] ?? '' ) ), 0, 255 ),
				'issue_date'   => '' === $date ? null : $date,
				'due_date'     => '' === $due_date ? null : $due_date,
				'status'       => $status,
				'currency'     => mb_substr( sanitize_text_field( (string) ( $row['CurrencyCode'] ?? 'GBP' ) ), 0, 3 ),
				'net'          => round( $total - $tax, 2 ),
				'tax'          => $tax,
				'total'        => $total,
				'due'          => $due,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%f', '%f', '%f' )
		);

		return $id;
	}

	/**
	 * Remove rows that were not in a complete answer from Xero.
	 *
	 * @param string              $kind       'invoice' or 'credit'.
	 * @param string              $contact_id Only this customer, or '' for all.
	 * @param array<string, bool> $seen       IDs that were in the answer, as keys.
	 * @return void
	 */
	private static function remove_missing( string $kind, string $contact_id, array $seen ): void {
		global $wpdb;

		$table = Schema::table_name( self::TABLE );
		$ids   = '' === $contact_id
			? $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE kind = %s', $table, $kind ) )
			: $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE kind = %s AND contact_id = %s', $table, $kind, $contact_id ) );

		foreach ( $ids as $id ) {
			if ( ! isset( $seen[ $id ] ) ) {
				$wpdb->delete( $table, array( 'id' => $id ), array( '%s' ) );
			}
		}
	}

	/**
	 * A date from Xero as Y-m-d.
	 *
	 * @param array<string, mixed> $row  Record from Xero.
	 * @param string               $name Date or DueDate.
	 * @return string '' when there is none.
	 */
	private static function read_date( array $row, string $name ): string {
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}/', (string) ( $row[ $name . 'String' ] ?? '' ), $match ) ) {
			return $match[0];
		}

		// The older format: milliseconds, such as /Date(1518685950940+0000)/.
		if ( preg_match( '#^/Date\((-?\d+)#', (string) ( $row[ $name ] ?? '' ), $match ) ) {
			return gmdate( 'Y-m-d', intdiv( (int) $match[1], 1000 ) );
		}

		return '';
	}

	/**
	 * A customer's stored invoices, newest first, and unused credit notes.
	 *
	 * @param string $contact_id Xero contact ID.
	 * @return array{invoices: array<int, array<string, mixed>>, credits: array<int, array{currency: string, amount: float}>}
	 */
	public static function documents( string $contact_id ): array {
		global $wpdb;

		$rows = (array) $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE contact_id = %s ORDER BY issue_date DESC, number DESC', Schema::table_name( self::TABLE ), $contact_id ),
			ARRAY_A
		);

		$documents = array(
			'invoices' => array(),
			'credits'  => array(),
		);
		foreach ( $rows as $row ) {
			if ( 'credit' === $row['kind'] ) {
				$documents['credits'][] = array(
					'currency' => (string) $row['currency'],
					'amount'   => (float) $row['due'],
				);
				continue;
			}
			$documents['invoices'][] = array(
				'id'        => (string) $row['id'],
				'number'    => (string) $row['number'],
				'reference' => (string) $row['reference'],
				'date'      => (string) $row['issue_date'],
				'due_date'  => (string) $row['due_date'],
				'status'    => (string) $row['status'],
				'currency'  => (string) $row['currency'],
				'total'     => (float) $row['total'],
				'due'       => (float) $row['due'],
			);
		}
		$documents['invoices'] = Xero_Write_Offs::add_dates( $documents['invoices'] );

		return $documents;
	}

	/**
	 * Stop two updates running at the same time.
	 *
	 * @return bool False when another is running.
	 */
	private static function lock(): bool {
		// add_option() only succeeds for one of two requests at the same moment.
		if ( add_option( self::LOCK_OPTION, time(), '', false ) ) {
			return true;
		}

		// An update that stopped half way leaves its lock behind.
		if ( (int) get_option( self::LOCK_OPTION ) > time() - 10 * MINUTE_IN_SECONDS ) {
			return false;
		}
		update_option( self::LOCK_OPTION, time(), false );

		return true;
	}
}
