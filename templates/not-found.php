<?php
/**
 * Shown when a record does not exist.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{entity: \BusinessEquip\CRM\Entity} $data
 */

use BusinessEquip\CRM\Router;

defined( 'ABSPATH' ) || exit;
?>
<p class="be-crm__empty"><?php esc_html_e( 'Sorry, that record could not be found.', 'business-equip-crm' ); ?></p>
<p><a href="<?php echo esc_url( Router::url( $data['entity']->key ) ); ?>">&larr; <?php echo esc_html( $data['entity']->plural ); ?></a></p>
