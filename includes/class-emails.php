<?php
/**
 * Writing an email to an organisation or contact, saved as a draft in Gmail.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * The "Email" button, the email form and creating the draft.
 */
final class Emails {

	/**
	 * Query argument that opens the email form on a record.
	 */
	public const EMAIL_ARG = 'be_email';

	/**
	 * Query argument choosing which of a contact's organisations the email is about.
	 */
	public const ORGANISATION_ARG = 'be_email_org';

	/**
	 * Record types that can be emailed.
	 */
	private const ENTITIES = array( 'organisations', 'contacts' );

	/**
	 * Most invoices attached to one email. Each is a separate request to Xero.
	 */
	public const MAX_FILES = 20;

	/**
	 * Largest email Gmail can send, in bytes, with its attachments encoded.
	 */
	private const MAX_SIZE = 25 * MB_IN_BYTES;

	/**
	 * Age in seconds at which invoices are read from Xero again, so that paid ones are not chased.
	 */
	private const MAX_AGE = 15 * MINUTE_IN_SECONDS;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'be_crm_single_actions', array( $this, 'button' ), 4, 2 );
		add_filter( 'be_crm_render_view', array( $this, 'render' ), 5, 2 );
		add_filter( 'be_crm_operations', array( $this, 'add_operations' ) );
	}

	/**
	 * Show the "Email" button on organisation and contact pages.
	 *
	 * @param Entity               $entity Entity being viewed.
	 * @param array<string, mixed> $record Record.
	 * @return void
	 */
	public function button( Entity $entity, array $record ): void {
		if ( in_array( $entity->key, self::ENTITIES, true ) ) {
			printf( '<a class="be-crm__button" href="%1$s">%2$s</a>', esc_url( self::url( $entity->key, (int) $record['id'] ) ), esc_html__( 'Email', 'business-equip-crm' ) );
		}
	}

	/**
	 * Address of the email form.
	 *
	 * @param string $entity_key      Entity key.
	 * @param int    $id              Record ID.
	 * @param int    $organisation_id Which of a contact's organisations it is about, or 0 for the main one.
	 * @return string
	 */
	public static function url( string $entity_key, int $id, int $organisation_id = 0 ): string {
		$args = array( self::EMAIL_ARG => 1 );
		if ( $organisation_id ) {
			$args[ self::ORGANISATION_ARG ] = $organisation_id;
		}

		return Router::with_from( Router::url( $entity_key, $id, $args ) );
	}

	/**
	 * Register the form handler.
	 *
	 * @param array<string, callable> $operations Operations.
	 * @return array<string, callable>
	 */
	public function add_operations( array $operations ): array {
		$operations['email_draft'] = array( $this, 'create' );

		return $operations;
	}

	/**
	 * Organisations an email to a record can be about, the main one first.
	 *
	 * @param string               $entity_key Entity key.
	 * @param array<string, mixed> $record     Record.
	 * @return array<int, array<string, mixed>> Organisation ID => record.
	 */
	private static function organisations( string $entity_key, array $record ): array {
		if ( 'organisations' === $entity_key ) {
			return array( (int) $record['id'] => $record );
		}

		$organisations = array();
		foreach ( array_merge( array( (int) $record['organisation_id'] ), Contact_Roles::other_organisations( $record ) ) as $id ) {
			$organisation = Entities::get( 'organisations' )->repository()->find( $id );
			if ( $organisation ) {
				$organisations[ $id ] = $organisation;
			}
		}

		return $organisations;
	}

	/**
	 * Addresses an email can go to.
	 *
	 * For an organisation: its own address, then its current contacts, the primary one first.
	 * A contact's address on the link to the organisation comes before their main one.
	 * For a contact: their address at the organisation, then their others.
	 *
	 * @param string               $entity_key   Entity key.
	 * @param array<string, mixed> $record       Record.
	 * @param array<string, mixed> $organisation Organisation the email is about.
	 * @return array<string, array{email: string, name: string, first_name: string, note: string, contact_id: int}> Keyed by a value for the form.
	 */
	private static function recipients( string $entity_key, array $record, array $organisation ): array {
		$organisation_id = (int) $organisation['id'];

		return 'contacts' === $entity_key
			? self::contact_recipients( $record, $organisation_id )
			: self::organisation_recipients( $organisation, $organisation_id );
	}

	/**
	 * Addresses of an organisation and its current contacts.
	 *
	 * @param array<string, mixed> $organisation    Organisation.
	 * @param int                  $organisation_id Its ID.
	 * @return array<string, array{email: string, name: string, first_name: string, note: string, contact_id: int}>
	 */
	private static function organisation_recipients( array $organisation, int $organisation_id ): array {
		$recipients = array();
		if ( is_email( (string) $organisation['email'] ) ) {
			$recipients['organisation'] = array(
				'email'      => (string) $organisation['email'],
				'name'       => (string) $organisation['name'],
				'first_name' => '',
				'note'       => __( 'organisation\'s address', 'business-equip-crm' ),
				'contact_id' => 0,
			);
		}

		$repository = Entities::get( 'contacts' )->repository();
		$contacts   = array_column(
			$repository->query(
				array(
					'where'    => array( 'organisation_id' => $organisation_id ),
					'per_page' => 0,
				)
			)['rows'],
			null,
			'id'
		);
		$roles      = Contact_Roles::find( array( 'organisation_id' => $organisation_id ) );
		$has_role   = array_column( $roles, 'contact_id', 'contact_id' );
		$roles      = array_filter( $roles, array( Contact_Roles::class, 'is_current' ) );

		// A contact added outside the CRM (e.g. imported by SQL) may not have a role record.
		foreach ( $contacts as $contact ) {
			if ( ! isset( $has_role[ $contact['id'] ] ) ) {
				$roles[] = array(
					'contact_id' => $contact['id'],
					'role'       => $contact['job_title'],
					'email'      => '',
					'is_primary' => 0,
				);
			}
		}
		usort( $roles, static fn( array $a, array $b ): int => (int) $b['is_primary'] <=> (int) $a['is_primary'] );

		foreach ( $roles as $role ) {
			$contact = $contacts[ $role['contact_id'] ] ?? $repository->find( (int) $role['contact_id'] );
			if ( ! $contact ) {
				continue;
			}
			$email = is_email( (string) $role['email'] ) ? (string) $role['email'] : (string) $contact['email'];
			$key   = 'contact-' . (int) $contact['id'];
			// Someone with two roles here can have an address on each.
			if ( isset( $recipients[ $key ] ) && $recipients[ $key ]['email'] !== $email ) {
				$key .= '-' . (int) $role['id'];
			}
			if ( is_email( $email ) && ! isset( $recipients[ $key ] ) ) {
				$recipients[ $key ] = self::person( $contact, $email, $role['is_primary'] ? __( 'primary contact', 'business-equip-crm' ) : (string) $role['role'] );
			}
		}

		return $recipients;
	}

	/**
	 * Addresses of a contact.
	 *
	 * @param array<string, mixed> $contact         Contact.
	 * @param int                  $organisation_id Organisation the email is about.
	 * @return array<string, array{email: string, name: string, first_name: string, note: string, contact_id: int}>
	 */
	private static function contact_recipients( array $contact, int $organisation_id ): array {
		$here       = array();
		$others     = array();
		$main_email = strtolower( (string) $contact['email'] );
		foreach ( Contact_Roles::find( array( 'contact_id' => (int) $contact['id'] ) ) as $role ) {
			$email = (string) $role['email'];
			if ( ! Contact_Roles::is_current( $role ) || ! is_email( $email ) || strtolower( $email ) === $main_email ) {
				continue;
			}
			$person = self::person( $contact, $email, Entities::get( 'organisations' )->repository()->label( (int) $role['organisation_id'] ) );
			if ( (int) $role['organisation_id'] === $organisation_id ) {
				$here[ 'role-' . (int) $role['id'] ] = $person;
			} else {
				$others[ 'role-' . (int) $role['id'] ] = $person;
			}
		}

		$main = is_email( (string) $contact['email'] ) ? array( 'main' => self::person( $contact, (string) $contact['email'], __( 'main address', 'business-equip-crm' ) ) ) : array();

		return $here + $main + $others;
	}

	/**
	 * A contact as a recipient.
	 *
	 * @param array<string, mixed> $contact Contact.
	 * @param string               $email   Address to use.
	 * @param string               $note    What tells this address apart.
	 * @return array{email: string, name: string, first_name: string, note: string, contact_id: int}
	 */
	private static function person( array $contact, string $email, string $note ): array {
		return array(
			'email'      => $email,
			'name'       => trim( $contact['first_name'] . ' ' . $contact['last_name'] ),
			'first_name' => trim( (string) $contact['first_name'] ),
			'note'       => $note,
			'contact_id' => (int) $contact['id'],
		);
	}

	/**
	 * An organisation's outstanding invoices, if it is linked to Xero.
	 *
	 * @param array<string, mixed> $organisation Organisation.
	 * @return array{linked: bool, invoices: array<int, array<string, mixed>>, credits: array<int, array{currency: string, amount: float}>, updated_at: int, error: string}
	 */
	private static function account( array $organisation ): array {
		$contact_id = Xero_Accounts::contact_id( $organisation );
		$account    = '' === $contact_id
			? array(
				'invoices'   => array(),
				'credits'    => array(),
				'updated_at' => 0,
				'error'      => '',
			)
			: Xero_Accounts::outstanding( $contact_id, self::MAX_AGE );

		return array( 'linked' => '' !== $contact_id ) + $account;
	}

	/**
	 * Render the email form.
	 *
	 * @param string|null $output Output from earlier filters.
	 * @param string      $view   View key.
	 * @return string|null
	 */
	public function render( $output, string $view ) {
		if ( ! in_array( $view, self::ENTITIES, true ) || ! Router::current_id() || '' === Router::query_text( self::EMAIL_ARG ) ) {
			return $output;
		}

		$entity = Entities::get( $view );
		$record = $entity->repository()->find( Router::current_id() );
		if ( ! $record ) {
			return View::render( 'not-found', array( 'entity' => $entity ) );
		}

		$organisations = self::organisations( $view, $record );
		if ( ! $organisations ) {
			return View::render( 'not-found', array( 'entity' => Entities::get( 'organisations' ) ) );
		}
		$organisation = $organisations[ absint( Router::query_text( self::ORGANISATION_ARG ) ) ] ?? reset( $organisations );
		$connected    = Gmail_Client::is_connected();
		$recipients   = self::recipients( $view, $record, $organisation );
		$names        = array();
		foreach ( $recipients as $key => $recipient ) {
			$names[ $key ] = Email_Message::placeholders( $recipient, (string) $organisation['name'] );
		}

		return View::render(
			'email-form',
			array(
				'entity'          => $entity,
				'record'          => $record,
				'organisation_id' => (int) $organisation['id'],
				'organisations'   => array_map( static fn( array $row ): string => (string) $row['name'], $organisations ),
				'connected'       => $connected,
				'mailbox'         => Gmail_Client::settings()['email'],
				'recipients'      => $recipients,
				'placeholders'    => $names,
				'templates'       => Email_Templates::all(),
				'signature'       => Email_Templates::signature(),
				'account'         => $connected && $recipients ? self::account( $organisation ) : null,
				'old'             => Notices::old(),
			)
		);
	}

	/**
	 * Create the draft (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function create(): string {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by Controller::handle(); the text is cleaned by Email_Templates.
		$entity_key = isset( $_POST['be_crm_entity'] ) ? sanitize_key( wp_unslash( $_POST['be_crm_entity'] ) ) : '';
		$id         = isset( $_POST['be_crm_id'] ) ? absint( $_POST['be_crm_id'] ) : 0;
		$values     = array(
			'to'       => isset( $_POST['be_crm_to'] ) ? sanitize_key( wp_unslash( $_POST['be_crm_to'] ) ) : '',
			'template' => isset( $_POST['be_crm_template'] ) ? absint( $_POST['be_crm_template'] ) : 0,
			'subject'  => Email_Templates::clean_line( wp_unslash( $_POST['be_crm_subject'] ?? '' ) ),
			'body'     => Email_Templates::clean( wp_unslash( $_POST['be_crm_body'] ?? '' ) ),
			'invoices' => array_map( 'sanitize_text_field', array_filter( (array) wp_unslash( $_POST['be_crm_invoices'] ?? array() ), 'is_string' ) ),
			'attach'   => ! empty( $_POST['be_crm_attach'] ),
		);
		$about      = isset( $_POST['be_crm_organisation'] ) ? absint( $_POST['be_crm_organisation'] ) : 0;
		// phpcs:enable

		$record = in_array( $entity_key, self::ENTITIES, true ) ? Entities::get( $entity_key )->repository()->find( $id ) : null;
		if ( ! $record ) {
			Notices::add( 'error', __( 'That record no longer exists.', 'business-equip-crm' ) );
			return Router::url();
		}

		$organisation = self::organisations( $entity_key, $record )[ $about ] ?? null;
		$recipient    = $organisation ? self::recipients( $entity_key, $record, $organisation )[ $values['to'] ] ?? null : null;
		$result       = $recipient
			? self::save_draft( $recipient, $organisation, $values )
			: new \WP_Error( 'be_crm_email_to', __( 'Please choose who the email is to.', 'business-equip-crm' ) );

		if ( is_wp_error( $result ) ) {
			/* translators: %s: reason. */
			Notices::add( 'error', sprintf( __( 'No draft was created. %s', 'business-equip-crm' ), $result->get_error_message() ) );
			Notices::set_form_state( array(), $values );
			return self::url( $entity_key, $id, $about );
		}

		if ( ! Interactions::record_draft( $recipient, (int) $organisation['id'], $result ) ) {
			Notices::add( 'error', __( 'The draft was created in Gmail, but it could not be added to Interactions. Please add it there yourself.', 'business-equip-crm' ) );
		}

		Notices::add(
			'success',
			/* translators: %s: email address. */
			sprintf( __( 'Draft to %s created in Gmail. It has not been sent: check it there and press Send. It is in Interactions, marked as a draft.', 'business-equip-crm' ), $recipient['email'] ),
			Gmail_Client::drafts_url(),
			__( 'Open Gmail drafts', 'business-equip-crm' )
		);

		return Router::with_from( Router::url( $entity_key, $id ) );
	}

	/**
	 * Check the form, collect the invoices and save the draft in Gmail.
	 *
	 * @param array{email: string, name: string, first_name: string, note: string, contact_id: int}                       $recipient    Recipient.
	 * @param array<string, mixed>                                                                                        $organisation Organisation the email is about.
	 * @param array{to: string, template: int, subject: string, body: string, invoices: array<int, string>, attach: bool} $values       Submitted values.
	 * @return array{subject: string, text: string, links: array{email: string, draft: string}, attached: string[]}|\WP_Error Final subject and text, links to it in Gmail, and the numbers of the invoices attached.
	 */
	private static function save_draft( array $recipient, array $organisation, array $values ) {
		if ( ! Gmail_Client::is_connected() ) {
			return new \WP_Error( 'be_crm_email_gmail', __( 'Gmail is not connected. Please connect it under Settings.', 'business-equip-crm' ) );
		}
		if ( '' === $values['subject'] || '' === $values['body'] ) {
			return new \WP_Error( 'be_crm_email_empty', __( 'Please enter a subject and a message.', 'business-equip-crm' ) );
		}

		$text    = $values['subject'] . $values['body'];
		$listed  = str_contains( $text, Email_Message::STATEMENT ) || str_contains( $text, Email_Message::OUTSTANDING );
		$account = array(
			'invoices' => array(),
			'credits'  => array(),
		);
		if ( $listed || $values['attach'] ) {
			$account = self::chosen_invoices( $organisation, $values['invoices'] );
			if ( is_wp_error( $account ) ) {
				return $account;
			}
		}

		$files = $values['attach'] ? self::invoice_files( $account['invoices'] ) : array();
		if ( is_wp_error( $files ) ) {
			return $files;
		}

		$email = Email_Message::build( $recipient, (string) $organisation['name'], $values['subject'], $values['body'], $account, $files );
		if ( is_wp_error( $email ) ) {
			return $email;
		}
		if ( strlen( $email['message'] ) > self::MAX_SIZE ) {
			return new \WP_Error( 'be_crm_email_size', __( 'The attached invoices are too large for one email. Please untick some of them.', 'business-equip-crm' ) );
		}

		$saved = Gmail_Client::create_draft( $email['message'] );

		return is_wp_error( $saved ) ? $saved : array(
			'subject'  => $email['subject'],
			'text'     => $email['text'],
			'links'    => $saved,
			'attached' => $files ? array_column( $account['invoices'], 'number' ) : array(),
		);
	}

	/**
	 * The ticked invoices, provided all of them are still outstanding.
	 *
	 * @param array<string, mixed> $organisation Organisation.
	 * @param array<int, string>   $ids          Invoice IDs.
	 * @return array{invoices: array<int, array<string, mixed>>, credits: array<int, array{currency: string, amount: float}>}|\WP_Error
	 */
	private static function chosen_invoices( array $organisation, array $ids ) {
		$ids     = array_unique( $ids );
		$account = self::account( $organisation );
		if ( ! $account['invoices'] ) {
			return new \WP_Error( 'be_crm_email_none_due', __( 'The email lists or attaches invoices, but there are no outstanding invoices for this organisation.', 'business-equip-crm' ) );
		}
		if ( ! $ids ) {
			return new \WP_Error( 'be_crm_email_no_invoices', __( 'The email lists or attaches invoices, but none are ticked.', 'business-equip-crm' ) );
		}

		$chosen = array_values( array_filter( $account['invoices'], static fn( array $invoice ): bool => in_array( $invoice['id'], $ids, true ) ) );
		if ( count( $chosen ) !== count( $ids ) ) {
			return new \WP_Error( 'be_crm_email_invoices_changed', __( 'An invoice you ticked is no longer outstanding. The list below is up to date: please check it and try again.', 'business-equip-crm' ) );
		}

		return array(
			'invoices' => $chosen,
			// Credit belongs to the account as a whole, so it only counts against all of the invoices.
			'credits'  => count( $chosen ) === count( $account['invoices'] ) ? $account['credits'] : array(),
		);
	}

	/**
	 * PDF files of invoices, from Xero.
	 *
	 * @param array<int, array<string, mixed>> $invoices Invoices.
	 * @return array<string, string>|\WP_Error File name => contents.
	 */
	private static function invoice_files( array $invoices ) {
		if ( count( $invoices ) > self::MAX_FILES ) {
			/* translators: %d: number of invoices. */
			return new \WP_Error( 'be_crm_email_too_many', sprintf( __( 'At most %d invoices can be attached to one email. Please untick some of them.', 'business-equip-crm' ), self::MAX_FILES ) );
		}

		$files = array();
		foreach ( $invoices as $invoice ) {
			$pdf = Xero_Client::invoice_pdf( $invoice['id'] );
			if ( is_wp_error( $pdf ) ) {
				/* translators: 1: invoice number, 2: reason. */
				return new \WP_Error( $pdf->get_error_code(), sprintf( __( 'Invoice %1$s could not be attached: %2$s', 'business-equip-crm' ), $invoice['number'], $pdf->get_error_message() ) );
			}

			$name = sanitize_file_name( '' !== $invoice['number'] ? $invoice['number'] : $invoice['id'] );
			if ( isset( $files[ $name . '.pdf' ] ) ) {
				$name .= '-' . substr( $invoice['id'], 0, 8 );
			}
			$files[ $name . '.pdf' ] = $pdf;
		}

		return $files;
	}
}
