<?php
/**
 * Placeholder for views that are not built yet.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{title: string} $data
 */

defined( 'ABSPATH' ) || exit;
?>
<header class="be-crm__header">
	<h2 class="be-crm__title"><?php echo esc_html( $data['title'] ); ?></h2>
</header>
<p class="be-crm__empty"><?php esc_html_e( 'This section is coming in a later version.', 'business-equip-crm' ); ?></p>
