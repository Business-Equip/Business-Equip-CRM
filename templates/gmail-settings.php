<?php
/**
 * Gmail section of the Settings screen.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{
 *     can_manage: bool,
 *     client_id: string,
 *     has_secret: bool,
 *     has_credentials: bool,
 *     connected: bool,
 *     email: string,
 *     connected_at: int,
 *     redirect_uri: string
 * } $data
 */

use BusinessEquip\CRM\Controller;
use BusinessEquip\CRM\Router;

defined( 'ABSPATH' ) || exit;
?>
<section class="be-crm__section" id="be-crm-gmail">
	<h3><?php esc_html_e( 'Gmail', 'business-equip-crm' ); ?></h3>
	<p class="be-crm__muted"><?php esc_html_e( 'Lets the CRM save draft emails in your Gmail. You check and send each one in Gmail: the CRM only creates drafts and has no way to send. Google has no permission for drafts alone, so its consent page also mentions sending. The CRM cannot read your other mail.', 'business-equip-crm' ); ?></p>

	<ul class="be-crm__checklist">
		<li class="<?php echo esc_attr( $data['has_credentials'] ? 'is-ok' : 'is-missing' ); ?>">
			<?php $data['has_credentials'] ? esc_html_e( 'Connection details: saved.', 'business-equip-crm' ) : esc_html_e( 'Connection details: not entered yet.', 'business-equip-crm' ); ?>
		</li>
		<li class="<?php echo esc_attr( $data['connected'] ? 'is-ok' : 'is-missing' ); ?>">
			<?php
			if ( $data['connected'] ) {
				echo esc_html(
					sprintf(
						/* translators: 1: email address, 2: date. */
						__( 'Connected to %1$s since %2$s. Drafts made by any CRM user are saved there.', 'business-equip-crm' ),
						$data['email'],
						wp_date( get_option( 'date_format' ), $data['connected_at'] )
					)
				);
			} else {
				esc_html_e( 'Not connected.', 'business-equip-crm' );
			}
			?>
		</li>
	</ul>

	<?php if ( ! $data['can_manage'] ) : ?>
		<p class="be-crm__muted"><?php esc_html_e( 'Only an administrator can change the Gmail connection.', 'business-equip-crm' ); ?></p>
	<?php else : ?>
		<?php if ( $data['has_credentials'] ) : ?>
			<div class="be-crm__xero-actions">
				<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
					<?php Controller::form_fields( 'gmail_connect' ); ?>
					<button type="submit" class="be-crm__button<?php echo $data['connected'] ? '' : ' be-crm__button--primary'; ?>"><?php $data['connected'] ? esc_html_e( 'Reconnect', 'business-equip-crm' ) : esc_html_e( 'Connect to Gmail', 'business-equip-crm' ); ?></button>
				</form>
				<?php if ( $data['connected'] ) : ?>
					<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
						<?php Controller::form_fields( 'gmail_disconnect' ); ?>
						<button type="submit" class="be-crm__button be-crm__button--danger" data-confirm="<?php esc_attr_e( 'Disconnect Gmail? Drafts already saved stay in Gmail, but no more can be created until you connect again.', 'business-equip-crm' ); ?>"><?php esc_html_e( 'Disconnect', 'business-equip-crm' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<details class="be-crm__xero-details" <?php echo $data['has_credentials'] ? '' : 'open'; ?>>
			<summary><?php esc_html_e( 'Connection details', 'business-equip-crm' ); ?></summary>

			<ol class="be-crm__steps">
				<li>
					<a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Create a project in Google Cloud', 'business-equip-crm' ); ?></a>,
					<?php esc_html_e( 'signed in with the Google account you send email from. Name it, for example, Business Equip CRM.', 'business-equip-crm' ); ?>
				</li>
				<li>
					<?php esc_html_e( 'With that project selected,', 'business-equip-crm' ); ?>
					<a href="https://console.cloud.google.com/apis/library/gmail.googleapis.com" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'turn on the Gmail API', 'business-equip-crm' ); ?></a>.
				</li>
				<li>
					<a href="https://console.cloud.google.com/auth/overview" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Google Auth Platform', 'business-equip-crm' ); ?></a>
					<?php esc_html_e( 'and press Get started. For the audience choose Internal if it is offered (Google Workspace), otherwise Personal. Do not choose External: while it is in testing, Google ends the connection every 7 days.', 'business-equip-crm' ); ?>
				</li>
				<li>
					<?php esc_html_e( 'Under Clients press Create client, choose Web application, and add this authorised redirect URI, exactly as shown:', 'business-equip-crm' ); ?>
					<br><code class="be-crm__code"><?php echo esc_html( $data['redirect_uri'] ); ?></code>
				</li>
				<li><?php esc_html_e( 'Copy the client ID and client secret and paste both below. Google shows the secret only once.', 'business-equip-crm' ); ?></li>
				<li><?php esc_html_e( 'Save, then press Connect to Gmail and allow access. A new client can take a few minutes to start working.', 'business-equip-crm' ); ?></li>
			</ol>

			<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" autocomplete="off">
				<?php Controller::form_fields( 'gmail_save' ); ?>
				<div class="be-crm__fields">
					<div class="be-crm__field">
						<label for="be-crm-gmail-client-id"><?php esc_html_e( 'Client ID', 'business-equip-crm' ); ?></label>
						<input type="text" id="be-crm-gmail-client-id" name="be_crm_gmail_client_id" value="<?php echo esc_attr( $data['client_id'] ); ?>" required autocomplete="off" spellcheck="false">
					</div>
					<div class="be-crm__field">
						<label for="be-crm-gmail-client-secret"><?php esc_html_e( 'Client secret', 'business-equip-crm' ); ?></label>
						<input type="password" id="be-crm-gmail-client-secret" name="be_crm_gmail_client_secret" value="" autocomplete="new-password" <?php echo $data['has_secret'] ? '' : 'required'; ?>>
						<?php if ( $data['has_secret'] ) : ?>
							<p class="be-crm__hint"><?php esc_html_e( 'Saved, and not shown again. Leave empty to keep it.', 'business-equip-crm' ); ?></p>
						<?php endif; ?>
					</div>
				</div>
				<button type="submit" class="be-crm__button be-crm__button--primary"><?php esc_html_e( 'Save connection details', 'business-equip-crm' ); ?></button>
			</form>
		</details>
	<?php endif; ?>
</section>
