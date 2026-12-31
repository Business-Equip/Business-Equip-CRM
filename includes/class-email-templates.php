<?php
/**
 * Templates and signature for draft emails, edited on the Settings screen.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.

/**
 * Stores the templates and handles their part of the Settings screen.
 */
final class Email_Templates {

	/**
	 * Table, without its prefix.
	 */
	public const TABLE = 'email_templates';

	/**
	 * Option holding the signature.
	 */
	public const SIGNATURE_OPTION = 'be_crm_email_signature';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'be_crm_settings_sections', array( $this, 'section' ), 21 );
		add_filter( 'be_crm_operations', array( $this, 'add_operations' ) );
	}

	/**
	 * Every template, by name.
	 *
	 * @return array<int, array{id: int, name: string, subject: string, body: string, attach_invoices: bool}> Keyed by ID.
	 */
	public static function all(): array {
		global $wpdb;

		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY name, id', Schema::table_name( self::TABLE ) ), ARRAY_A );

		$templates = array();
		foreach ( $rows as $row ) {
			$templates[ (int) $row['id'] ] = array(
				'id'              => (int) $row['id'],
				'name'            => (string) $row['name'],
				'subject'         => (string) $row['subject'],
				'body'            => (string) $row['body'],
				'attach_invoices' => (bool) $row['attach_invoices'],
			);
		}

		return $templates;
	}

	/**
	 * Text put at the end of every new email.
	 *
	 * @return string
	 */
	public static function signature(): string {
		return (string) get_option( self::SIGNATURE_OPTION, '' );
	}

	/**
	 * Text from a form, as typed: only invalid characters are removed and line ends made the same.
	 *
	 * WordPress's own text cleaning would drop things that belong in an email, such as
	 * "<" and the "%20" in a web address. The text is escaped wherever it is shown.
	 *
	 * @param mixed $value Unslashed value.
	 * @return string
	 */
	public static function clean( $value ): string {
		$text = is_string( $value ) ? wp_check_invalid_utf8( $value ) : '';
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );

		return trim( (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text ) );
	}

	/**
	 * The same for text on a single line, such as a subject.
	 *
	 * @param mixed $value Unslashed value.
	 * @return string
	 */
	public static function clean_line( $value ): string {
		return mb_substr( (string) preg_replace( '/\s+/u', ' ', self::clean( $value ) ), 0, 191 );
	}

	/**
	 * Add the first template, unless there are some already.
	 *
	 * @return void
	 */
	public static function seed(): void {
		if ( self::all() ) {
			return;
		}

		// Stored untranslated: this can run before translations may load.
		self::store(
			0,
			array(
				'name'            => 'Statement of outstanding invoices',
				'subject'         => 'Statement of outstanding invoices for {organisation}',
				'body'            => "Hello {first_name},\n\nPlease find below a statement of the outstanding invoices for {organisation} as of {date}.\n\n{statement}\n\nIf you have paid any of these in the last few days, thank you, and please ignore them. If you have any questions, just reply to this email.",
				'attach_invoices' => 1,
			)
		);
	}

	/**
	 * Add or change a template.
	 *
	 * @param int                  $id   Template ID, or 0 to add one.
	 * @param array<string, mixed> $data Name, subject, body and attach_invoices.
	 * @return bool
	 */
	private static function store( int $id, array $data ): bool {
		global $wpdb;

		$now                = current_time( 'mysql', true );
		$table              = Schema::table_name( self::TABLE );
		$data['updated_at'] = $now;
		$formats            = array( '%s', '%s', '%s', '%d', '%s' );
		if ( $id ) {
			return false !== $wpdb->update( $table, $data, array( 'id' => $id ), $formats, array( '%d' ) );
		}

		$data['created_at'] = $now;
		$data['created_by'] = get_current_user_id();

		return (bool) $wpdb->insert( $table, $data, array_merge( $formats, array( '%s', '%d' ) ) );
	}

	/**
	 * Show the section on the Settings screen.
	 *
	 * @return void
	 */
	public function section(): void {
		View::output(
			'email-templates',
			array(
				'templates' => self::all(),
				'signature' => self::signature(),
			)
		);
	}

	/**
	 * Register the form handlers.
	 *
	 * @param array<string, callable> $operations Operations.
	 * @return array<string, callable>
	 */
	public function add_operations( array $operations ): array {
		$operations['email_template_save']   = array( $this, 'save' );
		$operations['email_template_delete'] = array( $this, 'delete' );
		$operations['email_signature_save']  = array( $this, 'save_signature' );

		return $operations;
	}

	/**
	 * Address of the section on the Settings screen.
	 *
	 * @return string
	 */
	public static function url(): string {
		return Router::url( 'settings' ) . '#be-crm-email-templates';
	}

	/**
	 * Add or change a template (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function save(): string {
		$id   = isset( $_POST['be_crm_template_id'] ) ? absint( $_POST['be_crm_template_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$data = array(
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by Controller::handle(); cleaned by clean_line().
			'name'            => self::clean_line( wp_unslash( $_POST['be_crm_name'] ?? '' ) ),
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by Controller::handle(); cleaned by clean_line().
			'subject'         => self::clean_line( wp_unslash( $_POST['be_crm_subject'] ?? '' ) ),
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by Controller::handle(); cleaned by clean().
			'body'            => self::clean( wp_unslash( $_POST['be_crm_body'] ?? '' ) ),
			'attach_invoices' => empty( $_POST['be_crm_attach'] ) ? 0 : 1, // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		);

		if ( $id && ! isset( self::all()[ $id ] ) ) {
			Notices::add( 'error', __( 'That record no longer exists.', 'business-equip-crm' ) );
		} elseif ( '' === $data['name'] || '' === $data['subject'] || '' === $data['body'] ) {
			Notices::add( 'error', __( 'Please enter a name, a subject and a message for the template.', 'business-equip-crm' ) );
		} elseif ( self::store( $id, $data ) ) {
			/* translators: %s: entry name. */
			Notices::add( 'success', sprintf( __( '"%s" saved.', 'business-equip-crm' ), $data['name'] ) );
		} else {
			Notices::add( 'error', __( 'Sorry, the record could not be saved.', 'business-equip-crm' ) );
		}

		return self::url();
	}

	/**
	 * Delete a template (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function delete(): string {
		global $wpdb;

		$id       = isset( $_POST['be_crm_template_id'] ) ? absint( $_POST['be_crm_template_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$template = self::all()[ $id ] ?? null;
		if ( $template && $wpdb->delete( Schema::table_name( self::TABLE ), array( 'id' => $id ), array( '%d' ) ) ) {
			/* translators: %s: entry name. */
			Notices::add( 'success', sprintf( __( '"%s" deleted.', 'business-equip-crm' ), $template['name'] ) );
		}

		return self::url();
	}

	/**
	 * Save the signature (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function save_signature(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Verified by Controller::handle(); cleaned by clean().
		update_option( self::SIGNATURE_OPTION, self::clean( wp_unslash( $_POST['be_crm_signature'] ?? '' ) ), false );
		Notices::add( 'success', __( 'Signature saved.', 'business-equip-crm' ) );

		return self::url();
	}
}
