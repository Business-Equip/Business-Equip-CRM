<?php
/**
 * Table of records, used by lists and related-record panels.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{entity: \BusinessEquip\CRM\Entity, rows: array<int, array<string, mixed>>, columns?: string[]} $data
 */

use BusinessEquip\CRM\Fields;
use BusinessEquip\CRM\Router;

defined( 'ABSPATH' ) || exit;

$be_crm_entity  = $data['entity'];
$be_crm_columns = $data['columns'] ?? $be_crm_entity->list_columns;
$be_crm_first   = $be_crm_columns[0] ?? '';
?>
<div class="be-crm__table-wrap">
	<table class="be-crm__table">
		<thead>
			<tr>
				<?php foreach ( $be_crm_columns as $be_crm_column ) : ?>
					<th scope="col"><?php echo esc_html( $be_crm_entity->field( $be_crm_column )['label'] ?? $be_crm_column ); ?></th>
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
								<?php echo Fields::display( $be_crm_field, $be_crm_row[ $be_crm_column ] ?? null ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fields::display() returns escaped HTML. ?>
							<?php endif; ?>
						</td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
