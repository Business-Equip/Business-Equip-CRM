<?php
/**
 * Shown to logged-in users without the CRM capability.
 *
 * @package BusinessEquip\CRM
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="be-crm be-crm--notice">
	<p><?php esc_html_e( 'Sorry, you do not have permission to use the CRM.', 'business-equip-crm' ); ?></p>
</div>
