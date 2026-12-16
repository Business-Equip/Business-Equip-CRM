<?php
/**
 * Settings view: editable lookup lists.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{lists: array<string, array{label: string, rows: array<int, array<string, mixed>>}>} $data
 */

use BusinessEquip\CRM\Controller;
use BusinessEquip\CRM\Router;

defined( 'ABSPATH' ) || exit;
?>
<header class="be-crm__header">
	<h2 class="be-crm__title"><?php esc_html_e( 'Settings', 'business-equip-crm' ); ?></h2>
</header>

<p class="be-crm__muted"><?php esc_html_e( 'Manage the choices offered on product forms. Untick "Active" to hide an entry from new products without changing existing ones.', 'business-equip-crm' ); ?></p>

<?php foreach ( $data['lists'] as $be_crm_list_key => $be_crm_list ) : ?>
	<section class="be-crm__section">
		<h3><?php echo esc_html( $be_crm_list['label'] ); ?></h3>

		<div class="be-crm__table-wrap">
			<table class="be-crm__table be-crm__lookup-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Name', 'business-equip-crm' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Order', 'business-equip-crm' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Active', 'business-equip-crm' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Products', 'business-equip-crm' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'business-equip-crm' ); ?></span></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $be_crm_list['rows'] as $be_crm_row ) : ?>
						<?php $be_crm_form_id = 'be-crm-lookup-' . (int) $be_crm_row['id']; ?>
						<tr>
							<td>
								<label class="screen-reader-text" for="<?php echo esc_attr( $be_crm_form_id ); ?>-label"><?php esc_html_e( 'Name', 'business-equip-crm' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $be_crm_form_id ); ?>-label" name="be_crm_label" form="<?php echo esc_attr( $be_crm_form_id ); ?>" value="<?php echo esc_attr( $be_crm_row['label'] ); ?>" required>
							</td>
							<td>
								<label class="screen-reader-text" for="<?php echo esc_attr( $be_crm_form_id ); ?>-order"><?php esc_html_e( 'Order', 'business-equip-crm' ); ?></label>
								<input type="number" id="<?php echo esc_attr( $be_crm_form_id ); ?>-order" name="be_crm_sort_order" form="<?php echo esc_attr( $be_crm_form_id ); ?>" value="<?php echo esc_attr( (string) $be_crm_row['sort_order'] ); ?>" class="be-crm__small-input">
							</td>
							<td>
								<label class="screen-reader-text" for="<?php echo esc_attr( $be_crm_form_id ); ?>-active"><?php esc_html_e( 'Active', 'business-equip-crm' ); ?></label>
								<input type="checkbox" id="<?php echo esc_attr( $be_crm_form_id ); ?>-active" name="be_crm_is_active" value="1" form="<?php echo esc_attr( $be_crm_form_id ); ?>" <?php checked( 1, (int) $be_crm_row['is_active'] ); ?>>
							</td>
							<td>
								<?php if ( $be_crm_row['usage'] > 0 ) : ?>
									<a href="<?php echo esc_url( Router::url( 'products', 0, array( Router::FILTER_ARG => array( 'product_type' === $be_crm_list_key ? 'product_type_id' : 'platform_id' => (int) $be_crm_row['id'] ) ) ) ); ?>"><?php echo esc_html( number_format_i18n( $be_crm_row['usage'] ) ); ?></a>
								<?php else : ?>
									0
								<?php endif; ?>
							</td>
							<td class="be-crm__row-actions">
								<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" id="<?php echo esc_attr( $be_crm_form_id ); ?>" class="be-crm__inline-form">
									<?php Controller::form_fields( 'lookup_update' ); ?>
									<input type="hidden" name="be_crm_lookup_id" value="<?php echo esc_attr( (string) $be_crm_row['id'] ); ?>">
									<button type="submit" class="be-crm__button be-crm__button--small"><?php esc_html_e( 'Save', 'business-equip-crm' ); ?></button>
								</form>
								<?php if ( 0 === $be_crm_row['usage'] ) : ?>
									<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
										<?php Controller::form_fields( 'lookup_delete' ); ?>
										<input type="hidden" name="be_crm_lookup_id" value="<?php echo esc_attr( (string) $be_crm_row['id'] ); ?>">
										<?php /* translators: %s: entry name. */ ?>
										<button type="submit" class="be-crm__link-button" data-confirm="<?php echo esc_attr( sprintf( __( 'Delete "%s"?', 'business-equip-crm' ), $be_crm_row['label'] ) ); ?>"><?php esc_html_e( 'Delete', 'business-equip-crm' ); ?></button>
									</form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__toolbar be-crm__lookup-add">
			<?php Controller::form_fields( 'lookup_add' ); ?>
			<input type="hidden" name="be_crm_list" value="<?php echo esc_attr( $be_crm_list_key ); ?>">
			<label class="screen-reader-text" for="be-crm-add-<?php echo esc_attr( $be_crm_list_key ); ?>"><?php esc_html_e( 'New entry', 'business-equip-crm' ); ?></label>
			<input type="text" id="be-crm-add-<?php echo esc_attr( $be_crm_list_key ); ?>" name="be_crm_label" required placeholder="<?php esc_attr_e( 'New entry…', 'business-equip-crm' ); ?>">
			<button type="submit" class="be-crm__button"><?php esc_html_e( 'Add', 'business-equip-crm' ); ?></button>
		</form>
	</section>
<?php endforeach; ?>
