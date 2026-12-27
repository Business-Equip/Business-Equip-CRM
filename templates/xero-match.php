<?php
/**
 * Matching organisations to Xero contacts, under Settings.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{
 *     error: string,
 *     linked: int,
 *     matches: array<int, array{organisation: array<string, mixed>, contact: array{id: string, name: string, email: string}, reason: string, taken_by: string}>,
 *     unmatched: array<int, array<string, mixed>>
 * } $data
 */

use BusinessEquip\CRM\Controller;
use BusinessEquip\CRM\Router;
use BusinessEquip\CRM\Xero_Accounts;
use BusinessEquip\CRM\Xero_Settings;

defined( 'ABSPATH' ) || exit;

$be_crm_reasons = array(
	'link'  => __( 'Link to this Xero contact on the organisation', 'business-equip-crm' ),
	'name'  => __( 'Same name', 'business-equip-crm' ),
	'email' => __( 'Same email only: please check', 'business-equip-crm' ),
);
?>
<p class="be-crm__breadcrumb">
	<a href="<?php echo esc_url( Xero_Settings::url() ); ?>">&larr; <?php esc_html_e( 'Settings', 'business-equip-crm' ); ?></a>
</p>

<header class="be-crm__header">
	<h2 class="be-crm__title"><?php esc_html_e( 'Match organisations to Xero', 'business-equip-crm' ); ?></h2>
</header>

<p class="be-crm__muted">
	<?php
	/* translators: %d: number of organisations. */
	echo esc_html( sprintf( _n( '%d organisation is linked to Xero.', '%d organisations are linked to Xero.', $data['linked'], 'business-equip-crm' ), $data['linked'] ) );
	?>
	<?php esc_html_e( 'Check the suggestions below, untick any that are wrong, and link the rest. Nothing is changed in Xero.', 'business-equip-crm' ); ?>
</p>

<?php if ( '' !== $data['error'] ) : ?>
	<div class="be-crm__notice be-crm__notice--error"><?php echo esc_html( $data['error'] ); ?></div>
<?php else : ?>
	<section class="be-crm__section">
		<h3><?php esc_html_e( 'Suggested matches', 'business-equip-crm' ); ?> <span class="be-crm__badge"><?php echo esc_html( (string) count( $data['matches'] ) ); ?></span></h3>
		<?php if ( ! $data['matches'] ) : ?>
			<p class="be-crm__empty"><?php esc_html_e( 'No more suggestions.', 'business-equip-crm' ); ?></p>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>">
				<?php Controller::form_fields( 'xero_match' ); ?>
				<div class="be-crm__table-wrap">
					<table class="be-crm__table">
						<thead>
							<tr>
								<th scope="col"><input type="checkbox" data-select-all=".be-crm__xero-pick" aria-label="<?php esc_attr_e( 'Select all', 'business-equip-crm' ); ?>"></th>
								<th scope="col"><?php esc_html_e( 'Organisation', 'business-equip-crm' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Xero contact', 'business-equip-crm' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Why', 'business-equip-crm' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $data['matches'] as $be_crm_match ) : ?>
								<?php $be_crm_pick = 'be-crm-xero-pick-' . (int) $be_crm_match['organisation']['id']; ?>
								<tr>
									<td><input type="checkbox" class="be-crm__xero-pick" id="<?php echo esc_attr( $be_crm_pick ); ?>" name="be_crm_xero_match[<?php echo esc_attr( (string) $be_crm_match['organisation']['id'] ); ?>]" value="<?php echo esc_attr( $be_crm_match['contact']['id'] ); ?>" <?php checked( 'email' !== $be_crm_match['reason'] && '' === $be_crm_match['taken_by'] ); ?>></td>
									<td><label for="<?php echo esc_attr( $be_crm_pick ); ?>"><?php echo esc_html( $be_crm_match['organisation']['name'] ); ?></label></td>
									<td>
										<?php echo esc_html( $be_crm_match['contact']['name'] ); ?>
										<?php if ( '' !== $be_crm_match['contact']['email'] ) : ?>
											<span class="be-crm__muted"><?php echo esc_html( $be_crm_match['contact']['email'] ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<?php echo esc_html( $be_crm_reasons[ $be_crm_match['reason'] ] ); ?>
										<?php if ( '' !== $be_crm_match['taken_by'] ) : ?>
											<br>
											<?php
											/* translators: %s: name of an organisation. */
											echo esc_html( sprintf( __( 'Already linked to %s', 'business-equip-crm' ), $be_crm_match['taken_by'] ) );
											?>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<p class="be-crm__xero-more"><button type="submit" class="be-crm__button be-crm__button--primary"><?php esc_html_e( 'Link ticked organisations', 'business-equip-crm' ); ?></button></p>
			</form>
		<?php endif; ?>
	</section>

	<?php if ( $data['unmatched'] ) : ?>
		<section class="be-crm__section">
			<h3><?php esc_html_e( 'No match found', 'business-equip-crm' ); ?> <span class="be-crm__badge"><?php echo esc_html( (string) count( $data['unmatched'] ) ); ?></span></h3>
			<p class="be-crm__muted"><?php esc_html_e( 'Open one to search Xero by another name or email. Organisations you do not invoice can be left as they are.', 'business-equip-crm' ); ?></p>
			<ul>
				<?php foreach ( $data['unmatched'] as $be_crm_organisation ) : ?>
					<li><a href="<?php echo esc_url( Xero_Accounts::organisation_url( (int) $be_crm_organisation['id'] ) ); ?>"><?php echo esc_html( $be_crm_organisation['name'] ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>
<?php endif; ?>
