<?php
/**
 * Financial summary: what was invoiced, VAT, what is owed and who owes the most.
 *
 * @package BusinessEquip\CRM
 *
 * @var array{
 *     updated_at: int,
 *     error: string,
 *     this_month: array{from: string, to: string},
 *     last_month: array{from: string, to: string},
 *     totals: array{}|array{this_net: float, this_tax: float, this_due: float, this_paid: float, last_net: float, last_tax: float, last_due: float, last_paid: float, due: float, credit: float, overdue: float, balance: float},
 *     written_off: array{}|array{invoices: int, total: float},
 *     overdue: array<int, array{contact_id: string, name: string, overdue: float, invoices: int, oldest: string, organisations: array<int, string>}>,
 *     more_url: string
 * } $data
 */

use BusinessEquip\CRM\Controller;
use BusinessEquip\CRM\Router;
use BusinessEquip\CRM\Xero_Accounts;
use BusinessEquip\CRM\Xero_Invoices;
use BusinessEquip\CRM\Xero_Summary;

defined( 'ABSPATH' ) || exit;

$be_crm_last  = (string) mysql2date( 'F', $data['last_month']['from'] );
$be_crm_this  = (string) mysql2date( 'F', $data['this_month']['from'] );
$be_crm_cards = array(
	/* translators: %s: month. */
	'last_net' => array( sprintf( __( 'Invoiced in %s', 'business-equip-crm' ), $be_crm_last ), __( 'Last month, excluding VAT', 'business-equip-crm' ), $data['last_month'] ),
	/* translators: %s: month. */
	'this_net' => array( sprintf( __( 'Invoiced in %s', 'business-equip-crm' ), $be_crm_this ), __( 'This month to date, excluding VAT', 'business-equip-crm' ), $data['this_month'] ),
	'balance'  => array( __( 'Outstanding', 'business-equip-crm' ), __( 'Including VAT', 'business-equip-crm' ), array( 'status' => 'outstanding' ) ),
	/* translators: %s: month. */
	'last_tax' => array( sprintf( __( 'VAT in %s', 'business-equip-crm' ), $be_crm_last ), __( 'Last month, on invoices raised', 'business-equip-crm' ), $data['last_month'] ),
	/* translators: %s: month. */
	'this_tax' => array( sprintf( __( 'VAT in %s', 'business-equip-crm' ), $be_crm_this ), __( 'This month to date, on invoices raised', 'business-equip-crm' ), $data['this_month'] ),
	'overdue'  => array( __( 'Overdue', 'business-equip-crm' ), __( 'Including VAT', 'business-equip-crm' ), array( 'status' => 'overdue' ) ),
);
?>
<section class="be-crm__section" id="be-crm-xero-summary">
	<header class="be-crm__header">
		<h2 class="be-crm__title"><?php esc_html_e( 'Financial summary', 'business-equip-crm' ); ?></h2>
		<form method="post" action="<?php echo esc_url( Router::base_url() ); ?>" class="be-crm__inline-form">
			<?php Controller::form_fields( 'xero_sync' ); ?>
			<button type="submit" class="be-crm__button"><?php esc_html_e( 'Refresh', 'business-equip-crm' ); ?></button>
		</form>
	</header>
	<p class="be-crm__muted">
		<?php
		echo esc_html(
			$data['updated_at']
				/* translators: %s: date and time. */
				? sprintf( __( 'All customers in Xero. Updated daily, last on %s.', 'business-equip-crm' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $data['updated_at'] ) )
				: __( 'The figures have not been read from Xero yet. This happens in the next few minutes, or press Refresh.', 'business-equip-crm' )
		);
		?>
	</p>

	<?php if ( '' !== $data['error'] ) : ?>
		<div class="be-crm__notice be-crm__notice--warning">
			<?php echo esc_html( $data['error'] ); ?>
			<?php if ( $data['updated_at'] ) : ?>
				<?php esc_html_e( 'The figures below are from the last update.', 'business-equip-crm' ); ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( $data['totals'] ) : ?>
		<div class="be-crm__cards be-crm__xero-summary">
			<?php foreach ( $be_crm_cards as $be_crm_key => [ $be_crm_label, $be_crm_hint, $be_crm_filters ] ) : ?>
				<a href="<?php echo esc_url( Xero_Invoices::url( $be_crm_filters ) ); ?>" class="be-crm__card<?php echo 'overdue' === $be_crm_key && $data['totals']['overdue'] > 0 ? ' be-crm__card--alert' : ''; ?>">
					<span class="be-crm__card-count"><?php echo esc_html( Xero_Accounts::money( $data['totals'][ $be_crm_key ], Xero_Summary::CURRENCY ) ); ?></span>
					<span class="be-crm__card-label"><?php echo esc_html( $be_crm_label ); ?></span>
					<span class="be-crm__hint">
						<?php
						echo esc_html( $be_crm_hint );
						if ( 'balance' === $be_crm_key && $data['totals']['credit'] > 0 ) {
							/* translators: %s: amount. */
							echo esc_html( sprintf( __( ', less %s of unused credit notes', 'business-equip-crm' ), Xero_Accounts::money( $data['totals']['credit'], Xero_Summary::CURRENCY ) ) );
						}
						?>
					</span>
					<?php if ( str_ends_with( $be_crm_key, '_net' ) ) : ?>
						<?php $be_crm_period = substr( $be_crm_key, 0, 4 ); ?>
						<span class="be-crm__xero-split">
							<?php /* translators: %s: amount. */ ?>
							<span><?php echo esc_html( sprintf( __( '%s paid', 'business-equip-crm' ), Xero_Accounts::money( $data['totals'][ $be_crm_period . '_paid' ], Xero_Summary::CURRENCY ) ) ); ?></span>
							<?php /* translators: %s: amount. */ ?>
							<span><?php echo esc_html( sprintf( __( '%s outstanding', 'business-equip-crm' ), Xero_Accounts::money( $data['totals'][ $be_crm_period . '_due' ], Xero_Summary::CURRENCY ) ) ); ?></span>
						</span>
					<?php endif; ?>
				</a>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<?php if ( $data['written_off'] ) : ?>
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: amount, 2: number of invoices. */
					_n( 'Written off: %1$s including VAT, on %2$s invoice. Not counted above.', 'Written off: %1$s including VAT, on %2$s invoices. Not counted above.', $data['written_off']['invoices'], 'business-equip-crm' ),
					Xero_Accounts::money( $data['written_off']['total'], Xero_Summary::CURRENCY ),
					number_format_i18n( $data['written_off']['invoices'] )
				)
			);
			?>
			<a href="<?php echo esc_url( Xero_Invoices::url( array( 'status' => 'written_off' ) ) ); ?>"><?php esc_html_e( 'Written off invoices', 'business-equip-crm' ); ?></a>
		</p>
	<?php endif; ?>

	<?php if ( $data['updated_at'] ) : ?>
		<h3><?php esc_html_e( 'Largest overdue balances', 'business-equip-crm' ); ?></h3>
		<?php if ( ! $data['overdue'] ) : ?>
			<p class="be-crm__empty"><?php esc_html_e( 'Nothing is overdue.', 'business-equip-crm' ); ?></p>
		<?php else : ?>
			<div class="be-crm__table-wrap">
				<table class="be-crm__table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Organisation', 'business-equip-crm' ); ?></th>
							<th scope="col" class="be-crm__num"><?php esc_html_e( 'Overdue', 'business-equip-crm' ); ?></th>
							<th scope="col" class="be-crm__num"><?php esc_html_e( 'Invoices', 'business-equip-crm' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Oldest due date', 'business-equip-crm' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Xero', 'business-equip-crm' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $data['overdue'] as $be_crm_index => $be_crm_row ) : ?>
							<?php $be_crm_url = Xero_Accounts::contact_url( $be_crm_row['contact_id'] ); ?>
							<tr id="be-crm-overdue-<?php echo esc_attr( (string) ( $be_crm_index + 1 ) ); ?>">
								<td>
									<?php if ( ! $be_crm_row['organisations'] ) : ?>
										<?php echo esc_html( $be_crm_row['name'] ); ?>
										<span class="be-crm__muted"><?php esc_html_e( '(not linked)', 'business-equip-crm' ); ?></span>
									<?php endif; ?>
									<?php foreach ( $be_crm_row['organisations'] as $be_crm_id => $be_crm_name ) : ?>
										<div><a href="<?php echo esc_url( Xero_Accounts::organisation_url( (int) $be_crm_id ) ); ?>"><?php echo esc_html( $be_crm_name ); ?></a></div>
									<?php endforeach; ?>
								</td>
								<td class="be-crm__num"><?php echo esc_html( Xero_Accounts::money( $be_crm_row['overdue'], Xero_Summary::CURRENCY ) ); ?></td>
								<td class="be-crm__num"><?php echo esc_html( number_format_i18n( $be_crm_row['invoices'] ) ); ?></td>
								<td><?php echo esc_html( (string) mysql2date( get_option( 'date_format' ), $be_crm_row['oldest'] ) ); ?></td>
								<td>
									<?php if ( '' !== $be_crm_url ) : ?>
										<a href="<?php echo esc_url( $be_crm_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open in Xero', 'business-equip-crm' ); ?></a>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php if ( '' !== $data['more_url'] ) : ?>
				<p class="be-crm__xero-more">
					<a class="be-crm__button be-crm__button--small" href="<?php echo esc_url( $data['more_url'] ); ?>"><?php esc_html_e( 'Show more', 'business-equip-crm' ); ?></a>
				</p>
			<?php endif; ?>
		<?php endif; ?>
	<?php endif; ?>
</section>
