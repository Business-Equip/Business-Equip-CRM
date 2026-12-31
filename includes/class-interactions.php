<?php
/**
 * Recording emails, calls and meetings with contacts.
 *
 * @package BusinessEquip\CRM
 */

namespace BusinessEquip\CRM;

defined( 'ABSPATH' ) || exit;

/**
 * Starting values, files on the form, and emails written in the CRM.
 */
final class Interactions {

	/**
	 * Entity key.
	 */
	public const ENTITY = 'interactions';

	/**
	 * Label of the link type used for the link to an email.
	 */
	public const EMAIL_LINK = 'Email';

	/**
	 * Longest topic kept.
	 */
	private const TOPIC_LENGTH = 191;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'be_crm_new_record_values', array( $this, 'defaults' ), 10, 2 );
		add_action( 'be_crm_form_fields', array( $this, 'file_field' ), 10, 2 );
		add_action( 'be_crm_saved', array( $this, 'save_files' ), 10, 2 );
		add_action( 'be_crm_single_actions', array( $this, 'sent_button' ), 10, 2 );
		add_filter( 'be_crm_operations', array( $this, 'add_operations' ) );
	}

	/**
	 * New interactions start on today's date.
	 *
	 * @param array<string, mixed> $values Starting values.
	 * @param Entity               $entity Entity.
	 * @return array<string, mixed>
	 */
	public function defaults( array $values, Entity $entity ): array {
		if ( self::ENTITY === $entity->key ) {
			$values['interaction_date'] = current_time( 'Y-m-d' );
		}

		return $values;
	}

	/**
	 * Let files be added while the interaction is being written.
	 *
	 * @param Entity                $entity Entity.
	 * @param array<string, string> $errors Errors from the last attempt.
	 * @return void
	 */
	public function file_field( Entity $entity, array $errors ): void {
		if ( self::ENTITY !== $entity->key || ! Files::supports( self::ENTITY ) ) {
			return;
		}

		View::output( 'file-field', array( 'has_errors' => ! empty( $errors ) ) );
	}

	/**
	 * Save the files chosen on the form. There are none when it was saved another way.
	 *
	 * @param string $entity_key Entity key.
	 * @param int    $id         Record ID.
	 * @return void
	 */
	public function save_files( string $entity_key, int $id ): void {
		if ( self::ENTITY === $entity_key && Files::supports( self::ENTITY ) ) {
			Files::attach_posted( self::ENTITY, $id );
		}
	}

	/**
	 * Record an email the CRM saved as a draft in Gmail.
	 *
	 * The CRM cannot see whether it is sent, so it stays marked as a draft until someone says so.
	 *
	 * @param array{email: string, contact_id: int}                                  $recipient       Recipient.
	 * @param int                                                                    $organisation_id Organisation the email is about.
	 * @param array{subject: string, text: string, link: string, attached: string[]} $email           The draft.
	 * @return bool
	 */
	public static function record_draft( array $recipient, int $organisation_id, array $email ): bool {
		/* translators: %s: email address. */
		$details = sprintf( __( 'To: %s', 'business-equip-crm' ), $recipient['email'] );
		if ( $email['attached'] ) {
			/* translators: %s: list of invoice numbers. */
			$details .= "\n" . sprintf( __( 'Invoices attached: %s', 'business-equip-crm' ), implode( ', ', $email['attached'] ) );
		}

		$links = array();
		if ( '' !== $email['link'] ) {
			$type    = array_search( self::EMAIL_LINK, Links::types( self::ENTITY ), true );
			$links[] = array(
				'type_id' => false === $type ? Links::OTHER : $type,
				'name'    => false === $type ? __( 'Email', 'business-equip-crm' ) : '',
				'url'     => $email['link'],
			);
		}

		$data = array(
			'interaction_date' => current_time( 'Y-m-d' ),
			'type'             => 'email',
			'direction'        => 'outbound',
			'organisation_id'  => $organisation_id,
			'contact_id'       => $recipient['contact_id'] ? $recipient['contact_id'] : null,
			'topic'            => mb_substr( $email['subject'], 0, self::TOPIC_LENGTH ),
			'details'          => $details . "\n\n" . trim( $email['text'] ),
			'is_draft'         => 1,
			'links'            => $links,
		);

		$id = Entities::get( self::ENTITY )->repository()->insert( $data );
		if ( $id ) {
			do_action( 'be_crm_saved', self::ENTITY, $id, $data );
		}

		return $id > 0;
	}

	/**
	 * Show "Mark as sent" on a draft email's page.
	 *
	 * @param Entity               $entity Entity being viewed.
	 * @param array<string, mixed> $record Record.
	 * @return void
	 */
	public function sent_button( Entity $entity, array $record ): void {
		if ( self::ENTITY !== $entity->key || empty( $record['is_draft'] ) ) {
			return;
		}
		?>
		<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
			<?php Controller::form_fields( 'interaction_sent' ); ?>
			<input type="hidden" name="be_crm_id" value="<?php echo esc_attr( (string) $record['id'] ); ?>">
			<button type="submit" class="be-crm__button be-crm__button--primary"><?php esc_html_e( 'Mark as sent', 'business-equip-crm' ); ?></button>
		</form>
		<?php
	}

	/**
	 * Register the "Mark as sent" operation with the controller.
	 *
	 * @param array<string, callable> $operations Operations.
	 * @return array<string, callable>
	 */
	public function add_operations( array $operations ): array {
		$operations['interaction_sent'] = array( $this, 'mark_sent' );

		return $operations;
	}

	/**
	 * Mark a draft email as sent (nonce and capability already checked).
	 *
	 * @return string Redirect URL.
	 */
	public function mark_sent(): string {
		$id         = isset( $_POST['be_crm_id'] ) ? absint( $_POST['be_crm_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by Controller::handle().
		$repository = Entities::get( self::ENTITY )->repository();
		if ( ! $repository->find( $id ) ) {
			Notices::add( 'error', __( 'That record no longer exists.', 'business-equip-crm' ) );
			return Router::url( self::ENTITY );
		}

		if ( $repository->update( $id, array( 'is_draft' => 0 ) ) ) {
			Notices::add( 'success', __( 'Email marked as sent.', 'business-equip-crm' ) );
		} else {
			Notices::add( 'error', __( 'Sorry, the record could not be saved.', 'business-equip-crm' ) );
		}

		return Router::with_from( Router::url( self::ENTITY, $id ) );
	}
}
