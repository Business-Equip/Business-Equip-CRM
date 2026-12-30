<?php
/**
 * Button that writes off an invoice, or restores one that is written off.
 *
 * @package BusinessEquip\CRM
 *
 * @var array<string, mixed> $data Invoice.
 */

use BusinessEquip\CRM\Controller;
use BusinessEquip\CRM\Router;
use BusinessEquip\CRM\Xero_Write_Offs;

defined( 'ABSPATH' ) || exit;

if ( ! Xero_Write_Offs::can_write_off( $data ) ) {
	return;
}

$be_crm_is_written_off = Xero_Write_Offs::is_written_off( $data );
/* translators: %s: invoice number. */
$be_crm_label = $be_crm_is_written_off ? __( 'Restore invoice %s', 'business-equip-crm' ) : __( 'Write off invoice %s', 'business-equip-crm' );
/* translators: %s: invoice number. */
$be_crm_confirm = $be_crm_is_written_off ? __( 'Restore invoice %s? It will be counted in the totals again.', 'business-equip-crm' ) : __( 'Write off invoice %s? It will no longer be counted in any total. Nothing is changed in Xero, and you can restore it later.', 'business-equip-crm' );
?>
<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
	<?php Controller::form_fields( $be_crm_is_written_off ? 'xero_restore' : 'xero_write_off' ); ?>
	<input type="hidden" name="be_crm_invoice" value="<?php echo esc_attr( $data['id'] ); ?>">
	<button type="submit" class="be-crm__button be-crm__button--small" aria-label="<?php echo esc_attr( sprintf( $be_crm_label, $data['number'] ) ); ?>" data-confirm="<?php echo esc_attr( sprintf( $be_crm_confirm, $data['number'] ) ); ?>"><?php echo esc_html( $be_crm_is_written_off ? __( 'Restore', 'business-equip-crm' ) : __( 'Write off', 'business-equip-crm' ) ); ?></button>
</form>
