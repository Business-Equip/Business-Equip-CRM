<?php
/**
 * Links organisations to their contacts in Xero, and shows their balance and invoices.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Xero panel on organisation pages, and matching organisations to Xero contacts in bulk.
 */
final class Xero_Accounts {

	/**
	 * Query argument holding a search for a Xero contact on an organisation's page.
	 */
	public const SEARCH_ARG = 'be_xero_s';

	/**
	 * Query argument that lists every invoice instead of the latest ones.
	 */
	public const ALL_ARG = 'be_xero_all';

	/**
	 * Query argument that opens the matching screen, under Settings.
	 */
	public const MATCH_ARG = 'be_xero_match';

	/**
	 * Filter on the organisations list, by whether they are linked to Xero.
	 */
	private const LINK_FILTER = 'xero_link';

	/**
	 * Invoices listed before "Show all".
	 */
	public const LATEST = 10;

	/**
	 * Seconds before figures are read from Xero again.
	 */
	private const FRESH = 15 * MINUTE_IN_SECONDS;

	/**
	 * Seconds to wait after a failed request before trying again.
	 */
	private const RETRY = MINUTE_IN_SECONDS;

	/**
	 * Records asked for at a time, the most Xero allows, and the most pages read.
	 */
	private const PAGE_SIZE = 1000;
	private const MAX_PAGES = 20;

	/**
	 * Invoice statuses listed. Deleted drafts are left out.
	 */
	private const STATUSES = 'DRAFT,SUBMITTED,AUTHORISED,PAID,VOIDED';

	/**
	 * Month the year starts in, for the totals by year. 1 is January, for calendar years.
	 */
	private const YEAR_START_MONTH = 1;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'be_crm_before_related', array( $this, 'panel' ), 20, 2 );
		add_filter( 'be_crm_render_view', array( $this, 'render_matches' ), 5, 2 );
		add_action( 'be_crm_xero_settings_actions', array( $this, 'match_button' ) );
		add_filter( 'be_crm_operations', array( $this, 'add_operations' ) );
		add_filter( 'be_crm_list_columns', array( $this, 'list_column' ), 10, 2 );
		add_filter( 'be_crm_list_filters', array( $this, 'list_filter' ), 10, 2 );
		add_filter( 'be_crm_query_clause', array( $this, 'link_clause' ), 10, 4 );
	}

	/**
	 * Whether a list is the organisations list and there is a Xero organisation to link them to.
	 *
	 * @param Entity $entity Entity.
	 * @return bool
	 */
	private static function is_linkable( Entity $entity ): bool {
		return 'organisations' === $entity->key && '' !== Xero_Client::settings()['tenant_id'];
	}

	/**
	 * Add a Xero column to the organisations list.
	 *
	 * @param array<string, array{label: string, render: callable}> $columns Extra columns.
	 * @param Entity                                                $entity  Entity.
	 * @return array<string, array{label: string, render: callable}>
	 */
	public function list_column( array $columns, Entity $entity ): array {
		if ( self::is_linkable( $entity ) ) {
			$columns['xero'] = array(
				'label'  => __( 'Xero', 'business-equip-crm' ),
				'render' => array( self::class, 'list_cell' ),
			);
		}

		return $columns;
	}

	/**
	 * An organisation's cell in the Xero column: a link to its contact in Xero.
	 *
	 * @param array<string, mixed> $record Organisation.
	 * @return string Escaped HTML.
	 */
	public static function list_cell( array $record ): string {
		$url = self::contact_url( self::contact_id( $record ) );
		if ( '' === self::contact_id( $record ) ) {
			return '<span class="be-crm__muted" aria-label="' . esc_attr__( 'Not linked to Xero', 'business-equip-crm' ) . '">–</span>';
		}
		if ( '' === $url ) {
			return esc_html__( 'Linked', 'business-equip-crm' );
		}

		/* translators: %s: name of the organisation. */
		$label = sprintf( __( 'Open in Xero: %s (opens in a new tab)', 'business-equip-crm' ), (string) $record['name'] );

		return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer" aria-label="' . esc_attr( $label ) . '">' . esc_html__( 'Open in Xero', 'business-equip-crm' ) . '</a>';
	}

	/**
	 * Offer a linked / not linked filter on the organisations list.
	 *
	 * @param array<string, array{label: string, choices: array<string, string>}> $filters Extra filters.
	 * @param Entity                                                              $entity  Entity.
	 * @return array<string, array{label: string, choices: array<string, string>}>
	 */
	public function list_filter( array $filters, Entity $entity ): array {
		if ( self::is_linkable( $entity ) ) {
			$filters[ self::LINK_FILTER ] = array(
				'label'   => __( 'Xero', 'business-equip-crm' ),
				'choices' => array(
					'linked'   => __( 'Linked to Xero', 'business-equip-crm' ),
					'unlinked' => __( 'Not linked to Xero', 'business-equip-crm' ),
				),
			);
		}

		return $filters;
	}

	/**
	 * SQL for the linked / not linked filter.
	 *
	 * @param array{0: string, 1: array<int, mixed>}|null $clause Clause from earlier filters.
	 * @param string                                      $column Filter key.
	 * @param string                                      $value  Chosen value.
	 * @param Entity                                      $entity Entity.
	 * @return array{0: string, 1: array<int, mixed>}|null
	 */
	public function link_clause( $clause, string $column, string $value, Entity $entity ) {
		if ( self::LINK_FILTER !== $column || ! in_array( $value, array( 'linked', 'unlinked' ), true ) || ! self::is_linkable( $entity ) ) {
			return $clause;
		}

		return array(
			( 'unlinked' === $value ? 'NOT ' : '' ) . "( xero_tenant_id = %s AND xero_contact_id <> '' )",
			array( Xero_Client::settings()['tenant_id'] ),
		);
	}

	/**
	 * Register the form handlers.
	 *
	 * @param array<string, callable> $operations Operations.
	 * @return array<string, callable>
	 */
	public function add_operations( array $operations ): array {
		$operations['xero_link']    = array( $this, 'link' );
		$operations['xero_unlink']  = array( $this, 'unlink' );
		$operations['xero_refresh'] = array( $this, 'refresh' );
		$operations['xero_match']   = array( $this, 'link_matches' );

		return $operations;
	}

	/**
	 * The Xero contact an organisation is linked to.
	 *
	 * A link made to a contact in another Xero organisation (such as the demo company) does not count.
	 *
	 * @param array<string, mixed> $record Organisation.
	 * @return string Contact ID, or '' when not linked.
	 */
	public static function contact_id( array $record ): string {
		$tenant_id = (string) ( $record['xero_tenant_id'] ?? '' );

		return Xero_Client::settings()['tenant_id'] === $tenant_id ? (string) ( $record['xero_contact_id'] ?? '' ) : '';
	}

	/**
	 * Link that opens an invoice in Xero.
	 *
	 * @param string $invoice_id Invoice ID.
	 * @return string '' when the address is not known.
	 */
	public static function invoice_url( string $invoice_id ): string {
		return self::xero_url( 'invoicing/view/' . $invoice_id );
	}

	/**
	 * Link that opens a contact in Xero.
	 *
	 * @param string $contact_id Contact ID.
	 * @return string '' when there is no contact or the address is not known.
	 */
	private static function contact_url( string $contact_id ): string {
		return '' === $contact_id ? '' : self::xero_url( 'contacts/contact/' . $contact_id );
	}

	/**
	 * Link that opens a page in the connected Xero organisation.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function xero_url( string $path ): string {
		// Short codes start with "!". Xero shows a 404 page when it is encoded as %21, so leave it as it is.
		$short_code = (string) preg_replace( '/[^!A-Za-z0-9_-]/', '', Xero_Client::settings()['short_code'] );

		return '' === $short_code ? '' : 'https://go.xero.com/app/' . $short_code . '/' . $path;
	}

	/**
	 * Show the Xero panel on an organisation's page.
	 *
	 * @param Entity               $entity Entity.
	 * @param array<string, mixed> $record Record.
	 * @return void
	 */
	public function panel( Entity $entity, array $record ): void {
		if ( 'organisations' !== $entity->key || '' === Xero_Client::settings()['tenant_id'] ) {
			return;
		}

		$contact_id = self::contact_id( $record );
		$data       = array(
			'id'           => (int) $record['id'],
			'name'         => (string) $record['name'],
			'contact_id'   => $contact_id,
			'contact_name' => (string) ( $record['xero_contact_name'] ?? '' ),
			'contact_url'  => self::contact_url( $contact_id ),
			'error'        => '',
			'search'       => null,
			'results'      => array(),
			'account'      => null,
			'totals'       => array(),
			'show_all'     => '' !== Router::query_text( self::ALL_ARG ),
		);

		if ( '' !== $contact_id ) {
			$result          = self::account( $contact_id );
			$data['account'] = $result['account'];
			$data['error']   = $result['error'];
			$data['totals']  = null === $result['account'] ? array() : self::totals( $result['account'] );
		} elseif ( Router::has_query_arg( self::SEARCH_ARG ) ) {
			$data['search'] = Router::query_text( self::SEARCH_ARG );
			$results        = '' === $data['search'] ? array() : self::search_contacts( $data['search'] );
			if ( is_wp_error( $results ) ) {
				$data['error'] = $results->get_error_message();
			} else {
				$data['results'] = $results;
			}
		}

		View::output( 'xero-account', $data );
	}

	/**
	 * A contact's invoices and unused credit notes, from the last few minutes or read from Xero now.
	 *
	 * When Xero cannot be read, the last figures are returned along with the error.
	 *
	 * @param string $contact_id Xero contact ID.
	 * @return array{account: array{invoices: array<int, array<string, mixed>>, credits: array<int, array{currency: string, amount: float}>, fetched_at: int}|null, error: string}
	 */
	private static function account( string $contact_id ): array {
		$key    = self::cache_key( $contact_id );
		$cached = get_transient( $key );
		$cached = is_array( $cached ) ? $cached : array(
			'account'   => null,
			'error'     => '',
			'failed_at' => 0,
		);

		$is_fresh = null !== $cached['account'] && empty( $cached['refresh'] ) && $cached['account']['fetched_at'] > time() - self::FRESH;
		$is_wait  = $cached['failed_at'] > time() - self::RETRY;
		if ( ! $is_fresh && ! $is_wait ) {
			$account = self::fetch_account( $contact_id );
			$failed  = is_wp_error( $account );
			$cached  = array(
				'account'   => $failed ? $cached['account'] : $account,
				'error'     => $failed ? $account->get_error_message() : '',
				'failed_at' => $failed ? time() : 0,
			);
			set_transient( $key, $cached, DAY_IN_SECONDS );
		}

		return array(
			'account' => $cached['account'],
			'error'   => $cached['error'],
		);
	}

	/**
	 * Read a contact's invoices and unused credit notes from Xero.
	 *
	 * @param string $contact_id Xero contact ID.
	 * @return array{invoices: array<int, array<string, mixed>>, credits: array<int, array{currency: string, amount: float}>, fetched_at: int}|\WP_Error
	 */
	private static function fetch_account( string $contact_id ) {
		$invoices = self::fetch_all(
			'Invoices',
			array(
				'ContactIDs' => $contact_id,
				'Statuses'   => self::STATUSES,
				'where'      => 'Type=="ACCREC"',
				'order'      => 'Date DESC',
			)
		);
		if ( is_wp_error( $invoices ) ) {
			return $invoices;
		}

		$credit_notes = self::fetch_all(
			'CreditNotes',
			array(
				'where' => 'Type=="ACCRECCREDIT" AND Status=="AUTHORISED" AND Contact.ContactID==guid("' . $contact_id . '")',
			)
		);
		if ( is_wp_error( $credit_notes ) ) {
			return $credit_notes;
		}

		$account = array(
			'invoices'   => array(),
			'credits'    => array(),
			'fetched_at' => time(),
		);
		foreach ( $invoices as $invoice ) {
			$account['invoices'][] = array(
				'id'        => sanitize_text_field( (string) ( $invoice['InvoiceID'] ?? '' ) ),
				'number'    => sanitize_text_field( (string) ( $invoice['InvoiceNumber'] ?? '' ) ),
				'reference' => sanitize_text_field( (string) ( $invoice['Reference'] ?? '' ) ),
				'date'      => self::read_date( $invoice, 'Date' ),
				'due_date'  => self::read_date( $invoice, 'DueDate' ),
				'status'    => sanitize_text_field( (string) ( $invoice['Status'] ?? '' ) ),
				'currency'  => sanitize_text_field( (string) ( $invoice['CurrencyCode'] ?? 'GBP' ) ),
				'total'     => (float) ( $invoice['Total'] ?? 0 ),
				'due'       => (float) ( $invoice['AmountDue'] ?? 0 ),
			);
		}
		foreach ( $credit_notes as $credit_note ) {
			$amount = (float) ( $credit_note['RemainingCredit'] ?? 0 );
			if ( $amount > 0 ) {
				$account['credits'][] = array(
					'currency' => sanitize_text_field( (string) ( $credit_note['CurrencyCode'] ?? 'GBP' ) ),
					'amount'   => $amount,
				);
			}
		}

		return $account;
	}

	/**
	 * Read every page of a list from Xero.
	 *
	 * @param string                $name  Endpoint, which is also the name of the list in the answer.
	 * @param array<string, string> $query Query parameters.
	 * @return array<int, array<string, mixed>>|\WP_Error
	 */
	private static function fetch_all( string $name, array $query ) {
		$rows = array();
		for ( $page = 1; $page <= self::MAX_PAGES; $page++ ) {
			$query['page']     = (string) $page;
			$query['pageSize'] = (string) self::PAGE_SIZE;

			$result = Xero_Client::get( 'api.xro/2.0/' . $name, $query );
			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$found = array_filter( (array) ( $result[ $name ] ?? array() ), 'is_array' );
			$rows  = array_merge( $rows, $found );

			// Without a page count, a page that is not full is the last one.
			$pages = (int) ( $result['pagination']['pageCount'] ?? ( count( $found ) < self::PAGE_SIZE ? $page : $page + 1 ) );
			if ( ! $found || $page >= $pages ) {
				return array_values( $rows );
			}
		}

		// Never show a balance worked out from part of the list.
		return new \WP_Error( 'be_crm_xero_too_many', __( 'There are too many records in Xero to read.', 'business-equip-crm' ) );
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
	 * Whether an invoice is unpaid and past its due date.
	 *
	 * @param array<string, mixed> $invoice Invoice.
	 * @return bool
	 */
	public static function is_overdue( array $invoice ): bool {
		return 'AUTHORISED' === $invoice['status'] && $invoice['due'] > 0 && '' !== $invoice['due_date'] && $invoice['due_date'] < current_time( 'Y-m-d' );
	}

	/**
	 * Outstanding, overdue, credit and invoiced amounts, by currency.
	 *
	 * Only approved invoices count, paid or not. Drafts and voided invoices do not.
	 * Invoiced amounts include VAT and are before any credit notes.
	 *
	 * @param array{invoices: array<int, array<string, mixed>>, credits: array<int, array{currency: string, amount: float}>} $account Account.
	 * @return array<string, array{balance: float, due: float, overdue: float, credit: float, invoiced: float, last_year: float, this_year: float}> Currency code => amounts. Always has at least one currency.
	 */
	private static function totals( array $account ): array {
		$none   = array(
			'balance'   => 0.0,
			'due'       => 0.0,
			'overdue'   => 0.0,
			'credit'    => 0.0,
			'invoiced'  => 0.0,
			'last_year' => 0.0,
			'this_year' => 0.0,
		);
		$totals = array();
		$today  = current_time( 'Y-m-d' );
		$years  = self::year_starts();

		foreach ( $account['invoices'] as $invoice ) {
			if ( ! in_array( $invoice['status'], array( 'AUTHORISED', 'PAID' ), true ) ) {
				continue;
			}

			$total              = $totals[ $invoice['currency'] ] ?? $none;
			$total['invoiced'] += $invoice['total'];
			if ( $invoice['date'] >= $years['this'] && $invoice['date'] <= $today ) {
				$total['this_year'] += $invoice['total'];
			} elseif ( $invoice['date'] >= $years['last'] && $invoice['date'] < $years['this'] ) {
				$total['last_year'] += $invoice['total'];
			}
			if ( 'AUTHORISED' === $invoice['status'] ) {
				$total['due']     += $invoice['due'];
				$total['overdue'] += self::is_overdue( $invoice ) ? $invoice['due'] : 0;
			}
			$totals[ $invoice['currency'] ] = $total;
		}
		foreach ( $account['credits'] as $credit ) {
			$totals[ $credit['currency'] ]          ??= $none;
			$totals[ $credit['currency'] ]['credit'] += $credit['amount'];
		}
		foreach ( $totals as &$total ) {
			$total['balance'] = round( $total['due'] - $total['credit'], 2 );
		}
		unset( $total );

		return $totals ? $totals : array( ( $account['invoices'][0]['currency'] ?? 'GBP' ) => $none );
	}

	/**
	 * First day of this year and of last year.
	 *
	 * @return array{this: string, last: string} Dates as Y-m-d.
	 */
	private static function year_starts(): array {
		$year = (int) current_time( 'Y' ) - ( (int) current_time( 'n' ) < self::YEAR_START_MONTH ? 1 : 0 );

		return array(
			'this' => sprintf( '%04d-%02d-01', $year, self::YEAR_START_MONTH ),
			'last' => sprintf( '%04d-%02d-01', $year - 1, self::YEAR_START_MONTH ),
		);
	}

	/**
	 * Names of this year and last year, such as 2026, or 2026/27 when the year does not start in January.
	 *
	 * @return array{this: string, last: string}
	 */
	public static function year_labels(): array {
		return array_map(
			static function ( string $start ): string {
				$year = (int) substr( $start, 0, 4 );

				return 1 === self::YEAR_START_MONTH ? (string) $year : sprintf( '%d/%02d', $year, ( $year + 1 ) % 100 );
			},
			self::year_starts()
		);
	}

	/**
	 * An amount with its currency.
	 *
	 * @param float  $amount   Amount.
	 * @param string $currency Currency code.
	 * @return string
	 */
	public static function money( float $amount, string $currency ): string {
		$symbols = array(
			'GBP' => '£',
			'EUR' => '€',
			'USD' => '$',
		);

		return ( $amount < 0 ? '-' : '' ) . ( $symbols[ $currency ] ?? $currency . ' ' ) . number_format_i18n( abs( $amount ), 2 );
	}

	/**
	 * Name of an invoice's status, as shown in Xero.
	 *
	 * @param array<string, mixed> $invoice Invoice.
	 * @return string
	 */
	public static function status_label( array $invoice ): string {
		if ( self::is_overdue( $invoice ) ) {
			return __( 'Overdue', 'business-equip-crm' );
		}

		$labels = array(
			'DRAFT'      => __( 'Draft', 'business-equip-crm' ),
			'SUBMITTED'  => __( 'Awaiting approval', 'business-equip-crm' ),
			'AUTHORISED' => __( 'Awaiting payment', 'business-equip-crm' ),
			'PAID'       => __( 'Paid', 'business-equip-crm' ),
			'VOIDED'     => __( 'Voided', 'business-equip-crm' ),
		);

		return $labels[ $invoice['status'] ] ?? $invoice['status'];
	}

	/**
	 * Search Xero for contacts by name, email or contact number.
	 *
	 * @param string $search Search text.
	 * @return array<int, array{id: string, name: string, email: string}>|\WP_Error
	 */
	private static function search_contacts( string $search ) {
		$result = Xero_Client::get(
			'api.xro/2.0/Contacts',
			array(
				'searchTerm'  => $search,
				'summaryOnly' => 'true',
				'page'        => '1',
				'pageSize'    => '20',
			)
		);

		return is_wp_error( $result ) ? $result : self::read_contacts( (array) ( $result['Contacts'] ?? array() ) );
	}

	/**
	 * Keep what the CRM needs from Xero contacts.
	 *
	 * @param array<int, mixed> $rows Contacts from Xero.
	 * @return array<int, array{id: string, name: string, email: string}>
	 */
	private static function read_contacts( array $rows ): array {
		$contacts = array();
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && wp_is_uuid( (string) ( $row['ContactID'] ?? '' ) ) ) {
				$contacts[] = array(
					'id'    => strtolower( (string) $row['ContactID'] ),
					'name'  => sanitize_text_field( (string) ( $row['Name'] ?? '' ) ),
					'email' => sanitize_email( (string) ( $row['EmailAddress'] ?? '' ) ),
				);
			}
		}

		return $contacts;
	}

	/**
	 * Link an organisation to a Xero contact (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function link(): string {
		$id         = self::posted_organisation();
		$contact_id = isset( $_POST['be_crm_xero_contact'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['be_crm_xero_contact'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		if ( ! $id || ! wp_is_uuid( $contact_id ) ) {
			return Router::url( 'organisations' );
		}

		$result   = Xero_Client::get(
			'api.xro/2.0/Contacts',
			array(
				'IDs'         => $contact_id,
				'summaryOnly' => 'true',
			)
		);
		$contacts = is_wp_error( $result ) ? array() : self::read_contacts( (array) ( $result['Contacts'] ?? array() ) );

		if ( is_wp_error( $result ) ) {
			Notices::add( 'error', $result->get_error_message() );
		} elseif ( ! $contacts || ! self::save_link( $id, $contacts[0] ) ) {
			Notices::add( 'error', __( 'Sorry, the Xero contact could not be linked.', 'business-equip-crm' ) );
		} else {
			/* translators: %s: name of the Xero contact. */
			Notices::add( 'success', sprintf( __( 'Linked to %s in Xero.', 'business-equip-crm' ), $contacts[0]['name'] ) );
		}

		return self::organisation_url( $id );
	}

	/**
	 * Remove an organisation's link to Xero (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function unlink(): string {
		$id = self::posted_organisation();
		if ( ! $id ) {
			return Router::url( 'organisations' );
		}

		self::save_link( $id, null );
		Notices::add( 'success', __( 'Link to Xero removed. Nothing was changed in Xero.', 'business-equip-crm' ) );

		return self::organisation_url( $id );
	}

	/**
	 * Read an organisation's figures from Xero again (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function refresh(): string {
		$id = self::posted_organisation();
		if ( ! $id ) {
			return Router::url( 'organisations' );
		}

		$key    = self::cache_key( self::contact_id( (array) Entities::get( 'organisations' )->repository()->find( $id ) ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			// Ask for new figures rather than dropping these, in case Xero cannot be reached.
			$cached['refresh']   = true;
			$cached['failed_at'] = 0;
			set_transient( $key, $cached, DAY_IN_SECONDS );
		}

		return self::organisation_url( $id );
	}

	/**
	 * Store or clear an organisation's Xero contact.
	 *
	 * @param int                                                 $id      Organisation ID.
	 * @param array{id: string, name: string, email: string}|null $contact Xero contact, or null to remove the link.
	 * @return bool
	 */
	private static function save_link( int $id, ?array $contact ): bool {
		return Entities::get( 'organisations' )->repository()->update(
			$id,
			array(
				'xero_tenant_id'    => $contact ? Xero_Client::settings()['tenant_id'] : '',
				'xero_contact_id'   => $contact ? $contact['id'] : '',
				'xero_contact_name' => $contact ? mb_substr( $contact['name'], 0, 255 ) : '',
			)
		);
	}

	/**
	 * The organisation named in a submitted form.
	 *
	 * @return int ID, or 0 if it does not exist.
	 */
	private static function posted_organisation(): int {
		$id = isset( $_POST['be_crm_id'] ) ? absint( $_POST['be_crm_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().

		return $id && Entities::get( 'organisations' )->repository()->find( $id ) ? $id : 0;
	}

	/**
	 * Address of the Xero panel on an organisation's page.
	 *
	 * @param int                  $id   Organisation ID.
	 * @param array<string, mixed> $args Extra query arguments.
	 * @return string
	 */
	public static function organisation_url( int $id, array $args = array() ): string {
		return Router::with_from( Router::url( 'organisations', $id, $args ) ) . '#be-crm-xero';
	}

	/**
	 * Transient key for a contact's figures.
	 *
	 * @param string $contact_id Xero contact ID.
	 * @return string
	 */
	private static function cache_key( string $contact_id ): string {
		return 'be_crm_xero_' . md5( Xero_Client::settings()['tenant_id'] . '|' . $contact_id );
	}

	/**
	 * Address of the matching screen.
	 *
	 * @return string
	 */
	public static function match_url(): string {
		return Router::url( 'settings', 0, array( self::MATCH_ARG => 1 ) );
	}

	/**
	 * Button on the Settings screen that opens the matching screen.
	 *
	 * @return void
	 */
	public function match_button(): void {
		if ( Xero_Client::is_connected() ) {
			echo '<a class="be-crm__button be-crm__button--primary" href="' . esc_url( self::match_url() ) . '">' . esc_html__( 'Match organisations to Xero', 'business-equip-crm' ) . '</a>';
		}
	}

	/**
	 * Render the matching screen.
	 *
	 * @param string|null $output Output from earlier filters.
	 * @param string      $view   View key.
	 * @return string|null
	 */
	public function render_matches( $output, string $view ) {
		if ( 'settings' !== $view || '' === Router::query_text( self::MATCH_ARG ) || ! Xero_Client::is_connected() ) {
			return $output;
		}

		$organisations = Entities::get( 'organisations' )->repository()->query( array( 'per_page' => 0 ) )['rows'];
		$contacts      = self::all_contacts();
		$data          = array(
			'error'     => '',
			'linked'    => count( array_filter( $organisations, array( self::class, 'contact_id' ) ) ),
			'matches'   => array(),
			'unmatched' => array(),
		);

		if ( is_wp_error( $contacts ) ) {
			$data['error'] = $contacts->get_error_message();
		} else {
			$data = array_merge( $data, self::suggest( $organisations, $contacts ) );
		}

		return View::render( 'xero-match', $data );
	}

	/**
	 * Every contact in Xero that is not archived.
	 *
	 * @return array<int, array{id: string, name: string, email: string}>|\WP_Error
	 */
	private static function all_contacts() {
		$rows = self::fetch_all(
			'Contacts',
			array(
				'summaryOnly' => 'true',
				'order'       => 'Name',
			)
		);

		return is_wp_error( $rows ) ? $rows : self::read_contacts( $rows );
	}

	/**
	 * Suggest a Xero contact for each organisation that has none.
	 *
	 * In order: a link on the organisation to the contact in Xero, the same name, the same email.
	 * A name or email that several Xero contacts share is not used.
	 *
	 * @param array<int, array<string, mixed>>                           $organisations Organisations.
	 * @param array<int, array{id: string, name: string, email: string}> $contacts      Xero contacts.
	 * @return array{matches: array<int, array<string, mixed>>, unmatched: array<int, array<string, mixed>>}
	 */
	private static function suggest( array $organisations, array $contacts ): array {
		$by_id    = array_column( $contacts, null, 'id' );
		$by_name  = array();
		$by_email = array();
		foreach ( $contacts as $contact ) {
			$by_name[ self::name_key( $contact['name'] ) ][] = $contact;
			$by_email[ strtolower( $contact['email'] ) ][]   = $contact;
		}
		unset( $by_name[''], $by_email[''] );

		$taken = array();
		foreach ( $organisations as $organisation ) {
			$taken[ self::contact_id( $organisation ) ] = (string) $organisation['name'];
		}
		unset( $taken[''] );

		$matches   = array();
		$unmatched = array();
		foreach ( $organisations as $organisation ) {
			if ( '' !== self::contact_id( $organisation ) ) {
				continue;
			}

			$names   = $by_name[ self::name_key( (string) $organisation['name'] ) ] ?? array();
			$emails  = $by_email[ strtolower( (string) $organisation['email'] ) ] ?? array();
			$contact = $by_id[ self::linked_contact( $organisation ) ] ?? null;
			$reason  = 'link';
			if ( ! $contact && 1 === count( $names ) ) {
				$contact = $names[0];
				$reason  = 'name';
			}
			if ( ! $contact && 1 === count( $emails ) ) {
				$contact = $emails[0];
				$reason  = 'email';
			}

			if ( $contact ) {
				$matches[] = array(
					'organisation' => $organisation,
					'contact'      => $contact,
					'reason'       => $reason,
					'taken_by'     => $taken[ $contact['id'] ] ?? '',
				);
			} else {
				$unmatched[] = $organisation;
			}
		}

		return array(
			'matches'   => $matches,
			'unmatched' => $unmatched,
		);
	}

	/**
	 * A name reduced to what matters for comparing: no case, punctuation, "Ltd" or "Limited".
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function name_key( string $name ): string {
		$name = str_replace( '&', ' and ', mb_strtolower( remove_accents( $name ) ) );
		$name = (string) preg_replace( '/\b(ltd|limited)\b\.?\s*$/', '', trim( $name ) );

		return (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', $name );
	}

	/**
	 * The Xero contact ID in one of an organisation's links, such as a Xero Account link.
	 *
	 * @param array<string, mixed> $organisation Organisation.
	 * @return string '' if there is none.
	 */
	private static function linked_contact( array $organisation ): string {
		foreach ( Links::normalise( $organisation['links'] ?? array() ) as $link ) {
			$host = (string) wp_parse_url( $link['url'], PHP_URL_HOST );
			if ( str_ends_with( $host, '.xero.com' ) && preg_match( '/contact.*?([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})/i', $link['url'], $match ) ) {
				return strtolower( $match[1] );
			}
		}

		return '';
	}

	/**
	 * Link the ticked suggestions (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function link_matches(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$posted = isset( $_POST['be_crm_xero_match'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['be_crm_xero_match'] ) ) : array();
		if ( ! $posted ) {
			Notices::add( 'error', __( 'Please tick the organisations to link.', 'business-equip-crm' ) );
			return self::match_url();
		}

		$contacts = self::all_contacts();
		if ( is_wp_error( $contacts ) ) {
			Notices::add( 'error', $contacts->get_error_message() );
			return self::match_url();
		}

		$contacts   = array_column( $contacts, null, 'id' );
		$repository = Entities::get( 'organisations' )->repository();
		$linked     = 0;
		foreach ( $posted as $id => $contact_id ) {
			$organisation = $repository->find( absint( $id ) );
			if ( $organisation && '' === self::contact_id( $organisation ) && isset( $contacts[ $contact_id ] ) && self::save_link( (int) $organisation['id'], $contacts[ $contact_id ] ) ) {
				++$linked;
			}
		}

		/* translators: %d: number of organisations. */
		Notices::add( $linked ? 'success' : 'error', sprintf( _n( '%d organisation linked to Xero.', '%d organisations linked to Xero.', $linked, 'business-equip-crm' ), $linked ) );

		return self::match_url();
	}
}
