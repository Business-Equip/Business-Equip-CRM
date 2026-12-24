<?php
/**
 * Single record view with related records.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{
 *     entity: \BusinessEquip\CRM\Entity,
 *     record: array<string, mixed>,
 *     related: array<int, array{entity: \BusinessEquip\CRM\Entity, foreign_key: string, rows: array<int, array<string, mixed>>, prefill: array<string, int>}>
 * } $data
 */

use BusinessEquip\CRM\Controller;
use BusinessEquip\CRM\Fields;
use BusinessEquip\CRM\Router;
use BusinessEquip\CRM\View;

defined( 'ABSPATH' ) || exit;

$be_crm_entity = $data['entity'];
$be_crm_record = $data['record'];
$be_crm_id     = (int) $be_crm_record['id'];
$be_crm_name   = $be_crm_entity->title( $be_crm_record );
?>
<?php $be_crm_back = Router::back( $be_crm_entity ); ?>
<p class="be-crm__breadcrumb">
	<a href="<?php echo esc_url( $be_crm_back['url'] ); ?>">&larr; <?php echo esc_html( $be_crm_back['label'] ); ?></a>
</p>

<header class="be-crm__header">
	<h2 class="be-crm__title"><?php echo esc_html( $be_crm_name ); ?></h2>
	<div class="be-crm__header-actions">
		<?php do_action( 'be_crm_single_actions', $be_crm_entity, $be_crm_record ); ?>
		<a class="be-crm__button" href="<?php echo esc_url( Router::with_from( Router::url( $be_crm_entity->key, $be_crm_id, array( Router::DO_ARG => 'edit' ) ) ) ); ?>"><?php esc_html_e( 'Edit', 'business-equip-crm' ); ?></a>
		<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
			<?php Controller::form_fields( 'delete' ); ?>
			<input type="hidden" name="be_crm_entity" value="<?php echo esc_attr( $be_crm_entity->key ); ?>">
			<input type="hidden" name="be_crm_id" value="<?php echo esc_attr( (string) $be_crm_id ); ?>">
			<?php /* translators: %s: record name. */ ?>
			<button type="submit" class="be-crm__button be-crm__button--danger" data-confirm="<?php echo esc_attr( sprintf( __( 'Delete %s? This cannot be undone.', 'business-equip-crm' ), $be_crm_name ) ); ?>"><?php esc_html_e( 'Delete', 'business-equip-crm' ); ?></button>
		</form>
	</div>
</header>

<dl class="be-crm__details">
	<?php foreach ( $be_crm_entity->fields as $be_crm_column => $be_crm_field ) : ?>
		<?php
		if ( ! empty( $be_crm_field['show_if'] ) ) {
			$be_crm_show = true;
			foreach ( $be_crm_field['show_if'] as $be_crm_dep => $be_crm_dep_value ) {
				$be_crm_show = $be_crm_show && (string) ( $be_crm_record[ $be_crm_dep ] ?? '' ) === (string) $be_crm_dep_value;
			}
			if ( ! $be_crm_show ) {
				continue;
			}
		}
		?>
		<div class="be-crm__detail be-crm__detail--<?php echo esc_attr( $be_crm_field['type'] ); ?>">
			<dt><?php echo esc_html( $be_crm_field['label'] ); ?></dt>
			<dd><?php echo Fields::display( $be_crm_field, $be_crm_record[ $be_crm_column ] ?? null ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fields::display() returns escaped HTML. ?></dd>
		</div>
	<?php endforeach; ?>
</dl>

<?php do_action( 'be_crm_before_related', $be_crm_entity, $be_crm_record ); ?>

<?php foreach ( $data['related'] as $be_crm_related ) : ?>
	<?php $be_crm_child = $be_crm_related['entity']; ?>
	<section class="be-crm__section">
		<header class="be-crm__section-header">
			<h3><?php echo esc_html( $be_crm_child->plural ); ?> <span class="be-crm__badge"><?php echo esc_html( (string) count( $be_crm_related['rows'] ) ); ?></span></h3>
			<a class="be-crm__button be-crm__button--small" href="<?php echo esc_url( Router::link_from_here( $be_crm_child->key, 0, array_merge( array( Router::DO_ARG => 'new' ), $be_crm_related['prefill'] ) ) ); ?>">
				<?php
				/* translators: %s: record type. */
				echo esc_html( sprintf( __( 'Add %s', 'business-equip-crm' ), strtolower( $be_crm_child->singular ) ) );
				?>
			</a>
		</header>
		<?php if ( empty( $be_crm_related['rows'] ) ) : ?>
			<p class="be-crm__empty">
				<?php
				/* translators: %s: plural record type. */
				echo esc_html( sprintf( __( 'No %s yet.', 'business-equip-crm' ), strtolower( $be_crm_child->plural ) ) );
				?>
			</p>
		<?php else : ?>
			<?php
			View::output(
				'table',
				array(
					'entity'  => $be_crm_child,
					'rows'    => $be_crm_related['rows'],
					'columns' => array_values( array_diff( $be_crm_child->list_columns, array( $be_crm_related['foreign_key'] ) ) ),
				)
			);
			?>
		<?php endif; ?>
	</section>
<?php endforeach; ?>

<?php do_action( 'be_crm_after_single', $be_crm_entity, $be_crm_record ); ?>
