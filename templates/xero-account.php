<?php
/**
 * Xero panel on an organisation's page: balance and invoices, or choosing the Xero contact.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{
 *     id: int,
 *     name: string,
 *     contact_id: string,
 *     contact_name: string,
 *     contact_url: string,
 *     error: string,
 *     search: string|null,
 *     results: array<int, array{id: string, name: string, email: string}>,
 *     account: array{invoices: array<int, array<string, mixed>>, credits: array<int, array<string, mixed>>, fetched_at: int}|null,
 *     totals: array<string, array{balance: float, due: float, overdue: float, credit: float, invoiced: float, last_year: float, this_year: float, written_off: float}>,
 *     show_all: bool
 * } $data
 */

use BusinessEquip\CRM\Controller;
use BusinessEquip\CRM\Router;
use BusinessEquip\CRM\View;
use BusinessEquip\CRM\Xero_Accounts;
use BusinessEquip\CRM\Xero_Invoices;
use BusinessEquip\CRM\Xero_Summary;
use BusinessEquip\CRM\Xero_Write_Offs;

defined( 'ABSPATH' ) || exit;

$be_crm_invoices = $data['account']['invoices'] ?? array();
$be_crm_shown    = $data['show_all'] ? $be_crm_invoices : array_slice( $be_crm_invoices, 0, Xero_Accounts::LATEST );
$be_crm_date     = static fn( string $date ): string => '' === $date ? '—' : (string) mysql2date( get_option( 'date_format' ), $date );
?>
<section class="be-crm__section" id="be-crm-xero">
	<header class="be-crm__section-header">
		<h3>
			<?php esc_html_e( 'Xero invoices', 'business-equip-crm' ); ?>
			<?php if ( null !== $data['account'] ) : ?>
				<span class="be-crm__badge"><?php echo esc_html( (string) count( $be_crm_invoices ) ); ?></span>
			<?php endif; ?>
		</h3>
		<?php if ( '' !== $data['contact_id'] ) : ?>
			<div class="be-crm__header-actions">
				<?php if ( '' !== $data['contact_url'] ) : ?>
					<a class="be-crm__button be-crm__button--small" href="<?php echo esc_url( $data['contact_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open in Xero', 'business-equip-crm' ); ?></a>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
					<?php Controller::form_fields( 'xero_refresh' ); ?>
					<input type="hidden" name="be_crm_id" value="<?php echo esc_attr( (string) $data['id'] ); ?>">
					<button type="submit" class="be-crm__button be-crm__button--small"><?php esc_html_e( 'Refresh', 'business-equip-crm' ); ?></button>
				</form>
			</div>
		<?php endif; ?>
	</header>

	<?php if ( '' !== $data['error'] ) : ?>
		<div class="be-crm__notice be-crm__notice--warning">
			<?php echo esc_html( $data['error'] ); ?>
			<?php if ( null !== $data['account'] ) : ?>
				<?php esc_html_e( 'The figures below are from the last update.', 'business-equip-crm' ); ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( '' === $data['contact_id'] ) : ?>
		<p class="be-crm__muted"><?php esc_html_e( 'This organisation is not linked to a contact in Xero yet.', 'business-equip-crm' ); ?></p>
		<form method="get" action="<?php echo esc_url( Router::base_url() ); ?>#be-crm-xero" class="be-crm__toolbar">
			<?php
			// A GET form drops the query string of its address, so repeat it.
			wp_parse_str( (string) wp_parse_url( Router::with_from( Router::url( 'organisations', $data['id'] ) ), PHP_URL_QUERY ), $be_crm_query );
			?>
			<?php foreach ( $be_crm_query as $be_crm_key => $be_crm_value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $be_crm_key ); ?>" value="<?php echo esc_attr( $be_crm_value ); ?>">
			<?php endforeach; ?>
			<label class="screen-reader-text" for="be-crm-xero-search"><?php esc_html_e( 'Name or email in Xero', 'business-equip-crm' ); ?></label>
			<input type="search" id="be-crm-xero-search" name="<?php echo esc_attr( Xero_Accounts::SEARCH_ARG ); ?>" value="<?php echo esc_attr( $data['search'] ?? $data['name'] ); ?>" required>
			<button type="submit" class="be-crm__button"><?php esc_html_e( 'Find in Xero', 'business-equip-crm' ); ?></button>
		</form>

		<?php if ( $data['results'] ) : ?>
			<div class="be-crm__table-wrap">
				<table class="be-crm__table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Xero contact', 'business-equip-crm' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Email', 'business-equip-crm' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'business-equip-crm' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $data['results'] as $be_crm_contact ) : ?>
							<tr>
								<td><?php echo esc_html( $be_crm_contact['name'] ); ?></td>
								<td><?php echo esc_html( '' !== $be_crm_contact['email'] ? $be_crm_contact['email'] : '—' ); ?></td>
								<td class="be-crm__row-actions">
									<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
										<?php Controller::form_fields( 'xero_link' ); ?>
										<input type="hidden" name="be_crm_id" value="<?php echo esc_attr( (string) $data['id'] ); ?>">
										<input type="hidden" name="be_crm_xero_contact" value="<?php echo esc_attr( $be_crm_contact['id'] ); ?>">
										<?php /* translators: %s: name of the Xero contact. */ ?>
										<button type="submit" class="be-crm__button be-crm__button--small" aria-label="<?php echo esc_attr( sprintf( __( 'Link to %s', 'business-equip-crm' ), $be_crm_contact['name'] ) ); ?>"><?php esc_html_e( 'Link', 'business-equip-crm' ); ?></button>
									</form>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php elseif ( null !== $data['search'] && '' === $data['error'] ) : ?>
			<p class="be-crm__empty"><?php esc_html_e( 'No contacts found in Xero. Try part of the name, or the email address.', 'business-equip-crm' ); ?></p>
		<?php endif; ?>
	<?php elseif ( null !== $data['account'] ) : ?>
		<?php
		$be_crm_years  = Xero_Accounts::year_labels();
		$be_crm_report = Xero_Invoices::url(
			array(
				'status'  => 'written_off',
				'contact' => $data['contact_id'],
			)
		);
		$be_crm_sums   = array(
			'invoiced'  => __( 'Total invoiced', 'business-equip-crm' ),
			/* translators: %s: year. */
			'last_year' => sprintf( __( 'Invoiced last year (%s)', 'business-equip-crm' ), $be_crm_years['last'] ),
			/* translators: %s: year. */
			'this_year' => sprintf( __( 'Invoiced this year to date (%s)', 'business-equip-crm' ), $be_crm_years['this'] ),
		);
		?>
		<div class="be-crm__cards be-crm__report-totals be-crm__xero-totals">
			<?php foreach ( $data['totals'] as $be_crm_currency => $be_crm_total ) : ?>
				<div class="be-crm__card">
					<span class="be-crm__card-count"><?php echo esc_html( Xero_Accounts::money( $be_crm_total['balance'], $be_crm_currency ) ); ?></span>
					<span class="be-crm__card-label"><?php esc_html_e( 'Outstanding balance', 'business-equip-crm' ); ?></span>
					<?php if ( $be_crm_total['credit'] > 0 ) : ?>
						<span class="be-crm__hint">
							<?php
							/* translators: 1: amount due on invoices, 2: unused credit. */
							echo esc_html( sprintf( __( '%1$s due, less %2$s of unused credit notes', 'business-equip-crm' ), Xero_Accounts::money( $be_crm_total['due'], $be_crm_currency ), Xero_Accounts::money( $be_crm_total['credit'], $be_crm_currency ) ) );
							?>
						</span>
					<?php endif; ?>
				</div>
				<div class="be-crm__card<?php echo $be_crm_total['overdue'] > 0 ? ' be-crm__card--alert' : ''; ?>">
					<span class="be-crm__card-count"><?php echo esc_html( Xero_Accounts::money( $be_crm_total['overdue'], $be_crm_currency ) ); ?></span>
					<span class="be-crm__card-label"><?php esc_html_e( 'Overdue', 'business-equip-crm' ); ?></span>
				</div>
				<?php foreach ( $be_crm_sums as $be_crm_sum => $be_crm_label ) : ?>
					<div class="be-crm__card">
						<span class="be-crm__card-count"><?php echo esc_html( Xero_Accounts::money( $be_crm_total[ $be_crm_sum ], $be_crm_currency ) ); ?></span>
						<span class="be-crm__card-label"><?php echo esc_html( $be_crm_label ); ?></span>
					</div>
				<?php endforeach; ?>
				<div class="be-crm__card">
					<span class="be-crm__card-count"><?php echo esc_html( Xero_Accounts::money( $be_crm_total['written_off'], $be_crm_currency ) ); ?></span>
					<span class="be-crm__card-label"><?php esc_html_e( 'Written off', 'business-equip-crm' ); ?></span>
					<span class="be-crm__hint"><?php esc_html_e( 'Not counted in the other totals', 'business-equip-crm' ); ?></span>
					<?php if ( $be_crm_total['written_off'] > 0 && Xero_Summary::CURRENCY === $be_crm_currency ) : ?>
						<a class="be-crm__hint" href="<?php echo esc_url( $be_crm_report ); ?>"><?php esc_html_e( 'View report', 'business-equip-crm' ); ?></a>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>

		<?php if ( ! $be_crm_invoices ) : ?>
			<p class="be-crm__empty"><?php esc_html_e( 'No sales invoices in Xero.', 'business-equip-crm' ); ?></p>
		<?php else : ?>
			<?php
			// All of them, also those behind "Show all".
			$be_crm_overdue = array_filter( $be_crm_invoices, array( Xero_Accounts::class, 'is_overdue' ) );
			$be_crm_confirm = sprintf(
				/* translators: 1: number of invoices, 2: invoice numbers. */
				_n( 'Write off %1$s overdue invoice (%2$s)? It will no longer be counted in any total. Nothing is changed in Xero, and you can restore it later.', 'Write off all %1$s overdue invoices (%2$s)? They will no longer be counted in any total. Nothing is changed in Xero, and you can restore each one later.', count( $be_crm_overdue ), 'business-equip-crm' ),
				number_format_i18n( count( $be_crm_overdue ) ),
				implode( ', ', array_column( $be_crm_overdue, 'number' ) )
			);
			?>
			<div class="be-crm__table-wrap">
				<table class="be-crm__table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Invoice', 'business-equip-crm' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Reference', 'business-equip-crm' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Date', 'business-equip-crm' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Due date', 'business-equip-crm' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Status', 'business-equip-crm' ); ?></th>
							<th scope="col" class="be-crm__num"><?php esc_html_e( 'Total', 'business-equip-crm' ); ?></th>
							<th scope="col" class="be-crm__num"><?php esc_html_e( 'Due', 'business-equip-crm' ); ?></th>
							<th scope="col" class="be-crm__row-actions">
								<span class="screen-reader-text"><?php esc_html_e( 'Actions', 'business-equip-crm' ); ?></span>
								<?php if ( $be_crm_overdue ) : ?>
									<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
										<?php Controller::form_fields( 'xero_write_off_overdue' ); ?>
										<input type="hidden" name="be_crm_invoices" value="<?php echo esc_attr( implode( ',', array_column( $be_crm_overdue, 'id' ) ) ); ?>">
										<button type="submit" class="be-crm__button be-crm__button--small" data-confirm="<?php echo esc_attr( $be_crm_confirm ); ?>"><?php esc_html_e( 'Write off all overdue', 'business-equip-crm' ); ?></button>
									</form>
								<?php endif; ?>
							</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $be_crm_shown as $be_crm_invoice ) : ?>
							<?php
							$be_crm_url    = Xero_Accounts::invoice_url( $be_crm_invoice['id'] );
							$be_crm_number = '' !== $be_crm_invoice['number'] ? $be_crm_invoice['number'] : __( 'No number', 'business-equip-crm' );
							$be_crm_class  = Xero_Write_Offs::is_written_off( $be_crm_invoice ) ? 'is-written-off' : '';
							$be_crm_class  = Xero_Accounts::is_overdue( $be_crm_invoice ) ? 'is-overdue' : $be_crm_class;
							?>
							<tr class="<?php echo esc_attr( $be_crm_class ); ?>">
								<td>
									<?php if ( '' !== $be_crm_url ) : ?>
										<a href="<?php echo esc_url( $be_crm_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $be_crm_number ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $be_crm_number ); ?>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( '' !== $be_crm_invoice['reference'] ? $be_crm_invoice['reference'] : '—' ); ?></td>
								<td><?php echo esc_html( $be_crm_date( $be_crm_invoice['date'] ) ); ?></td>
								<td><?php echo esc_html( $be_crm_date( $be_crm_invoice['due_date'] ) ); ?></td>
								<td><?php echo esc_html( Xero_Accounts::status_label( $be_crm_invoice ) ); ?></td>
								<td class="be-crm__num"><?php echo esc_html( Xero_Accounts::money( $be_crm_invoice['total'], $be_crm_invoice['currency'] ) ); ?></td>
								<td class="be-crm__num"><?php echo esc_html( Xero_Accounts::money( $be_crm_invoice['due'], $be_crm_invoice['currency'] ) ); ?></td>
								<td class="be-crm__row-actions"><?php View::output( 'xero-write-off', $be_crm_invoice ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php if ( count( $be_crm_shown ) < count( $be_crm_invoices ) ) : ?>
				<p class="be-crm__xero-more">
					<a href="<?php echo esc_url( Xero_Accounts::organisation_url( $data['id'], array( Xero_Accounts::ALL_ARG => 1 ) ) ); ?>">
						<?php
						/* translators: %d: number of invoices. */
						echo esc_html( sprintf( __( 'Show all %d invoices', 'business-equip-crm' ), count( $be_crm_invoices ) ) );
						?>
					</a>
				</p>
			<?php endif; ?>
		<?php endif; ?>
	<?php endif; ?>

	<?php if ( '' !== $data['contact_id'] ) : ?>
		<div class="be-crm__muted be-crm__xero-source">
			<?php
			/* translators: %s: name of the Xero contact. */
			echo esc_html( sprintf( __( 'Linked to %s in Xero.', 'business-equip-crm' ), $data['contact_name'] ) );
			if ( null !== $data['account'] ) {
				/* translators: %s: date and time. */
				echo ' ' . esc_html( sprintf( __( 'Updated %s.', 'business-equip-crm' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $data['account']['fetched_at'] ) ) );
			}
			?>
			<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
				<?php Controller::form_fields( 'xero_unlink' ); ?>
				<input type="hidden" name="be_crm_id" value="<?php echo esc_attr( (string) $data['id'] ); ?>">
				<button type="submit" class="be-crm__link-button" data-confirm="<?php esc_attr_e( 'Remove the link to this Xero contact? Nothing is changed in Xero.', 'business-equip-crm' ); ?>"><?php esc_html_e( 'Remove link', 'business-equip-crm' ); ?></button>
			</form>
		</div>
	<?php endif; ?>
</section>
