<?php
/**
 * Shown to visitors who are not logged in.
 *
 * @package BusinessEquip\CRM
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="be-crm be-crm--notice">
	<p><?php esc_html_e( 'Please log in to use the CRM.', 'business-equip-crm' ); ?></p>
	<?php
	wp_login_form(
		array(
			'redirect' => esc_url_raw( add_query_arg( array() ) ),
		)
	);
	?>
</div>
