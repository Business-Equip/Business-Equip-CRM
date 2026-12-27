<?php
/**
 * Table of records, used by lists and related-record panels.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{entity: \BusinessEquip\CRM\Entity, rows: array<int, array<string, mixed>>, columns?: string[], extra?: array<string, array{label: string, render: callable}>} $data
 */

use BusinessEquip\CRM\Contact_Roles;
use BusinessEquip\CRM\Fields;
use BusinessEquip\CRM\Router;

defined( 'ABSPATH' ) || exit;

$be_crm_entity  = $data['entity'];
$be_crm_columns = $data['columns'] ?? $be_crm_entity->list_columns;
$be_crm_first   = $be_crm_columns[0] ?? '';
$be_crm_extra   = $data['extra'] ?? array();
?>
<div class="be-crm__table-wrap">
	<table class="be-crm__table">
		<thead>
			<tr>
				<?php foreach ( $be_crm_columns as $be_crm_column ) : ?>
					<th scope="col"><?php echo esc_html( $be_crm_entity->field( $be_crm_column )['label'] ?? $be_crm_column ); ?></th>
				<?php endforeach; ?>
				<?php foreach ( $be_crm_extra as $be_crm_column ) : ?>
					<th scope="col"><?php echo esc_html( $be_crm_column['label'] ); ?></th>
				<?php endforeach; ?>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $data['rows'] as $be_crm_row ) : ?>
				<tr>
					<?php foreach ( $be_crm_columns as $be_crm_column ) : ?>
						<?php $be_crm_field = $be_crm_entity->field( $be_crm_column ); ?>
						<td data-label="<?php echo esc_attr( $be_crm_field['label'] ?? '' ); ?>">
							<?php if ( $be_crm_column === $be_crm_first ) : ?>
								<a href="<?php echo esc_url( Router::link_from_here( $be_crm_entity->key, (int) $be_crm_row['id'] ) ); ?>"><?php echo esc_html( $be_crm_entity->title( $be_crm_row ) ); ?></a>
							<?php else : ?>
								<?php
								// A contact's main organisation, followed by any others they currently have a role at.
								$be_crm_values = array( $be_crm_row[ $be_crm_column ] ?? null );
								if ( 'contacts' === $be_crm_entity->key && 'organisation_id' === $be_crm_column ) {
									$be_crm_values = array_merge( $be_crm_values, Contact_Roles::other_organisations( $be_crm_row ) );
								}
								foreach ( $be_crm_values as $be_crm_index => $be_crm_value ) {
									echo $be_crm_index ? '<br>' : '';
									echo Fields::display( $be_crm_field, $be_crm_value ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fields::display() returns escaped HTML.
								}
								?>
							<?php endif; ?>
						</td>
					<?php endforeach; ?>
					<?php foreach ( $be_crm_extra as $be_crm_column ) : ?>
						<td data-label="<?php echo esc_attr( $be_crm_column['label'] ); ?>"><?php echo $be_crm_column['render']( $be_crm_row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Extra columns return escaped HTML. ?></td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
