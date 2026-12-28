<?php
/**
 * Xero section of the Settings screen.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{
 *     can_manage: bool,
 *     client_id: string,
 *     has_secret: bool,
 *     has_credentials: bool,
 *     signed_in: bool,
 *     connected: bool,
 *     tenant_id: string,
 *     tenant_name: string,
 *     tenants: array<string, string>,
 *     connected_at: int,
 *     redirect_uri: string,
 *     sync: array{synced_at: int, error: string}
 * } $data
 */

use BusinessEquip\CRM\Controller;
use BusinessEquip\CRM\Router;

defined( 'ABSPATH' ) || exit;
?>
<section class="be-crm__section" id="be-crm-xero">
	<h3><?php esc_html_e( 'Xero', 'business-equip-crm' ); ?></h3>
	<p class="be-crm__muted"><?php esc_html_e( 'Shows each organisation\'s outstanding balance and sales invoices from Xero. The connection is read-only: the CRM cannot add, change or delete anything in Xero.', 'business-equip-crm' ); ?></p>

	<ul class="be-crm__checklist">
		<li class="<?php echo esc_attr( $data['has_credentials'] ? 'is-ok' : 'is-missing' ); ?>">
			<?php $data['has_credentials'] ? esc_html_e( 'Connection details: saved.', 'business-equip-crm' ) : esc_html_e( 'Connection details: not entered yet.', 'business-equip-crm' ); ?>
		</li>
		<li class="<?php echo esc_attr( $data['connected'] ? 'is-ok' : 'is-missing' ); ?>">
			<?php
			if ( $data['connected'] ) {
				echo esc_html(
					sprintf(
						/* translators: 1: name of the Xero organisation, 2: date. */
						__( 'Connected to %1$s since %2$s.', 'business-equip-crm' ),
						$data['tenant_name'],
						wp_date( get_option( 'date_format' ), $data['connected_at'] )
					)
				);
			} elseif ( $data['signed_in'] ) {
				esc_html_e( 'Signed in to Xero, but no Xero organisation is chosen.', 'business-equip-crm' );
			} else {
				esc_html_e( 'Not connected.', 'business-equip-crm' );
			}
			?>
		</li>
		<?php if ( $data['connected'] ) : ?>
			<li class="<?php echo esc_attr( $data['sync']['synced_at'] && '' === $data['sync']['error'] ? 'is-ok' : 'is-missing' ); ?>">
				<?php
				echo esc_html(
					$data['sync']['synced_at']
						/* translators: %s: date and time. */
						? sprintf( __( 'Figures updated daily. Last updated %s.', 'business-equip-crm' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $data['sync']['synced_at'] ) )
						: __( 'Figures updated daily. The first update has not finished yet.', 'business-equip-crm' )
				);
				echo esc_html( '' === $data['sync']['error'] ? '' : ' ' . $data['sync']['error'] );
				?>
			</li>
		<?php endif; ?>
	</ul>

	<?php if ( ! $data['can_manage'] ) : ?>
		<p class="be-crm__muted"><?php esc_html_e( 'Only an administrator can change the Xero connection.', 'business-equip-crm' ); ?></p>
	<?php else : ?>
		<?php if ( $data['signed_in'] && ( ! $data['connected'] || count( $data['tenants'] ) > 1 ) ) : ?>
			<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__toolbar">
				<?php Controller::form_fields( 'xero_tenant' ); ?>
				<label for="be-crm-xero-tenant"><?php esc_html_e( 'Xero organisation', 'business-equip-crm' ); ?></label>
				<select id="be-crm-xero-tenant" name="be_crm_xero_tenant" required>
					<option value=""><?php esc_html_e( '— Select —', 'business-equip-crm' ); ?></option>
					<?php foreach ( $data['tenants'] as $be_crm_tenant_id => $be_crm_tenant_name ) : ?>
						<option value="<?php echo esc_attr( $be_crm_tenant_id ); ?>" <?php selected( $data['tenant_id'], $be_crm_tenant_id ); ?>><?php echo esc_html( $be_crm_tenant_name ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="be-crm__button"><?php esc_html_e( 'Use this organisation', 'business-equip-crm' ); ?></button>
			</form>
		<?php endif; ?>

		<?php if ( $data['has_credentials'] ) : ?>
			<div class="be-crm__xero-actions">
				<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
					<?php Controller::form_fields( 'xero_connect' ); ?>
					<button type="submit" class="be-crm__button<?php echo $data['signed_in'] ? '' : ' be-crm__button--primary'; ?>"><?php $data['signed_in'] ? esc_html_e( 'Reconnect', 'business-equip-crm' ) : esc_html_e( 'Connect to Xero', 'business-equip-crm' ); ?></button>
				</form>
				<?php if ( $data['signed_in'] ) : ?>
					<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
						<?php Controller::form_fields( 'xero_disconnect' ); ?>
						<button type="submit" class="be-crm__button be-crm__button--danger" data-confirm="<?php esc_attr_e( 'Disconnect Xero? Balances and invoices will no longer be shown until you connect again.', 'business-equip-crm' ); ?>"><?php esc_html_e( 'Disconnect', 'business-equip-crm' ); ?></button>
					</form>
				<?php endif; ?>
				<?php do_action( 'be_crm_xero_settings_actions' ); ?>
			</div>
		<?php endif; ?>

		<details class="be-crm__xero-details" <?php echo $data['has_credentials'] ? '' : 'open'; ?>>
			<summary><?php esc_html_e( 'Connection details', 'business-equip-crm' ); ?></summary>

			<ol class="be-crm__steps">
				<li>
					<a href="https://developer.xero.com/app/manage" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open My Apps on Xero\'s developer site', 'business-equip-crm' ); ?></a>
					<?php esc_html_e( 'and sign in with your Xero login. Press New app and choose Web app. Use an app only for this CRM.', 'business-equip-crm' ); ?>
				</li>
				<li>
					<?php esc_html_e( 'Enter this redirect URI, exactly as shown:', 'business-equip-crm' ); ?>
					<br><code class="be-crm__code"><?php echo esc_html( $data['redirect_uri'] ); ?></code>
				</li>
				<li><?php esc_html_e( 'On the app\'s Configuration page, copy the client ID, generate a client secret, and paste both below.', 'business-equip-crm' ); ?></li>
				<li><?php esc_html_e( 'Save, then press Connect to Xero and choose your organisation.', 'business-equip-crm' ); ?></li>
			</ol>

			<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" autocomplete="off">
				<?php Controller::form_fields( 'xero_save' ); ?>
				<div class="be-crm__fields">
					<div class="be-crm__field">
						<label for="be-crm-xero-client-id"><?php esc_html_e( 'Client ID', 'business-equip-crm' ); ?></label>
						<input type="text" id="be-crm-xero-client-id" name="be_crm_xero_client_id" value="<?php echo esc_attr( $data['client_id'] ); ?>" required autocomplete="off" spellcheck="false">
					</div>
					<div class="be-crm__field">
						<label for="be-crm-xero-client-secret"><?php esc_html_e( 'Client secret', 'business-equip-crm' ); ?></label>
						<input type="password" id="be-crm-xero-client-secret" name="be_crm_xero_client_secret" value="" autocomplete="new-password" <?php echo $data['has_secret'] ? '' : 'required'; ?>>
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
