<?php
/**
 * Add / edit form.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{
 *     entity: \BusinessEquip\CRM\Entity,
 *     id: int,
 *     values: array<string, mixed>,
 *     errors: array<string, string>
 * } $data
 */

use BusinessEquip\CRM\Controller;
use BusinessEquip\CRM\Fields;
use BusinessEquip\CRM\Router;

defined( 'ABSPATH' ) || exit;

$be_crm_entity = $data['entity'];
$be_crm_cancel = $data['id'] ? Router::with_from( Router::url( $be_crm_entity->key, $data['id'] ) ) : Router::back( $be_crm_entity )['url'];
$be_crm_title  = $data['id']
	/* translators: %s: record type. */
	? sprintf( __( 'Edit %s', 'business-equip-crm' ), strtolower( $be_crm_entity->singular ) )
	/* translators: %s: record type. */
	: sprintf( __( 'Add %s', 'business-equip-crm' ), strtolower( $be_crm_entity->singular ) );
?>
<header class="be-crm__header">
	<h2 class="be-crm__title"><?php echo esc_html( $be_crm_title ); ?></h2>
</header>

<form class="be-crm__form" method="post" action="<?php echo esc_url( Router::base_url() ); ?>" enctype="multipart/form-data" novalidate>
	<?php Controller::form_fields( 'save' ); ?>
	<input type="hidden" name="be_crm_entity" value="<?php echo esc_attr( $be_crm_entity->key ); ?>">
	<input type="hidden" name="be_crm_id" value="<?php echo esc_attr( (string) $data['id'] ); ?>">

	<div class="be-crm__fields">
		<?php
		foreach ( $be_crm_entity->fields as $be_crm_column => $be_crm_field ) {
			Fields::input( $be_crm_column, $be_crm_field, $data['values'][ $be_crm_column ] ?? null, $data['errors'][ $be_crm_column ] ?? '', $be_crm_entity->key );
		}

		/**
		 * Fires after the fields of an add / edit form.
		 *
		 * @param Entity                $entity Entity.
		 * @param array<string, string> $errors Errors from the last attempt, column => message.
		 */
		do_action( 'be_crm_form_fields', $be_crm_entity, $data['errors'] );
		?>
	</div>

	<p class="be-crm__actions">
		<button type="submit" class="be-crm__button be-crm__button--primary"><?php esc_html_e( 'Save', 'business-equip-crm' ); ?></button>
		<a class="be-crm__button" href="<?php echo esc_url( $be_crm_cancel ); ?>"><?php esc_html_e( 'Cancel', 'business-equip-crm' ); ?></a>
	</p>
</form>
