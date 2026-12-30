<?php
/**
 * Email templates and signature on the Settings screen.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{templates: array<int, array{id: int, name: string, subject: string, body: string, attach_invoices: bool}>, signature: string} $data
 */

use BusinessEquip\CRM\Controller;
use BusinessEquip\CRM\Router;

defined( 'ABSPATH' ) || exit;

$be_crm_placeholders = array(
	'{first_name}'   => __( 'first name of the contact, or "there" for an organisation\'s own address', 'business-equip-crm' ),
	'{name}'         => __( 'full name of the contact or organisation', 'business-equip-crm' ),
	'{organisation}' => __( 'name of the organisation', 'business-equip-crm' ),
	'{date}'         => __( 'today\'s date', 'business-equip-crm' ),
	'{statement}'    => __( 'table of the outstanding invoices, with the total', 'business-equip-crm' ),
	'{outstanding}'  => __( 'total outstanding', 'business-equip-crm' ),
);
$be_crm_rows         = $data['templates'];
$be_crm_rows[]       = array(
	'id'              => 0,
	'name'            => '',
	'subject'         => '',
	'body'            => '',
	'attach_invoices' => false,
);
?>
<section class="be-crm__section" id="be-crm-email-templates">
	<h3><?php esc_html_e( 'Email templates', 'business-equip-crm' ); ?></h3>
	<p class="be-crm__muted"><?php esc_html_e( 'Offered when you press Email on an organisation or contact. These are filled in for you:', 'business-equip-crm' ); ?></p>
	<ul class="be-crm__muted">
		<?php foreach ( $be_crm_placeholders as $be_crm_placeholder => $be_crm_meaning ) : ?>
			<li><code><?php echo esc_html( $be_crm_placeholder ); ?></code> <?php echo esc_html( $be_crm_meaning ); ?></li>
		<?php endforeach; ?>
	</ul>

	<?php foreach ( $be_crm_rows as $be_crm_row ) : ?>
		<?php $be_crm_field = 'be-crm-template-' . $be_crm_row['id']; ?>
		<details class="be-crm__xero-details">
			<summary><?php echo esc_html( $be_crm_row['id'] ? $be_crm_row['name'] : __( 'Add a template', 'business-equip-crm' ) ); ?></summary>
			<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>">
				<?php Controller::form_fields( 'email_template_save' ); ?>
				<input type="hidden" name="be_crm_template_id" value="<?php echo esc_attr( (string) $be_crm_row['id'] ); ?>">
				<div class="be-crm__fields be-crm__fields--two">
					<div class="be-crm__field">
						<label for="<?php echo esc_attr( $be_crm_field ); ?>-name"><?php esc_html_e( 'Name', 'business-equip-crm' ); ?></label>
						<input type="text" id="<?php echo esc_attr( $be_crm_field ); ?>-name" name="be_crm_name" maxlength="191" value="<?php echo esc_attr( $be_crm_row['name'] ); ?>" required>
					</div>
					<div class="be-crm__field">
						<label for="<?php echo esc_attr( $be_crm_field ); ?>-subject"><?php esc_html_e( 'Subject', 'business-equip-crm' ); ?></label>
						<input type="text" id="<?php echo esc_attr( $be_crm_field ); ?>-subject" name="be_crm_subject" maxlength="191" value="<?php echo esc_attr( $be_crm_row['subject'] ); ?>" required>
					</div>
					<div class="be-crm__field be-crm__field--textarea">
						<label for="<?php echo esc_attr( $be_crm_field ); ?>-body"><?php esc_html_e( 'Message', 'business-equip-crm' ); ?></label>
						<textarea id="<?php echo esc_attr( $be_crm_field ); ?>-body" name="be_crm_body" rows="10" required><?php echo esc_textarea( $be_crm_row['body'] ); ?></textarea>
					</div>
				</div>
				<p><label><input type="checkbox" name="be_crm_attach" value="1" <?php checked( $be_crm_row['attach_invoices'] ); ?>> <?php esc_html_e( 'Attach the outstanding invoices as PDFs, unless unticked on the email', 'business-equip-crm' ); ?></label></p>
				<button type="submit" class="be-crm__button be-crm__button--primary"><?php esc_html_e( 'Save template', 'business-equip-crm' ); ?></button>
			</form>
			<?php if ( $be_crm_row['id'] ) : ?>
				<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
					<?php Controller::form_fields( 'email_template_delete' ); ?>
					<input type="hidden" name="be_crm_template_id" value="<?php echo esc_attr( (string) $be_crm_row['id'] ); ?>">
					<?php /* translators: %s: entry name. */ ?>
					<button type="submit" class="be-crm__link-button" data-confirm="<?php echo esc_attr( sprintf( __( 'Delete "%s"?', 'business-equip-crm' ), $be_crm_row['name'] ) ); ?>"><?php esc_html_e( 'Delete template', 'business-equip-crm' ); ?></button>
				</form>
			<?php endif; ?>
		</details>
	<?php endforeach; ?>

	<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>">
		<?php Controller::form_fields( 'email_signature_save' ); ?>
		<div class="be-crm__fields">
			<div class="be-crm__field be-crm__field--textarea">
				<label for="be-crm-email-signature"><?php esc_html_e( 'Signature', 'business-equip-crm' ); ?></label>
				<textarea id="be-crm-email-signature" name="be_crm_signature" rows="5"><?php echo esc_textarea( $data['signature'] ); ?></textarea>
				<p class="be-crm__hint"><?php esc_html_e( 'Put at the end of every email written in the CRM. Gmail does not add your Gmail signature to drafts made by other programs.', 'business-equip-crm' ); ?></p>
			</div>
		</div>
		<button type="submit" class="be-crm__button"><?php esc_html_e( 'Save signature', 'business-equip-crm' ); ?></button>
	</form>
</section>
