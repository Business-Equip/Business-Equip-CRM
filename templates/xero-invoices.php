<?php
/**
 * Invoices of every customer in Xero, with filters.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{
 *     filters: array{status: string, from: string, to: string, contact: string, search: string},
 *     contacts: array<string, string>,
 *     presets: array<int, array{label: string, from: string, to: string}>,
 *     rows: array<int, array<string, mixed>>,
 *     organisations: array<string, array<int, string>>,
 *     customers: array<int, array{contact_id: string, name: string, invoices: string, total: string}>,
 *     totals: array{rows: int, net: float, tax: float, total: float, due: float},
 *     page: int,
 *     pages: int,
 *     updated_at: int,
 *     error: string
 * } $data
 */

use BusinessEquip\CRM\Router;
use BusinessEquip\CRM\View;
use BusinessEquip\CRM\Xero_Accounts;
use BusinessEquip\CRM\Xero_Invoices;
use BusinessEquip\CRM\Xero_Summary;

defined( 'ABSPATH' ) || exit;

$be_crm_filters = $data['filters'];
$be_crm_date    = static fn( ?string $date ): string => $date ? (string) mysql2date( 'j M Y', $date ) : '—';
$be_crm_money   = static fn( $amount ): string => Xero_Accounts::money( (float) $amount, Xero_Summary::CURRENCY );

// An organisation's name in the CRM, linked to its page, or the customer's name in Xero.
$be_crm_print_customer = static function ( string $contact_id, string $name ) use ( $data ): void {
	if ( empty( $data['organisations'][ $contact_id ] ) ) {
		echo esc_html( $name );
		return;
	}
	foreach ( $data['organisations'][ $contact_id ] as $id => $organisation ) {
		echo '<div><a href="' . esc_url( Xero_Accounts::organisation_url( (int) $id ) ) . '">' . esc_html( $organisation ) . '</a></div>';
	}
};
$be_crm_title          = 'written_off' === $be_crm_filters['status'] ? __( 'Written off invoices', 'business-equip-crm' ) : __( 'Invoices', 'business-equip-crm' );
?>
<header class="be-crm__header" id="be-crm-xero">
	<h2 class="be-crm__title"><?php echo esc_html( $be_crm_title ); ?></h2>
	<div class="be-crm__header-actions">
		<?php if ( 'written_off' === $be_crm_filters['status'] && $data['rows'] ) : ?>
			<a class="be-crm__button" href="<?php echo esc_url( Xero_Invoices::export_url( $be_crm_filters ) ); ?>"><?php esc_html_e( 'Export to Excel', 'business-equip-crm' ); ?></a>
		<?php endif; ?>
		<a class="be-crm__button" href="<?php echo esc_url( Router::url( Xero_Summary::VIEW ) ); ?>">&larr; <?php esc_html_e( 'Financial summary', 'business-equip-crm' ); ?></a>
	</div>
</header>

<?php if ( $data['updated_at'] ) : ?>
	<p class="be-crm__muted">
		<?php
		/* translators: %s: date and time. */
		echo esc_html( sprintf( __( 'All customers in Xero. Updated daily, last on %s.', 'business-equip-crm' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $data['updated_at'] ) ) );
		?>
	</p>
<?php endif; ?>
<?php if ( '' !== $data['error'] ) : ?>
	<div class="be-crm__notice be-crm__notice--warning">
		<?php echo esc_html( $data['error'] ); ?>
		<?php esc_html_e( 'The figures below are from the last update.', 'business-equip-crm' ); ?>
	</div>
<?php endif; ?>

<nav class="be-crm__presets" aria-label="<?php esc_attr_e( 'Quick periods', 'business-equip-crm' ); ?>">
	<?php foreach ( $data['presets'] as $be_crm_preset ) : ?>
		<?php $be_crm_is_current = $be_crm_preset['from'] === $be_crm_filters['from'] && $be_crm_preset['to'] === $be_crm_filters['to']; ?>
		<a
			class="be-crm__preset<?php echo $be_crm_is_current ? ' is-active' : ''; ?>"
			href="<?php echo esc_url( Xero_Invoices::url( array_merge( $be_crm_filters, $be_crm_preset ) ) ); ?>"
			<?php echo $be_crm_is_current ? 'aria-current="true"' : ''; ?>
		><?php echo esc_html( $be_crm_preset['label'] ); ?></a>
	<?php endforeach; ?>
</nav>

<form class="be-crm__toolbar be-crm__xero-filters" method="get" action="<?php echo esc_url( Router::base_url() ); ?>">
	<input type="hidden" name="<?php echo esc_attr( Router::VIEW_ARG ); ?>" value="<?php echo esc_attr( Xero_Summary::VIEW ); ?>">

	<label class="screen-reader-text" for="be-crm-invoice-search"><?php esc_html_e( 'Search', 'business-equip-crm' ); ?></label>
	<input type="search" id="be-crm-invoice-search" name="<?php echo esc_attr( Router::SEARCH_ARG ); ?>" value="<?php echo esc_attr( $be_crm_filters['search'] ); ?>" placeholder="<?php esc_attr_e( 'Number, reference or name…', 'business-equip-crm' ); ?>">

	<label class="screen-reader-text" for="be-crm-invoice-status"><?php esc_html_e( 'Status', 'business-equip-crm' ); ?></label>
	<select id="be-crm-invoice-status" name="<?php echo esc_attr( Xero_Invoices::STATUS_ARG ); ?>">
		<?php foreach ( Xero_Invoices::statuses() as $be_crm_key => $be_crm_label ) : ?>
			<option value="<?php echo esc_attr( $be_crm_key ); ?>" <?php selected( $be_crm_key, $be_crm_filters['status'] ); ?>><?php echo esc_html( $be_crm_label ); ?></option>
		<?php endforeach; ?>
	</select>

	<label class="screen-reader-text" for="be-crm-invoice-contact"><?php esc_html_e( 'Customer', 'business-equip-crm' ); ?></label>
	<select id="be-crm-invoice-contact" name="<?php echo esc_attr( Xero_Invoices::CONTACT_ARG ); ?>">
		<option value=""><?php esc_html_e( 'All customers', 'business-equip-crm' ); ?></option>
		<?php foreach ( $data['contacts'] as $be_crm_key => $be_crm_label ) : ?>
			<option value="<?php echo esc_attr( (string) $be_crm_key ); ?>" <?php selected( (string) $be_crm_key, $be_crm_filters['contact'] ); ?>><?php echo esc_html( $be_crm_label ); ?></option>
		<?php endforeach; ?>
	</select>

	<label for="be-crm-invoice-from"><?php esc_html_e( 'Dated from', 'business-equip-crm' ); ?></label>
	<input type="date" id="be-crm-invoice-from" name="<?php echo esc_attr( Xero_Invoices::FROM_ARG ); ?>" value="<?php echo esc_attr( $be_crm_filters['from'] ); ?>">
	<label for="be-crm-invoice-to"><?php esc_html_e( 'to', 'business-equip-crm' ); ?></label>
	<input type="date" id="be-crm-invoice-to" name="<?php echo esc_attr( Xero_Invoices::TO_ARG ); ?>" value="<?php echo esc_attr( $be_crm_filters['to'] ); ?>">

	<button type="submit" class="be-crm__button"><?php esc_html_e( 'Filter', 'business-equip-crm' ); ?></button>
	<?php if ( '' !== implode( '', $be_crm_filters ) ) : ?>
		<a href="<?php echo esc_url( Xero_Invoices::url() ); ?>"><?php esc_html_e( 'Clear', 'business-equip-crm' ); ?></a>
	<?php endif; ?>
</form>

<?php if ( ! $data['rows'] ) : ?>
	<p class="be-crm__empty"><?php esc_html_e( 'No invoices found.', 'business-equip-crm' ); ?></p>
<?php else : ?>
	<?php if ( $data['customers'] ) : ?>
		<h3><?php esc_html_e( 'By organisation', 'business-equip-crm' ); ?></h3>
		<div class="be-crm__table-wrap">
			<table class="be-crm__table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Organisation', 'business-equip-crm' ); ?></th>
						<th scope="col" class="be-crm__num"><?php esc_html_e( 'Invoices', 'business-equip-crm' ); ?></th>
						<th scope="col" class="be-crm__num"><?php esc_html_e( 'Written off, including VAT', 'business-equip-crm' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $data['customers'] as $be_crm_customer ) : ?>
						<tr>
							<td><?php $be_crm_print_customer( $be_crm_customer['contact_id'], $be_crm_customer['name'] ); ?></td>
							<td class="be-crm__num"><a href="<?php echo esc_url( Xero_Invoices::url( array_merge( $be_crm_filters, array( 'contact' => $be_crm_customer['contact_id'] ) ) ) ); ?>"><?php echo esc_html( number_format_i18n( (int) $be_crm_customer['invoices'] ) ); ?></a></td>
							<td class="be-crm__num"><?php echo esc_html( $be_crm_money( $be_crm_customer['total'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<h3><?php esc_html_e( 'Invoices', 'business-equip-crm' ); ?></h3>
	<?php endif; ?>
	<div class="be-crm__table-wrap">
		<table class="be-crm__table be-crm__report-table be-crm__xero-invoices">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Invoice', 'business-equip-crm' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Organisation', 'business-equip-crm' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Reference', 'business-equip-crm' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Date', 'business-equip-crm' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Due date', 'business-equip-crm' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'business-equip-crm' ); ?></th>
					<th scope="col" class="be-crm__num"><?php esc_html_e( 'Excl. VAT', 'business-equip-crm' ); ?></th>
					<th scope="col" class="be-crm__num"><?php esc_html_e( 'VAT', 'business-equip-crm' ); ?></th>
					<th scope="col" class="be-crm__num"><?php esc_html_e( 'Total', 'business-equip-crm' ); ?></th>
					<th scope="col" class="be-crm__num"><?php esc_html_e( 'Outstanding', 'business-equip-crm' ); ?></th>
					<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'business-equip-crm' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $data['rows'] as $be_crm_row ) : ?>
					<?php
					$be_crm_is_credit       = 'credit' === $be_crm_row['kind'];
					$be_crm_row['due_date'] = (string) $be_crm_row['due_date'];
					$be_crm_is_overdue      = ! $be_crm_is_credit && Xero_Accounts::is_overdue( $be_crm_row );
					$be_crm_url             = $be_crm_is_credit ? '' : Xero_Accounts::invoice_url( $be_crm_row['id'] );
					$be_crm_number          = '' !== $be_crm_row['number'] ? $be_crm_row['number'] : __( 'No number', 'business-equip-crm' );
					?>
					<tr class="<?php echo $be_crm_is_overdue ? 'is-overdue' : ''; ?>">
						<td>
							<?php if ( '' !== $be_crm_url ) : ?>
								<a href="<?php echo esc_url( $be_crm_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $be_crm_number ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $be_crm_number ); ?>
							<?php endif; ?>
						</td>
						<td>
							<?php $be_crm_print_customer( $be_crm_row['contact_id'], $be_crm_row['contact_name'] ); ?>
						</td>
						<td><?php echo esc_html( '' !== $be_crm_row['reference'] ? $be_crm_row['reference'] : '—' ); ?></td>
						<td class="be-crm__nowrap"><?php echo esc_html( $be_crm_date( $be_crm_row['issue_date'] ) ); ?></td>
						<td class="be-crm__nowrap"><?php echo esc_html( $be_crm_date( $be_crm_row['due_date'] ) ); ?></td>
						<td><?php echo esc_html( $be_crm_is_credit ? __( 'Unused credit note', 'business-equip-crm' ) : Xero_Accounts::status_label( $be_crm_row ) ); ?></td>
						<?php foreach ( array( 'net', 'tax', 'total' ) as $be_crm_column ) : ?>
							<td class="be-crm__num"><?php echo esc_html( $be_crm_is_credit ? '—' : $be_crm_money( $be_crm_row[ $be_crm_column ] ) ); ?></td>
						<?php endforeach; ?>
						<td class="be-crm__num"><?php echo esc_html( $be_crm_money( $be_crm_is_credit ? -$be_crm_row['due'] : $be_crm_row['due'] ) ); ?></td>
						<td class="be-crm__row-actions"><?php View::output( 'xero-write-off', $be_crm_row ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
			<tfoot>
				<tr>
					<th scope="row" colspan="6">
						<?php
						/* translators: %s: number of invoices and credit notes. */
						echo esc_html( sprintf( __( 'Total of all %s', 'business-equip-crm' ), number_format_i18n( $data['totals']['rows'] ) ) );
						?>
					</th>
					<?php foreach ( array( 'net', 'tax', 'total', 'due' ) as $be_crm_column ) : ?>
						<td class="be-crm__num"><?php echo esc_html( $be_crm_money( $data['totals'][ $be_crm_column ] ) ); ?></td>
					<?php endforeach; ?>
					<td></td>
				</tr>
			</tfoot>
		</table>
	</div>

	<?php if ( $data['pages'] > 1 ) : ?>
		<nav class="be-crm__pagination" aria-label="<?php esc_attr_e( 'Pagination', 'business-equip-crm' ); ?>">
			<?php
			echo wp_kses_post(
				paginate_links(
					array(
						'base'      => esc_url_raw( add_query_arg( Router::PAGE_ARG, '%#%', Xero_Invoices::url( $be_crm_filters ) ) ),
						'format'    => '',
						'current'   => $data['page'],
						'total'     => $data['pages'],
						'prev_text' => __( '« Previous', 'business-equip-crm' ),
						'next_text' => __( 'Next »', 'business-equip-crm' ),
					)
				)
			);
			?>
		</nav>
	<?php endif; ?>
<?php endif; ?>
