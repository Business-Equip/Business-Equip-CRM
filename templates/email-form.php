<?php
/**
 * Form for a draft email to an organisation or contact.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{
 *     entity: \BusinessEquip\CRM\Entity,
 *     record: array<string, mixed>,
 *     organisation_id: int,
 *     organisations: array<int, string>,
 *     connected: bool,
 *     mailbox: string,
 *     recipients: array<string, array{email: string, name: string, first_name: string, note: string}>,
 *     placeholders: array<string, array<string, string>>,
 *     templates: array<int, array{id: int, name: string, subject: string, body: string, attach_invoices: bool}>,
 *     signature: string,
 *     account: array{linked: bool, invoices: array<int, array<string, mixed>>, credits: array<int, array{currency: string, amount: float}>, updated_at: int, error: string}|null,
 *     old: array<string, mixed>|null
 * } $data
 */

use BusinessEquip\CRM\Controller;
use BusinessEquip\CRM\Email_Templates;
use BusinessEquip\CRM\Emails;
use BusinessEquip\CRM\Gmail_Settings;
use BusinessEquip\CRM\Router;
use BusinessEquip\CRM\Xero_Accounts;

defined( 'ABSPATH' ) || exit;

$be_crm_entity  = $data['entity'];
$be_crm_id      = (int) $data['record']['id'];
$be_crm_name    = $be_crm_entity->title( $data['record'] );
$be_crm_back    = Router::with_from( Router::url( $be_crm_entity->key, $be_crm_id ) );
$be_crm_account = $data['account'];
$be_crm_old     = $data['old'];
?>
<p class="be-crm__breadcrumb">
	<a href="<?php echo esc_url( $be_crm_back ); ?>">&larr; <?php echo esc_html( $be_crm_name ); ?></a>
</p>

<header class="be-crm__header">
	<?php /* translators: %s: name of the organisation or contact. */ ?>
	<h2 class="be-crm__title"><?php echo esc_html( sprintf( __( 'Email %s', 'business-equip-crm' ), $be_crm_name ) ); ?></h2>
</header>

<?php if ( ! $data['connected'] ) : ?>
	<div class="be-crm__notice be-crm__notice--warning">
		<?php esc_html_e( 'Gmail is not connected yet, so there is nowhere to save the draft.', 'business-equip-crm' ); ?>
		<a href="<?php echo esc_url( Gmail_Settings::url() ); ?>"><?php esc_html_e( 'Connect Gmail in Settings', 'business-equip-crm' ); ?></a>
	</div>
	<?php return; ?>
<?php endif; ?>

<?php if ( count( $data['organisations'] ) > 1 ) : ?>
	<form method="get" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__toolbar">
		<?php
		// A GET form drops the query string of its address, so repeat it.
		wp_parse_str( (string) wp_parse_url( Emails::url( $be_crm_entity->key, $be_crm_id ), PHP_URL_QUERY ), $be_crm_query );
		?>
		<?php foreach ( $be_crm_query as $be_crm_key => $be_crm_value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $be_crm_key ); ?>" value="<?php echo esc_attr( $be_crm_value ); ?>">
		<?php endforeach; ?>
		<label for="be-crm-email-organisation"><?php esc_html_e( 'About', 'business-equip-crm' ); ?></label>
		<select id="be-crm-email-organisation" name="<?php echo esc_attr( Emails::ORGANISATION_ARG ); ?>" data-auto-submit>
			<?php foreach ( $data['organisations'] as $be_crm_key => $be_crm_value ) : ?>
				<option value="<?php echo esc_attr( (string) $be_crm_key ); ?>" <?php selected( $data['organisation_id'], $be_crm_key ); ?>><?php echo esc_html( $be_crm_value ); ?></option>
			<?php endforeach; ?>
		</select>
		<noscript><button type="submit" class="be-crm__button"><?php esc_html_e( 'Change', 'business-equip-crm' ); ?></button></noscript>
	</form>
<?php endif; ?>

<?php if ( ! $data['recipients'] ) : ?>
	<div class="be-crm__notice be-crm__notice--warning">
		<?php 'contacts' === $be_crm_entity->key ? esc_html_e( 'This contact has no email address.', 'business-equip-crm' ) : esc_html_e( 'Neither this organisation nor any of its current contacts has an email address.', 'business-equip-crm' ); ?>
		<a href="<?php echo esc_url( Router::with_from( Router::url( $be_crm_entity->key, $be_crm_id, array( Router::DO_ARG => 'edit' ) ) ) ); ?>"><?php esc_html_e( 'Add one', 'business-equip-crm' ); ?></a>
	</div>
	<?php return; ?>
<?php endif; ?>

<?php
$be_crm_data = array(
	'templates'    => (object) array_map(
		static fn( array $template ): array => array(
			'subject' => $template['subject'],
			'body'    => $template['body'],
			'attach'  => $template['attach_invoices'],
		),
		$data['templates']
	),
	'signature'    => $data['signature'],
	'placeholders' => $data['placeholders'],
	'keep'         => null !== $be_crm_old,
);
?>
<form class="be-crm__form" method="post" action="<?php echo esc_url( Router::base_url() ); ?>" data-email="<?php echo esc_attr( (string) wp_json_encode( $be_crm_data ) ); ?>" data-replace="<?php esc_attr_e( 'Replace the subject and message you have written?', 'business-equip-crm' ); ?>">
	<?php Controller::form_fields( 'email_draft' ); ?>
	<input type="hidden" name="be_crm_entity" value="<?php echo esc_attr( $be_crm_entity->key ); ?>">
	<input type="hidden" name="be_crm_id" value="<?php echo esc_attr( (string) $be_crm_id ); ?>">
	<input type="hidden" name="be_crm_organisation" value="<?php echo esc_attr( (string) $data['organisation_id'] ); ?>">

	<div class="be-crm__fields be-crm__fields--two">
		<div class="be-crm__field">
			<label for="be-crm-email-to"><?php esc_html_e( 'To', 'business-equip-crm' ); ?></label>
			<select id="be-crm-email-to" name="be_crm_to" required>
				<?php foreach ( $data['recipients'] as $be_crm_key => $be_crm_recipient ) : ?>
					<option value="<?php echo esc_attr( $be_crm_key ); ?>" <?php selected( $be_crm_old['to'] ?? '', $be_crm_key ); ?>>
						<?php echo esc_html( $be_crm_recipient['name'] . ' <' . $be_crm_recipient['email'] . '>' . ( '' !== $be_crm_recipient['note'] ? ' (' . $be_crm_recipient['note'] . ')' : '' ) ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
		<div class="be-crm__field">
			<label for="be-crm-email-template"><?php esc_html_e( 'Template', 'business-equip-crm' ); ?></label>
			<select id="be-crm-email-template" name="be_crm_template" autocomplete="off">
				<option value="0"><?php esc_html_e( 'None: write your own', 'business-equip-crm' ); ?></option>
				<?php foreach ( $data['templates'] as $be_crm_template ) : ?>
					<option value="<?php echo esc_attr( (string) $be_crm_template['id'] ); ?>" <?php selected( $be_crm_old['template'] ?? 0, $be_crm_template['id'] ); ?>><?php echo esc_html( $be_crm_template['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<p class="be-crm__hint"><a href="<?php echo esc_url( Email_Templates::url() ); ?>"><?php esc_html_e( 'Edit templates and signature', 'business-equip-crm' ); ?></a></p>
		</div>
		<div class="be-crm__field be-crm__field--textarea">
			<label for="be-crm-email-subject"><?php esc_html_e( 'Subject', 'business-equip-crm' ); ?></label>
			<input type="text" id="be-crm-email-subject" name="be_crm_subject" maxlength="191" value="<?php echo esc_attr( $be_crm_old['subject'] ?? '' ); ?>" required autocomplete="off">
		</div>
		<div class="be-crm__field be-crm__field--textarea">
			<label for="be-crm-email-body"><?php esc_html_e( 'Message', 'business-equip-crm' ); ?></label>
			<textarea id="be-crm-email-body" name="be_crm_body" rows="14" required autocomplete="off"><?php echo esc_textarea( $be_crm_old['body'] ?? '' ); ?></textarea>
			<?php if ( $be_crm_account['invoices'] ) : ?>
				<p class="be-crm__hint"><?php esc_html_e( '{statement} becomes a table of the invoices ticked below, with the total. {outstanding} becomes the total alone.', 'business-equip-crm' ); ?></p>
			<?php endif; ?>
		</div>
	</div>

	<section class="be-crm__section">
		<h3><?php esc_html_e( 'Outstanding invoices', 'business-equip-crm' ); ?></h3>
		<?php if ( '' !== $be_crm_account['error'] ) : ?>
			<div class="be-crm__notice be-crm__notice--warning">
				<?php echo esc_html( $be_crm_account['error'] ); ?>
				<?php
				if ( $be_crm_account['updated_at'] ) {
					/* translators: %s: date and time. */
					echo esc_html( sprintf( __( 'These invoices were last updated %s, so check that none has been paid since.', 'business-equip-crm' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $be_crm_account['updated_at'] ) ) );
				}
				?>
			</div>
		<?php endif; ?>

		<?php if ( ! $be_crm_account['linked'] ) : ?>
			<?php /* translators: %s: name of the organisation. */ ?>
			<p class="be-crm__muted"><?php echo esc_html( sprintf( __( '%s is not linked to Xero, so its invoices cannot be listed or attached.', 'business-equip-crm' ), $data['organisations'][ $data['organisation_id'] ] ) ); ?></p>
		<?php elseif ( ! $be_crm_account['invoices'] ) : ?>
			<p class="be-crm__empty"><?php esc_html_e( 'No outstanding invoices.', 'business-equip-crm' ); ?></p>
		<?php else : ?>
			<div class="be-crm__table-wrap">
				<table class="be-crm__table">
					<thead>
						<tr>
							<th scope="col"><input type="checkbox" data-select-all=".be-crm__email-pick" aria-label="<?php esc_attr_e( 'Select all', 'business-equip-crm' ); ?>" autocomplete="off" <?php checked( null === $be_crm_old ); ?>></th>
							<th scope="col"><?php esc_html_e( 'Invoice', 'business-equip-crm' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Date', 'business-equip-crm' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Due date', 'business-equip-crm' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'business-equip-crm' ); ?></th>
							<th scope="col" class="be-crm__num"><?php esc_html_e( 'Due', 'business-equip-crm' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $be_crm_account['invoices'] as $be_crm_invoice ) : ?>
							<?php $be_crm_pick = 'be-crm-email-' . $be_crm_invoice['id']; ?>
							<tr class="<?php echo Xero_Accounts::is_overdue( $be_crm_invoice ) ? 'is-overdue' : ''; ?>">
								<td><input type="checkbox" class="be-crm__email-pick" id="<?php echo esc_attr( $be_crm_pick ); ?>" name="be_crm_invoices[]" value="<?php echo esc_attr( $be_crm_invoice['id'] ); ?>" autocomplete="off" <?php checked( null === $be_crm_old || in_array( $be_crm_invoice['id'], $be_crm_old['invoices'] ?? array(), true ) ); ?>></td>
								<td><label for="<?php echo esc_attr( $be_crm_pick ); ?>"><?php echo esc_html( $be_crm_invoice['number'] ); ?></label></td>
								<td><?php echo esc_html( '' !== $be_crm_invoice['date'] ? mysql2date( 'j M Y', $be_crm_invoice['date'] ) : '—' ); ?></td>
								<td><?php echo esc_html( '' !== $be_crm_invoice['due_date'] ? mysql2date( 'j M Y', $be_crm_invoice['due_date'] ) : '—' ); ?></td>
								<td><?php echo esc_html( Xero_Accounts::status_label( $be_crm_invoice ) ); ?></td>
								<td class="be-crm__num"><?php echo esc_html( Xero_Accounts::money( $be_crm_invoice['due'], $be_crm_invoice['currency'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<p class="be-crm__email-attach">
				<label><input type="checkbox" name="be_crm_attach" value="1" autocomplete="off" <?php checked( ! empty( $be_crm_old['attach'] ) ); ?>> <?php esc_html_e( 'Attach the ticked invoices as PDFs from Xero', 'business-equip-crm' ); ?></label>
			</p>
			<?php if ( $be_crm_account['credits'] ) : ?>
				<p class="be-crm__hint"><?php esc_html_e( 'This organisation has credit notes that are not used yet. The statement takes them off the total when all invoices are ticked.', 'business-equip-crm' ); ?></p>
			<?php endif; ?>
		<?php endif; ?>
	</section>

	<p class="be-crm__actions">
		<button type="submit" class="be-crm__button be-crm__button--primary" data-busy="<?php esc_attr_e( 'Creating draft…', 'business-equip-crm' ); ?>"><?php esc_html_e( 'Create draft in Gmail', 'business-equip-crm' ); ?></button>
		<a class="be-crm__button" href="<?php echo esc_url( $be_crm_back ); ?>"><?php esc_html_e( 'Cancel', 'business-equip-crm' ); ?></a>
	</p>
	<?php /* translators: %s: email address. */ ?>
	<p class="be-crm__muted"><?php echo esc_html( sprintf( __( 'The draft is saved in %s. Nothing is sent until you press Send in Gmail.', 'business-equip-crm' ), $data['mailbox'] ) ); ?></p>
</form>
